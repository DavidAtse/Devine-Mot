-- =====================================================================
-- Migration SQL iMots CI : Coffre quotidien (7 jours) + Messages Admin
-- Compatible MySQL 8+ / MariaDB 10+ (base jeu_mot / davedev_jeu)
-- =====================================================================

-- 1. Colonnes Coffre Quotidien sur `users`
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `daily_chest_day` TINYINT NOT NULL DEFAULT 0 AFTER `referral_rewarded`,
    ADD COLUMN IF NOT EXISTS `daily_chest_last` DATE DEFAULT NULL AFTER `daily_chest_day`;

-- 2. Table des questions / suggestions / signalements vers l'admin
CREATE TABLE IF NOT EXISTS `messages_admin` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `username` VARCHAR(60) NOT NULL,
    `categorie` VARCHAR(30) NOT NULL DEFAULT 'suggestion',
    `message` TEXT NOT NULL,
    `reponse_admin` TEXT DEFAULT NULL,
    `statut` ENUM('nouveau', 'lu', 'repondu') NOT NULL DEFAULT 'nouveau',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `repondu_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_msg_user` (`user_id`, `created_at`),
    KEY `idx_msg_statut` (`statut`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
