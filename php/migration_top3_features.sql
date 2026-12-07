-- =====================================================================
-- Migration SQL iMots CI : Top 3 Rapide, Rangs Ivoiriens & Parrainage
-- Compatible MySQL 8+ / MariaDB 10+ (base jeu_mot / davedev_jeu)
-- =====================================================================

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `referred_by` INT DEFAULT NULL AFTER `last_win_date`,
    ADD COLUMN IF NOT EXISTS `referral_rewarded` TINYINT(1) NOT NULL DEFAULT 0 AFTER `referred_by`;

-- Index pour compter rapidement les filleuls d'un parrain
CREATE INDEX IF NOT EXISTS `idx_users_referred_by` ON `users` (`referred_by`);
