<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Assistent IA de l'administrador: llegeix el codi de l'aplicació, demana a
 * DeepSeek una proposta de canvis, la valida i, quan l'admin l'aprova,
 * l'aplica guardant una còpia de cada fitxer per poder-ho desfer.
 *
 * Fitxers protegits: l'assistent no els pot tocar (si es trenquessin, ja no
 * es podria entrar per desfer els canvis).
 */
final class CodeAssistant
{
    /** Camins (o prefixos acabats en /) que la IA no pot modificar ni eliminar. */
    private const PROTECTED = [
        'config.php', 'config.example.php', 'index.php', 'rescat.php', '.htaccess',
        'app/bootstrap.php', 'app/Core/', 'app/Services/',
        'app/Controllers/AiController.php', 'app/Views/pages/ai/',
        'uploads/', '.git/',
    ];
    /** Fitxers que la IA ni tan sols pot llegir. */
    private const HIDDEN = ['config.php', '.git/', 'uploads/'];
    private const WRITABLE_EXT = ['php', 'css', 'js', 'svg', 'txt', 'md', 'json'];
    private const MAX_CONTEXT = 200000;

    // ------------------------------------------------------------------ camins

    public static function normalize(string $path): ?string
    {
        $p = trim(str_replace('\\', '/', $path));
        $p = ltrim($p, '/');
        if ($p === '' || strpos($p, '..') !== false || !preg_match('#^[A-Za-z0-9._/\-]+$#', $p)) {
            return null;
        }
        return $p;
    }

    private static function matches(string $path, array $list): bool
    {
        foreach ($list as $rule) {
            if ($path === $rule || (substr($rule, -1) === '/' && strncmp($path, $rule, strlen($rule)) === 0)) {
                return true;
            }
        }
        return false;
    }

    public static function canRead(string $path): bool
    {
        return !self::matches($path, self::HIDDEN) && is_file(HM_ROOT . '/' . $path);
    }

    public static function protectedReason(string $path): ?string
    {
        if (self::matches($path, self::PROTECTED)) {
            return 'és un fitxer protegit';
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::WRITABLE_EXT, true)) {
            return 'aquest tipus de fitxer no es pot modificar';
        }
        if (preg_match('#^database/migrations/#', $path) && is_file(HM_ROOT . '/' . $path)) {
            return 'les migracions ja aplicades no es toquen (crea\'n una de nova)';
        }
        return null;
    }

    /** Llista de fitxers del projecte amb la mida, per donar context a la IA. */
    public static function tree(): string
    {
        $out = [];
        $walk = function (string $dir) use (&$walk, &$out): void {
            foreach (scandir(HM_ROOT . '/' . $dir) ?: [] as $f) {
                if ($f === '.' || $f === '..') {
                    continue;
                }
                $rel = ltrim($dir . '/' . $f, '/');
                if (self::matches($rel, self::HIDDEN) || self::matches($rel . '/', self::HIDDEN)) {
                    continue;
                }
                if (is_dir(HM_ROOT . '/' . $rel)) {
                    $walk($rel);
                } else {
                    $out[] = $rel . ' (' . filesize(HM_ROOT . '/' . $rel) . ' B)' . (self::protectedReason($rel) ? ' [protegit]' : '');
                }
            }
        };
        foreach (['app', 'assets', 'database'] as $d) {
            $walk($d);
        }
        foreach (['index.php', '.htaccess'] as $f) {
            $out[] = $f . ' [protegit]';
        }
        sort($out);
        return implode("\n", $out);
    }

    public static function nextMigration(): string
    {
        $n = 0;
        foreach (glob(HM_ROOT . '/database/migrations/*.php') ?: [] as $f) {
            $n = max($n, (int)basename($f));
        }
        return sprintf('%03d', $n + 1);
    }

    // ------------------------------------------------------------------ IA

    private static function guide(): string
    {
        $icons = implode(', ', array_keys(require HM_ROOT . '/app/icons.php'));
        $next = self::nextMigration();
        return strtr(<<<'TXT'
Ets l'assistent de programació de HockeyManager, una aplicació web PHP (sense framework, PHP 7.4+/8, MySQL/MariaDB)
per gestionar la secció femenina del Club Patí Vila-Sana (hoquei patins). L'admin et demana canvis en català i
tu proposes modificacions concretes del codi. L'app ha de ser MOLT senzilla, accessible i pensada sobretot per al mòbil.

Arquitectura:
- index.php (front controller) → app/bootstrap.php → app/routes.php ($router->get/post('/ruta/{id}', 'XController@metode', ['can' => 'permis'])).
- app/Controllers/*Controller.php: extends Controller; $this->view('pages/carpeta/vista', ['pageTitle' => '...', 'activeNav' => 'clau', ...]).
  Redireccions amb redirect('/ruta'); missatges amb flash('success'|'error', 'text').
- app/Repositories/*.php: accés a dades amb App\Core\Database (Database::all/first/value/query amb paràmetres ?, Database::in($ids)).
- app/Views/pages/**.php: plantilles PHP. Escapa SEMPRE amb e(), enllaços amb url('/ruta', [query]), icones amb icon('nom', 'icon icon-sm'),
  components amb component('panel_head'|'empty_state'|'team_chips'|'stat_card'|'quick_card'|'event_item', [...]),
  parcials amb App\Core\View::partial('pages/x/_y', [...]). Tot formulari POST porta <?= csrf_field() ?>.
  Classes CSS habituals: panel, panel-head, btn, btn-primary, btn-danger, btn-sm, btn-block, form, field, field-row, chip, filter-chips,
  session-list, muted, small, back-link, tabs, dash-grid, data-table.
- Icones disponibles: {icons}.
- app/permissions.php: permís => rols (admin, coordinador, entrenador, jugador). app/navigation.php: menú lateral.
- assets/css/app.css (estils, variables CSS --primary, --surface, --border, --text, --muted, --radius) i assets/js/app.js (JS sense llibreries).
- Base de dades: per canviar l'estructura, crea un fitxer NOU database/migrations/NNN_nom.php que retorni un array de sentències SQL
  (s'aplica sol en la següent càrrega). El següent número és {next}. Fes servir IF NOT EXISTS / IF EXISTS quan es pugui.
- Textos de la interfície en català.

MOLT IMPORTANT — qui t'escriu són entrenadors/coordinadors que NO saben programar:
- Si et demanen fer alguna cosa amb les DADES (marcar assistència, crear/modificar/eliminar jugadores, entrenaments,
  equips, absències, exercicis…), FES-HO DIRECTAMENT amb sentències SQL a "data". NO creïs pantalles, botons ni codi nou per fer-ho.
- Només toca el codi ("changes") si et demanen canviar com és o com funciona l'aplicació (disseny, textos, apartats nous…).
- Avui és {today}.

Base de dades (MySQL/MariaDB):
{schema}

{roster}
TXT, ['{icons}' => $icons, '{next}' => $next, '{today}' => date('Y-m-d (l)'),
            '{schema}' => DataAssistant::schema(), '{roster}' => DataAssistant::rosterHint()]);
    }

    /**
     * Pas 1: la IA decideix quins fitxers ha de llegir.
     * @return array{files:array<int,string>,queries:array<int,string>,question:string}
     */
    public static function plan(string $prompt, string $history): array
    {
        $res = DeepSeek::json([
            ['role' => 'system', 'content' => self::guide() . "\n\nFitxers del projecte:\n" . self::tree()],
            ['role' => 'user', 'content' => ($history !== '' ? "Canvis fets abans amb l'assistent:\n$history\n\n" : '')
                . "Petició de l'admin:\n$prompt\n\n"
                . "Abans de proposar res, digues què necessites mirar:\n"
                . "- \"files\": fitxers de codi que has de llegir (només si cal tocar el codi; màxim 10; pot ser buit).\n"
                . "- \"queries\": consultes SELECT per veure dades que necessitis abans de fer canvis de dades (màxim 5; pot ser buit).\n"
                . "Si la petició és impossible d'entendre, posa una pregunta curta a \"question\".\n"
                . 'Respon NOMÉS amb JSON: {"files": [], "queries": [], "question": ""}'],
        ], 1500);
        $files = [];
        foreach ((array)($res['files'] ?? []) as $f) {
            $p = self::normalize((string)$f);
            if ($p !== null && self::canRead($p) && !in_array($p, $files, true)) {
                $files[] = $p;
            }
        }
        $queries = array_values(array_filter(array_map('strval', (array)($res['queries'] ?? [])), static fn($q) => trim($q) !== ''));
        return ['files' => array_slice($files, 0, 12), 'queries' => array_slice($queries, 0, 5), 'question' => trim((string)($res['question'] ?? ''))];
    }

    /**
     * Pas 2: la IA proposa els canvis. Si la proposta no es pot aplicar,
     * se li torna una vegada amb els errors perquè la corregeixi.
     * @param array<int,string> $files
     * @param array<int,string> $queries
     * @return array{summary:string,changes:array,data:array,computed:array,errors:array<int,string>}
     */
    public static function propose(string $prompt, array $files, array $queries, string $history): array
    {
        $context = '';
        foreach ($files as $f) {
            $code = (string)file_get_contents(HM_ROOT . '/' . $f);
            if (strlen($context) + strlen($code) > self::MAX_CONTEXT) {
                $context .= "\n===== $f =====\n(fitxer massa gran per incloure'l sencer; fes servir edits curts)\n";
                continue;
            }
            $context .= "\n===== $f =====\n" . $code . "\n";
        }
        $messages = [
            ['role' => 'system', 'content' => self::guide() . "\n\nFitxers del projecte:\n" . self::tree()],
            ['role' => 'user', 'content' => ($history !== '' ? "Canvis fets abans amb l'assistent:\n$history\n\n" : '')
                . ($context !== '' ? "Contingut actual dels fitxers rellevants:\n$context\n\n" : '')
                . ($queries ? "Resultat de les consultes que has demanat:\n" . DataAssistant::runQueries($queries) . "\n\n" : '')
                . "Petició de l'admin:\n$prompt\n\n"
                . <<<TXT
Fes el que et demanen amb els canvis mínims necessaris. Respon NOMÉS amb JSON amb aquest format:
{
  "summary": "Explicació curta i senzilla en català, per a algú que no sap res de programació, del que passarà (sense parlar de codi, SQL ni fitxers)",
  "data": [
    {"description": "què fa aquesta sentència, en paraules senzilles", "sql": "UNA sola sentència INSERT/UPDATE/DELETE"}
  ],
  "changes": [
    {"path": "ruta/existent.php", "action": "edit", "edits": [{"search": "text EXACTE que ja hi ha al fitxer", "replace": "text nou"}]},
    {"path": "ruta/nova.php", "action": "create", "content": "contingut complet del fitxer nou"},
    {"path": "ruta/a/esborrar.php", "action": "delete"}
  ]
}
Regles:
- A "edit", cada "search" s'ha de copiar exactament del fitxer (espais i salts de línia inclosos) i ha d'aparèixer UNA sola vegada:
  inclou-hi prou línies del voltant perquè sigui únic, però no copiïs el fitxer sencer.
- No toquis els fitxers marcats [protegit].
- Canvis de dades → "data" (i "changes" buit). Canvis de com és l'app → "changes". Si cal, pots fer servir els dos.
- Si la petició no es pot fer o no cal cap canvi, deixa "data" i "changes" buits i explica-ho a "summary".
TXT],
        ];
        $res = DeepSeek::json($messages, 8000);
        $check = self::compute((array)($res['changes'] ?? []));
        $data = DataAssistant::check((array)($res['data'] ?? []));
        if ($check['errors'] || $data['errors']) {
            $messages[] = ['role' => 'assistant', 'content' => (string)json_encode($res, JSON_UNESCAPED_UNICODE)];
            $messages[] = ['role' => 'user', 'content' => "Aquesta proposta no es pot aplicar:\n- " . implode("\n- ", array_merge($check['errors'], $data['errors']))
                . "\nCorregeix-la i torna a respondre NOMÉS amb el JSON complet."];
            $res = DeepSeek::json($messages, 8000);
            $check = self::compute((array)($res['changes'] ?? []));
            $data = DataAssistant::check((array)($res['data'] ?? []));
        }
        return [
            'summary'  => trim((string)($res['summary'] ?? '')),
            'changes'  => (array)($res['changes'] ?? []),
            'data'     => $data['ops'],
            'computed' => $check['computed'],
            'errors'   => array_merge($check['errors'], $data['errors']),
        ];
    }

    // ------------------------------------------------------------------ validació i aplicació

    /**
     * Calcula el resultat de cada canvi sobre els fitxers actuals, sense escriure res.
     * @return array{computed:array<int,array{path:string,action:string,old:?string,new:?string,edits:array}>,errors:array<int,string>}
     */
    public static function compute(array $changes): array
    {
        $computed = [];
        $errors = [];
        $state = []; // path => contingut després dels canvis anteriors (per si un fitxer surt dues vegades)
        foreach ($changes as $i => $c) {
            if (!is_array($c)) {
                continue;
            }
            $path = self::normalize((string)($c['path'] ?? ''));
            $action = (string)($c['action'] ?? '');
            if ($path === null) {
                $errors[] = 'Canvi ' . ($i + 1) . ': ruta no vàlida («' . (string)($c['path'] ?? '') . '»).';
                continue;
            }
            $abs = HM_ROOT . '/' . $path;
            $exists = array_key_exists($path, $state) ? $state[$path] !== null : is_file($abs);
            $current = array_key_exists($path, $state) ? $state[$path] : ($exists ? (string)file_get_contents($abs) : null);
            $isNewMigration = $action === 'create' && preg_match('#^database/migrations/#', $path) && !$exists;
            if (($reason = self::protectedReason($path)) !== null && !$isNewMigration) {
                $errors[] = "$path: $reason.";
                continue;
            }
            if ($action === 'create') {
                if ($exists) {
                    $errors[] = "$path ja existeix: fes servir \"edit\".";
                    continue;
                }
                $new = (string)($c['content'] ?? '');
            } elseif ($action === 'edit') {
                if (!$exists) {
                    $errors[] = "$path no existeix: fes servir \"create\".";
                    continue;
                }
                $new = (string)$current;
                $ok = true;
                foreach ((array)($c['edits'] ?? []) as $j => $ed) {
                    $search = (string)($ed['search'] ?? '');
                    $replace = (string)($ed['replace'] ?? '');
                    $count = $search === '' ? 0 : substr_count($new, $search);
                    if ($count !== 1) {
                        $errors[] = "$path, edit " . ($j + 1) . ': el text a buscar ' . ($count === 0 ? 'no hi és' : "hi surt $count vegades")
                            . ' («' . mb_substr(trim($search), 0, 80) . '…»).';
                        $ok = false;
                        break;
                    }
                    $pos = strpos($new, $search);
                    $new = substr_replace($new, $replace, (int)$pos, strlen($search));
                }
                if (!$ok) {
                    continue;
                }
            } elseif ($action === 'delete') {
                if (!$exists) {
                    $errors[] = "$path no existeix.";
                    continue;
                }
                $new = null;
            } else {
                $errors[] = "$path: acció desconeguda «{$action}».";
                continue;
            }
            if ($new !== null && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php' && ($err = self::phpError($new)) !== null) {
                $errors[] = "$path: error de sintaxi PHP ($err).";
                continue;
            }
            $computed[] = [
                'path'   => $path,
                'action' => $action,
                'old'    => $current,
                'new'    => $new,
                'edits'  => $action === 'edit' ? array_values((array)$c['edits']) : [],
            ];
            $state[$path] = $new;
        }
        return ['computed' => $computed, 'errors' => $errors];
    }

    private static function phpError(string $code): ?string
    {
        try {
            token_get_all($code, TOKEN_PARSE);
            return null;
        } catch (\ParseError $e) {
            return $e->getMessage() . ', línia ' . $e->getLine();
        }
    }

    /**
     * Escriu els canvis. Retorna la còpia de seguretat: path => contingut anterior (null = no existia).
     * @return array<string,?string>
     */
    public static function apply(array $computed): array
    {
        $backup = [];
        foreach ($computed as $c) {
            if (!array_key_exists($c['path'], $backup)) {
                $backup[$c['path']] = $c['old'];
            }
        }
        try {
            foreach ($computed as $c) {
                self::write($c['path'], $c['new']);
            }
        } catch (\Throwable $e) {
            self::restore($backup);
            throw $e;
        }
        return $backup;
    }

    /** @param array<string,?string> $backup */
    public static function restore(array $backup): void
    {
        foreach ($backup as $path => $content) {
            $p = self::normalize((string)$path);
            if ($p !== null && !self::matches($p, self::PROTECTED)) {
                self::write($p, $content);
            }
        }
    }

    private static function write(string $path, ?string $content): void
    {
        $abs = HM_ROOT . '/' . $path;
        if ($content === null) {
            if (is_file($abs) && !@unlink($abs)) {
                throw new \RuntimeException("No s'ha pogut eliminar $path.");
            }
        } else {
            $dir = dirname($abs);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                throw new \RuntimeException("No s'ha pogut crear la carpeta de $path.");
            }
            if (@file_put_contents($abs, $content, LOCK_EX) === false) {
                throw new \RuntimeException("No s'ha pogut escriure $path (permisos?).");
            }
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($abs, true);
        }
    }

    /** Resum dels últims canvis aplicats, perquè la IA tingui una mica de memòria. */
    public static function history(): string
    {
        $rows = Database::all("SELECT prompt, summary FROM ai_changes WHERE status = 'aplicada' ORDER BY id DESC LIMIT 5");
        $out = [];
        foreach (array_reverse($rows) as $r) {
            $out[] = '- ' . mb_substr((string)$r['prompt'], 0, 200) . ' → ' . mb_substr((string)$r['summary'], 0, 200);
        }
        return implode("\n", $out);
    }
}
