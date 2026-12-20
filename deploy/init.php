<?php

// Собираем учебную БД один раз. Работающий экземпляр не перезаписываем.
if (PHP_SAPI !== 'cli') exit(1);
$base = dirname(__DIR__).'/database/';
$file = $base.'lab.sqlite';
if (is_file($file)) exit(0);
$db = new PDO('sqlite:'.$file.'.tmp');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys=ON');
$db->exec(file_get_contents(__DIR__.'/sqlite.sql'));
// Данные пользователя и все хеши берём из ЛР №4.
$sql = file_get_contents($base.'sql/03_demo.sql');
$db->exec(str_replace(['SET NAMES utf8mb4;', 'START TRANSACTION;'], ['', 'BEGIN;'], $sql));
if ($db->query('PRAGMA foreign_key_check')->fetch()) throw new RuntimeException('Invalid foreign keys');
$db = null;
if (!rename($file.'.tmp', $file)) exit(1);
