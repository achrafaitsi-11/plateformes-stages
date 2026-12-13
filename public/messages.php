<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise', 'pedago']);
$conversations = $user['role'] === 'pedago' ? [] : listerConversations((int)$user['id']);
$filsStage = listerConversationsStage((int)$user['id']);

$pageTitle = 'Messages';
require __DIR__ . '/../includes/header.php';
?>
<?php
  $estEtu = $user['role'] === 'etudiant';
  $sousTitre = $estEtu ? 'Tes échanges avec les entreprises, par candidature.'
    : ($user['role'] === 'pedago' ? 'Vos échanges de suivi de stage.' : 'Vos échanges avec les candidats, par candidature.');
  $nbConv = count($conversations) + ($user['role'] === 'pedago' ? count($filsStage) : 0);
?>
  <!-- Messagerie : une carte par conversation (avatar, offre, interlocuteur, aperçu), identique pour tous les rôles -->
  <div class="etu-msg-tete">
    <div><h1 class="h3 mb-1">Mes messages</h1><p class="text-muted mb-0"><?= e($sousTitre) ?></p></div>
    <span class="etu-etiquette"><?= $nbConv ?> conversation<?= $nbConv > 1 ? 's' : '' ?></span>
  </div>
  <?php if (!$conversations && !($user['role'] === 'pedago' && $filsStage)): ?>
    <div class="etu-msg-vide">
      <strong>Aucune conversation pour le moment</strong>
      <?php if ($user['role'] === 'pedago'): ?>
        <span>Pour écrire à un étudiant ou à son entreprise, ouvrez sa fiche de suivi.</span>
      <?php else: ?>
        <span>Elles apparaissent dès qu'une candidature existe.</span>
        <?php if ($estEtu): ?><a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>/offres.php">Chercher des offres</a><?php endif; ?>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php if ($conversations): ?>
    <div class="etu-conversations">
      <?php foreach ($conversations as $c):
        $autre = $estEtu ? $c['raison_sociale'] : $c['prenom'] . ' ' . $c['nom'];
        $ini = mb_strtoupper(mb_substr((string)$autre, 0, 2));
        $nonLus = (int)$c['non_lus']; ?>
        <a class="etu-conv <?= $nonLus > 0 ? 'non-lu' : '' ?>" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$c['id'] ?>">
          <span class="etu-avatar-mini etu-avatar-grand"><?= e($ini) ?></span>
          <span class="etu-conv-corps">
            <strong><?= e($c['offre_titre']) ?></strong>
            <span><?= e($autre) ?></span>
          </span>
          <span class="etu-conv-meta">
            <?php if ($c['dernier']): ?><small><?= e((new DateTime($c['dernier']))->format('d/m H:i')) ?></small><?php else: ?><small>Pas de message</small><?php endif; ?>
            <?php if ($nonLus > 0): ?><b class="etu-conv-nb"><?= $nonLus ?></b><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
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
            <span><?= e($f['nom']) ?><?= $estEtu ? ' (encadrement pédagogique)' : '' ?></span>
          </span>
          <span class="etu-conv-meta">
            <?php if ($f['dernier']): ?><small><?= e((new DateTime($f['dernier']))->format('d/m H:i')) ?></small><?php else: ?><small>Pas de message</small><?php endif; ?>
            <?php if ($nonLus > 0): ?><b class="etu-conv-nb"><?= $nonLus ?></b><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
