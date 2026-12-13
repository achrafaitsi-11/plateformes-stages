<?php
/**
 * Mise en page NEXORA (M4, généralisée à tous les rôles) : barre latérale + barre du haut.
 * ---------------------------------------------------------------------------
 * Inclus par includes/header.php pour toutes les pages.
 * Connecté (étudiant, entreprise, pédago, admin) : barre latérale + barre du haut.
 * Visiteur : barre du haut seule, avec Connexion / Inscription.
 *
 *  - Barre latérale à gauche : fine (icônes seules), elle s'élargit au survol
 *    pour afficher les libellés. Sur téléphone elle devient une barre en bas.
 *  - Barre du haut : fil d'Ariane, recherche d'offres, notifications, avatar.
 * Les entrées du menu viennent de menuPourRole($user['role']) (helpers.php, M1) :
 * si l'équipe ajoute une page au menu, elle apparaît ici automatiquement.
 *
 * Variables disponibles (définies dans header.php) : $user, $pageTitle.
 */

/** Icônes SVG au trait (24×24), choisies d'après le chemin de la page. */
function etuIcone(string $nom): string
{
    $traces = [
        'accueil'       => '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>',
        'offres'        => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M3 13h18"/>',
        'candidatures'  => '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/>',
        'favoris'       => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8z"/>',
        'stage'         => '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/>',
        'profil'        => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'cv'            => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/>',
        'palette' => '<circle cx="13.5" cy="6.5" r="1" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1" fill="currentColor"/><circle cx="6.5" cy="12.5" r="1" fill="currentColor"/><path d="M12 2a10 10 0 1 0 0 20c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2H17a5 5 0 0 0 5-5c0-4.9-4.5-8.4-10-8.4z"/>',
        'notifications' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'messages'      => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'sortie'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'stats'         => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'fleche'        => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
        'entretiens'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'utilisateurs'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'valider'       => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16 9.5"/>',
        'reglages'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'journal'       => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'recherche'     => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'dossier'       => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'badge'         => '<circle cx="12" cy="9" r="6"/><path d="m8.5 14.2-1.5 7.3 5-3 5 3-1.5-7.3"/>',
        'bouclier'      => '<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
        'drapeau'       => '<path d="M5 21V4"/><path d="M5 4h11l-2 4 2 4H5"/>',
        'cible'         => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1" fill="currentColor"/>',
        'page'          => '<circle cx="12" cy="12" r="9"/>',
    ];
    return '<svg class="etu-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . ($traces[$nom] ?? $traces['page']) . '</svg>';
}

/** Associe une page du menu à son icône. */
function etuIconePourChemin(string $chemin): string
{
    $correspondances = [
        'index.php' => 'accueil', 'statistiques.php' => 'stats', 'matching.php' => 'cible', 'offres.php' => 'offres', 'candidatures.php' => 'candidatures',
        'favoris.php' => 'favoris', 'mon_stage.php' => 'stage', 'profil.php' => 'profil', 'cv.php' => 'cv',
        // entreprise, pédago, admin
        'entretiens.php' => 'entretiens', 'stagiaires.php' => 'stage', 'stages.php' => 'stage',
        'messages.php' => 'messages', 'etudiants.php' => 'utilisateurs', 'rapports.php' => 'cv', 'attestation.php' => 'badge', 'etudiant_suivi.php' => 'utilisateurs',
        'validation_entreprises.php' => 'valider', 'validation_etudiants.php' => 'valider',
        'utilisateurs.php' => 'utilisateurs', 'pedagos.php' => 'utilisateurs', 'domaines.php' => 'offres',
        'categories.php' => 'dossier', 'competences.php' => 'badge',
        'offres_moderation.php' => 'bouclier', 'signalements.php' => 'drapeau',
        'parametres.php' => 'reglages', 'journal_audit.php' => 'journal',
    ];
    return $correspondances[basename($chemin)] ?? 'page';
}

// Identité affichée (avatar, nom, rôle) selon le rôle : une seule petite requête.
const ETU_ROLES = [
    'etudiant'   => ['Étudiant', '/etudiant/profil.php'],
    'entreprise' => ['Entreprise', '/entreprise/profil.php'],
    'pedago'     => ['Équipe pédagogique', '/index.php'],
    'admin'      => ['Administrateur', '/admin/index.php'],
];
$etuRole = $user['role'] ?? null;
$etuRoleLibelle = $etuRole !== null ? (ETU_ROLES[$etuRole][0] ?? '') : '';
$etuLienProfil  = $etuRole !== null ? (ETU_ROLES[$etuRole][1] ?? '/index.php') : '/index.php';
$etuNomAffiche  = '';
if ($etuRole === 'etudiant' || $etuRole === 'pedago') {
    $table = $etuRole === 'etudiant' ? 'etudiants' : 'responsables_pedago';
    $profilId = currentProfileId($table);
    if ($profilId !== null) {
        $req = getPdo()->prepare("SELECT prenom, nom FROM $table WHERE id = ?");
        $req->execute([$profilId]);
        $ligne = $req->fetch();
        if ($ligne) { $etuNomAffiche = trim($ligne['prenom'] . ' ' . $ligne['nom']); }
    }
} elseif ($etuRole === 'entreprise') {
    $profilId = currentProfileId('entreprises');
    if ($profilId !== null) {
        $req = getPdo()->prepare('SELECT raison_sociale FROM entreprises WHERE id = ?');
        $req->execute([$profilId]);
        $etuNomAffiche = (string)($req->fetchColumn() ?: '');
    }
}
if ($etuNomAffiche === '' && $user) { $etuNomAffiche = (string)$user['email']; }
$etuMots = preg_split('/\s+/u', trim($etuNomAffiche)) ?: [];
$etuInitiales = mb_strtoupper(count($etuMots) > 1
    ? mb_substr($etuMots[0], 0, 1) . mb_substr($etuMots[1], 0, 1)
    : mb_substr($etuNomAffiche, 0, 2));
if ($etuInitiales === '') { $etuInitiales = 'N'; }
$etuMenu      = $user ? menuPourRole($etuRole) : [];
$etuAccueil   = $etuMenu ? $etuMenu[0][1] : '/index.php';
$etuNbNotifs  = $user ? nombreNotificationsNonLues((int)$user['id']) : 0;
$etuAvecMessages = in_array($etuRole, ['etudiant', 'entreprise'], true);
$etuNbMsgs    = ($user && $etuAvecMessages) ? nombreMessagesNonLus((int)$user['id']) : 0;
// Admin : nombre de signalements ouverts, en pastille sur l'entrée « Signalements » du menu (M5).
$etuNbSignalements = $etuRole === 'admin'
    ? (int)getPdo()->query("SELECT COUNT(*) FROM signalements WHERE statut = 'ouvert'")->fetchColumn()
    : 0;
?>
<?php if ($user): ?>
<!-- ===================== Barre latérale flottante (isolée, s'ouvre au survol) ===================== -->
<aside class="etu-sidebar" aria-label="Menu : <?= e($etuRoleLibelle) ?>">
  <nav class="etu-sidebar-nav">
    <?php foreach ($etuMenu as [$libelle, $chemin]): ?>
      <a class="etu-lien" href="<?= e(BASE_URL . $chemin) ?>" title="<?= e($libelle) ?>">
        <?= etuIcone(etuIconePourChemin($chemin)) ?>
        <span class="etu-libelle"><?= e($libelle) ?></span>
        <?php if ($chemin === '/admin/signalements.php' && $etuNbSignalements > 0): ?><span class="etu-pastille" aria-label="<?= (int)$etuNbSignalements ?> signalement(s) ouvert(s)"><?= $etuNbSignalements > 99 ? '99+' : (int)$etuNbSignalements ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>

    <span class="etu-separateur" aria-hidden="true"></span>

    <?php if ($etuAvecMessages): ?>
    <a class="etu-lien" href="<?= e(BASE_URL) ?>/messages.php" title="Messages">
      <?= etuIcone('messages') ?>
      <span class="etu-libelle">Messages</span>
      <?php if ($etuNbMsgs > 0): ?><span class="etu-pastille"><?= $etuNbMsgs > 99 ? '99+' : (int)$etuNbMsgs ?></span><?php endif; ?>
    </a>
    <?php endif; ?>

    <span class="etu-separateur" aria-hidden="true"></span>

    <a class="etu-lien" href="<?= e(BASE_URL) ?>/supprimer_compte.php" title="Supprimer mon compte">
      <span class="etu-libelle text-danger">Supprimer mon compte</span>
    </a>

    <form method="post" action="<?= e(BASE_URL) ?>/logout.php">
      <?= csrf_field() ?>
      <button class="etu-lien etu-deconnexion" type="submit" title="Déconnexion">
        <?= etuIcone('sortie') ?><span class="etu-libelle">Déconnexion</span>
      </button>
    </form>
  </nav>
</aside>
<?php endif; ?>

<!-- ===================== Barre du haut : marque + recherche en pilules, compte à droite ===================== -->
<header class="etu-topbar">
  <a class="etu-marque" href="<?= e(BASE_URL . $etuAccueil) ?>" aria-label="NEXORA, accueil">
    <!-- Logo NEXORA : version longue (symbole + nom) ; sur petit écran, symbole seul -->
    <img class="etu-logo-long" src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-logo-inline-dark.svg" alt="NEXORA" height="18">
    <img class="etu-logo-court" src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-symbole-dark.svg" alt="" aria-hidden="true" height="26">
  </a>
  <?php if ($etuRole === 'etudiant'): ?>
  <!-- Recherche rapide : envoie vers la recherche d'offres (paramètre q de offres.php) -->
  <form class="etu-recherche" method="get" action="<?= e(BASE_URL) ?>/offres.php" role="search">
    <?= etuIcone('recherche') ?>
    <input type="search" name="q" placeholder="Rechercher une offre, une entreprise, une compétence…" maxlength="100" aria-label="Rechercher une offre">
  </form>
  <?php endif; ?>
  <?php if ($user): ?>
  <span class="etu-fil"<?= $etuRole === 'etudiant' ? '' : ' style="margin-left:auto"' ?>><strong><?= e($pageTitle) ?></strong></span>
  <?php endif; ?>
  <div class="etu-topbar-actions">
    <!-- Sélecteur de thème : l'icône ouvre une liste verticale ; le choix s'applique tout de suite (etudiant.js) -->
    <div class="etu-themes" id="etu-themes">
      <button type="button" class="etu-rond etu-themes-bouton" id="etu-themes-bouton" aria-haspopup="true" aria-expanded="false" aria-controls="etu-themes-liste" title="Changer de thème">
        <?= etuIcone('palette') ?>
      </button>
      <div class="etu-themes-panneau" id="etu-themes-liste" role="menu" aria-label="Thèmes de couleur" hidden>
        <div class="etu-themes-entete"><strong>Thèmes</strong><span><?= count(ETU_THEMES) ?> ambiances</span></div>
        <ul class="etu-themes-liste">
          <?php $themeActif = etuThemeCourant(); foreach (ETU_THEMES as $tid => [$tnom, $tdesc]): ?>
            <li>
              <button type="button" role="menuitemradio" aria-checked="<?= $tid === $themeActif ? 'true' : 'false' ?>" class="etu-theme-opt<?= $tid === $themeActif ? ' actif' : '' ?>" data-theme-id="<?= e($tid) ?>">
                <span class="etu-theme-pastilles" aria-hidden="true"><i></i><i></i><i></i></span>
                <span class="etu-theme-texte"><strong><?= e($tnom) ?></strong><small><?= e($tdesc) ?></small></span>
                <svg class="etu-theme-coche" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
              </button>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php if ($user): ?>
    <a class="etu-rond" href="<?= e(BASE_URL) ?>/notifications.php" title="Notifications">
      <?= etuIcone('notifications') ?>
      <?php if ($etuNbNotifs > 0): ?><span class="etu-point-rouge" aria-label="<?= (int)$etuNbNotifs ?> non lues"></span><?php endif; ?>
    </a>
    <a class="etu-profil-pilule" href="<?= e(BASE_URL . $etuLienProfil) ?>" title="Mon espace">
      <span class="etu-avatar" aria-hidden="true"><?= e($etuInitiales) ?></span>
      <span class="etu-profil-nom">
        <strong><?= e($etuNomAffiche) ?></strong>
        <small><?= e($etuRoleLibelle) ?></small>
      </span>
    </a>
    <?php else: ?>
    <span class="nx-acces">
      <a class="etu-lien-texte" href="<?= e(BASE_URL) ?>/offres_publiques.php">Offres</a>
      <a class="etu-lien-texte" href="<?= e(BASE_URL) ?>/login.php">Connexion</a>
      <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/register.php">Inscription</a>
    </span>
    <?php endif; ?>
  </div>
</header>
