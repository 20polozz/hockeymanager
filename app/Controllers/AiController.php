<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\View;
use App\Repositories\ActivityLog;
use App\Repositories\Settings;
use App\Services\CodeAssistant;
use App\Services\DataAssistant;
use App\Services\DeepSeek;

/**
 * Assistent IA (només admin): demanes un canvi de la pàgina, DeepSeek en
 * proposa els canvis de codi, els revises i els apliques (o els desfàs).
 */
final class AiController extends Controller
{
    public function index(): void
    {
        $limit = max(10, min(500, (int)($_GET['n'] ?? 10)));
        $this->view('pages/ai/index', [
            'limit'      => $limit,
            'total'      => (int)Database::value("SELECT COUNT(*) FROM ai_changes WHERE status <> 'pensant'"),
            'spent'      => (int)Database::value('SELECT COALESCE(SUM(tokens), 0) FROM ai_changes'),
            'appliedAll' => (int)Database::value("SELECT COUNT(*) FROM ai_changes WHERE status = 'aplicada'"),
            'pageTitle'  => 'Assistent IA',
            'activeNav'  => 'ai',
            'configured' => DeepSeek::configured(),
            'fromConfig' => DeepSeek::keyFromConfig(),
            'keyHint'    => DeepSeek::keyHint(),
            'model'      => DeepSeek::model(),
            'balance'    => DeepSeek::balance(),
            'items'      => Database::all("SELECT * FROM ai_changes WHERE status <> 'pensant' ORDER BY id DESC LIMIT " . $limit),
        ]);
    }

    public function saveKey(): void
    {
        if (isset($_POST['esborra'])) {
            Settings::set('deepseek_api_key', '');
            flash('success', "Clau d'API esborrada.");
            redirect('/ia');
        }
        $key = trim((string)($_POST['api_key'] ?? ''));
        $model = (string)($_POST['model'] ?? 'deepseek-chat');
        if ($key !== '') {
            if (!preg_match('/^sk-[A-Za-z0-9_\-]{10,200}$/', $key)) {
                flash('error', "Aquesta clau no sembla de DeepSeek (han de començar per «sk-»).");
                redirect('/ia');
            }
            Settings::set('deepseek_api_key', $key);
        }
        Settings::set('deepseek_model', isset(DeepSeek::MODELS[$model]) ? $model : 'deepseek-chat');
        flash('success', 'Configuració de l\'assistent desada.');
        redirect('/ia');
    }

    /** Pas 1 (AJAX): registra la petició i la IA tria quins fitxers ha de llegir. */
    public function ask(): void
    {
        $this->json(function (): array {
            $prompt = trim((string)($_POST['prompt'] ?? ''));
            $parent = (int)($_POST['parent'] ?? 0);
            if ($parent > 0 && ($prev = $this->find($parent))) {
                $prompt = trim((string)$prev['prompt']) . "\n\nCorrecció de l'admin sobre la proposta anterior: " . $prompt;
            }
            if (mb_strlen($prompt) < 3) {
                throw new \RuntimeException('Escriu què vols que faci l\'assistent.');
            }
            if (mb_strlen($prompt) > 6000) {
                throw new \RuntimeException('La petició és massa llarga.');
            }
            $plan = CodeAssistant::plan($prompt, CodeAssistant::history());
            if ($plan['question'] !== '' && !$plan['files'] && !$plan['queries']) {
                return ['question' => $plan['question']];
            }
            Database::query(
                "INSERT INTO ai_changes (user_id, prompt, files, tokens, status, created_at) VALUES (?, ?, ?, ?, 'pensant', ?)",
                [Auth::id(), $prompt, json_encode(['files' => $plan['files'], 'queries' => $plan['queries']], JSON_UNESCAPED_UNICODE), DeepSeek::$tokens, date('Y-m-d H:i:s')]
            );
            return ['id' => (int)Database::pdo()->lastInsertId(), 'files' => $plan['files'], 'queries' => count($plan['queries'])];
        });
    }

    /** Pas 2 (AJAX): la IA escriu la proposta; es valida i es retorna la targeta. */
    public function propose(int $id): void
    {
        $this->json(function () use ($id): array {
            $row = $this->find($id);
            if (!$row || $row['status'] !== 'pensant') {
                throw new \RuntimeException('Aquesta petició ja no està pendent.');
            }
            try {
                $need = (array)json_decode((string)$row['files'], true);
                $res = CodeAssistant::propose((string)$row['prompt'], (array)($need['files'] ?? []), (array)($need['queries'] ?? []), CodeAssistant::history());
            } catch (\Throwable $e) {
                Database::query("DELETE FROM ai_changes WHERE id = ?", [$id]);
                throw $e;
            }
            $status = $res['errors'] ? 'error' : (($res['computed'] || $res['data']) ? 'proposta' : 'resposta');
            $store = ['files' => $res['changes'], 'data' => array_map(static fn($o) => ['sql' => $o['sql'], 'description' => $o['description'], 'rows' => $o['rows']], $res['data'])];
            Database::query(
                'UPDATE ai_changes SET summary = ?, changes = ?, errors = ?, status = ?, tokens = tokens + ? WHERE id = ?',
                [$res['summary'], json_encode($store, JSON_UNESCAPED_UNICODE), $res['errors'] ? implode("\n", $res['errors']) : null, $status, DeepSeek::$tokens, $id]
            );
            return ['html' => View::partial('pages/ai/_item', ['item' => $this->find($id)])];
        });
    }

    public function apply(int $id): void
    {
        $row = $this->findOrFail($id);
        if ($row['status'] !== 'proposta') {
            flash('error', 'Aquesta proposta ja no es pot aplicar.');
            redirect('/ia');
        }
        $stored = self::stored($row);
        $check = CodeAssistant::compute($stored['files']);
        $data = DataAssistant::check($stored['data']);
        if ($check['errors'] || $data['errors'] || (!$check['computed'] && !$data['ops'])) {
            flash('error', "No s'ha aplicat: les coses han canviat des de la proposta. Torna a demanar-ho.");
            redirect('/ia');
        }
        $backup = ['files' => [], 'data' => []];
        try {
            $backup['files'] = CodeAssistant::apply($check['computed']);
            try {
                $backup['data'] = $data['ops'] ? DataAssistant::apply($data['ops']) : [];
            } catch (\Throwable $e) {
                CodeAssistant::restore($backup['files']);
                throw $e;
            }
        } catch (\Throwable $e) {
            flash('error', "No s'ha pogut aplicar: " . $e->getMessage());
            redirect('/ia');
        }
        Database::query(
            "UPDATE ai_changes SET status = 'aplicada', backup = ?, applied_at = ? WHERE id = ?",
            [json_encode($backup, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s'), $id]
        );
        ActivityLog::add('ai', 'Assistent IA: ' . mb_substr((string)$row['prompt'], 0, 200));
        flash('success', 'Fet! Si alguna cosa no està bé, prem «Desfés» i tot tornarà a estar com abans.');
        redirect('/ia');
    }

    public function revert(int $id): void
    {
        $row = $this->findOrFail($id);
        if ($row['status'] !== 'aplicada') {
            flash('error', 'Aquest canvi no està aplicat.');
            redirect('/ia');
        }
        $later = (int)Database::value("SELECT COUNT(*) FROM ai_changes WHERE status = 'aplicada' AND id > ?", [$id]);
        if ($later > 0) {
            flash('error', 'Primer has de desfer els canvis més nous (els de dalt).');
            redirect('/ia');
        }
        $backup = (array)json_decode((string)$row['backup'], true);
        if (!array_key_exists('files', $backup) && !array_key_exists('data', $backup)) {
            $backup = ['files' => $backup, 'data' => []]; // format antic
        }
        try {
            DataAssistant::restore((array)$backup['data']);
            CodeAssistant::restore((array)$backup['files']);
        } catch (\Throwable $e) {
            flash('error', "No s'ha pogut desfer: " . $e->getMessage());
            redirect('/ia');
        }
        Database::query("UPDATE ai_changes SET status = 'desfeta' WHERE id = ?", [$id]);
        flash('success', 'Desfet: tot torna a estar com abans.');
        redirect('/ia');
    }

    public function discard(int $id): void
    {
        $row = $this->findOrFail($id);
        if (in_array($row['status'], ['proposta', 'error', 'resposta'], true)) {
            Database::query('DELETE FROM ai_changes WHERE id = ?', [$id]);
        }
        redirect('/ia');
    }

    // ------------------------------------------------------------------

    /** @return array{files:array,data:array} */
    public static function stored(array $row): array
    {
        $c = (array)json_decode((string)($row['changes'] ?? '[]'), true);
        if (!array_key_exists('files', $c) && !array_key_exists('data', $c)) {
            return ['files' => $c, 'data' => []]; // format antic
        }
        return ['files' => (array)($c['files'] ?? []), 'data' => (array)($c['data'] ?? [])];
    }

    /** @return array<string,mixed>|null */
    private function find(int $id): ?array
    {
        return Database::first('SELECT * FROM ai_changes WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed> */
    private function findOrFail(int $id): array
    {
        $row = $this->find($id);
        if (!$row) {
            throw new HttpException(404);
        }
        return $row;
    }

    private function json(callable $fn): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(['ok' => true] + $fn(), JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }
}
