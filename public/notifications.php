<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise', 'pedago', 'admin']);

// Les notifications non lues restent mises en évidence sur cette page, mais sont marquées comme lues
// dès l'ouverture : la pastille rouge de la barre du haut disparaît quand on quitte la page.
// (Marquer AVANT le header : il affiche le compteur à jour.)
$notifications = listerNotifications((int)$user['id']);
$nonLues = nombreNotificationsNonLues((int)$user['id']);
if ($nonLues > 0) {
    marquerToutesNotificationsLues((int)$user['id']);
}

$pageTitle = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Notifications <?php if ($nonLues > 0): ?><span class="badge bg-danger"><?= (int)$nonLues ?> <?= $nonLues > 1 ? 'nouvelles' : 'nouvelle' ?></span><?php endif; ?></h1>
</div>

<?php if (!$notifications): ?>
  <div class="alert alert-light border">Aucune notification pour le moment.</div>
<?php else: ?>
  <div class="list-group">
    <?php foreach ($notifications as $n): ?>
      <?php
        $libelle = NOTIFICATION_TYPES[$n['type']] ?? $n['type'];
        $date = (new DateTime($n['created_at']))->format('d/m/Y H:i');
        $href = BASE_URL . '/notification_ouvrir.php?id=' . (int)$n['id'];
      ?>
      <a class="list-group-item list-group-item-action <?= $n['lue'] ? '' : 'list-group-item-primary' ?>" href="<?= e($href) ?>">
        <div class="d-flex justify-content-between">
          <span><span class="badge bg-secondary me-2"><?= e($libelle) ?></span><?= e($n['message']) ?></span>
          <small class="text-muted ms-3 text-nowrap"><?= e($date) ?></small>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
