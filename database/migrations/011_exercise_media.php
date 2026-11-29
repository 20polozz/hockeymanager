<?php
/**
 * Migració 011 — exercicis més simples: la categoria passa a ser opcional
 * i es pot adjuntar una foto o un vídeo pujat des del mòbil (media_path).
 */
return [
    "ALTER TABLE exercises MODIFY category ENUM('patinatge','control','passades','xuts','defensa','tactica','fisica','porters') NULL",
    "ALTER TABLE exercises ADD COLUMN IF NOT EXISTS media_path VARCHAR(255) NULL AFTER media_url",
];
