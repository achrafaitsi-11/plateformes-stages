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
        'notifications' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'messages'      => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'sortie'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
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
        'index.php' => 'accueil', 'offres.php' => 'offres', 'candidatures.php' => 'candidatures',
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
<!-- ===================== Barre latérale (s'ouvre au survol) ===================== -->
<aside class="etu-sidebar" aria-label="Menu de l'espace étudiant">
  <a class="etu-logo" href="<?= e(BASE_URL) ?>/etudiant/index.php">
    <span class="etu-logo-marque" aria-hidden="true">S</span>
    <span class="etu-libelle"><strong>Stages</strong><small>Espace étudiant</small></span>
  </a>

  <nav class="etu-sidebar-nav">
    <p class="etu-section etu-libelle">Navigation</p>
    <?php foreach (menuPourRole('etudiant') as [$libelle, $chemin]): ?>
      <a class="etu-lien" href="<?= e(BASE_URL . $chemin) ?>">
        <?= etuIcone(etuIconePourChemin($chemin)) ?>
        <span class="etu-libelle"><?= e($libelle) ?></span>
      </a>
    <?php endforeach; ?>

    <p class="etu-section etu-libelle">Échanges</p>
    <a class="etu-lien" href="<?= e(BASE_URL) ?>/notifications.php">
      <?= etuIcone('notifications') ?>
      <span class="etu-libelle">Notifications</span>
      <?php if ($etuNbNotifs > 0): ?><span class="etu-pastille"><?= $etuNbNotifs > 99 ? '99+' : (int)$etuNbNotifs ?></span><?php endif; ?>
    </a>
    <a class="etu-lien" href="<?= e(BASE_URL) ?>/messages.php">
      <?= etuIcone('messages') ?>
      <span class="etu-libelle">Messages</span>
      <?php if ($etuNbMsgs > 0): ?><span class="etu-pastille"><?= $etuNbMsgs > 99 ? '99+' : (int)$etuNbMsgs ?></span><?php endif; ?>
    </a>
  </nav>

  <div class="etu-sidebar-pied">
    <div class="etu-moi">
      <span class="etu-avatar" aria-hidden="true"><?= e($etuInitiales) ?></span>
      <span class="etu-libelle">
        <strong><?= e(trim($etuIdentite['prenom'] . ' ' . $etuIdentite['nom'])) ?: 'Étudiant' ?></strong>
        <small><?= e($user['email']) ?></small>
      </span>
    </div>
    <form method="post" action="<?= e(BASE_URL) ?>/logout.php">
      <?= csrf_field() ?>
      <button class="etu-lien etu-deconnexion" type="submit">
        <?= etuIcone('sortie') ?><span class="etu-libelle">Déconnexion</span>
      </button>
    </form>
  </div>
</aside>

<!-- ===================== Barre du haut ===================== -->
<header class="etu-topbar">
  <div class="etu-fil">
    <span>Espace étudiant</span>
    <span aria-hidden="true">/</span>
    <strong><?= e($pageTitle) ?></strong>
  </div>
  <!-- Recherche rapide : envoie vers la recherche d'offres (paramètre q de offres.php) -->
  <form class="etu-recherche" method="get" action="<?= e(BASE_URL) ?>/offres.php" role="search">
    <?= etuIcone('recherche') ?>
    <input type="search" name="q" placeholder="Rechercher une offre, une entreprise…" maxlength="100" aria-label="Rechercher une offre">
  </form>
  <div class="etu-topbar-actions">
    <a class="etu-rond" href="<?= e(BASE_URL) ?>/notifications.php" title="Notifications">
      <?= etuIcone('notifications') ?>
      <?php if ($etuNbNotifs > 0): ?><span class="etu-point-rouge" aria-label="<?= (int)$etuNbNotifs ?> non lues"></span><?php endif; ?>
    </a>
    <a class="etu-avatar" href="<?= e(BASE_URL) ?>/etudiant/profil.php" title="Mon profil"><?= e($etuInitiales) ?></a>
  </div>
</header>
