<?php
/**
 * Rescat de l'assistent IA: si un canvi aplicat per l'assistent trenca la
 * pàgina i ja no s'hi pot entrar, aquí es desfà l'últim canvi aplicat.
 * Cal la clau d'instal·lació ("install_key") de config.php.
 * Fitxer independent de l'app (no el pot modificar l'assistent).
 */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');

$config = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : null;
$msg = '';
$ok = false;
if (!is_array($config) || empty($config['install_key'])) {
    $msg = 'Falta config.php o la clau d\'instal·lació.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    usleep(600000); // frena els intents a l'atzar
    if (!hash_equals((string)$config['install_key'], (string)($_POST['clau'] ?? ''))) {
        $msg = 'La clau no és correcta.';
    } else {
        try {
            $db = $config['db'];
            $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int)($db['port'] ?? 3306), $db['name']), $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            $row = $pdo->query("SELECT id, prompt, backup FROM ai_changes WHERE status = 'aplicada' ORDER BY id DESC LIMIT 1")->fetch();
            if (!$row) {
                $msg = 'No hi ha cap canvi de l\'assistent per desfer.';
            } else {
                $protected = ['config.php', 'config.example.php', 'index.php', 'rescat.php', '.htaccess'];
                $backup = (array)json_decode((string)$row['backup'], true);
                if (array_key_exists('files', $backup) || array_key_exists('data', $backup)) {
                    $backup = (array)($backup['files'] ?? []); // aquí només es restauren els fitxers
                }
                foreach ($backup as $path => $content) {
                    $path = ltrim(str_replace('\\', '/', (string)$path), '/');
                    if ($path === '' || strpos($path, '..') !== false || in_array($path, $protected, true) || strncmp($path, 'uploads/', 8) === 0) {
                        continue;
                    }
                    $abs = __DIR__ . '/' . $path;
                    if ($content === null) {
                        if (is_file($abs)) {
                            unlink($abs);
                        }
                    } else {
                        if (!is_dir(dirname($abs))) {
                            mkdir(dirname($abs), 0755, true);
                        }
                        file_put_contents($abs, $content, LOCK_EX);
                    }
                    if (function_exists('opcache_invalidate')) {
                        @opcache_invalidate($abs, true);
                    }
                }
                $pdo->prepare("UPDATE ai_changes SET status = 'desfeta' WHERE id = ?")->execute([$row['id']]);
                $ok = true;
                $msg = 'Desfet: «' . mb_substr((string)$row['prompt'], 0, 120) . '». Si encara falla, torna-ho a fer per desfer l\'anterior.';
            }
        } catch (Throwable $e) {
            $msg = 'Error: ' . $e->getMessage();
        }
    }
}
$h = static function (string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
?><!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Rescat · HockeyManager</title>
<style>body{font-family:system-ui,sans-serif;max-width:460px;margin:40px auto;padding:0 18px;color:#0f172a}input,button{font:inherit;width:100%;box-sizing:border-box;height:46px;border-radius:10px;border:1px solid #cbd5e1;padding:0 14px;margin-top:8px}button{background:#1e3a8a;color:#fff;border:0;font-weight:600}.m{padding:12px 14px;border-radius:10px;background:<?= $ok ? '#f0fdf4' : '#fef2f2' ?>}</style></head>
<body><h1>Desfés l'últim canvi de l'assistent IA</h1>
<p>Fes servir això només si un canvi de l'assistent ha trencat la pàgina.</p>
<?php if ($msg !== ''): ?><p class="m"><?= $h($msg) ?></p><?php endif; ?>
<form method="post"><label>Clau d'instal·lació (<code>install_key</code> de config.php)<input type="password" name="clau" required autocomplete="off"></label><button type="submit">Desfés l'últim canvi</button></form>
<p><a href="./">Torna a l'inici</a></p></body></html>
