-- Skema Database Aplikasi Pendaftaran Lomba Mobile Legends
-- Target: Amazon RDS MySQL 8.0

CREATE DATABASE IF NOT EXISTS db_mlbb
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_mlbb;

CREATE TABLE IF NOT EXISTS teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    team_name VARCHAR(80) NOT NULL UNIQUE,
    squad_tag VARCHAR(12) NOT NULL,
    captain_name VARCHAR(80) NOT NULL,
    captain_phone VARCHAR(25) NOT NULL,
    captain_email VARCHAR(120) NOT NULL,
    rank_tier ENUM('Epic', 'Legend', 'Mythic', 'Mythical Honor', 'Mythical Glory+') NOT NULL DEFAULT 'Mythic',
    player1 VARCHAR(100) NOT NULL,
    player2 VARCHAR(100) NOT NULL,
    player3 VARCHAR(100) NOT NULL,
    player4 VARCHAR(100) NOT NULL,
    player5 VARCHAR(100) NOT NULL,
    player_sub VARCHAR(100) DEFAULT NULL,
    status ENUM('Pending', 'Terverifikasi') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data contoh opsional untuk pengujian awal
INSERT IGNORE INTO teams (
    team_name, squad_tag, captain_name, captain_phone, captain_email,
    rank_tier, player1, player2, player3, player4, player5, player_sub, status
) VALUES (
    'Garuda Esports', 'GRD', 'Rizky Pratama', '081234567890', 'rizky@garuda.id',
    'Mythical Glory+',
    'GRD.Kyy (10293847 / 2011)',
    'GRD.Sanz (20394857 / 2012)',
    'GRD.Kairi (30495867 / 2013)',
    'GRD.CW (40596877 / 2014)',
    'GRD.Butsss (50697887 / 2015)',
    'GRD.Cadangan (60798897 / 2016)',
    'Terverifikasi'
);

