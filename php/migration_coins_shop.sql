-- =====================================================================
-- Migration SQL iMots CI : Système de pièces, indices & boutique CinetPay
-- Compatible MySQL 8+ / MariaDB 10+ (base jeu_mot / davedev_jeu)
-- =====================================================================

-- 1. Colonnes ajoutées à la table `users`
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `coins` INT NOT NULL DEFAULT 30 AFTER `is_admin`,
    ADD COLUMN IF NOT EXISTS `streak_jours` INT NOT NULL DEFAULT 0 AFTER `coins`,
    ADD COLUMN IF NOT EXISTS `last_win_date` DATE DEFAULT NULL AFTER `streak_jours`;

-- 2. Table des packs de pièces vendus en boutique (100 à 300 FCFA)
CREATE TABLE IF NOT EXISTS `coin_packs` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(30) NOT NULL,
    `nom` VARCHAR(60) NOT NULL,
    `coins` INT NOT NULL,
    `prix_fcfa` INT NOT NULL,
    `badge` VARCHAR(40) DEFAULT NULL,
    `actif` TINYINT(1) NOT NULL DEFAULT 1,
    `ordre` TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pack_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Packs par défaut (meilleur rapport pièces/prix sur les gros packs)
INSERT INTO `coin_packs` (`code`, `nom`, `coins`, `prix_fcfa`, `badge`, `actif`, `ordre`) VALUES
    ('pack_100', 'Pack Garba',   50,  100, NULL,               1, 1),
    ('pack_200', 'Pack Alloco',  120, 200, '🔥 Populaire',     1, 2),
    ('pack_300', 'Pack Boss CI', 210, 300, '👑 Meilleur prix', 1, 3)
ON DUPLICATE KEY UPDATE
    `nom`       = VALUES(`nom`),
    `coins`     = VALUES(`coins`),
    `prix_fcfa` = VALUES(`prix_fcfa`),
    `badge`     = VALUES(`badge`),
    `actif`     = VALUES(`actif`),
    `ordre`     = VALUES(`ordre`);

-- 3. Table des transactions de paiement Mobile Money (Wave, Orange, Moov, MTN)
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `reference` VARCHAR(64) NOT NULL,
    `user_id` INT NOT NULL,
    `pack_id` INT NOT NULL,
    `coins` INT NOT NULL,
    `montant_fcfa` INT NOT NULL,
    `moyen_paiement` VARCHAR(30) NOT NULL,
    `provider` VARCHAR(30) NOT NULL DEFAULT 'cinetpay',
    `provider_tx_id` VARCHAR(100) DEFAULT NULL,
    `statut` ENUM('en_attente', 'paye', 'echoue', 'annule') NOT NULL DEFAULT 'en_attente',
    `raw_webhook` TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `paid_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tx_reference` (`reference`),
    KEY `idx_tx_user` (`user_id`),
    KEY `idx_tx_statut` (`statut`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Journal des mouvements de pièces (audit & anti-fraude)
CREATE TABLE IF NOT EXISTS `coin_ledger` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `delta` INT NOT NULL,
    `raison` VARCHAR(60) NOT NULL,
    `meta` VARCHAR(120) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ledger_user` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Indices achetés par joueur, jour et créneau (sync multi-appareils + sécurité serveur)
CREATE TABLE IF NOT EXISTS `indices_utilises` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `date_jour` DATE NOT NULL,
    `creneau` TINYINT NOT NULL DEFAULT 0,
    `type_indice` VARCHAR(20) NOT NULL,
    `position_lettre` INT DEFAULT NULL,
    `valeur` VARCHAR(255) NOT NULL,
    `cout` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_indices_slot` (`user_id`, `date_jour`, `creneau`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
