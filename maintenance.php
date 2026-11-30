<?php
/**
 * maintenance.php — Page de suspension temporaire & grosse mise à jour
 * Style 100% ivoirien, dynamique et enjaillant pour motiver la communauté.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Calcul dynamique du chemin racine des assets (fonctionne depuis / ou /inscription/)
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$rootPath = $scriptDir;
if (str_ends_with($rootPath, '/inscription')) {
    $rootPath = substr($rootPath, 0, -12);
} elseif (str_ends_with($rootPath, '/dashboard')) {
    $rootPath = substr($rootPath, 0, -10);
} elseif (str_ends_with($rootPath, '/admin')) {
    $rootPath = substr($rootPath, 0, -6);
}
$assetBase = ($rootPath !== '') ? $rootPath : '';
$logoUrl = $assetBase . '/assets/logo.png';
$faviconUrl = $assetBase . '/assets/icons/favicon-32.png';
$loginAdminUrl = $assetBase . '/inscription/login.php?admin=1';

// Texte pré-rempli pour le partage WhatsApp
$waMsg = "🚨 *iMots CI — Grosse mise à jour en cours !* 🇨🇮🔥\n\nLe site et les inscriptions sont en plein travaillement au laboratoire. Ça va rouvrir très bientôt avec du très lourd ! Tenez-vous prêts ! 🚀\n\n👉 Info ici : " . ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'davedev.alwaysdata.net') . $assetBase . '/');
$waUrl = 'https://wa.me/?text=' . rawurlencode($waMsg);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iMots CI 🇨🇮 — En plein travaillement ! (Mise à jour majeure)</title>
    <meta name="description" content="Inscriptions momentanément suspendues. L'équipe iMots CI est en plein travaillement pour vous apporter une grosse mise à jour de gbê. Reprise très bientôt !">
    <meta name="robots" content="noindex, nofollow">

    <!-- Open Graph (WhatsApp, Facebook, Twitter) -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="iMots CI 🇨🇮 — Grosse mise à jour en cours !">
    <meta property="og:description" content="Inscriptions momentanément suspendues. On prépare du très lourd pour toute la Côte d'Ivoire. Tenez-vous prêts pour la réouverture !">
    <meta property="og:image" content="<?= htmlspecialchars($assetBase) ?>/assets/og-preview.jpg">

    <!-- Favicons -->
    <link rel="icon" href="<?= htmlspecialchars($assetBase) ?>/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars($faviconUrl) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars($assetBase) ?>/assets/icons/icon-180.png">

    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Paytone+One&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">

    <style>
        :root {
            --orange:   #F77F00;
            --orange-glow: rgba(247, 127, 0, 0.45);
            --vert:     #009E60;
            --vert-glow: rgba(0, 158, 96, 0.35);
            --blanc:    #FDF8F0;
            --sombre:   #0F0C07;
            --sombre2:  #1A1008;
            --card-bg:  rgba(26, 16, 8, 0.94);
            --gold:     #FFD700;
            --texte:    #FDF8F0;
            --muted:    rgba(253, 248, 240, 0.72);
        }

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            min-height: 100vh;
            background-color: var(--sombre);
            color: var(--texte);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            position: relative;
            overflow-x: hidden;
            line-height: 1.6;
        }

        /* Fond décoratif subtil Kente & dégradés lumineux */
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 40px, rgba(247, 127, 0, 0.04) 40px, rgba(247, 127, 0, 0.04) 42px),
                repeating-linear-gradient(90deg, transparent, transparent 40px, rgba(0, 158, 96, 0.04) 40px, rgba(0, 158, 96, 0.04) 42px);
            pointer-events: none;
            z-index: 0;
        }

        /* Cercles lumineux d'ambiance */
        .ambient-glow {
            position: fixed;
            border-radius: 50%;
            pointer-events: none;
            filter: blur(80px);
            opacity: 0.18;
            z-index: 0;
        }
        .glow-orange {
            width: 380px;
            height: 380px;
            background: var(--orange);
            top: -100px;
            left: -80px;
            animation: pulse 8s ease-in-out infinite alternate;
        }
        .glow-vert {
            width: 340px;
            height: 340px;
            background: var(--vert);
            bottom: -80px;
            right: -80px;
            animation: pulse 9s ease-in-out infinite alternate-reverse;
        }

        @keyframes pulse {
            0% { transform: scale(1) translate(0, 0); opacity: 0.15; }
            100% { transform: scale(1.15) translate(20px, 20px); opacity: 0.28; }
        }

        /* Conteneur principal / Carte */
        .card-container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 620px;
            background: var(--card-bg);
            border: 1px solid rgba(247, 127, 0, 0.35);
            border-radius: 24px;
            box-shadow:
                0 20px 60px rgba(0, 0, 0, 0.8),
                0 0 40px rgba(247, 127, 0, 0.12);
            overflow: hidden;
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            animation: slideUp 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Bande drapeau Côte d'Ivoire */
        .flag-stripe {
            height: 8px;
            width: 100%;
            background: linear-gradient(90deg,
                #F77F00 0%, #F77F00 33.3%,
                #FDF8F0 33.3%, #FDF8F0 66.6%,
                #009E60 66.6%, #009E60 100%
            );
        }

        .card-inner {
            padding: 36px 30px 32px;
            text-align: center;
        }

        @media (max-width: 480px) {
            .card-inner {
                padding: 28px 20px 24px;
            }
        }

        /* Logo */
        .logo-wrap {
            margin-bottom: 20px;
        }
        .logo-img {
            max-width: 210px;
            height: auto;
            display: inline-block;
            filter: drop-shadow(0 6px 14px rgba(0,0,0,0.5));
            animation: float 4s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }

        /* Badge travaillement */
        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(247, 127, 0, 0.15);
            border: 1px solid rgba(247, 127, 0, 0.4);
            color: var(--orange);
            font-size: 0.82rem;
            font-weight: 800;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            padding: 7px 16px;
            border-radius: 50px;
            margin-bottom: 18px;
            box-shadow: 0 0 15px rgba(247, 127, 0, 0.15);
        }
        .pulse-dot {
            width: 9px;
            height: 9px;
            background: var(--orange);
            border-radius: 50%;
            box-shadow: 0 0 0 rgba(247, 127, 0, 0.7);
            animation: pulseDot 1.6s infinite;
        }
        @keyframes pulseDot {
            0% { box-shadow: 0 0 0 0 rgba(247, 127, 0, 0.8); }
            70% { box-shadow: 0 0 0 10px rgba(247, 127, 0, 0); }
            100% { box-shadow: 0 0 0 0 rgba(247, 127, 0, 0); }
        }

        /* Titres */
        h1 {
            font-family: 'Paytone One', sans-serif;
            font-size: clamp(1.6rem, 5vw, 2.3rem);
            color: var(--blanc);
            line-height: 1.2;
            margin-bottom: 12px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.4);
        }
        h1 span.highlight {
            color: var(--orange);
            display: inline-block;
            background: linear-gradient(135deg, #FFB703 0%, #F77F00 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Encart suspension */
        .notice-box {
            background: rgba(0, 158, 96, 0.12);
            border: 1px solid rgba(0, 158, 96, 0.35);
            border-radius: 14px;
            padding: 12px 16px;
            margin-bottom: 22px;
            color: #70EFB4;
            font-size: 0.95rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        /* Texte du message */
        .message-body {
            text-align: left;
            background: rgba(15, 12, 7, 0.6);
            border: 1px solid rgba(253, 248, 240, 0.08);
            border-radius: 16px;
            padding: 22px 20px;
            margin-bottom: 24px;
            font-size: 0.98rem;
            color: var(--muted);
        }

        .message-body p {
            margin-bottom: 14px;
        }
        .message-body p:last-child {
            margin-bottom: 0;
        }

        .message-body strong {
            color: var(--blanc);
            font-weight: 800;
        }

        .quote-lead {
            font-size: 1.05rem;
            color: var(--blanc);
            font-weight: 700;
            border-left: 3px solid var(--orange);
            padding-left: 12px;
            margin-bottom: 14px;
        }

        .highlight-box {
            background: rgba(247, 127, 0, 0.08);
            border-left: 3px solid var(--orange);
            padding: 12px 14px;
            border-radius: 0 10px 10px 0;
            margin: 16px 0;
        }

        .blessing-text {
            text-align: center;
            font-size: 1.05rem;
            font-weight: 800;
            color: var(--gold);
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px dashed rgba(253, 248, 240, 0.15);
        }

        /* Boutons d'action */
        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 14px 20px;
            border-radius: 14px;
            font-family: 'Paytone One', sans-serif;
            font-size: 1rem;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.25s ease;
            border: none;
        }

        .btn-whatsapp {
            background: #25D366;
            color: #0B2B16;
            box-shadow: 0 4px 15px rgba(37, 211, 102, 0.35);
        }
        .btn-whatsapp:hover {
            background: #20BA59;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 211, 102, 0.5);
            color: #051A0D;
        }

        .btn-reload {
            background: transparent;
            color: var(--blanc);
            border: 1px solid rgba(253, 248, 240, 0.25);
        }
        .btn-reload:hover {
            background: rgba(253, 248, 240, 0.08);
            border-color: var(--orange);
            color: var(--orange);
            transform: translateY(-2px);
        }

        /* Footer */
        .page-footer {
            margin-top: 24px;
            text-align: center;
            position: relative;
            z-index: 1;
            font-size: 0.8rem;
            color: rgba(253, 248, 240, 0.4);
        }

        .page-footer a {
            color: rgba(253, 248, 240, 0.5);
            text-decoration: none;
            transition: color 0.2s;
        }
        .page-footer a:hover {
            color: var(--orange);
        }
        .admin-link {
            display: inline-block;
            margin-top: 10px;
            font-size: 0.72rem;
            color: rgba(253, 248, 240, 0.25);
            text-decoration: none;
        }
        .admin-link:hover {
            color: rgba(253, 248, 240, 0.6);
        }
    </style>
</head>
<body>
    <div class="ambient-glow glow-orange"></div>
    <div class="ambient-glow glow-vert"></div>

    <div class="card-container">
        <div class="flag-stripe"></div>

        <div class="card-inner">
            <!-- Logo -->
            <div class="logo-wrap">
                <img src="<?= htmlspecialchars($logoUrl) ?>" alt="iMots CI — Les mots d'ici, un défi chaque jour" class="logo-img" width="220">
            </div>

            <!-- Badge statut -->
            <div class="badge-status">
                <span class="pulse-dot"></span> En plein travaillement 🚧
            </div>

            <!-- Titre principal -->
            <h1>On vous prépare du <span class="highlight">très lourd !</span> 🔥</h1>

            <!-- Bandeau d'information officielle -->
            <div class="notice-box">
                <i class="fa-solid fa-lock"></i>
                <span>Inscriptions momentanément suspendues</span>
            </div>

            <!-- Message enjaillant à l'ivoirienne -->
            <div class="message-body">
                <div class="quote-lead">
                    🇨🇮 Eh la grande famille des stratèges et des amoureux des mots de chez nous !
                </div>

                <p>
                    L'équipe <strong>iMots CI</strong> est actuellement rentrée en laboratoire pour vous doser une <strong>GROSSE MISE À JOUR DE GBÊ</strong> ! 🧪✨
                </p>

                <p>
                    On est en train de caler des nouveautés bien fraîches, des défis encore plus chauds et des fonctionnalités taillées sur mesure pour faire vibrer toute la communauté. Pour que tout soit propre, fluide et bien assaisonné, nous avons mis le site et les inscriptions en pause technique.
                </p>

                <div class="highlight-box">
                    <strong>⏳ Nous rouvrirons très bientôt le formulaire d’inscription et la plateforme !</strong><br>
                    Tenez-vous bien prêts, attachez vos ceintures parce que quand ça va réapparaître, ça va chauffer grave ! 🚀
                </div>

                <p>
                    📲 <strong>Restez connectés sur nos différents canaux</strong> (groupes & réseaux) pour ne pas manquer la reprise et faire partie des tout premiers sur le terrain dès le coup de sifflet !
                </p>

                <div class="blessing-text">
                    🙏 Que Dieu vous bénisse abondamment et à très bientôt ! ❤️
                </div>
            </div>

            <!-- Boutons interactifs -->
            <div class="action-buttons">
                <a href="<?= htmlspecialchars($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn-action btn-whatsapp">
                    <i class="fa-brands fa-whatsapp" style="font-size: 1.25rem;"></i>
                    Partager la nouvelle sur WhatsApp
                </a>

                <button type="button" onclick="window.location.reload();" class="btn-action btn-reload">
                    <i class="fa-solid fa-arrows-rotate"></i>
                    Vérifier si le site a rouvert
                </button>
            </div>
        </div>
    </div>

    <footer class="page-footer">
        <p>© <?= date('Y') ?> iMots CI 🇨🇮 — Fait avec ❤️ en Côte d'Ivoire</p>
        <div>
            <a href="<?= htmlspecialchars($loginAdminUrl) ?>" class="admin-link">
                <i class="fa-solid fa-shield-halved"></i> Accès équipe technique
            </a>
        </div>
    </footer>
</body>
</html>
