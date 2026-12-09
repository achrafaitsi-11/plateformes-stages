<?php
require __DIR__ . '/../includes/bootstrap.php';
$pageTitle = 'Accueil';
require __DIR__ . '/../includes/header.php';
?>
<div class="p-5 mb-4 bg-light rounded-3">
  <img src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-logo-inline-light.svg" alt="NEXORA" height="34" class="mb-3 d-block">
  <h1 class="display-6">Plateforme de gestion des offres de stages</h1>
  <p class="text-muted mb-2">Your next opportunity starts here.</p>
  <p class="lead">Les entreprises publient, les étudiants postulent, les responsables pédagogiques suivent.</p>
  <p class="text-muted">Page d'accueil provisoire : M5 la remplace par les pages publiques (offres récentes, chiffres clés).</p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
