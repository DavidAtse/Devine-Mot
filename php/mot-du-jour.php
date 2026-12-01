<?php
/**
 * mot-du-jour.php — DÉSACTIVÉ POUR SÉCURITÉ.
 * Le mot du jour ne doit JAMAIS être envoyé au navigateur.
 * Toutes les vérifications et indices passent exclusivement par php/jouer.php et php/indice.php.
 */
http_response_code(410);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => false, 'erreur' => 'Endpoint désactivé pour sécurité.']);
exit;
