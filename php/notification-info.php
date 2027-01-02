<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$secRestantes = creneau_secondes_restantes();
$creneau      = creneau_actuel();
$libelle      = creneau_libelle($creneau);
$jourNum      = max(1, jour_numero());

if ($secRestantes <= 1260 && $secRestantes > 0) {
    $min   = max(1, (int) ceil($secRestantes / 60));
    $title = "⏰ Plus que {$min} min ! — iMots CI 🇨🇮";
    $body  = "Vite ! Trouve le mot de {$libelle} avant qu'il ne disparaisse ! 🔥";
} elseif ($secRestantes >= (HEURES_PAR_CRENEAU * 3600 - 1800)) {
    // Dans les 30 premières minutes d'un nouveau créneau (00h, 06h, 12h, 18h)
    $title = "🆕 Nouveau mot disponible ! — iMots CI 🇨🇮";
    $body  = "Jour #{$jourNum} · Le mot de {$libelle} vient d'arriver ! Viens tenter le Top 3 rapide 🔥";
} else {
    $title = "🇨🇮 iMots CI — Jour #{$jourNum}";
    $body  = "Le mot de {$libelle} t'attend ! Viens deviner et gagner tes pièces 🪙";
}

echo json_encode([
    'title' => $title,
    'body'  => $body,
], JSON_UNESCAPED_UNICODE);
