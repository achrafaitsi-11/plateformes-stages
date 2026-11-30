<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise']);
$conversations = listerConversations((int)$user['id']);

$pageTitle = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Mes messages</h1>
<?php if (!$conversations): ?>
  <div class="alert alert-light border">Aucune conversation : elles apparaissent dès qu'une candidature existe.</div>
<?php else: ?>
  <div class="list-group">
    <?php foreach ($conversations as $c):
      $autre = $user['role'] === 'etudiant' ? $c['raison_sociale'] : $c['prenom'] . ' ' . $c['nom']; ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
         href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$c['id'] ?>">
        <span><strong><?= e($c['offre_titre']) ?></strong><br><small class="text-muted"><?= e($autre) ?></small></span>
        <?php if ((int)$c['non_lus'] > 0): ?><span class="badge bg-danger"><?= (int)$c['non_lus'] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
