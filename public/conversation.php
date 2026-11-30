<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = requireRole(['etudiant', 'entreprise']);
$uid = (int)$user['id'];

$id = filter_input(INPUT_GET, 'c', FILTER_VALIDATE_INT);
$conv = $id ? candidatureConversation($id) : null;
if (!$conv) {
    http_response_code(404);
    exit('Conversation introuvable.');
}
if (interlocuteur($conv, $uid) === null) {
    http_response_code(403);
    exit('Accès interdit.');
}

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

$pageTitle = 'Conversation';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>/messages.php">&larr; Mes messages</a></p>
<h1 class="h4 mb-0"><?= e($conv['offre_titre']) ?></h1>
<p class="text-muted">Avec <?= e($autre) ?></p>

<div class="border rounded p-3 mb-3 bg-light">
  <?php if (!$messages): ?>
    <p class="text-muted mb-0">Aucun message pour le moment.</p>
  <?php endif; ?>
  <?php foreach ($messages as $m): $moi = (int)$m['expediteur_id'] === $uid; ?>
    <div class="d-flex <?= $moi ? 'justify-content-end' : 'justify-content-start' ?> mb-2">
      <div class="p-2 rounded <?= $moi ? 'bg-primary text-white' : 'bg-white border' ?>" style="max-width:75%">
        <div style="white-space:pre-wrap"><?= e($m['contenu']) ?></div>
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
<?php require __DIR__ . '/../includes/footer.php'; ?>
