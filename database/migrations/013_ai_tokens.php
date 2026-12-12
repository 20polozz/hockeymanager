<?php
/** Migració 013 — tokens de DeepSeek gastats a cada petició de l'assistent IA. */
return [
    "ALTER TABLE ai_changes ADD COLUMN tokens INT UNSIGNED NOT NULL DEFAULT 0 AFTER errors",
];
