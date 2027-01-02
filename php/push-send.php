<?php
/**
 * push-send.php — Relais léger appelé par les visiteurs (backup du Cron).
 * Délègue directement à push-schedule.php qui gère de façon idempotente
 * l'envoi par créneau (00h/06h/12h/18h) et le rappel -20 min.
 */
require __DIR__ . '/push-schedule.php';
