<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise', 'pedago']);
$uid = (int)$user['id'];

// Deux sortes de fils : ?c=ID (candidature, étudiant ↔ entreprise) ou ?s=ID&avec=USER (stage, avec le resp. péda).
$stageId = filter_input(INPUT_GET, 's', FILTER_VALIDATE_INT);
if ($stageId) {
    $st = exigerTrouve(stageConversation($stageId), 'Conversation introuvable.');
    $possibles = interlocuteursStage($st, $user);
    $avec = (int)filter_input(INPUT_GET, 'avec', FILTER_VALIDATE_INT);
    autoriser(isset($possibles[$avec]));
    $ici = '/conversation.php?s=' . (int)$st['id'] . '&avec=' . $avec;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (envoyerMessageStage($st, $uid, $avec, (string)($_POST['contenu'] ?? ''))) {
            flash('success', 'Message envoyé.');
        } else {
            flash('danger', 'Message vide ou trop long (' . MESSAGE_MAX_CARACTERES . ' caractères maximum).');
        }
        redirect($ici);
    }
    marquerMessagesStageLus((int)$st['id'], $uid, $avec);
    $messages = listerMessagesStage((int)$st['id'], $uid, $avec);
    $autre = nomInterlocuteur($avec);
    $titreFil = 'Stage : ' . ($st['sujet'] ?: $st['offre_titre']);
} else {
    autoriser($user['role'] !== 'pedago');   // le resp. péda n'a pas accès aux échanges de candidature
    $id = filter_input(INPUT_GET, 'c', FILTER_VALIDATE_INT);
    $conv = $id ? candidatureConversation($id) : null;
    $conv = exigerTrouve($conv, 'Conversation introuvable.');
    autoriser(interlocuteur($conv, $uid) !== null);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (envoyerMessage($conv, $uid, (string)($_POST['contenu'] ?? ''))) {
            flash('success', 'Message envoyé.');
        } else {
            flash('danger', 'Message vide ou trop long (' . MESSAGE_MAX_CARACTERES . ' caractères maximum).');
        }
        redirect('/conversation.php?c=' . (int)$conv['id']);
    }

    marquerMessagesLus((int)$conv['id'], $uid);
    $messages = listerMessages((int)$conv['id']);
    $autre = $user['role'] === 'etudiant' ? $conv['raison_sociale'] : $conv['prenom'] . ' ' . $conv['nom'];
    $titreFil = $conv['offre_titre'];
}

$pageTitle = 'Conversation';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($user['role'] === 'etudiant'): ?>
  <!-- Fil de discussion de l'espace étudiant : bulles, jours, zone de saisie arrondie -->
  <?php $ini = mb_strtoupper(mb_substr((string)$autre, 0, 2)); ?>
  <section class="etu-chat">
    <header class="etu-chat-tete">
      <a class="etu-rond-mini" href="<?= e(BASE_URL) ?>/messages.php" title="Retour aux messages" aria-label="Retour aux messages">&lsaquo;</a>
      <span class="etu-avatar-mini etu-avatar-grand"><?= e($ini) ?></span>
      <div class="etu-chat-titre"><strong><?= e($autre) ?></strong><span><?= e($titreFil) ?></span></div>
    </header>

    <div class="etu-chat-fil" id="etu-fil">
      <?php if (!$messages): ?>
        <p class="etu-chat-vide">Aucun message pour le moment : écris le premier.</p>
      <?php endif; ?>
      <?php $jourPrec = ''; foreach ($messages as $m):
        $moi = (int)$m['expediteur_id'] === $uid;
        $dt = new DateTime($m['created_at']);
        $jour = $dt->format('d/m/Y');
        if ($jour !== $jourPrec): $jourPrec = $jour; ?>
          <div class="etu-chat-jour"><span><?= $jour === date('d/m/Y') ? "Aujourd'hui" : e($jour) ?></span></div>
        <?php endif; ?>
        <div class="etu-bulle-ligne <?= $moi ? 'moi' : 'autre' ?>">
          <div class="etu-bulle">
            <div class="texte-prewrap"><?= e($m['contenu']) ?></div>
            <small><?= e($dt->format('H:i')) ?></small>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <form class="etu-chat-saisie" method="post" id="etu-form-msg">
      <?= csrf_field() ?>
      <textarea name="contenu" id="etu-saisie" rows="1" maxlength="<?= MESSAGE_MAX_CARACTERES ?>" required
                placeholder="Écris ton message…  (Entrée pour envoyer, Maj + Entrée pour un retour à la ligne)"></textarea>
      <span class="etu-chat-compteur" id="etu-compteur" data-max="<?= MESSAGE_MAX_CARACTERES ?>"></span>
      <button class="etu-envoyer" type="submit" title="Envoyer" aria-label="Envoyer">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/></svg>
      </button>
    </form>
  </section>
<?php else: ?>
<p><a href="<?= e(BASE_URL) ?>/messages.php">&larr; Mes messages</a></p>
<h1 class="h4 mb-0"><?= e($titreFil) ?></h1>
<p class="text-muted">Avec <?= e($autre) ?></p>

<div class="border rounded p-3 mb-3 bg-light">
  <?php if (!$messages): ?>
    <p class="text-muted mb-0">Aucun message pour le moment.</p>
  <?php endif; ?>
  <?php foreach ($messages as $m): $moi = (int)$m['expediteur_id'] === $uid; ?>
    <div class="d-flex <?= $moi ? 'justify-content-end' : 'justify-content-start' ?> mb-2">
      <div class="p-2 rounded bulle-message <?= $moi ? 'bg-primary text-white' : 'bg-white border' ?>">
        <div class="texte-prewrap"><?= e($m['contenu']) ?></div>
        <small class="<?= $moi ? 'text-white-50' : 'text-muted' ?>"><?= e((new DateTime($m['created_at']))->format('d/m/Y H:i')) ?></small>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<form method="post">
  <?= csrf_field() ?>
  <textarea class="form-control mb-2" name="contenu" rows="3" maxlength="<?= MESSAGE_MAX_CARACTERES ?>" required placeholder="Votre message…"></textarea>
  <button class="btn btn-primary" type="submit">Envoyer</button>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
