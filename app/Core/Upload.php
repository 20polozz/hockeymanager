<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Pujada segura de fotos i vídeos (des del mòbil o l'ordinador).
 * Es comprova el tipus real del fitxer (no l'extensió que envia el navegador)
 * i es desa amb un nom aleatori dins de /uploads/<carpeta>/.
 */
final class Upload
{
    public const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    public const VIDEO_TYPES = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/3gpp' => '3gp'];
    public const MAX_IMAGE = 15 * 1024 * 1024;
    public const MAX_VIDEO = 200 * 1024 * 1024;

    /** Mida màxima que accepta el servidor (la més petita de les dues directives de PHP). */
    public static function serverLimit(): int
    {
        $toBytes = static function (string $v): int {
            $v = trim($v);
            $n = (int)$v;
            switch (strtolower(substr($v, -1))) {
                case 'g': return $n * 1024 * 1024 * 1024;
                case 'm': return $n * 1024 * 1024;
                case 'k': return $n * 1024;
            }
            return $n;
        };
        $limits = array_filter([$toBytes((string)ini_get('upload_max_filesize')), $toBytes((string)ini_get('post_max_size'))]);
        return $limits ? min($limits) : self::MAX_VIDEO;
    }

    /**
     * @param array<string,mixed>|null $file Entrada de $_FILES
     * @return array{0:?string,1:?string} [ruta relativa (uploads/...), error]
     */
    public static function media(?array $file, string $folder): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        $err = (int)$file['error'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return [null, 'El fitxer és massa gran per al servidor (màxim ' . self::human(self::serverLimit()) . ').'];
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
            return [null, 'No s\'ha pogut pujar el fitxer. Torna-ho a provar.'];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']) ?: '';
        $size = (int)$file['size'];
        if (isset(self::IMAGE_TYPES[$mime])) {
            if ($size > self::MAX_IMAGE) {
                return [null, 'La foto és massa gran (màxim ' . self::human(self::MAX_IMAGE) . ').'];
            }
            $ext = self::IMAGE_TYPES[$mime];
        } elseif (isset(self::VIDEO_TYPES[$mime])) {
            if ($size > self::MAX_VIDEO) {
                return [null, 'El vídeo és massa gran (màxim ' . self::human(self::MAX_VIDEO) . ').'];
            }
            $ext = self::VIDEO_TYPES[$mime];
        } else {
            return [null, 'Només es poden pujar fotos (JPG, PNG, WebP) o vídeos (MP4, MOV, WebM).'];
        }
        $folder = preg_replace('/[^a-z0-9_-]/', '', strtolower($folder)) ?: 'altres';
        $dir = HM_ROOT . '/uploads/' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return [null, 'El servidor no permet desar fitxers (carpeta uploads).'];
        }
        $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $name)) {
            return [null, 'No s\'ha pogut desar el fitxer al servidor.'];
        }
        @chmod($dir . '/' . $name, 0644);
        return ['uploads/' . $folder . '/' . $name, null];
    }

    public static function delete(?string $path): void
    {
        if ($path && preg_match('#^uploads/[a-z0-9_-]+/[A-Za-z0-9._-]+$#', $path)) {
            $full = HM_ROOT . '/' . $path;
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public static function isVideo(string $path): bool
    {
        return (bool)preg_match('/\.(mp4|mov|webm|3gp)$/i', $path);
    }

    public static function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576) . ' MB' : round($bytes / 1024) . ' KB';
    }
}
