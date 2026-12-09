<?php
session_start();

// Récupérer le username avant de détruire la session (pour nettoyer le localStorage côté client)
$logoutUsername = $_SESSION['username'] ?? '';

// Nettoyer la session
$_SESSION = [];
session_destroy();

// Empêche le cache de cette page
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="../favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/icons/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="../assets/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/icons/icon-180.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Déconnexion – iMots CI 🇨🇮</title>
    <link rel="stylesheet" href="style.css?v=4">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <meta name="theme-color" content="#0F0C07">
    <script>
        // Ne PAS supprimer les données de jeu (hist, conf, len) :
        // elles sont nécessaires pour restaurer les tuiles et l'historique
        // à la reconnexion. Le reset quotidien (main.js) les nettoie à minuit.
        // On ne supprime rien ici pour préserver la progression du jour.
        // Redirection automatique après 3 secondes
        setTimeout(() => {
            window.location.href = "login.php";
        }, 3000);
    </script>
</head>
<body>
    <div class="bg-float-layer" aria-hidden="true">
        <span class="bg-float-item">M</span>
        <span class="bg-float-item">O</span>
        <span class="bg-float-item wax-diamond"></span>
        <span class="bg-float-item">T</span>
        <span class="bg-float-item">I</span>
        <span class="bg-float-item wax-tri"></span>
        <span class="bg-float-item">A</span>
        <span class="bg-float-item">W</span>
        <span class="bg-float-item wax-diamond"></span>
        <span class="bg-float-item">Z</span>
    </div>
    <div class="deco deco-1"></div>
    <div class="deco deco-2"></div>
    <div class="deco deco-3"></div>

    <div class="card">
        <div class="flag-stripe"></div>

        <span class="logout-icon">👋</span>

        <div class="card-header">
            <div class="logo-showcase">
                <img class="logo-img" src="../assets/logo.png" alt="iMots CI" width="180" height="103">
            </div>
            <h1>À la <span>prochaine</span> ! <span class="emoji-bounce">🇨🇮</span></h1>
        </div>

        <p class="logout-text">
            Tu t'es déconnecté avec succès.<br>
            Reviens vite pour le prochain mot du jour !<br>
            <strong style="color: var(--orange);">Redirection dans 3 secondes…</strong>
        </p>

        <a href="login.php" class="btn-principal" style="display:block;text-align:center;text-decoration:none;">
            🔐 SE RECONNECTER
        </a>

        <a href="register.php" class="btn-secondaire">Créer un nouveau compte</a>
    </div>

    <footer style="text-align:center;padding:24px 16px 32px;margin-top:16px;">
        <nav aria-label="Liens légaux" style="display:flex;justify-content:center;gap:20px;flex-wrap:wrap;">
            <a href="../legal/confidentialite.php" style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">🔒 Confidentialité</a>
            <a href="../legal/conditions.php"      style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">📜 CGU</a>
            <a href="../legal/cookies.php"         style="color:rgba(232,224,212,0.45);font-size:0.8rem;text-decoration:none;">🍪 Cookies</a>
        </nav>
        <p style="color:rgba(232,224,212,0.25);font-size:0.75rem;margin-top:10px;">© <?= date('Y') ?> iMots CI 🇨🇮</p>
    </footer>
</body>
</html>