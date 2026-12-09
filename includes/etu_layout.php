<?php
/**
 * Mise en page de l'espace étudiant (M4) : barre latérale + barre du haut.
 * ---------------------------------------------------------------------------
 * Inclus par includes/header.php à la place de la barre de menu commune,
 * uniquement quand l'utilisateur connecté est un étudiant.
 *
 *  - Barre latérale à gauche : fine (icônes seules), elle s'élargit au survol
 *    pour afficher les libellés. Sur téléphone elle devient une barre en bas.
 *  - Barre du haut : fil d'Ariane, recherche d'offres, notifications, avatar.
 * Les entrées du menu viennent de menuPourRole('etudiant') (helpers.php, M1) :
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
        'recherche'     => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'page'          => '<circle cx="12" cy="12" r="9"/>',
    ];
    return '<svg class="etu-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . ($traces[$nom] ?? $traces['page']) . '</svg>';
}

/** Associe une page du menu à son icône. */
function etuIconePourChemin(string $chemin): string
{
    $correspondances = [
        'index.php' => 'accueil', 'statistiques.php' => 'stats', 'offres.php' => 'offres', 'candidatures.php' => 'candidatures',
        'favoris.php' => 'favoris', 'mon_stage.php' => 'stage', 'profil.php' => 'profil', 'cv.php' => 'cv',
    ];
    return $correspondances[basename($chemin)] ?? 'page';
}

// Prénom, nom et initiales pour l'avatar (une seule petite requête).
$etuIdentite = ['prenom' => '', 'nom' => ''];
$etuProfilId = currentProfileId('etudiants');
if ($etuProfilId !== null) {
    $q = getPdo()->prepare('SELECT prenom, nom FROM etudiants WHERE id = ?');
    $q->execute([$etuProfilId]);
    $etuIdentite = $q->fetch() ?: $etuIdentite;
}
$etuInitiales = mb_strtoupper(mb_substr((string)$etuIdentite['prenom'], 0, 1) . mb_substr((string)$etuIdentite['nom'], 0, 1)) ?: 'E';
$etuNbNotifs  = nombreNotificationsNonLues((int)$user['id']);
$etuNbMsgs    = nombreMessagesNonLus((int)$user['id']);
?>
<!-- ===================== Barre latérale flottante (isolée, s'ouvre au survol) ===================== -->
<aside class="etu-sidebar" aria-label="Menu de l'espace étudiant">
  <nav class="etu-sidebar-nav">
    <?php foreach (menuPourRole('etudiant') as [$libelle, $chemin]): ?>
      <a class="etu-lien" href="<?= e(BASE_URL . $chemin) ?>" title="<?= e($libelle) ?>">
        <?= etuIcone(etuIconePourChemin($chemin)) ?>
        <span class="etu-libelle"><?= e($libelle) ?></span>
      </a>
    <?php endforeach; ?>

    <span class="etu-separateur" aria-hidden="true"></span>

    <a class="etu-lien" href="<?= e(BASE_URL) ?>/notifications.php" title="Notifications">
      <?= etuIcone('notifications') ?>
      <span class="etu-libelle">Notifications</span>
      <?php if ($etuNbNotifs > 0): ?><span class="etu-pastille"><?= $etuNbNotifs > 99 ? '99+' : (int)$etuNbNotifs ?></span><?php endif; ?>
    </a>
    <a class="etu-lien" href="<?= e(BASE_URL) ?>/messages.php" title="Messages">
      <?= etuIcone('messages') ?>
      <span class="etu-libelle">Messages</span>
      <?php if ($etuNbMsgs > 0): ?><span class="etu-pastille"><?= $etuNbMsgs > 99 ? '99+' : (int)$etuNbMsgs ?></span><?php endif; ?>
    </a>

    <span class="etu-separateur" aria-hidden="true"></span>

    <form method="post" action="<?= e(BASE_URL) ?>/logout.php">
      <?= csrf_field() ?>
      <button class="etu-lien etu-deconnexion" type="submit" title="Déconnexion">
        <?= etuIcone('sortie') ?><span class="etu-libelle">Déconnexion</span>
      </button>
    </form>
  </nav>
</aside>

<!-- ===================== Barre du haut : marque + recherche en pilules, compte à droite ===================== -->
<header class="etu-topbar">
  <a class="etu-marque" href="<?= e(BASE_URL) ?>/etudiant/index.php" aria-label="NEXORA, tableau de bord">
    <!-- Logo NEXORA : version longue (symbole + nom) ; sur petit écran, symbole seul -->
    <img class="etu-logo-long" src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-logo-inline-dark.svg" alt="NEXORA" height="18">
    <img class="etu-logo-court" src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-symbole-dark.svg" alt="" aria-hidden="true" height="26">
  </a>
  <!-- Recherche rapide : envoie vers la recherche d'offres (paramètre q de offres.php) -->
  <form class="etu-recherche" method="get" action="<?= e(BASE_URL) ?>/offres.php" role="search">
    <?= etuIcone('recherche') ?>
    <input type="search" name="q" placeholder="Rechercher une offre, une entreprise, une compétence…" maxlength="100" aria-label="Rechercher une offre">
  </form>
  <span class="etu-fil"><strong><?= e($pageTitle) ?></strong></span>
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
    <a class="etu-rond" href="<?= e(BASE_URL) ?>/notifications.php" title="Notifications">
      <?= etuIcone('notifications') ?>
      <?php if ($etuNbNotifs > 0): ?><span class="etu-point-rouge" aria-label="<?= (int)$etuNbNotifs ?> non lues"></span><?php endif; ?>
    </a>
    <a class="etu-profil-pilule" href="<?= e(BASE_URL) ?>/etudiant/profil.php" title="Mon profil">
      <span class="etu-avatar" aria-hidden="true"><?= e($etuInitiales) ?></span>
      <span class="etu-profil-nom">
        <strong><?= e(trim($etuIdentite['prenom'] . ' ' . $etuIdentite['nom'])) ?: 'Étudiant' ?></strong>
        <small>Étudiant</small>
      </span>
    </a>
  </div>
</header>
