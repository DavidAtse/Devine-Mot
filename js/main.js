
// ===================================================
// POPUP DE BIENVENUE & RÈGLES (1 SEULE FOIS À LA 1RE ENTRÉE)
// ===================================================
function verifierAlerteAccents() {
    const uid = (typeof window.USER_ID !== "undefined" && window.USER_ID) ? String(window.USER_ID) : "guest";
    const KEY_WELCOME_SEEN = "imots_welcome_2027_seen_" + uid;
    if (localStorage.getItem(KEY_WELCOME_SEEN)) return;
    const modal = document.getElementById("accentUpdateModal");
    if (!modal) return;
    setTimeout(() => {
        modal.style.display = "flex";
    }, 500);
    const btn = document.getElementById("btnComprisAccents");
    const closeBtn = modal.querySelector('[data-close="accentUpdateModal"]') || modal.querySelector(".close");
    const fermer = () => {
        modal.style.display = "none";
        localStorage.setItem(KEY_WELCOME_SEEN, "1");
    };
    if (btn) btn.onclick = fermer;
    if (closeBtn) closeBtn.onclick = fermer;
}

"use strict";

// ======================
// R�F�RENCES DOM
// ======================
const resultsBody = document.getElementById("resultsBody");
const input       = document.getElementById("guessInput");
const bouton      = document.getElementById("guessBtn");
const message     = document.getElementById("message");
const countdownEl = document.getElementById("countdown");
const tuilesEl    = document.getElementById("tuiles");

// ======================
// ======================
// STOCKAGE PAR UTILISATEUR (Lancement Officiel v1)
// ======================
const username        = window.username || "guest";
const KEY_HISTORIQUE  = `imots_v1_hist_${username}`;
const KEY_DATE        = `imots_v1_date_${username}`;
const KEY_CONFIRMES   = `imots_v1_conf_${username}`; // lettres confirmées {pos: lettre}
const KEY_LONGUEUR    = `imots_v1_len_${username}`;  // longueur du mot du jour
const KEY_DEFINITION  = `imots_v1_def_${username}`;  // définition du mot trouvé

// Nettoyage immédiat des anciennes clés de test
['mdj_v4_hist_', 'mdj_v4_date_', 'mdj_v4_conf_', 'mdj_v4_len_', 'mdj_v4_def_'].forEach(prefix => {
    try { localStorage.removeItem(prefix + username); } catch(e) {}
});

// ======================
// RESET QUOTIDIEN
// ======================
const today    = new Date().toISOString().split("T")[0];
// 4 mots par jour : créneau 0 (00h-06h), 1 (06h-12h), 2 (12h-18h), 3 (18h-00h) - heure d'Abidjan = UTC
const creneau  = (typeof window.CRENEAU === "number") ? window.CRENEAU : Math.floor(new Date().getUTCHours() / 6);
const stamp    = `${today}_${creneau}`;
const lastDate = localStorage.getItem(KEY_DATE);

if (lastDate !== stamp) {
    [KEY_HISTORIQUE, KEY_CONFIRMES, KEY_LONGUEUR, KEY_DEFINITION].forEach(k => localStorage.removeItem(k));
    localStorage.setItem(KEY_DATE, stamp);
}

// ======================
// MESSAGES
// ======================
function showMsg(texte, couleur = "orange") {
    message.innerHTML   = texte;
    message.style.color = couleur;
    message.style.fontSize   = "";
    message.style.fontWeight = "";
}
function clearMsg() { message.innerHTML = ""; }

// ======================
// TUILES D'INDICES
// Affiche N cases avec les lettres confirm�es en vert et les cases vides en gris
// ======================
function renderTuiles(longueur, confirmes = {}) {
    if (!longueur || !tuilesEl) return;
    tuilesEl.innerHTML = "";
    tuilesEl.style.setProperty("--n", longueur);

    for (let i = 0; i < longueur; i++) {
        const div = document.createElement("div");
        div.className = "tuile" + (confirmes[i] ? " tuile-ok" : "");
        div.textContent = confirmes[i] || "";
        tuilesEl.appendChild(div);
    }
}

function chargerTuiles() {
    const lon  = parseInt(localStorage.getItem(KEY_LONGUEUR) || "0", 10);
    const conf = _chargerConfirmes();
    if (lon) renderTuiles(lon, conf);
}

function mettreAJourTuiles(longueur, positions, motPropose, lettresTrouvees = null) {
    localStorage.setItem(KEY_LONGUEUR, longueur);
    const lettres   = [...motPropose];
    const confirmes = _chargerConfirmes();
    positions.forEach((ok, i) => {
        if (ok === 2) {
            confirmes[i] = (lettresTrouvees && lettresTrouvees[i]) ? lettresTrouvees[i] : (lettres[i] || "");
        }
    });
    localStorage.setItem(KEY_CONFIRMES, JSON.stringify(confirmes));
    renderTuiles(longueur, confirmes);
}

function _chargerConfirmes() {
    try { return JSON.parse(localStorage.getItem(KEY_CONFIRMES) || "{}"); }
    catch { return {}; }
}

// ======================
// D�FINITION DU MOT GAGN�
// ======================
function _chargerDefinition() {
    try { return JSON.parse(localStorage.getItem(KEY_DEFINITION) || 'null'); }
    catch { return null; }
}

function _sauvegarderDefinition(mot, definition, estPartenaire = false) {
    localStorage.setItem(KEY_DEFINITION, JSON.stringify({ mot, definition, est_partenaire: !!estPartenaire }));
    renderDefInline();
}

// Carte définition permanente : visible tant que le créneau en cours n'a pas changé
// (KEY_DEFINITION est effacée automatiquement au changement de créneau).
function renderDefInline() {
    const box = document.getElementById('defInline');
    if (!box) return;
    const data = _chargerDefinition();
    if (!data) { box.hidden = true; return; }
    const motEl   = document.getElementById('defInlineMot');
    const texteEl = document.getElementById('defInlineTexte');
    const partEl  = document.getElementById('defInlinePartenaire');
    if (motEl)   { motEl.textContent = data.mot || ''; motEl.hidden = !data.mot; }
    if (partEl)  partEl.hidden = !data.est_partenaire;
    if (texteEl) {
        texteEl.textContent = (data.definition && data.definition.trim())
            ? data.definition.trim()
            : "Pas encore de définition pour ce mot.";
        texteEl.classList.toggle('vide', !(data.definition && data.definition.trim()));
    }
    box.hidden = false;
}

function _montrerBoutonDef(visible) {
    const btn = document.getElementById('defBtn');
    if (btn) btn.style.display = visible ? 'block' : 'none';
}

function afficherDefinition(mot, definition, estPartenaire = false) {
    const modal = document.getElementById('definitionModal');
    if (!modal) return;

    const titre  = document.getElementById('defMotTitre');
    const corps  = document.getElementById('defContenu');
    if (titre) titre.textContent = mot;

    if (corps) {
        corps.innerHTML = '';
        if (estPartenaire) {
            const badgePart = document.createElement('div');
            badgePart.style.display = 'inline-flex';
            badgePart.style.alignItems = 'center';
            badgePart.style.gap = '6px';
            badgePart.style.background = 'linear-gradient(135deg, #ffd700, #ff8c00)';
            badgePart.style.color = '#110e08';
            badgePart.style.fontWeight = '800';
            badgePart.style.fontSize = '12px';
            badgePart.style.padding = '4px 12px';
            badgePart.style.borderRadius = '12px';
            badgePart.style.marginBottom = '12px';
            badgePart.style.textTransform = 'uppercase';
            badgePart.style.letterSpacing = '0.5px';
            badgePart.innerHTML = '<i class="fa-solid fa-star"></i> Mot Partenaire Officiel';
            corps.appendChild(badgePart);
        }
        const p = document.createElement('p');
        if (definition && definition.trim()) {
            p.className   = 'def-texte';
            p.textContent = definition.trim();
        } else {
            p.className   = 'def-vide';
            p.textContent = "Pas encore de définition pour ce mot. L'administrateur peut en ajouter une via le panel admin.";
        }
        corps.appendChild(p);
        
        // Ajout du bouton partager direct
        const divShare = document.createElement('div');
        divShare.style.marginTop = "20px";
        divShare.style.textAlign = "center";
        
        const btnShare = document.createElement('button');
        btnShare.className = "btn-principal";
        btnShare.style.width = "100%";
        btnShare.style.background = "#25D366"; // Couleur WhatsApp
        btnShare.style.color = "#fff";
        btnShare.innerHTML = '<i class="fa-brands fa-whatsapp"></i> Partager mon score';
        btnShare.onclick = partagerScore;
        
        const btnStats = document.createElement('a');
        btnStats.href = "dashboard/profile.php";
        btnStats.className = "btn-secondaire";
        btnStats.style.display = "block";
        btnStats.style.marginTop = "10px";
        btnStats.innerHTML = '📊 Voir mes statistiques';
        
        divShare.appendChild(btnShare);
        divShare.appendChild(btnStats);
        corps.appendChild(divShare);
    }
    modal.style.display = 'flex';
}

function ouvrirDefinition() {
    const data = _chargerDefinition();
    if (data) afficherDefinition(data.mot, data.definition, data.est_partenaire);
}

// ======================
// HISTORIQUE LOCALSTORAGE
// Format : [{mot, positions, score, emoji}]
// ======================
function chargerHistorique() {
    try { return JSON.parse(localStorage.getItem(KEY_HISTORIQUE) || "[]"); }
    catch { return []; }
}

function sauvegarder(mot, positions, score, emoji, gagne = false) {
    const hist = chargerHistorique();
    hist.push({ mot, positions, score, emoji, gagne: !!gagne });
    localStorage.setItem(KEY_HISTORIQUE, JSON.stringify(hist));
}

// ======================
// AFFICHAGE TABLEAU
// ======================
function colorerMot(mot, positions) {
    return [...mot].map((c, i) => {
        if (positions[i] === 2 || positions[i] === true) {
            return `<span class="tuile-demo vert" style="padding:2px 4px; border-radius:4px; color:#22c55e;">${c}</span>`;
        } else {
            return `<span class="tuile-demo gris" style="padding:2px 4px; border-radius:4px;">${c}</span>`;
        }
    }).join("");
}

function ajouterLigne(mot, positions, score, emoji, animate = true) {
    const rang  = resultsBody.querySelectorAll("tr").length + 1;
    const tr    = document.createElement("tr");
    tr.dataset.score = score;
    if (animate) tr.classList.add("row-animate");
    tr.innerHTML = `
        <td class="col-n">${rang}</td>
        <td class="col-mot">${colorerMot(mot, positions)}</td>
        <td class="col-emoji">${emoji}</td>
        <td class="col-score">${parseFloat(score).toFixed(2)}%</td>
    `;
    resultsBody.appendChild(tr);
    trierTableau();
}

function trierTableau() {
    const lignes = [...resultsBody.querySelectorAll("tr")];
    lignes.sort((a, b) => parseFloat(b.dataset.score) - parseFloat(a.dataset.score));
    lignes.forEach((tr, i) => {
        tr.querySelector(".col-n").textContent = i + 1;
        resultsBody.appendChild(tr);
    });
}

// ======================
// RECONSTRUCTION AU RECHARGEMENT
// ======================
function _estItemGagnant(item) {
    if (!item) return false;
    if (item.gagne === true) return true;
    if (parseFloat(item.score) >= 100) {
        // Pour être une vraie victoire, toutes les lettres doivent être bien placées
        if (Array.isArray(item.positions) && item.positions.length > 0) {
            return item.positions.every(p => p === 2 || p === true);
        }
        return true;
    }
    return false;
}

function reconstruireTableau() {
    const hist = chargerHistorique();
    resultsBody.innerHTML = "";
    let gagne = false;

    hist.forEach(item => {
        ajouterLigne(item.mot, item.positions, item.score, item.emoji, false);
        if (_estItemGagnant(item)) gagne = true;
    });

    if (hist.length > 0) {
        const dernier = hist[hist.length - 1];
        if (typeof mettreAJourJaugeTemperature === "function") {
            mettreAJourJaugeTemperature(gagne ? 100 : parseFloat(dernier.score || 0), dernier.mot);
        }
    }

    if (gagne) bloquerJeu(hist.length);
}

// ======================
// INITIALISATION
// ======================
async function init() {
    reconstruireTableau();
    chargerTuiles();
    verifierAlerteAccents();
    renderDefInline();

    // Si la partie est déjà gagn�e aujourd'hui (localStorage), afficher le bouton définition
    const hist  = chargerHistorique();
    const gagne = hist.some(_estItemGagnant);
    if (gagne) {
        const defData = _chargerDefinition();
        _montrerBoutonDef(!!defData);
    }

    // Appel serveur : r�cup�re la longueur ET v�rifie si déjà gagn� (sync multi-appareils)
    try {
        const res  = await fetch("php/jouer.php", { credentials: "same-origin" });
        if (res.ok) {
            const data = await res.json();

            if (data.longueur) {
                const ancienneLongueur = localStorage.getItem(KEY_LONGUEUR);
                if (ancienneLongueur && parseInt(ancienneLongueur) !== data.longueur) {
                    [KEY_HISTORIQUE, KEY_CONFIRMES, KEY_LONGUEUR, KEY_DEFINITION].forEach(k => localStorage.removeItem(k));
                    document.getElementById('resultsBody').innerHTML = '';
                }
                localStorage.setItem(KEY_LONGUEUR, data.longueur);
                renderTuiles(data.longueur, _chargerConfirmes());
            }

            // Sync pièces, série et indices déjà achetés sur ce créneau
            if (typeof data.coins === "number" && typeof mettreAJourSolde === "function") {
                mettreAJourSolde(data.coins, false);
            }
            if (typeof data.streak_jours === "number" && typeof mettreAJourSerie === "function") {
                mettreAJourSerie(data.streak_jours);
            }
            if (data.indices_lettres && typeof data.indices_lettres === "object") {
                const conf = _chargerConfirmes();
                let changed = false;
                Object.entries(data.indices_lettres).forEach(([pos, lettre]) => {
                    if (conf[pos] !== lettre) {
                        conf[pos] = lettre;
                        changed = true;
                    }
                });
                if (changed) {
                    localStorage.setItem(KEY_CONFIRMES, JSON.stringify(conf));
                    const lon = data.longueur || parseInt(localStorage.getItem(KEY_LONGUEUR) || "0", 10);
                    if (lon) renderTuiles(lon, conf);
                }
            }
            if (data.indice_gratuit && typeof afficherIndiceGratuit === "function") {
                afficherIndiceGratuit(data.indice_gratuit);
            }
            if (data.indice_definition && typeof afficherIndiceDefinition === "function") {
                afficherIndiceDefinition(data.indice_definition);
            }

            // SYNC MULTI-APPAREILS : si le serveur dit que l'utilisateur a déjà gagn�
            // mais que le localStorage de cet appareil ne le sait pas encore
            if (data.deja_gagne && !gagne) {
                // Remplir la grille avec le mot gagnant si on a changé d'appareil/PWA
                if (data.mot) {
                    const positions = Array(data.longueur).fill(2);
                    sauvegarder(data.mot, positions, "100.00", "🎉", true);
                    ajouterLigne(data.mot, positions, "100.00", "🎉");
                    mettreAJourTuiles(data.longueur, positions, data.mot);
                    if (typeof mettreAJourJaugeTemperature === "function") {
                        mettreAJourJaugeTemperature(100, data.mot);
                    }
                }
                if (data.definition) {
                    _sauvegarderDefinition(data.mot || '', data.definition, data.est_partenaire);
                    _montrerBoutonDef(true);
                }
                // Bloquer le jeu proprement
                bloquerJeu(data.tentatives || 1);
                // Sauvegarder la définition localement pour ce device
                const motGagne = data.mot || ""; // on n'a pas le mot côté client (s�curit�), on affiche juste la définition
                _sauvegarderDefinition(motGagne, data.definition || '', data.est_partenaire);
                _montrerBoutonDef(true);
            }
        }
    } catch (e) {
        console.warn("Init serveur indisponible :", e);
    }

    if (typeof verifierRetourPaiement === "function") {
        verifierRetourPaiement();
    }
}

init();

// ======================
// BOUTON VALIDER
// ======================
bouton.addEventListener("click", async () => {
    const motPropose = (input.value || "")
        .trim()
        .normalize("NFC")
        .toLocaleUpperCase("fr-FR");

    if (!motPropose) {
        showMsg("⚠️ Entre un mot pour jouer.", "orange");
        return;
    }

    if (!/^[A-Z\u00C0\u00C2\u00C4\u00C9\u00C8\u00CA\u00CB\u00CE\u00CF\u00D4\u00D6\u00D9\u00DB\u00DC\u00C7\u0178\-]{2,30}$/u.test(motPropose)) {
        showMsg("⚠️ Lettres uniquement (2 à 30 caractères, accents acceptés).", "orange");
        return;
    }

    const hist = chargerHistorique();
    if (hist.some(i => i.mot === motPropose)) {
        showMsg("⚠️ Mot déjà proposé.", "orange");
        return;
    }

    const numEssai = hist.length + 1;

    bouton.disabled    = true;
    bouton.textContent = "�";
    clearMsg();

    try {
        const res = await fetch("php/jouer.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-Token": window.csrfToken
            },
            body: `mot=${encodeURIComponent(motPropose)}&tentatives=${numEssai}`
        });

        if (res.status === 401) { window.location.href = "inscription/login.php"; return; }

        const data = await res.json();

        if (!res.ok || data.erreur) {
            showMsg("?? " + (data.erreur || "Erreur serveur."), "red");
            return;
        }

        if (!data.ok) {
            showMsg(data.message || "❌ Mot inconnu.", "#ff6b6b");
            return;
        }

        // Succ�s
        input.value = "";
        input.focus();
        ajouterLigne(motPropose, data.positions, data.score, data.emoji, true);
        sauvegarder(motPropose, data.positions, data.score, data.emoji, data.gagne);
        mettreAJourTuiles(data.longueurMDJ, data.positions, motPropose, data.lettresTrouvees);
        if (typeof mettreAJourJaugeTemperature === "function") {
            mettreAJourJaugeTemperature(data.gagne ? 100 : parseFloat(data.score || 0), motPropose);
        }
        if (typeof data.coins === "number" && typeof mettreAJourSolde === "function") {
            const totalBonusGain = (data.coins_gagnes || 0) + (data.bonus_serie || 0) + (data.bonus_top3 || 0) + (data.bonus_parrainage || 0);
            mettreAJourSolde(data.coins, totalBonusGain > 0);
        }
        if (typeof data.streak_jours === "number" && typeof mettreAJourSerie === "function") {
            mettreAJourSerie(data.streak_jours);
        }
        if (Array.isArray(data.podium_creneau) && typeof renderPodiumCreneau === "function") {
            renderPodiumCreneau(data.podium_creneau);
        }

        if (data.gagne) {
            if (typeof playSound === "function") playSound("win");
            const totalGain = (data.coins_gagnes || 0) + (data.bonus_serie || 0) + (data.bonus_top3 || 0) + (data.bonus_parrainage || 0);
            bloquerJeu(numEssai, totalGain, {
                bonusSerie: data.bonus_serie || 0,
                bonusTop3: data.bonus_top3 || 0,
                rangCreneau: data.rang_creneau || 0,
                bonusParrainage: data.bonus_parrainage || 0
            });
            animationVictoire();
            if (typeof _notifierVictoireBulle === "function") _notifierVictoireBulle();
            const motFinal = data.mot_correct || motPropose;
            // Sauvegarder la définition et l'afficher après les confettis
            _sauvegarderDefinition(motFinal, data.definition || '', data.est_partenaire);
            _montrerBoutonDef(true);
            setTimeout(() => afficherDefinition(motFinal, data.definition || '', data.est_partenaire), 2500);
        } else {
            if (typeof playSound === "function") {
                playSound(parseFloat(data.score || 0) >= 75 ? "hot" : "tile");
            }
            clearMsg();
        }

    } catch (err) {
        console.error(err);
        showMsg("⚠️ Impossible de joindre le serveur.", "red");
    } finally {
        if (!input.disabled) {
            bouton.disabled    = false;
            bouton.textContent = "Valider";
        }
    }
});

input.addEventListener("keydown", e => { if (e.key === "Enter") bouton.click(); });

// ======================
// FIN DE PARTIE
// ======================
function bloquerJeu(nbEssais, totalCoinsGagnes = 0, extras = {}) {
    input.disabled  = true;
    bouton.disabled = true;
    bouton.textContent = "Valider";
    const btnL = document.getElementById("btnHintLettre");
    const btnD = document.getElementById("btnHintDef");
    if (btnL) btnL.disabled = true;
    if (btnD) btnD.disabled = true;

    const bonusSerie      = (typeof extras === "object" && extras) ? (extras.bonusSerie || 0) : (Number(extras) || 0);
    const bonusTop3       = (typeof extras === "object" && extras) ? (extras.bonusTop3 || 0) : 0;
    const rangCreneau     = (typeof extras === "object" && extras) ? (extras.rangCreneau || 0) : 0;
    const bonusParrainage = (typeof extras === "object" && extras) ? (extras.bonusParrainage || 0) : 0;

    let details = [];
    if (bonusTop3 > 0) details.push(`⚡ Top ${rangCreneau} rapide +${bonusTop3}`);
    if (bonusSerie > 0) details.push(`🔥 série +${bonusSerie}`);
    if (bonusParrainage > 0) details.push(`🤝 parrainage +${bonusParrainage}`);

    let gainTxt = "";
    if (totalCoinsGagnes > 0) {
        gainTxt = ` (+${totalCoinsGagnes} 🪙${details.length ? " · " + details.join(", ") : ""})`;
    }
    showMsg(`🎉 Bravo ! Trouvé en ${nbEssais} essai${nbEssais > 1 ? "s" : ""}${gainTxt} ! Reviens au prochain mot 🇨🇮`, "#22c55e");
    message.style.fontSize   = "16px";
    message.style.fontWeight = "bold";
}

function animationVictoire() {
    const items = ["🎉", "🎊", "🥳", "✨", "🔥", "🤩", "🙌"];
    for (let i = 0; i < 50; i++) {
        const el = document.createElement("span");
        el.textContent = items[Math.floor(Math.random() * items.length)];
        const startX   = Math.random() * 100;
        const size     = Math.random() * 20 + 18;
        const duration = Math.random() * 2 + 2;
        const delay    = Math.random() * 1.5;
        el.style.cssText = `
            position:fixed; pointer-events:none; z-index:9999;
            left:${startX}vw; top:-60px;
            font-size:${size}px;
            animation: tomber ${duration}s ease-in ${delay}s forwards;
        `;
        document.body.appendChild(el);
        setTimeout(() => el.remove(), (duration + delay + 0.5) * 1000);
    }
}

// ===================================================
// ÉTAT DE LA BULLE DE NOTIFICATION / RAPPEL (GLOBAL)
// ===================================================
let _bubbleMinimized = false;
let _bubbleMode = null; // '20min' | 'prompt' | 'success'

// ======================
// COMPTEUR PROCHAIN MOT (toutes les 6h)
// ======================
const PROCHAIN_MOT_FIN = (typeof window.PROCHAIN_MOT_DANS === "number")
    ? Date.now() + window.PROCHAIN_MOT_DANS * 1000
    : (() => { const d = new Date(); d.setUTCHours((Math.floor(d.getUTCHours() / 6) + 1) * 6, 0, 0, 0); return d.getTime(); })();

function updateCountdown() {
    const diff = PROCHAIN_MOT_FIN - Date.now();
    if (diff <= 0) { countdownEl.textContent = "Nouveau mot ! 🎉"; setTimeout(() => location.reload(), 1500); return; }
    const h = Math.floor(diff / 3_600_000);
    const m = Math.floor((diff % 3_600_000) / 60_000);
    const s = Math.floor((diff % 60_000) / 1000);
    countdownEl.textContent = `Prochain mot : ${String(h).padStart(2,"0")}h ${String(m).padStart(2,"0")}m ${String(s).padStart(2,"0")}s`;

    // Bulle de rappel en haut de l'application
    if (typeof _updateTopNotifBubble === "function") {
        _updateTopNotifBubble(diff);
    }
}
setInterval(updateCountdown, 1000);
updateCountdown();

// ===================================================
// BULLE DE NOTIFICATION / RAPPEL EN HAUT DE L'APPLICATION
// ===================================================

function _initTopNotifBubble() {
    const bubble    = document.getElementById("topNotifBubble");
    const pill      = document.getElementById("topNotifPill");
    const actionBtn = document.getElementById("bubbleActionBtn");
    const closeBtn  = document.getElementById("bubbleCloseBtn");

    if (!bubble) return;

    closeBtn?.addEventListener("click", () => {
        if (_bubbleMode === "prompt") {
            sessionStorage.setItem("notif_prompt_dismissed", "1");
            bubble.style.display = "none";
        } else {
            // Mode 20 min : minimiser en petite pastille
            _bubbleMinimized = true;
            bubble.style.display = "none";
            if (pill) pill.style.display = "flex";
        }
    });

    pill?.addEventListener("click", () => {
        _bubbleMinimized = false;
        pill.style.display = "none";
        bubble.style.display = "block";
    });

    actionBtn?.addEventListener("click", () => {
        if (_bubbleMode === "prompt") {
            toggleNotification();
            bubble.style.display = "none";
        } else {
            // Focus sur le champ de jeu et scroll
            const inp = document.getElementById("guessInput");
            if (inp && !inp.disabled) {
                inp.scrollIntoView({ behavior: "smooth", block: "center" });
                inp.focus();
            }
        }
    });
}

function _updateTopNotifBubble(diff) {
    const bubble    = document.getElementById("topNotifBubble");
    const pill      = document.getElementById("topNotifPill");
    const tagEl     = document.getElementById("bubbleTag");
    const msgEl     = document.getElementById("bubbleMessage");
    const iconEl    = document.getElementById("bubbleIcon");
    const actionBtn = document.getElementById("bubbleActionBtn");
    const pillText  = document.getElementById("pillText");

    if (!bubble) return;

    // Vérifie si le mot de ce créneau a déjà été trouvé
    const hist = (typeof chargerHistorique === "function") ? chargerHistorique() : [];
    const estGagne = hist.some(_estItemGagnant);

    if (estGagne) {
        if (_bubbleMode === "20min") {
            _notifierVictoireBulle();
        } else if (_bubbleMode !== "success") {
            bubble.style.display = "none";
            if (pill) pill.style.display = "none";
        }
        return;
    }

    const VINGT_MINUTES = 20 * 60 * 1000;

    // 1. DANS LES 20 DERNIÈRES MINUTES DU CRÉNEAU
    if (diff <= VINGT_MINUTES && diff > 0) {
        _bubbleMode = "20min";
        const m = Math.floor(diff / 60_000);
        const s = Math.floor((diff % 60_000) / 1000);
        const chronoStr = `${String(m).padStart(2, "0")}m ${String(s).padStart(2, "0")}s`;

        bubble.className = "top-notif-bubble urgent";
        if (iconEl) iconEl.className = "fa-solid fa-bell bubble-icon";
        if (tagEl) tagEl.innerHTML = `<i class="fa-solid fa-hourglass-half"></i> RAPPEL : FIN DU MOT DANS 20 MIN`;
        if (msgEl) {
            msgEl.innerHTML = `Vite ! Plus que <span class="bubble-timer" id="bubbleTimer">${chronoStr}</span> pour trouver le mot de ce créneau !`;
        }
        if (actionBtn) {
            actionBtn.textContent = "🎯 Jouer";
            actionBtn.style.display = "block";
        }
        if (pillText) pillText.textContent = `⏰ ${m + 1}m`;

        if (!_bubbleMinimized) {
            bubble.style.display = "block";
            if (pill) pill.style.display = "none";
        } else {
            bubble.style.display = "none";
            if (pill) pill.style.display = "flex";
        }

        // Déclencher la notification locale du navigateur si la permission est accordée
        _declencherNotifLocale20Min(m + 1);

        // Déclencher le lazy trigger serveur pour alerter les autres retardataires
        _triggerLazyPush20Min();
        return;
    }

    // 2. EN DEHORS DES 20 DERNIÈRES MINUTES
    if (pill) pill.style.display = "none";

    // Si les notifications push ne sont pas encore activées, proposer en haut de l'écran avec le bonus +10 🪙
    if (window.Notification && Notification.permission === "default" && !sessionStorage.getItem("notif_prompt_dismissed")) {
        _bubbleMode = "prompt";
        bubble.className = "top-notif-bubble";
        if (iconEl) iconEl.className = "fa-solid fa-bell bubble-icon";
        if (tagEl) tagEl.innerHTML = `<i class="fa-solid fa-bell"></i> RAPPELS + 10 🪙 OFFERTES`;
        if (msgEl) {
            msgEl.innerHTML = `Active les rappels en 1 clic : alerte à chaque nouveau mot &amp; -20 min + <strong>+10 🪙 offertes</strong> !`;
        }
        if (actionBtn) {
            actionBtn.textContent = "🔔 Activer (+10 🪙)";
            actionBtn.style.display = "block";
        }
        bubble.style.display = "block";
    } else if (_bubbleMode === "prompt") {
        bubble.style.display = "none";
    }
}

function _notifierVictoireBulle() {
    try {
        const bubble    = document.getElementById("topNotifBubble");
        const pill      = document.getElementById("topNotifPill");
        const tagEl     = document.getElementById("bubbleTag");
        const msgEl     = document.getElementById("bubbleMessage");
        const actionBtn = document.getElementById("bubbleActionBtn");
        const iconEl    = document.getElementById("bubbleIcon");

        if (!bubble) return;
        _bubbleMode = "success";
        bubble.className = "top-notif-bubble success";
        if (iconEl) iconEl.className = "fa-solid fa-trophy bubble-icon";
        if (tagEl) tagEl.innerHTML = `🎉 MOT TROUVÉ !`;
        if (msgEl) msgEl.innerHTML = `Bravo ! Rendez-vous au prochain créneau pour le mot suivant !`;
        if (actionBtn) actionBtn.style.display = "none";
        if (pill) pill.style.display = "none";
        bubble.style.display = "block";

        setTimeout(() => {
            try {
                bubble.style.opacity = "0";
                setTimeout(() => {
                    try {
                        bubble.style.display = "none";
                        bubble.style.opacity = "1";
                    } catch (_) {}
                }, 300);
            } catch (_) {}
        }, 4500);
    } catch (e) {
        console.warn("Bulle victoire :", e);
    }
}

// Notification locale (navigateur) sans avoir besoin d'installer la PWA
function _declencherNotifLocale20Min(minutesRestantes) {
    if (!("Notification" in window) || Notification.permission !== "granted") return;
    const creneauActuel = (typeof window.creneauActuel === "number") ? window.creneauActuel : Math.floor(new Date().getUTCHours() / 6);
    const dateToday = new Date().toISOString().split("T")[0];
    const key = `imots_notif_20m_${dateToday}_${creneauActuel}`;
    if (sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, "1");

    try {
        if (window._swReg && window._swReg.showNotification) {
            window._swReg.showNotification("⏰ Plus que 20 minutes ! — iMots CI 🇨🇮", {
                body: `Il te reste ${minutesRestantes} min pour trouver le mot avant le prochain créneau !`,
                icon: "/assets/icons/icon-192.png",
                badge: "/assets/icons/icon-76.png",
                tag: "imots-20min-reminder",
                vibrate: [200, 100, 200]
            });
        } else {
            new Notification("⏰ Plus que 20 minutes ! — iMots CI 🇨🇮", {
                body: `Il te reste ${minutesRestantes} min pour trouver le mot avant le prochain créneau !`,
                icon: "/assets/icons/icon-192.png"
            });
        }
    } catch (_) {}
}

// Lazy trigger serveur pour envoyer le push aux retardataires
async function _triggerLazyPush20Min() {
    const creneauActuel = (typeof window.creneauActuel === "number") ? window.creneauActuel : Math.floor(new Date().getUTCHours() / 6);
    const dateToday = new Date().toISOString().split("T")[0];
    const key = `imots_lazy_20m_${dateToday}_${creneauActuel}`;
    if (sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, "1");
    try {
        await fetch(window.BASE_PATH + "/php/push-schedule.php?trigger=20min", { credentials: "same-origin" });
    } catch (_) {}
}

// ======================
// MODALS
// ======================
document.addEventListener("DOMContentLoaded", () => {
    _initTopNotifBubble();

    const openModal  = id => { const m = document.getElementById(id); if (m) m.style.display = "flex"; };
    const closeModal = m  => { if (m) m.style.display = "none"; };

    document.getElementById("openRules")?.addEventListener("click", e => { e.preventDefault(); openModal("rulesModal"); });

    document.querySelectorAll(".close").forEach(btn => {
        btn.addEventListener("click", () => closeModal(document.getElementById(btn.dataset.close)));
    });
    document.querySelectorAll(".modal").forEach(m => {
        m.addEventListener("click", e => { if (e.target === m) closeModal(m); });
    });
});

// ======================
// PARTAGE (MODÈLE VIRAL FAÇON WORDLE — SANS SPOILER)
// ======================
function _emojiParScore(score) {
    const s = parseFloat(score) || 0;
    if (s >= 100) return "🎉";
    if (s >= 75)  return "🔥";
    if (s >= 50)  return "🥵";
    if (s >= 25)  return "🌤️";
    return "🥶";
}

function _libelleCreneauActuel() {
    const labels = ["00h–06h", "06h–12h", "12h–18h", "18h–00h"];
    const c = typeof window.CURRENT_CRENEAU === "number"
        ? window.CURRENT_CRENEAU
        : Math.floor(new Date().getHours() / 6);
    return labels[c] || "00h–06h";
}

function construireTextePartage() {
    const hist  = chargerHistorique();
    const nb    = hist.length;
    const gagne = hist.some(i => parseFloat(i.score) >= 100);

    // Parcours chronologique des températures (8 derniers essais max)
    const chrono = hist.slice().sort((a, b) => (a.ordre || 0) - (b.ordre || 0));
    const trailItems = chrono.slice(-8).map(h => _emojiParScore(h.score));
    const trail = trailItems.length > 0 ? trailItems.join(" → ") : "";

    // Grille visuelle compacte (5 derniers essais max pour rester propre sur WhatsApp)
    const grilleLines = [];
    chrono.slice(-5).forEach(h => {
        if (!Array.isArray(h.positions) || h.positions.length === 0) return;
        const row = h.positions.map(p => (p === 2 || p === true ? "🟩" : "⬛")).join("");
        grilleLines.push(row + " " + _emojiParScore(h.score));
    });
    const grille = grilleLines.join("\n");

    const jourNode = document.querySelector(".instruction h3");
    const jourMatch = jourNode ? jourNode.innerText.match(/\d+/) : null;
    const jourNum = jourMatch ? jourMatch[0] : "1";
    const slotLabel = _libelleCreneauActuel();

    const siteUrl = (window.location.origin || "https://davedev.alwaysdata.net") + (window.BASE_PATH || "") + "/";

    if (gagne) {
        const blocs = [
            "🇨🇮 *iMots CI* — Jour #" + jourNum + " (" + slotLabel + ")",
            "🏆 Mot trouvé en *" + nb + " essai" + (nb > 1 ? "s" : "") + "* !"
        ];
        if (trail)  blocs.push("🌡️ " + trail);
        if (grille) blocs.push("\n" + grille);
        blocs.push("\nTu peux faire mieux ? Relève le défi 👇\n👉 " + siteUrl);
        return blocs.join("\n");
    }

    const blocs = [
        "🇨🇮 *iMots CI* — Jour #" + jourNum + " (" + slotLabel + ")",
        "🥵 Ce mot ivoirien est vraiment chaud ! (" + nb + " essai" + (nb > 1 ? "s" : "") + ")"
    ];
    if (trail) blocs.push("🌡️ " + trail);
    blocs.push("\nViens m'aider ou tester ton vocabulaire 👇\n👉 " + siteUrl);
    return blocs.join("\n");
}

function partagerScore() {
    const txt = construireTextePartage();

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(txt).catch(() => {});
    }

    if (navigator.share) {
        navigator.share({
            title: "iMots CI 🇨🇮",
            text: txt
        }).catch(() => {
            window.open("https://wa.me/?text=" + encodeURIComponent(txt), "_blank");
        });
    } else {
        window.open("https://wa.me/?text=" + encodeURIComponent(txt), "_blank");
    }
}

// ======================
// PWA � SERVICE WORKER + PUSH NOTIFICATIONS
// ======================

/* Enregistrement du Service Worker */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', async () => {
        try {
            const reg = await navigator.serviceWorker.register(window.BASE_PATH + '/sw.js', {
                scope: window.BASE_PATH + '/'
            });
            window._swReg = reg;
            _initNotifButton(reg);
            /* Lazy push trigger : envoie les notifs du jour si pas encore fait */
            _triggerDailyPush();
        } catch (err) {
            console.warn('SW registration failed:', err);
        }
    });
}

/* Affiche le bouton notification selon l'�tat de permission */
async function _initNotifButton(reg) {
    const btn = document.getElementById('notifBtn');
    if (!btn || !('PushManager' in window)) return;
    btn.style.display = 'block';

    // Si le joueur a déjà autorisé les notifications dans son navigateur (sans avoir cliqué sur le bouton),
    // on l'abonne automatiquement en arrière-plan pour qu'il reçoive tous les créneaux !
    if (window.Notification && Notification.permission === 'granted' && reg && window.vapidKey) {
        try {
            let sub = await reg.pushManager.getSubscription();
            if (!sub) {
                sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: _urlBase64ToUint8Array(window.vapidKey)
                });
            }
            if (sub && !sessionStorage.getItem('imots_push_synced')) {
                sessionStorage.setItem('imots_push_synced', '1');
                await fetch(window.BASE_PATH + '/php/push-subscribe.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.csrfToken },
                    body: JSON.stringify({ action: 'subscribe', subscription: sub.toJSON() })
                });
            }
        } catch (_) {}
    }

    _updateNotifButton();
}

async function _updateNotifButton() {
    const btn = document.getElementById('notifBtn');
    if (!btn) return;
    const perm = Notification.permission;
    if (perm === 'granted') {
        const reg = window._swReg;
        const sub = reg ? await reg.pushManager.getSubscription() : null;
        if (sub) {
            btn.textContent = 'Désactiver les rappels';
            btn.style.background = 'rgba(255,80,80,0.1)';
            btn.style.borderColor = 'rgba(255,80,80,0.35)';
            btn.style.color = '#ff5050';
        } else {
            btn.textContent = '🔔 Activer les rappels (+10 🪙)';
            btn.style.background = '';
            btn.style.borderColor = '';
            btn.style.color = '#F77F00';
        }
    } else if (perm === 'denied') {
        btn.textContent = '🔕 Notifications bloquées — Comment débloquer ?';
        btn.disabled = false;
        btn.style.opacity = '0.85';
    } else {
        btn.textContent = '🔔 Activer les rappels (+10 🪙)';
        btn.disabled = false;
        btn.style.opacity = '1';
    }
}

async function toggleNotification() {
    if (!('PushManager' in window) || !window._swReg) {
        alert("📱 Pour activer les rappels sur iPhone, installe d'abord iMots sur ton écran d'accueil (Safari → Partager → Sur l'écran d'accueil).");
        return;
    }

    if (Notification.permission === 'denied') {
        alert(
            "🔕 Les notifications sont bloquées dans les réglages de ton navigateur.\n\n" +
            "Pour les débloquer (et gagner +10 🪙) :\n" +
            "1. Clique sur l'icône 🔒 (ou ⚙️) à gauche de la barre d'adresse en haut.\n" +
            "2. Ouvre « Autorisations » → « Notifications » → choisis « Autoriser ».\n" +
            "3. Recharge la page puis clique sur le bouton !"
        );
        return;
    }

    const reg = window._swReg;
    const existing = await reg.pushManager.getSubscription();

    if (existing) {
        /* D�sabonnement */
        await existing.unsubscribe();
        await fetch(window.BASE_PATH + '/php/push-subscribe.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.csrfToken },
            body: JSON.stringify({ action: 'unsubscribe', subscription: { endpoint: existing.endpoint } })
        });
        _updateNotifButton();
        return;
    }

    /* Demande permission */
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        _updateNotifButton();
        return;
    }

    /* Abonnement push */
    try {
        const sub = await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: _urlBase64ToUint8Array(window.vapidKey)
        });
        const subJson = sub.toJSON();
        const resp = await fetch(window.BASE_PATH + '/php/push-subscribe.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.csrfToken },
            body: JSON.stringify({ action: 'subscribe', subscription: subJson })
        });
        const data = await resp.json().catch(() => ({}));
        if (data && data.ok && data.bonus_coins > 0) {
            const balEl = document.getElementById('coinBalance');
            if (balEl && typeof data.coins === 'number') balEl.textContent = data.coins;
            const shopBal = document.getElementById('shopCoinBalance');
            if (shopBal && typeof data.coins === 'number') shopBal.textContent = data.coins;
            if (typeof afficherToast === 'function') {
                afficherToast(`🎉 Rappels activés ! +${data.bonus_coins} 🪙 offertes !`);
            } else {
                alert(`🎉 Rappels activés ! Tu viens de gagner +${data.bonus_coins} 🪙 offertes !`);
            }
        }
        _updateNotifButton();
    } catch (err) {
        console.error('Push subscribe error:', err);
    }
}

/* D�clenche l'envoi des notifs du jour côté serveur (une fois par jour) */
async function _triggerDailyPush() {
    const slot = typeof window.CURRENT_CRENEAU === "number"
        ? window.CURRENT_CRENEAU
        : Math.floor(new Date().getHours() / 6);
    const phase = (typeof secondesRestantes === "number" && secondesRestantes <= 1260) ? "20m" : "open";
    const key = "mdj_push_" + new Date().toISOString().split("T")[0] + "_c" + slot + "_" + phase;
    if (sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, "1");
    try {
        await fetch(window.BASE_PATH + "/php/push-send.php", { credentials: "same-origin" });
    } catch (_) {}
}

/* Utilitaire : convertit la clé VAPID base64url en Uint8Array */
function _urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64  = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw     = atob(base64);
    return Uint8Array.from([...raw].map(c => c.charCodeAt(0)));
}

// ======================
// MODAL DONATION & PAIEMENT SIMUL?
// ======================
// MODAL DONATION & PAIEMENT SÉCURISÉ (JEKO)
// ======================
function openPaymentLink() {
    const rawLink = window.paymentLink || window.wavePaymentLink || '';
    if (!rawLink || rawLink.trim() === '') {
        alert("Les paiements sont temporairement désactivés le temps du renouvellement sécurisé.");
        return;
    }

    const amtInput = document.getElementById('customAmount');
    const amt = amtInput ? amtInput.value.trim() : '1000';

    // Affiche l'écran de succès
    const step2 = document.getElementById('donateStep2');
    const success = document.getElementById('donateSuccess');
    if (step2) step2.style.display = 'none';
    if (success) success.style.display = 'block';

    // Enregistrement du don côté serveur
    if (amt && parseInt(amt, 10) > 0) {
        fetch('php/enregistrer-don.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-Token': window.csrfToken
            },
            body: `montant=${encodeURIComponent(amt)}&moyen=Jeko`
        }).catch(e => console.warn('Erreur don:', e));
    }

    let finalLink = rawLink;
    if (amt && parseInt(amt, 10) > 0) {
        finalLink += (finalLink.includes('?') ? '&' : '?') + 'amount=' + encodeURIComponent(amt);
    }

    window.open(finalLink, '_blank');
}

// Alias pour compatibilité
window.openWaveLink = openPaymentLink;

function ouvrirDonate() {
    const modal = document.getElementById('donateModal');
    if (modal) {
        document.getElementById('donateStep1').style.display = 'block';
        document.getElementById('donateStep2').style.display = 'none';
        document.getElementById('donateLoading').style.display = 'none';
        document.getElementById('donateSuccess').style.display = 'none';
        modal.style.display = 'flex';
    }
}

if (document.getElementById('btnProceedDonate')) {
    document.getElementById('btnProceedDonate').addEventListener('click', () => {
        const amtInput = document.getElementById('customAmount');
        const amt = amtInput ? amtInput.value.trim() : '';
        
        if (!amt || parseInt(amt, 10) < 100) {
            alert("Merci d'entrer un montant (minimum 100 FCFA) pour soutenir le jeu !");
            return;
        }

        const formattedAmt = Number(amt).toLocaleString('fr-FR');
        const strEl = document.getElementById('donateAmountStr');
        if (strEl) strEl.textContent = formattedAmt;
        
        document.getElementById('donateStep1').style.display = 'none';
        document.getElementById('donateStep2').style.display = 'block';
    });
}

// Retour à l'étape 1
const btnBack = document.getElementById('btnBackToStep1');
if (btnBack) {
    btnBack.addEventListener('click', () => {
        document.getElementById('donateStep2').style.display = 'none';
        document.getElementById('donateStep1').style.display = 'block';
    });
}

document.getElementById('payJeko')?.addEventListener('click', openPaymentLink);
document.getElementById('payWave')?.addEventListener('click', openPaymentLink);

// Fermeture des modales
document.querySelectorAll('.close, .close-modal').forEach(btn => {
    btn.addEventListener('click', function() {
        const id = this.dataset.close;
        if (id && document.getElementById(id)) {
            document.getElementById(id).style.display = 'none';
        } else {
            const m = this.closest('.modal') || this.closest('.modal-overlay');
            if (m) m.style.display = 'none';
        }
    });
});






// ======================
// PWA INSTALLATION & RÉINSTALLATION FIABLE (Android & iPhone)
// ======================
let deferredPrompt = null;

const isIos = () => /iphone|ipad|ipod/.test(window.navigator.userAgent.toLowerCase());
const isStandalone = () =>
    (('standalone' in window.navigator) && window.navigator.standalone) ||
    window.matchMedia('(display-mode: standalone)').matches;

function _pwaBannerEnPause() {
    const ts = parseInt(localStorage.getItem('pwa_dismissed_at') || '0', 10);
    return ts > 0 && (Date.now() - ts) < (24 * 60 * 60 * 1000); // 24h max au lieu de bloquer à vie
}

// Toujours afficher le bouton manuel d'installation tant qu'on n'est pas déjà dans l'appli installée
window.addEventListener('DOMContentLoaded', () => {
    const manBtn = document.getElementById('pwaManualInstallBtn');
    if (manBtn && !isStandalone()) {
        manBtn.style.display = 'block';
    }
});

window.installerPwaManuel = async function() {
    if (deferredPrompt) {
        try {
            deferredPrompt.prompt();
            await deferredPrompt.userChoice;
            deferredPrompt = null;
            const banner = document.getElementById('pwaInstallBanner');
            if (banner) banner.style.display = 'none';
            return;
        } catch (_) {}
    }
    const modal = document.getElementById('pwaGuideModal');
    if (modal) {
        modal.style.display = 'flex';
    }
};

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;

    const manBtn = document.getElementById('pwaManualInstallBtn');
    if (manBtn && !isStandalone()) manBtn.style.display = 'block';

    if (_pwaBannerEnPause() || isStandalone()) return;

    const banner = document.getElementById('pwaInstallBanner');
    const btn = document.getElementById('pwaInstallBtn');
    const txt = document.getElementById('pwaInstallText');

    if (banner && btn) {
        txt.innerHTML = "Joue plus facilement, installe le jeu directement sur ton écran d'accueil !";
        banner.style.display = 'block';
        btn.style.display = 'block';
        btn.onclick = async () => {
            banner.style.display = 'none';
            if (deferredPrompt) {
                deferredPrompt.prompt();
                await deferredPrompt.userChoice;
                deferredPrompt = null;
            }
        };
    }
});

window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    localStorage.removeItem('pwa_dismissed_at');
    const banner = document.getElementById('pwaInstallBanner');
    const manBtn = document.getElementById('pwaManualInstallBtn');
    if (banner) banner.style.display = 'none';
    if (manBtn) manBtn.style.display = 'none';
});

// Afficher la bannière iOS si pas déjà installé et pas fermé dans les dernières 24h
if (isIos() && !isStandalone() && !_pwaBannerEnPause()) {
    setTimeout(() => {
        const banner = document.getElementById('pwaInstallBanner');
        const txt = document.getElementById('pwaInstallText');
        if (banner && txt) {
            txt.innerHTML = "Pour installer l'app, touche l'icône de partage <i class='fa-solid fa-arrow-up-from-bracket' style='color:var(--orange);'></i> puis <br><b>Sur l'écran d'accueil <i class='fa-solid fa-plus' style='color:var(--orange);'></i></b>.";
            banner.style.display = 'block';
        }
    }, 2000);
}

window.fermerPwaBanner = function() {
    const banner = document.getElementById('pwaInstallBanner');
    if (banner) banner.style.display = 'none';
    localStorage.setItem('pwa_dismissed_at', String(Date.now()));
};

// Fermeture en cliquant sur l'arrière-plan de la modale
window.addEventListener('click', (e) => {
    if (e.target && e.target.classList && e.target.classList.contains('modal')) {
        e.target.style.display = 'none';
        if (e.target.id === 'accentUpdateModal') {
            const uid = (typeof window.USER_ID !== "undefined" && window.USER_ID) ? String(window.USER_ID) : "guest";
            localStorage.setItem("imots_welcome_2027_seen_" + uid, "1");
        }
    }
});


// ===================================================
// JAUGE DE TEMPÉRATURE HORIZONTALE (4 TRANCHES + 100%)
// ===================================================
function getInfosTemperature(score) {
    const s = Math.max(0, Math.min(100, parseFloat(score) || 0));
    if (s >= 100) return { emoji: "🎉", label: "Trouvé !" };
    if (s >= 75)  return { emoji: "🔥", label: "Brûlant" };
    if (s >= 50)  return { emoji: "🥵", label: "Chaud" };
    if (s >= 25)  return { emoji: "🌤️", label: "Tiède" };
    return { emoji: "🥶", label: "Glacial" };
}

function mettreAJourJaugeTemperature(score, motLabel = "") {
    const pct = Math.max(0, Math.min(100, parseFloat(score) || 0));
    const info = getInfosTemperature(pct);

    const cursor      = document.getElementById("tempGaugeCursor");
    const fill        = document.getElementById("tempGaugeFill");
    const emojiMain   = document.getElementById("tempEmoji");
    const cursorEmoji = document.getElementById("tempCursorEmoji");
    const labelEl     = document.getElementById("tempLabel");
    const pctEl       = document.getElementById("tempPercent");

    if (cursor) cursor.style.left = pct + "%";
    if (fill)   fill.style.width  = (100 - pct) + "%";
    if (emojiMain)   emojiMain.textContent   = info.emoji;
    if (cursorEmoji) cursorEmoji.textContent = info.emoji;
    if (labelEl)     labelEl.textContent     = motLabel ? `${info.label} (${motLabel})` : info.label;
    if (pctEl)       pctEl.textContent       = `${Math.round(pct)}%`;
}

// ===================================================
// SYSTÈME DE PIÈCES, INDICES & BOUTIQUE CINETPAY
// ===================================================
let _soldeActuel = (typeof window.initialCoins === "number") ? window.initialCoins : 0;
let _selectedPackId = null;
let _selectedPackPrix = 200;
let _selectedPackCoins = 120;
let _selectedMethod = "WAVE";
let _lastTestRef = null;

const _METHOD_LABELS = {
    WAVE: "Wave",
    ORANGE_MONEY: "Orange Money",
    MTN_MOMO: "MTN MoMo",
    MOOV_MONEY: "Moov Money"
};

function mettreAJourSolde(nouveauSolde, animer = true) {
    _soldeActuel = Math.max(0, parseInt(nouveauSolde, 10) || 0);
    const badgeEl = document.getElementById("coinBalance");
    const modalEl = document.getElementById("shopModalBalance");
    const badgeBtn = document.getElementById("coinBadgeBtn");
    const lowAlert = document.getElementById("lowCoinsAlert");

    if (badgeEl) badgeEl.textContent = _soldeActuel;
    if (modalEl) modalEl.textContent = _soldeActuel;

    if (animer && badgeBtn) {
        badgeBtn.classList.remove("coin-pop");
        void badgeBtn.offsetWidth;
        badgeBtn.classList.add("coin-pop");
    }

    const minCost = (window.coinCosts && window.coinCosts.lettre) ? window.coinCosts.lettre : 15;
    if (lowAlert) {
        lowAlert.style.display = (_soldeActuel < minCost) ? "flex" : "none";
    }
}

function mettreAJourSerie(streak) {
    const s = parseInt(streak, 10) || 0;
    const badge = document.getElementById("streakBadge");
    const count = document.getElementById("streakCount");
    if (count) count.textContent = s;
    if (badge) badge.style.display = s > 0 ? "inline-flex" : "none";
}

function afficherIndiceDefinition(texte) {
    const box = document.getElementById("hintDefBox");
    const txt = document.getElementById("hintDefText");
    const btn = document.getElementById("btnHintDef");
    if (!box || !txt) return;
    txt.textContent = texte;
    box.style.display = "block";
    if (btn) {
        btn.disabled = true;
        btn.title = "Indice définition déjà débloqué pour ce créneau";
    }
}

function afficherIndiceGratuit(texte) {
    const box  = document.getElementById("hintFreeBox");
    const txt  = document.getElementById("hintFreeText");
    const btn  = document.getElementById("btnHintGratuit");
    if (txt) txt.textContent = texte;
    if (box) box.style.display = "block";
    if (btn) {
        btn.disabled = true;
        btn.style.opacity = "0.6";
    }
}

window.acheterIndice = async function(type) {
    const isFree = (type === "gratuit");
    const btnId  = isFree ? "btnHintGratuit" : ((type === "definition") ? "btnHintDef" : "btnHintLettre");
    const btn    = document.getElementById(btnId);
    const cout   = isFree
        ? 0
        : ((type === "definition")
            ? ((window.coinCosts && window.coinCosts.definition) || 25)
            : ((window.coinCosts && window.coinCosts.lettre) || 15));

    if (!isFree && _soldeActuel < cout) {
        const lowAlert = document.getElementById("lowCoinsAlert");
        const lowMsg   = document.getElementById("lowCoinsMsg");
        if (lowMsg) lowMsg.textContent = `Il te faut ${cout} 🪙 pour cet indice (solde : ${_soldeActuel} 🪙). Recharge dès 100 FCFA !`;
        if (lowAlert) lowAlert.style.display = "flex";
        showMsg(`🪙 Pas assez de pièces (${_soldeActuel}/${cout}). Clique sur "Acheter des pièces" !`, "#F77F00");
        return;
    }

    if (btn) btn.disabled = true;
    try {
        const confirmes = _chargerConfirmes();
        const connues   = Object.keys(confirmes).join(",");

        const res = await fetch("php/indice.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-Token": window.csrfToken
            },
            body: `type=${encodeURIComponent(type)}&connues=${encodeURIComponent(connues)}`
        });

        if (res.status === 401) { window.location.href = "inscription/login.php"; return; }
        const data = await res.json();

        if (typeof data.coins === "number") {
            mettreAJourSolde(data.coins, true);
        }

        if (!data.ok) {
            if (data.insufficient_coins) {
                const lowAlert = document.getElementById("lowCoinsAlert");
                const lowMsg   = document.getElementById("lowCoinsMsg");
                if (lowMsg) lowMsg.textContent = data.erreur || "Solde insuffisant pour cet indice.";
                if (lowAlert) lowAlert.style.display = "flex";
            }
            showMsg("⚠️ " + (data.erreur || "Indice indisponible."), "#F77F00");
            return;
        }

        if (data.type === "lettre") {
            confirmes[data.position] = data.lettre;
            localStorage.setItem(KEY_CONFIRMES, JSON.stringify(confirmes));
            const lon = parseInt(localStorage.getItem(KEY_LONGUEUR) || "0", 10);
            if (lon) renderTuiles(lon, confirmes);
            showMsg(`💡 Indice débloqué ! La lettre n°${data.position + 1} est « ${data.lettre} » (-${data.cout} 🪙)`, "#4ade80");
        } else if (data.type === "gratuit") {
            afficherIndiceGratuit(data.indice);
            showMsg(data.deja_achete ? "🎲 Indice gratuit déjà débloqué sur ce créneau !" : "🎲 Indice mystère gratuit débloqué !", "#4ade80");
        } else if (data.type === "definition") {
            afficherIndiceDefinition(data.indice);
            showMsg(data.deja_achete ? "📖 Indice définition déjà débloqué !" : `📖 Indice définition débloqué (-${data.cout} 🪙) !`, "#4ade80");
        }
    } catch (err) {
        console.error(err);
        showMsg("⚠️ Impossible de contacter le serveur pour l'indice.", "red");
    } finally {
        if (btn && !input.disabled && type === "lettre") {
            btn.disabled = false;
        } else if (btn && type === "definition") {
            const box = document.getElementById("hintDefBox");
            if (!box || box.style.display === "none") btn.disabled = false;
        } else if (btn && type === "gratuit") {
            const box = document.getElementById("hintFreeBox");
            if (!box || box.style.display === "none") btn.disabled = false;
        }
    }
};

function _updateShopPayButton() {
    const lbl = document.getElementById("btnBuyPackLabel");
    if (!lbl) return;
    const methodLabel = _METHOD_LABELS[_selectedMethod] || _selectedMethod;
    lbl.textContent = `Payer ${_selectedPackPrix} FCFA avec ${methodLabel}`;
}

function _setShopFeedback(msg, kind = "info") {
    const fb = document.getElementById("shopFeedback");
    if (!fb) return;
    if (!msg) {
        fb.style.display = "none";
        fb.textContent = "";
        return;
    }
    fb.className = "shop-feedback " + kind;
    fb.textContent = msg;
    fb.style.display = "block";
}

window.ouvrirBoutique = function() {
    const modal = document.getElementById("shopModal");
    if (!modal) return;
    _setShopFeedback("");
    const simWrap = document.getElementById("shopTestSimulateWrap");
    if (simWrap) simWrap.style.display = "none";
    mettreAJourSolde(_soldeActuel, false);
    _updateShopPayButton();
    modal.style.display = "flex";
};

function _initBoutiqueEvents() {
    const packCards = document.querySelectorAll(".shop-pack-card");
    packCards.forEach(card => {
        if (card.classList.contains("selected")) {
            _selectedPackId    = parseInt(card.dataset.packId, 10);
            _selectedPackPrix  = parseInt(card.dataset.packPrix, 10);
            _selectedPackCoins = parseInt(card.dataset.packCoins, 10);
        }
        card.addEventListener("click", () => {
            packCards.forEach(c => c.classList.remove("selected"));
            card.classList.add("selected");
            _selectedPackId    = parseInt(card.dataset.packId, 10);
            _selectedPackPrix  = parseInt(card.dataset.packPrix, 10);
            _selectedPackCoins = parseInt(card.dataset.packCoins, 10);
            _updateShopPayButton();
        });
    });

    if (!_selectedPackId && packCards.length > 0) {
        packCards[0].click();
    }

    const methodBtns = document.querySelectorAll(".pay-method-btn");
    methodBtns.forEach(btn => {
        btn.addEventListener("click", () => {
            methodBtns.forEach(b => b.classList.remove("selected"));
            btn.classList.add("selected");
            _selectedMethod = btn.dataset.method || "WAVE";
            _updateShopPayButton();
        });
    });

    const btnBuy = document.getElementById("btnBuyPack");
    if (btnBuy) {
        btnBuy.addEventListener("click", lancerPaiementPack);
    }

    const btnSim = document.getElementById("btnSimulatePay");
    if (btnSim) {
        btnSim.addEventListener("click", simulerPaiementTest);
    }

    _updateShopPayButton();
}

async function lancerPaiementPack() {
    if (!_selectedPackId) {
        _setShopFeedback("Sélectionne un pack de pièces.", "err");
        return;
    }

    const btnBuy = document.getElementById("btnBuyPack");
    if (btnBuy) btnBuy.disabled = true;
    _setShopFeedback("Initialisation du paiement sécurisé…", "info");

    try {
        const res = await fetch("php/paiement_init.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-Token": window.csrfToken
            },
            body: `pack_id=${encodeURIComponent(_selectedPackId)}&moyen_paiement=${encodeURIComponent(_selectedMethod)}`
        });

        if (res.status === 401) { window.location.href = "inscription/login.php"; return; }
        const data = await res.json();

        if (!res.ok || !data.ok) {
            _setShopFeedback(data.erreur || "Impossible de lancer le paiement.", "err");
            return;
        }

        if (data.mode === "live" && data.payment_url) {
            if (data.reference) {
                try { localStorage.setItem("imots_pending_payment_ref", data.reference); } catch (_) {}
            }
            const fb = document.getElementById("shopFeedback");
            if (fb) {
                fb.className = "shop-feedback ok";
                fb.innerHTML = `Redirection vers Jèko (${data.montant_fcfa} FCFA)… <br><a href="${data.payment_url}" style="color:#fff;text-decoration:underline;font-weight:900;">Clique ici si la page ne s'ouvre pas →</a>`;
                fb.style.display = "block";
            }
            // Redirection directe (jamais bloquée par les anti-popups mobile/desktop)
            window.location.href = data.payment_url;
            return;
        }

        // Mode Test (clés API pas encore branchées)
        _lastTestRef = data.reference;
        _setShopFeedback(`Transaction créée (${data.reference}) — Mode Test Jèko actif.`, "info");
        const simWrap = document.getElementById("shopTestSimulateWrap");
        const simMsg  = document.getElementById("shopTestMsg");
        if (data.can_simulate && simWrap && simMsg) {
            simMsg.textContent = `Pack ${data.pack_nom} (+${data.coins} 🪙 pour ${data.montant_fcfa} FCFA via ${_METHOD_LABELS[data.moyen] || data.moyen}).`;
            simWrap.style.display = "block";
        }
    } catch (err) {
        console.error(err);
        _setShopFeedback("Erreur réseau lors de l'initialisation du paiement.", "err");
    } finally {
        if (btnBuy) btnBuy.disabled = false;
    }
}

async function simulerPaiementTest() {
    if (!_lastTestRef) return;
    const btnSim = document.getElementById("btnSimulatePay");
    if (btnSim) btnSim.disabled = true;

    try {
        const res = await fetch("php/paiement_status.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-Token": window.csrfToken
            },
            body: `action=simulate_test&ref=${encodeURIComponent(_lastTestRef)}`
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            _setShopFeedback(data.erreur || "Simulation refusée.", "err");
            return;
        }

        mettreAJourSolde(data.coins, true);
        _setShopFeedback(`🎉 Paiement confirmé (test) ! +${data.coins_ajoutes} 🪙 ajoutées à ton solde.`, "ok");
        const simWrap = document.getElementById("shopTestSimulateWrap");
        if (simWrap) simWrap.style.display = "none";
        _lastTestRef = null;
    } catch (err) {
        console.error(err);
        _setShopFeedback("Erreur lors de la simulation.", "err");
    } finally {
        if (btnSim) btnSim.disabled = false;
    }
}

async function verifierRetourPaiement() {
    const params = new URLSearchParams(window.location.search);
    const refUrl = params.get("payment_ref");
    let refLocal = null;
    try { refLocal = localStorage.getItem("imots_pending_payment_ref"); } catch (_) {}
    const ref = refUrl || refLocal;
    if (!ref) return;

    try {
        const res = await fetch(`php/paiement_status.php?ref=${encodeURIComponent(ref)}`, {
            credentials: "same-origin"
        });
        if (!res.ok) return;
        const data = await res.json();
        if (typeof data.coins === "number") {
            mettreAJourSolde(data.coins, data.statut === "paye");
        }
        if (data.statut === "paye") {
            try { localStorage.removeItem("imots_pending_payment_ref"); } catch (_) {}
            showMsg(`🎉 Paiement confirmé ! +${data.coins_pack} 🪙 créditées sur ton compte !`, "#22c55e");
        } else if (data.statut === "en_attente") {
            showMsg("⏳ Paiement en cours de confirmation par ton opérateur Mobile Money…", "#F77F00");
            if (typeof _surveillerPaiementEnDirect === "function") {
                _surveillerPaiementEnDirect(ref);
            }
        } else if (data.statut === "echoue") {
            try { localStorage.removeItem("imots_pending_payment_ref"); } catch (_) {}
            showMsg("❌ Le paiement n'a pas abouti. Aucun montant n'a été crédité.", "#ff6b6b");
        }
        if (refUrl) {
            params.delete("payment_ref");
            const newUrl = window.location.pathname + (params.toString() ? "?" + params.toString() : "");
            window.history.replaceState({}, "", newUrl);
        }
    } catch (e) {
        console.warn("Vérification paiement impossible :", e);
    }
}

document.addEventListener("DOMContentLoaded", _initBoutiqueEvents);


// ===================================================
// PODIUM TOP 3 CRÉNEAU & MODAL PARRAINAGE
// ===================================================
function renderPodiumCreneau(podium) {
    const list = document.getElementById("sidebarPodiumList");
    if (!list || !Array.isArray(podium)) return;
    if (podium.length === 0) {
        list.innerHTML = '<span class="sidebar-podium-empty">Sois dans les 3 premiers ! 🚀</span>';
        return;
    }
    const meds = ["🥇", "🥈", "🥉"];
    list.innerHTML = "";
    podium.forEach(p => {
        const row = document.createElement("div");
        row.className = "sidebar-podium-row";
        const left = document.createElement("span");
        left.textContent = `${meds[p.place - 1] || ""} ${p.username} ${p.rang_emoji || ""}`;
        const right = document.createElement("span");
        right.className = "sp-time";
        right.textContent = p.heure || "";
        row.appendChild(left);
        row.appendChild(right);
        list.appendChild(row);
    });
}

window.ouvrirParrainage = function() {
    const modal = document.getElementById("referralModal");
    if (modal) modal.style.display = "flex";
};

window.copierLienParrainage = function() {
    const inp = document.getElementById("modalRefLink");
    const btn = document.getElementById("btnCopyModalRef");
    if (!inp) return;
    const onDone = () => {
        if (btn) {
            btn.textContent = "Copié ✅";
            setTimeout(() => { btn.textContent = "Copier"; }, 2000);
        }
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(inp.value).then(onDone).catch(() => {
            inp.select();
            document.execCommand("copy");
            onDone();
        });
    } else {
        inp.select();
        document.execCommand("copy");
        onDone();
    }
};


// Surveillance automatique du webhook après ouverture du lien Jèko (crédit en direct)
let _pollPayTimer = null;
function _surveillerPaiementEnDirect(reference) {
    if (_pollPayTimer) clearInterval(_pollPayTimer);
    let essais = 0;
    _pollPayTimer = setInterval(async () => {
        essais++;
        if (essais > 45) { // 3 minutes max (toutes les 4 secondes)
            clearInterval(_pollPayTimer);
            _pollPayTimer = null;
            return;
        }
        try {
            const res = await fetch(`php/paiement_status.php?ref=${encodeURIComponent(reference)}`, {
                credentials: "same-origin"
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data.statut === "paye") {
                clearInterval(_pollPayTimer);
                _pollPayTimer = null;
                if (typeof data.coins === "number") mettreAJourSolde(data.coins, true);
                _setShopFeedback(`🎉 Paiement confirmé ! +${data.coins_pack} 🪙 créditées sur ton compte !`, "ok");
                showMsg(`🎉 Paiement confirmé ! +${data.coins_pack} 🪙 ajoutées à ton solde !`, "#22c55e");
            } else if (data.statut === "echoue") {
                clearInterval(_pollPayTimer);
                _pollPayTimer = null;
                _setShopFeedback("❌ Le paiement n'a pas abouti.", "err");
            }
        } catch (_) {}
    }, 4000);
}


// ===================================================
// EFFETS SONORES LÉGERS (WEB AUDIO API — ON/OFF)
// ===================================================
const KEY_SOUND_PREF = "imots_sound_enabled";
let _soundEnabled = localStorage.getItem(KEY_SOUND_PREF) !== "0";
let _audioCtx = null;

function _getAudioCtx() {
    if (!_audioCtx) {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (Ctx) _audioCtx = new Ctx();
    }
    if (_audioCtx && _audioCtx.state === "suspended") {
        _audioCtx.resume().catch(() => {});
    }
    return _audioCtx;
}

function _playTone(freq, duration, type = "sine", vol = 0.08, delay = 0) {
    if (!_soundEnabled) return;
    const ctx = _getAudioCtx();
    if (!ctx) return;
    try {
        const osc  = ctx.createOscillator();
        const gain = ctx.createGain();
        const t0   = ctx.currentTime + delay;
        osc.type = type;
        osc.frequency.setValueAtTime(freq, t0);
        gain.gain.setValueAtTime(0.0001, t0);
        gain.gain.exponentialRampToValueAtTime(vol, t0 + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, t0 + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(t0);
        osc.stop(t0 + duration + 0.02);
    } catch (_) {}
}

window.playSound = function(kind) {
    if (!_soundEnabled) return;
    if (kind === "tile") {
        _playTone(520, 0.09, "triangle", 0.07, 0);
        _playTone(680, 0.08, "sine", 0.06, 0.06);
    } else if (kind === "hot") {
        _playTone(587, 0.10, "triangle", 0.08, 0);
        _playTone(784, 0.12, "triangle", 0.09, 0.07);
        _playTone(988, 0.14, "sine", 0.08, 0.14);
    } else if (kind === "coin") {
        _playTone(988, 0.09, "sine", 0.08, 0);
        _playTone(1319, 0.18, "sine", 0.09, 0.08);
    } else if (kind === "win") {
        _playTone(523, 0.12, "triangle", 0.09, 0);
        _playTone(659, 0.12, "triangle", 0.09, 0.10);
        _playTone(784, 0.14, "triangle", 0.10, 0.20);
        _playTone(1047, 0.28, "sine", 0.11, 0.32);
    } else if (kind === "error") {
        _playTone(220, 0.12, "sawtooth", 0.05, 0);
    }
};

function _updateSoundButtonUI() {
    const btn = document.getElementById("soundToggleBtn");
    if (!btn) return;
    btn.textContent = _soundEnabled ? "🔊" : "🔇";
    btn.classList.toggle("muted", !_soundEnabled);
    btn.title = _soundEnabled ? "Sons activés (cliquer pour couper)" : "Sons coupés (cliquer pour activer)";
}

window.toggleSoundEffects = function() {
    _soundEnabled = !_soundEnabled;
    localStorage.setItem(KEY_SOUND_PREF, _soundEnabled ? "1" : "0");
    _updateSoundButtonUI();
    if (_soundEnabled) playSound("coin");
};

// ===================================================
// COFFRE QUOTIDIEN (7 JOURS PROGRESSIFS)
// ===================================================
let _chestState = null;

async function chargerEtatCoffre() {
    try {
        const res = await fetch("php/coffre.php", { credentials: "same-origin" });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.ok) return;
        _chestState = data;
        const dot = document.getElementById("chestDot");
        if (dot) dot.style.display = data.disponible ? "inline-block" : "none";
        _renderChestModal();
    } catch (_) {}
}

function _renderChestModal() {
    if (!_chestState) return;
    const grid = document.getElementById("chestGrid");
    const btn  = document.getElementById("btnClaimChest");
    if (!grid) return;

    const paliers   = _chestState.paliers || {1:5, 2:10, 3:15, 4:20, 5:25, 6:35, 7:50};
    const jourAct   = _chestState.jour_actuel || 1;
    const dispo     = !!_chestState.disponible;

    grid.innerHTML = "";
    for (let d = 1; d <= 7; d++) {
        const card = document.createElement("div");
        const isDone  = dispo ? (d < jourAct) : (d <= jourAct);
        const isToday = dispo && (d === jourAct);
        card.className = "chest-day-card" + (d === 7 ? " day-7" : "") + (isDone ? " done" : "") + (isToday ? " today" : "");
        card.innerHTML = `
            <span class="chest-day-num">Jour ${d}</span>
            <span class="chest-day-amt">+${paliers[d]} 🪙</span>
            <span class="chest-day-status">${isDone ? "✅ Pris" : (isToday ? "🎁 Dispo !" : "🔒")}</span>
        `;
        grid.appendChild(card);
    }

    if (btn) {
        if (dispo) {
            btn.disabled = false;
            btn.textContent = `🎁 Ouvrir mon coffre Jour ${jourAct} (+${paliers[jourAct]} 🪙)`;
        } else {
            btn.disabled = true;
            btn.textContent = "✅ Déjà ouvert aujourd'hui · Reviens demain !";
        }
    }
}

window.ouvrirCoffreModal = async function() {
    const modal = document.getElementById("chestModal");
    if (!modal) return;
    const fb = document.getElementById("chestFeedback");
    if (fb) fb.style.display = "none";
    modal.style.display = "flex";
    await chargerEtatCoffre();
};

window.reclamerCoffre = async function() {
    const btn = document.getElementById("btnClaimChest");
    const fb  = document.getElementById("chestFeedback");
    if (btn) btn.disabled = true;
    try {
        const res = await fetch("php/coffre.php", {
            method: "POST",
            credentials: "same-origin",
            headers: { "X-CSRF-Token": window.csrfToken }
        });
        const data = await res.json();
        if (typeof data.coins === "number") mettreAJourSolde(data.coins, !!data.ok);

        if (data.ok) {
            playSound("coin");
            if (fb) {
                fb.className = "shop-feedback ok";
                fb.textContent = data.message || `🎁 +${data.coins_gagnes} 🪙 gagnées !`;
                fb.style.display = "block";
            }
            const dot = document.getElementById("chestDot");
            if (dot) dot.style.display = "none";
            await chargerEtatCoffre();
        } else {
            playSound("error");
            if (fb) {
                fb.className = "shop-feedback info";
                fb.textContent = data.erreur || "Coffre déjà ouvert aujourd'hui.";
                fb.style.display = "block";
            }
        }
    } catch (_) {
        if (fb) {
            fb.className = "shop-feedback err";
            fb.textContent = "Erreur réseau. Réessaie.";
            fb.style.display = "block";
        }
        if (btn) btn.disabled = false;
    }
};

// ===================================================
// BOÎTE À QUESTIONS & SUGGESTIONS VERS L'ADMIN
// ===================================================
const _FB_CAT_LABELS = {
    suggestion:  "💡 Suggestion",
    question:    "❓ Question",
    mot_propose: "📝 Mot proposé",
    bug:         "🐞 Bug"
};

window.ouvrirFeedbackModal = function() {
    const modal = document.getElementById("feedbackModal");
    if (!modal) return;
    const st = document.getElementById("feedbackStatus");
    if (st) st.style.display = "none";
    modal.style.display = "flex";
    chargerMesMessages();
};

async function chargerMesMessages() {
    const list = document.getElementById("feedbackHistoryList");
    if (!list) return;
    try {
        const res = await fetch("php/feedback.php", { credentials: "same-origin" });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.messages) || data.messages.length === 0) {
            list.innerHTML = '<p class="fb-empty">Aucun message envoyé pour l\'instant.</p>';
            return;
        }
        list.innerHTML = "";
        data.messages.forEach(m => {
            const div = document.createElement("div");
            div.className = "fb-item";
            const meta = document.createElement("div");
            meta.className = "fb-item-meta";
            const catSpan = document.createElement("span");
            catSpan.textContent = _FB_CAT_LABELS[m.categorie] || m.categorie;
            const dateSpan = document.createElement("span");
            dateSpan.textContent = m.created_at ? m.created_at.slice(0, 16) : "";
            meta.appendChild(catSpan);
            meta.appendChild(dateSpan);

            const body = document.createElement("div");
            body.className = "fb-item-msg";
            body.textContent = m.message || "";

            div.appendChild(meta);
            div.appendChild(body);

            if (m.reponse_admin && m.reponse_admin.trim()) {
                const rep = document.createElement("div");
                rep.className = "fb-item-reply";
                rep.textContent = "👑 Réponse Admin : " + m.reponse_admin;
                div.appendChild(rep);
            }
            list.appendChild(div);
        });
    } catch (_) {
        list.innerHTML = '<p class="fb-empty">Impossible de charger l\'historique.</p>';
    }
}

window.envoyerFeedback = async function(e) {
    e.preventDefault();
    const ta  = document.getElementById("feedbackText");
    const btn = document.getElementById("btnSendFeedback");
    const st  = document.getElementById("feedbackStatus");
    const cat = document.querySelector('input[name="fb_cat"]:checked')?.value || "suggestion";
    const msg = (ta?.value || "").trim();

    if (msg.length < 5) {
        if (st) { st.className = "shop-feedback err"; st.textContent = "Écris au moins 5 caractères."; st.style.display = "block"; }
        return;
    }

    if (btn) btn.disabled = true;
    try {
        const res = await fetch("php/feedback.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-Token": window.csrfToken
            },
            body: `categorie=${encodeURIComponent(cat)}&message=${encodeURIComponent(msg)}`
        });
        const data = await res.json();
        if (data.ok) {
            playSound("coin");
            if (ta) ta.value = "";
            if (st) { st.className = "shop-feedback ok"; st.textContent = data.message || "✅ Envoyé !"; st.style.display = "block"; }
            chargerMesMessages();
        } else {
            playSound("error");
            if (st) { st.className = "shop-feedback err"; st.textContent = data.erreur || "Erreur lors de l'envoi."; st.style.display = "block"; }
        }
    } catch (_) {
        if (st) { st.className = "shop-feedback err"; st.textContent = "Erreur réseau."; st.style.display = "block"; }
    } finally {
        if (btn) btn.disabled = false;
    }
};

document.addEventListener("DOMContentLoaded", () => {
    _updateSoundButtonUI();
    chargerEtatCoffre();
});
