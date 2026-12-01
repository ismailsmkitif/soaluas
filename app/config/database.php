<?php
/**
 * Koneksi PDO ke Amazon RDS MySQL & Auto-Migration Tabel
 */

if (!defined('APP_RUNNING')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

require_once __DIR__ . '/config.php';

/**
 * Mengembalikan koneksi PDO dan status koneksi.
 * @return array{pdo: ?PDO, connected: bool, error: ?string, mysql_version: ?string}
 */
function getDbConnection(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ];

    try {
        // Koneksi awal tanpa dbname untuk memastikan database db_mlbb tersedia
        $dsnServer = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        $pdo = new PDO($dsnServer, DB_USER, DB_PASS, $options);

        $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME) ?: 'db_mlbb';
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbNameSafe}`");

        ensureSchema($pdo);

        $version = $pdo->query('SELECT VERSION()')->fetchColumn();

        $cached = [
            'pdo'           => $pdo,
            'connected'     => true,
            'error'         => null,
            'mysql_version' => $version ?: 'MySQL',
        ];
    } catch (PDOException $e) {
        $cached = [
            'pdo'           => null,
            'connected'     => false,
            'error'         => $e->getMessage(),
            'mysql_version' => null,
        ];
    }

    return $cached;
}

/**
 * Membuat tabel teams secara otomatis jika belum ada di RDS.
 */
function ensureSchema(PDO $pdo): void
{
    $sql = <<<SQL
    CREATE TABLE IF NOT EXISTS teams (
        id INT AUTO_INCREMENT PRIMARY KEY,
        team_name VARCHAR(80) NOT NULL UNIQUE,
        squad_tag VARCHAR(12) NOT NULL,
        captain_name VARCHAR(80) NOT NULL,
        captain_phone VARCHAR(25) NOT NULL,
        captain_email VARCHAR(120) NOT NULL,
        rank_tier ENUM('Epic', 'Legend', 'Mythic', 'Mythical Honor', 'Mythical Glory+') NOT NULL DEFAULT 'Mythic',
        player1 VARCHAR(100) NOT NULL COMMENT 'Kapten / Roamer / Mid / Jungler / Gold / EXP',
        player2 VARCHAR(100) NOT NULL,
        player3 VARCHAR(100) NOT NULL,
        player4 VARCHAR(100) NOT NULL,
        player5 VARCHAR(100) NOT NULL,
        player_sub VARCHAR(100) DEFAULT NULL,
        status ENUM('Pending', 'Terverifikasi') NOT NULL DEFAULT 'Pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    SQL;

    $pdo->exec($sql);
}

