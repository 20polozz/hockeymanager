<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Auth;
use App\Core\Database;

final class ExerciseRepository
{
    public const CATEGORIES = [
        'patinatge' => ['Patinatge', 'blue'],
        'control'   => ['Control de bola', 'teal'],
        'passades'  => ['Passades', 'green'],
        'xuts'      => ['Xuts', 'red'],
        'defensa'   => ['Defensa', 'navy'],
        'tactica'   => ['Tàctica', 'violet'],
        'fisica'    => ['Preparació física', 'orange'],
        'porters'   => ['Porters', 'amber'],
    ];
    public const DIFFICULTY = [1 => 'Fàcil', 2 => 'Mitjana', 3 => 'Difícil'];

    /** [etiqueta, color] de la categoria (o null si no en té). */
    public static function cat(?string $category): ?array
    {
        return $category !== null && isset(self::CATEGORIES[$category]) ? self::CATEGORIES[$category] : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function search(string $q, string $category, bool $onlyFavorites): array
    {
        $where = ['1 = 1'];
        $params = [Auth::id()];
        if ($q !== '') {
            $where[] = '(e.name LIKE ? OR e.objective LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (isset(self::CATEGORIES[$category])) {
            $where[] = 'e.category = ?';
            $params[] = $category;
        }
        if ($onlyFavorites) {
            $where[] = 'f.user_id IS NOT NULL';
        }
        return Database::all(
            'SELECT e.id, e.name, e.category, e.objective, e.difficulty, e.duration_min, e.recommended_age, e.media_url, e.media_path,
                    (f.user_id IS NOT NULL) AS favorite
             FROM exercises e
             LEFT JOIN exercise_favorites f ON f.exercise_id = e.id AND f.user_id = ?
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY favorite DESC, e.name',
            $params
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(int $id): ?array
    {
        return Database::first(
            'SELECT e.*, u.name AS author, EXISTS(SELECT 1 FROM exercise_favorites f WHERE f.exercise_id = e.id AND f.user_id = ?) AS favorite
             FROM exercises e LEFT JOIN users u ON u.id = e.created_by WHERE e.id = ?',
            [Auth::id(), $id]
        );
    }

    /**
     * Per al selector de les sessions.
     * @return array<int,array<string,mixed>>
     */
    public static function all(): array
    {
        return Database::all('SELECT id, name, category, duration_min FROM exercises ORDER BY category IS NULL, category, name');
    }

    /**
     * @param array<string,mixed> $d
     */
    public static function create(array $d): int
    {
        Database::query(
            'INSERT INTO exercises (name, category, media_url, media_path, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$d['name'], $d['category'] ?: null, $d['media_url'] ?: null, $d['media_path'] ?: null, Auth::id() ?: null, date('Y-m-d H:i:s')]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string,mixed> $d
     */
    public static function update(int $id, array $d): void
    {
        Database::query(
            'UPDATE exercises SET name = ?, category = ?, media_url = ?, media_path = ?, updated_at = ? WHERE id = ?',
            [$d['name'], $d['category'] ?: null, $d['media_url'] ?: null, $d['media_path'] ?: null, date('Y-m-d H:i:s'), $id]
        );
    }

    public static function delete(int $id): void
    {
        Database::query('DELETE FROM exercises WHERE id = ?', [$id]);
    }

    public static function usageCount(int $id): int
    {
        return (int)Database::value('SELECT COUNT(DISTINCT session_id) FROM session_exercises WHERE exercise_id = ?', [$id]);
    }

    public static function toggleFavorite(int $id): bool
    {
        $uid = Auth::id();
        if (Database::value('SELECT 1 FROM exercise_favorites WHERE user_id = ? AND exercise_id = ?', [$uid, $id])) {
            Database::query('DELETE FROM exercise_favorites WHERE user_id = ? AND exercise_id = ?', [$uid, $id]);
            return false;
        }
        Database::query('INSERT INTO exercise_favorites (user_id, exercise_id) VALUES (?, ?)', [$uid, $id]);
        return true;
    }

    /**
     * @param array<string,mixed> $in
     * @return array{0:array<string,mixed>,1:array<int,string>}
     */
    /** Valida el formulari simplificat: nom obligatori; categoria i foto/vídeo opcionals. */
    public static function validate(array $in): array
    {
        $d = [
            'name'      => trim((string)($in['name'] ?? '')),
            'category'  => array_key_exists('category', $in) ? (string)$in['category'] : null,
            'media_url' => trim((string)($in['media_url'] ?? '')),
        ];
        $errors = [];
        if (mb_strlen($d['name']) < 2 || mb_strlen($d['name']) > 120) {
            $errors[] = 'El nom ha de tenir entre 2 i 120 caràcters.';
        }
        if ($d['category'] !== null && $d['category'] !== '' && !isset(self::CATEGORIES[$d['category']])) {
            $d['category'] = '';
        }
        if ($d['media_url'] !== '' && (!filter_var($d['media_url'], FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $d['media_url']) || strlen($d['media_url']) > 500)) {
            $errors[] = 'L\'enllaç del vídeo ha de començar per https://';
        }
        return [$d, $errors];
    }

    /**
     * Com mostrar l'enllaç multimèdia: ['type' => 'youtube'|'image'|'link', 'src' => ...].
     * @return array{type:string,src:string}|null
     */
    /** Foto o vídeo de l'exercici: primer el fitxer pujat, si no l'enllaç. */
    public static function media(array $ex): ?array
    {
        if (!empty($ex['media_path'])) {
            return ['type' => \App\Core\Upload::isVideo($ex['media_path']) ? 'video' : 'image', 'src' => url($ex['media_path'])];
        }
        $url = $ex['media_url'] ?? null;
        if (!$url) {
            return null;
        }
        if (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
            return ['type' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1], 'thumb' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg'];
        }
        if (preg_match('#\.(?:jpe?g|png|gif|webp)(?:\?.*)?$#i', $url)) {
            return ['type' => 'image', 'src' => $url];
        }
        return ['type' => 'link', 'src' => $url];
    }
}
