<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise', 'pedago']);
$conversations = $user['role'] === 'pedago' ? [] : listerConversations((int)$user['id']);
$filsStage = listerConversationsStage((int)$user['id']);

$pageTitle = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($user['role'] === 'etudiant'): ?>
  <!-- Messagerie de l'espace étudiant : une carte par conversation (avatar, offre, entreprise, aperçu) -->
  <div class="etu-msg-tete">
    <div><h1 class="h3 mb-1">Mes messages</h1><p class="text-muted mb-0">Tes échanges avec les entreprises, par candidature.</p></div>
    <span class="etu-etiquette"><?= count($conversations) ?> conversation<?= count($conversations) > 1 ? 's' : '' ?></span>
  </div>
  <?php if (!$conversations): ?>
    <div class="etu-msg-vide">
      <strong>Aucune conversation pour le moment</strong>
      <span>Elles apparaissent dès qu'une candidature existe.</span>
      <a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>/offres.php">Chercher des offres</a>
    </div>
  <?php else: ?>
    <div class="etu-conversations">
      <?php foreach ($conversations as $c):
        $ini = mb_strtoupper(mb_substr((string)$c['raison_sociale'], 0, 2));
        $nonLus = (int)$c['non_lus']; ?>
        <a class="etu-conv <?= $nonLus > 0 ? 'non-lu' : '' ?>" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$c['id'] ?>">
          <span class="etu-avatar-mini etu-avatar-grand"><?= e($ini) ?></span>
          <span class="etu-conv-corps">
            <strong><?= e($c['offre_titre']) ?></strong>
            <span><?= e($c['raison_sociale']) ?></span>
          </span>
          <span class="etu-conv-meta">
            <?php if ($c['dernier']): ?><small><?= e((new DateTime($c['dernier']))->format('d/m H:i')) ?></small><?php else: ?><small>Pas de message</small><?php endif; ?>
            <?php if ($nonLus > 0): ?><b class="etu-conv-nb"><?= $nonLus ?></b><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($filsStage): ?>
    <h2 class="h5 mt-4 mb-2">Suivi de stage</h2>
    <div class="etu-conversations">
      <?php foreach ($filsStage as $f):
        $ini = mb_strtoupper(mb_substr((string)$f['nom'], 0, 2));
        $nonLus = (int)$f['non_lus']; ?>
        <a class="etu-conv <?= $nonLus > 0 ? 'non-lu' : '' ?>" href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$f['stage_id'] ?>&amp;avec=<?= (int)$f['avec'] ?>">
          <span class="etu-avatar-mini etu-avatar-grand"><?= e($ini) ?></span>
          <span class="etu-conv-corps">
            <strong><?= e($f['offre_titre']) ?></strong>
            <span><?= e($f['nom']) ?> (encadrement pédagogique)</span>
          </span>
          <span class="etu-conv-meta">
            <?php if ($f['dernier']): ?><small><?= e((new DateTime($f['dernier']))->format('d/m H:i')) ?></small><?php else: ?><small>Pas de message</small><?php endif; ?>
            <?php if ($nonLus > 0): ?><b class="etu-conv-nb"><?= $nonLus ?></b><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php else: ?>
<h1 class="h3 mb-3">Mes messages</h1>
<?php if ($user['role'] === 'pedago'): ?>
  <?php if (!$filsStage): ?>
    <div class="alert alert-light border">Aucune conversation. Pour écrire à un étudiant ou à son entreprise, ouvrez sa fiche de suivi.</div>
  <?php endif; ?>
<?php elseif (!$conversations): ?>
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
<?php if ($filsStage): ?>
  <h2 class="h5 mt-4 mb-2">Suivi de stage</h2>
  <div class="list-group">
    <?php foreach ($filsStage as $f): ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
         href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$f['stage_id'] ?>&amp;avec=<?= (int)$f['avec'] ?>">
        <span><strong><?= e($f['offre_titre']) ?></strong><br><small class="text-muted"><?= e($f['nom']) ?><?= $f['dernier'] ? '' : ' · pas de message' ?></small></span>
        <?php if ((int)$f['non_lus'] > 0): ?><span class="badge bg-danger"><?= (int)$f['non_lus'] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
