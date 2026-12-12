<?php
/**
 * Migració 012 — historial de l'assistent IA (només admin): cada petició,
 * la proposta de canvis de DeepSeek i la còpia dels fitxers per poder-ho desfer.
 */
return [
    "CREATE TABLE IF NOT EXISTS ai_changes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        prompt TEXT NOT NULL,
        files TEXT NULL,
        summary TEXT NULL,
        changes LONGTEXT NULL,
        errors TEXT NULL,
        backup LONGTEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pensant',
        created_at DATETIME NOT NULL,
        applied_at DATETIME NULL,
        KEY idx_ai_status (status, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
