<?php
/** Variables attendues avant l'include : $pageTitle (string). */
$pageTitle = $pageTitle ?? 'NEXORA';
$user = currentUser();
// Thème « glace » de l'espace étudiant (M4) : chargé seulement pour le rôle étudiant,
// les autres rôles gardent l'apparence commune.
$themeEtudiant = $user && $user['role'] === 'etudiant';
if ($themeEtudiant) {
    require_once __DIR__ . '/etu_themes.php';   // liste des thèmes de couleur + thème choisi (cookie)
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> · NEXORA</title>
  <!-- Identité NEXORA : icônes de l'onglet et de l'écran d'accueil du téléphone -->
  <link rel="icon" type="image/svg+xml" href="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-icone.svg">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(BASE_URL) ?>/assets/img/nexora/favicon-32.png">
  <link rel="apple-touch-icon" href="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-icone-512.png">
  <meta name="theme-color" content="#0E1424">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
  <?php if ($themeEtudiant): ?>
  <link href="https://cdn.jsdelivr.net/npm/@fontsource-variable/plus-jakarta-sans@5/index.css" rel="stylesheet">
  <link href="<?= e(BASE_URL) ?>/assets/css/etudiant.css" rel="stylesheet">
  <?php endif; ?>
</head>
<body<?= $themeEtudiant ? ' class="theme-etu" data-bs-theme="dark" data-etu-theme="' . e(etuThemeCourant()) . '"' : '' ?>>
<?php if ($themeEtudiant): ?>
  <?php
  // Barre latérale + barre du haut de l'espace étudiant (M4).
  // Exécutée dans une fonction : ses variables restent locales et ne peuvent plus écraser celles de la page
  // (bug corrigé : $q, le mot-clé de offres.php, était remplacé par une requête SQL).
  (function ($user, $pageTitle) { require __DIR__ . '/etu_layout.php'; })($user, $pageTitle ?? '');
?>
<?php else: ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="<?= e(BASE_URL) ?>/index.php" aria-label="NEXORA, accueil">
      <img src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-logo-inline-dark.svg" alt="NEXORA" height="22" style="display:block">
    </a>
    <ul class="navbar-nav me-auto">
      <?php if ($user): foreach (menuPourRole($user['role']) as [$libelle, $chemin]): ?>
        <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL . $chemin) ?>"><?= e($libelle) ?></a></li>
      <?php endforeach; endif; ?>
    </ul>
    <ul class="navbar-nav ms-auto">
      <?php if ($user): ?>
        <?php $nbNotifs = nombreNotificationsNonLues((int)$user['id']); ?>
        <li class="nav-item">
          <a class="nav-link" href="<?= e(BASE_URL) ?>/notifications.php" title="Notifications">
            &#128276;<?php if ($nbNotifs > 0): ?> <span class="badge bg-danger"><?= $nbNotifs > 99 ? '99+' : (int)$nbNotifs ?></span><?php endif; ?>
          </a>
        </li>
        <?php if (in_array($user['role'], ['etudiant', 'entreprise'], true)): $nbMsgs = nombreMessagesNonLus((int)$user['id']); ?>
        <li class="nav-item">
          <a class="nav-link" href="<?= e(BASE_URL) ?>/messages.php">Messages<?php if ($nbMsgs > 0): ?> <span class="badge bg-danger"><?= $nbMsgs > 99 ? '99+' : (int)$nbMsgs ?></span><?php endif; ?></a>
        </li>
        <?php endif; ?>
        <li class="nav-item"><span class="nav-link"><?= e($user['email']) ?> (<?= e($user['role']) ?>)</span></li>
        <li class="nav-item">
          <form method="post" action="<?= e(BASE_URL) ?>/logout.php" class="d-inline">
            <?= csrf_field() ?>
            <button class="btn btn-link nav-link" type="submit">Déconnexion</button>
          </form>
        </li>
      <?php else: ?>
        <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL) ?>/login.php">Connexion</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= e(BASE_URL) ?>/register.php">Inscription</a></li>
      <?php endif; ?>
    </ul>
  </div>
</nav>
<?php endif; ?>
<main class="<?= $themeEtudiant ? 'etu-main' : 'container my-4' ?>">
<?php foreach (getFlashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
