<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Repositories\Settings;

/**
 * Client mínim de l'API de DeepSeek (compatible amb OpenAI).
 * La clau es pot posar a config.php ('deepseek' => ['api_key' => '...'])
 * o des de la pantalla de l'assistent (es guarda a la taula settings).
 */
final class DeepSeek
{
    private const ENDPOINT = 'https://api.deepseek.com/chat/completions';
    public const MODELS = [
        'deepseek-chat'     => 'DeepSeek Chat (ràpid, recomanat)',
        'deepseek-reasoner' => 'DeepSeek Reasoner (pensa més, més lent)',
    ];

    public static function apiKey(): string
    {
        $key = trim((string)Config::get('deepseek.api_key', ''));
        return $key !== '' ? $key : trim(Settings::get('deepseek_api_key'));
    }

    public static function keyFromConfig(): bool
    {
        return trim((string)Config::get('deepseek.api_key', '')) !== '';
    }

    public static function model(): string
    {
        $m = (string)Config::get('deepseek.model', '') ?: Settings::get('deepseek_model', 'deepseek-chat');
        return isset(self::MODELS[$m]) ? $m : 'deepseek-chat';
    }

    public static function configured(): bool
    {
        return self::apiKey() !== '';
    }

    /** Últims caràcters de la clau, per mostrar-la sense revelar-la. */
    public static function keyHint(): string
    {
        $k = self::apiKey();
        return $k === '' ? '' : '····' . substr($k, -4);
    }

    /**
     * Envia la conversa i retorna la resposta del model ja descodificada com a JSON.
     * @param array<int,array{role:string,content:string}> $messages
     * @return array<string,mixed>
     */
    public static function json(array $messages, int $maxTokens = 8000): array
    {
        if (!self::configured()) {
            throw new \RuntimeException("Encara no hi ha cap clau d'API de DeepSeek configurada.");
        }
        $payload = [
            'model'           => self::model(),
            'messages'        => $messages,
            'max_tokens'      => $maxTokens,
            'response_format' => ['type' => 'json_object'],
        ];
        if (self::model() === 'deepseek-chat') {
            $payload['temperature'] = 0.2;
        }
        [$status, $raw] = self::post((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $data = json_decode($raw, true);
        if ($status !== 200) {
            $msg = is_array($data) ? (string)($data['error']['message'] ?? '') : '';
            switch ($status) {
                case 401: throw new \RuntimeException("La clau d'API de DeepSeek no és vàlida.");
                case 402: throw new \RuntimeException('El compte de DeepSeek no té saldo. Afegeix-n\'hi a platform.deepseek.com.');
                case 429: throw new \RuntimeException('DeepSeek diu que hi ha massa peticions. Espera un moment i torna-ho a provar.');
                case 0:   throw new \RuntimeException('No s\'ha pogut connectar amb DeepSeek: ' . $raw);
                default:  throw new \RuntimeException('DeepSeek ha retornat un error (' . $status . ')' . ($msg !== '' ? ': ' . $msg : '.'));
            }
        }
        $content = (string)($data['choices'][0]['message']['content'] ?? '');
        $finish = (string)($data['choices'][0]['finish_reason'] ?? '');
        $json = json_decode(self::stripFences($content), true);
        if (!is_array($json)) {
            if ($finish === 'length') {
                throw new \RuntimeException('La resposta de la IA era massa llarga i ha quedat tallada. Prova de demanar un canvi més petit.');
            }
            throw new \RuntimeException('La IA no ha retornat una resposta vàlida. Torna-ho a provar.');
        }
        return $json;
    }

    private static function stripFences(string $s): string
    {
        $s = trim($s);
        if (strncmp($s, '```', 3) === 0) {
            $s = preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $s) ?? $s;
        }
        return $s;
    }

    /** @return array{0:int,1:string} [codi HTTP, cos] */
    private static function post(string $body): array
    {
        @set_time_limit(300);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . self::apiKey(),
        ];
        if (function_exists('curl_init')) {
            $ch = curl_init(self::ENDPOINT);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT        => 240,
            ]);
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            return [$raw === false ? 0 : $status, $raw === false ? $err : (string)$raw];
        }
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => implode("\r\n", $headers),
            'content'       => $body,
            'timeout'       => 240,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents(self::ENDPOINT, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int)$m[1];
            }
        }
        return [$raw === false ? 0 : $status, $raw === false ? 'sense resposta' : (string)$raw];
    }
}
