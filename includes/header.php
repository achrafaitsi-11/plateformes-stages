<?php
/** Variables attendues avant l'include : $pageTitle (string). Facultatif : $classeBody (classe(s) CSS en plus sur <body>). */
$pageTitle = $pageTitle ?? 'NEXORA';
$user = currentUser();
// Thème NEXORA (ex-thème « glace » de M4) : un seul style pour tous les rôles et pour les visiteurs.
// Les connectés ont la barre latérale + la barre du haut ; les visiteurs n'ont que la barre du haut.
require_once __DIR__ . '/etu_themes.php';   // liste des thèmes de couleur + thème choisi (cookie)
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
  <link href="https://cdn.jsdelivr.net/npm/@fontsource-variable/plus-jakarta-sans@5/index.css" rel="stylesheet">
  <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
</head>
<body class="theme-etu<?= $user ? '' : ' nx-public' ?><?= ($classeBody ?? '') !== '' ? ' ' . e($classeBody) : '' ?>" data-bs-theme="dark" data-etu-theme="<?= e(etuThemeCourant()) ?>">
<?php
// Barre latérale + barre du haut (M4, généralisées à tous les rôles).
// Exécutée dans une fonction : ses variables restent locales et ne peuvent plus écraser celles de la page
// (bug corrigé : $q, le mot-clé de offres.php, était remplacé par une requête SQL).
(function ($user, $pageTitle) { require __DIR__ . '/etu_layout.php'; })($user, $pageTitle ?? '');
?>
<main class="etu-main">
<?php foreach (getFlashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
