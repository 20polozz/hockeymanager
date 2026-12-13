<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Part de dades de l'assistent IA: consultes de lectura per entendre les dades,
 * i canvis directes (INSERT/UPDATE/DELETE) amb vista prèvia i possibilitat de desfer.
 *
 * Per desfer, es guarda només el que ha canviat de cada taula (files afegides,
 * esborrades i modificades), així no es perd res del que s'hagi fet després.
 */
final class DataAssistant
{
    /** Taules que l'assistent no pot ni llegir ni modificar. */
    private const BLOCKED = ['users', 'settings', 'ai_changes', 'migrations', 'login_attempts'];
    private const MAX_ROWS_SNAPSHOT = 30000;
    private const MAX_STATEMENTS = 20;

    /** Estructura de la base de dades (taules i columnes), per a la IA. */
    public static function schema(): string
    {
        $rows = Database::all(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, COLUMN_TYPE AS ty, COLUMN_KEY AS k
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'
        );
        $tables = [];
        foreach ($rows as $r) {
            if (in_array($r['t'], self::BLOCKED, true)) {
                continue;
            }
            $tables[$r['t']][] = $r['c'] . ' ' . $r['ty'] . ($r['k'] === 'PRI' ? ' PK' : '');
        }
        $out = [];
        foreach ($tables as $t => $cols) {
            $out[] = "$t(" . implode(', ', $cols) . ')';
        }
        return implode("\n", $out);
    }

    private static function mentionsBlocked(string $sql): ?string
    {
        foreach (self::BLOCKED as $t) {
            if (preg_match('/(?<![A-Za-z0-9_])`?' . preg_quote($t, '/') . '`?(?![A-Za-z0-9_])/i', $sql)) {
                return $t;
            }
        }
        return null;
    }

    /**
     * Executa les consultes de lectura que ha demanat la IA (màx. 5, 60 files cadascuna).
     * @param array<int,mixed> $queries
     */
    public static function runQueries(array $queries): string
    {
        $out = '';
        foreach (array_slice($queries, 0, 5) as $q) {
            $sql = self::expand(trim(rtrim(trim((string)$q), ';')));
            if (!preg_match('/^(SELECT|WITH)\b/i', $sql) || strpos($sql, ';') !== false || ($b = self::mentionsBlocked($sql)) !== null) {
                $out .= "\n-- $sql\n(no permesa)\n";
                continue;
            }
            try {
                $rows = Database::all("SELECT * FROM ($sql) AS q LIMIT 60");
                $out .= "\n-- $sql\n" . json_encode($rows, JSON_UNESCAPED_UNICODE) . "\n";
            } catch (\Throwable $e) {
                $out .= "\n-- $sql\nERROR: " . $e->getMessage() . "\n";
            }
        }
        return $out;
    }

    /** Taula que modifica una sentència, o null si no és una sentència permesa. */
    private static function target(string $sql): ?string
    {
        if (preg_match('/^\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE(?:\s+IGNORE)?|DELETE\s+FROM)\s+`?([A-Za-z0-9_]+)`?/i', $sql, $m)) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * Comprova les sentències i les prova dins d'una transacció que es desfà,
     * per saber quantes files canviaran.
     * @param array<int,mixed> $ops
     * @return array{ops:array<int,array{sql:string,description:string,rows:int}>,errors:array<int,string>}
     */
    public static function check(array $ops): array
    {
        $clean = [];
        $errors = [];
        foreach (array_slice($ops, 0, self::MAX_STATEMENTS) as $i => $op) {
            $sql = self::expand(trim(rtrim(trim((string)(is_array($op) ? ($op['sql'] ?? '') : $op)), ';')));
            $desc = trim((string)(is_array($op) ? ($op['description'] ?? '') : ''));
            $n = $i + 1;
            if ($sql === '') {
                continue;
            }
            if (strpos($sql, ';') !== false) {
                $errors[] = "Dada $n: només una sentència SQL per element (sense «;»).";
                continue;
            }
            $table = self::target($sql);
            if ($table === null) {
                $errors[] = "Dada $n: només es permeten INSERT, UPDATE, DELETE o REPLACE (per canviar l'estructura, crea una migració).";
                continue;
            }
            if (($b = self::mentionsBlocked($sql)) !== null) {
                $errors[] = "Dada $n: la taula «{$b}» està protegida.";
                continue;
            }
            $clean[] = ['sql' => $sql, 'description' => $desc, 'table' => $table, 'rows' => 0];
        }
        if ($errors || !$clean) {
            return ['ops' => $clean, 'errors' => $errors];
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($clean as $i => $op) {
                try {
                    $clean[$i]['rows'] = $pdo->exec($op['sql']) ?: 0;
                } catch (\Throwable $e) {
                    $errors[] = 'Dada ' . ($i + 1) . ': error SQL: ' . $e->getMessage();
                    break;
                }
            }
        } finally {
            $pdo->rollBack();
        }
        return ['ops' => $clean, 'errors' => $errors];
    }

    /** @return array<int,string> */
    private static function primaryKey(string $table): array
    {
        $cols = array_column(Database::all(
            "SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION",
            [$table]
        ), 'COLUMN_NAME');
        if (!$cols) {
            throw new \RuntimeException("La taula «{$table}» no té clau primària i no es podria desfer.");
        }
        return $cols;
    }

    /** @return array<string,array<string,mixed>> fila indexada per la clau primària */
    private static function snapshot(string $table, array $pk): array
    {
        $count = (int)Database::value("SELECT COUNT(*) FROM `$table`");
        if ($count > self::MAX_ROWS_SNAPSHOT) {
            throw new \RuntimeException("La taula «{$table}» és massa gran per poder-ho desfer.");
        }
        $out = [];
        foreach (Database::all("SELECT * FROM `$table`") as $row) {
            $key = json_encode(array_map(static fn($c) => (string)$row[$c], $pk));
            $out[(string)$key] = $row;
        }
        return $out;
    }

    /**
     * Aplica els canvis de dades en una transacció i retorna què ha canviat (per desfer-ho).
     * @param array<int,array{sql:string,table:string}> $ops
     * @return array<int,array{table:string,pk:array,inserted:array,deleted:array,updated:array}>
     */
    public static function apply(array $ops): array
    {
        $tables = array_values(array_unique(array_column($ops, 'table')));
        $pks = [];
        $before = [];
        foreach ($tables as $t) {
            $pks[$t] = self::primaryKey($t);
            $before[$t] = self::snapshot($t, $pks[$t]);
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($ops as $op) {
                $pdo->exec($op['sql']);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $diff = [];
        foreach ($tables as $t) {
            $after = self::snapshot($t, $pks[$t]);
            $d = ['table' => $t, 'pk' => $pks[$t], 'inserted' => [], 'deleted' => [], 'updated' => []];
            foreach ($after as $k => $row) {
                if (!isset($before[$t][$k])) {
                    $d['inserted'][] = array_intersect_key($row, array_flip($pks[$t]));
                } elseif ($before[$t][$k] != $row) {
                    $d['updated'][] = $before[$t][$k];
                }
            }
            foreach ($before[$t] as $k => $row) {
                if (!isset($after[$k])) {
                    $d['deleted'][] = $row;
                }
            }
            $diff[] = $d;
        }
        return $diff;
    }

    /** Desfà un canvi de dades a partir del que es va guardar en aplicar-lo. */
    public static function restore(array $diff): void
    {
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();
        try {
            foreach (array_reverse($diff) as $d) {
                $t = (string)$d['table'];
                if (!preg_match('/^[A-Za-z0-9_]+$/', $t) || in_array($t, self::BLOCKED, true)) {
                    continue;
                }
                $pk = (array)$d['pk'];
                $where = implode(' AND ', array_map(static fn($c) => "`$c` = ?", $pk));
                foreach ((array)$d['inserted'] as $row) {
                    Database::query("DELETE FROM `$t` WHERE $where", array_map(static fn($c) => $row[$c], $pk));
                }
                foreach ((array)$d['updated'] as $row) {
                    $set = implode(', ', array_map(static fn($c) => "`$c` = ?", array_keys($row)));
                    Database::query("UPDATE `$t` SET $set WHERE $where", array_merge(array_values($row), array_map(static fn($c) => $row[$c], $pk)));
                }
                foreach ((array)$d['deleted'] as $row) {
                    $cols = implode(', ', array_map(static fn($c) => "`$c`", array_keys($row)));
                    $marks = implode(', ', array_fill(0, count($row), '?'));
                    Database::query("REPLACE INTO `$t` ($cols) VALUES ($marks)", array_values($row));
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** Condició SQL «la jugadora p està convocada a l'esdeveniment e» (per a la drecera {CONVOCADA}). */
    private const ROSTER = <<<'SQL'
(p.active = 1 AND (
    ( ( EXISTS (SELECT 1 FROM event_players ep WHERE ep.event_id = e.id AND ep.player_id = p.id)
        OR (NOT EXISTS (SELECT 1 FROM event_players ep0 WHERE ep0.event_id = e.id) AND e.team_id IS NOT NULL
            AND EXISTS (SELECT 1 FROM team_players tp WHERE tp.player_id = p.id AND tp.team_id = e.team_id AND tp.left_at IS NULL))
        OR (NOT EXISTS (SELECT 1 FROM event_players ep1 WHERE ep1.event_id = e.id) AND e.team_id IS NULL
            AND EXISTS (SELECT 1 FROM team_players tp2 JOIN event_teams et ON et.team_id = tp2.team_id AND et.event_id = e.id
                        WHERE tp2.player_id = p.id AND tp2.left_at IS NULL)) )
      AND NOT EXISTS (SELECT 1 FROM event_roster_changes rc WHERE rc.event_id = e.id AND rc.player_id = p.id AND rc.`change` = 'treta') )
    OR EXISTS (SELECT 1 FROM event_roster_changes rc2 WHERE rc2.event_id = e.id AND rc2.player_id = p.id AND rc2.`change` = 'afegida') )
  AND NOT EXISTS (SELECT 1 FROM player_absences pa WHERE pa.player_id = p.id AND pa.starts_on <= DATE(e.starts_at)
                  AND (pa.ends_on IS NULL OR pa.ends_on >= DATE(e.starts_at))))
SQL;

    public static function expand(string $sql): string
    {
        return (string)preg_replace('/\{\s*CONVOCADA\s*\}/i', str_replace(["\n", '  '], ' ', self::ROSTER), $sql);
    }

    /** Explicació per a la IA de com treballar amb convocatòries i assistència. */
    public static function rosterHint(): string
    {
        return <<<'TXT'
DRECERA {CONVOCADA}: per saber si la jugadora p (taula players) està convocada a l'esdeveniment e (taula events),
escriu literalment {CONVOCADA} dins del WHERE (l'app la substitueix per la condició completa: té en compte equips,
llistes de jugadores, canvis puntuals i jugadores de baixa). Fes servir SEMPRE els àlies e i p. No escriguis tu aquesta condició.
Exemple — marcar presents totes les convocades dels esdeveniments ja passats que no tenien llista:
  INSERT IGNORE INTO attendance (event_id, player_id, status, recorded_at)
  SELECT e.id, p.id, 'present', NOW() FROM events e JOIN players p
  WHERE e.starts_at <= NOW() AND {CONVOCADA}
Assistència: taula attendance (event_id, player_id, status 'present'|'absent'|'justificat'|'retard', recorded_at, recorded_by),
amb clau única (event_id, player_id): per marcar-la fes INSERT ... SELECT ... ON DUPLICATE KEY UPDATE status = VALUES(status).
Si no et diuen el contrari, no sobreescriguis llistes que ja s'havien passat (fes servir INSERT IGNORE).
TXT;
    }
}
