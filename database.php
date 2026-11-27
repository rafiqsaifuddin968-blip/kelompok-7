<?php
class Database {
    private static ?PDO $pdo = null;
    public static function conn(): PDO {
        return self::$pdo ??= new PDO('mysql:host=localhost;dbname=futsal_db;charset=utf8mb4', 'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
}
