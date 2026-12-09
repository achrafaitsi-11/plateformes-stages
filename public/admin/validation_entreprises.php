<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $entrepriseId = postEntier('entreprise_id');
    $action = postTexte('action', 20);
    $motif = postTexte('motif_rejet', 500);

    if ($entrepriseId !== null && in_array($action, ['valider', 'rejeter', 'suspendre'], true)) {
        $stmt = $pdo->prepare(
            'SELECT e.id, e.user_id, e.raison_sociale, u.email, u.statut
             FROM entreprises e JOIN users u ON u.id = e.user_id
             WHERE e.id = ?'
        );
        $stmt->execute([$entrepriseId]);
        $ent = $stmt->fetch();

        if ($ent) {
            if ($action === 'valider') {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE entreprises SET statut_validation = 'validee', motif_rejet = NULL, valide_par = ?, valide_le = NOW() WHERE id = ?")
                    ->execute([$admin['id'], $entrepriseId]);
                $nouveauUserStatut = $ent['statut'] === 'non_verifie' ? 'non_verifie' : 'actif';
                $pdo->prepare('UPDATE users SET statut = ? WHERE id = ?')
                    ->execute([$nouveauUserStatut, $ent['user_id']]);
                $pdo->commit();

                notify((int)$ent['user_id'], 'entreprise_validee', 'Votre compte entreprise a été validé par l\'administration.', '/entreprise/index.php');
                envoyerMail(
                    $ent['email'],
                    'Compte entreprise validé',
                    "Bonjour,\n\nVotre entreprise ({$ent['raison_sociale']}) a été validée. Vous pouvez désormais publier des offres de stage."
                );
                journaliser('entreprise_validee', 'entreprise_id=' . $entrepriseId);
                flash('success', 'Entreprise « ' . $ent['raison_sociale'] . ' » validée.');
            } elseif ($action === 'rejeter') {
                if ($motif === '') {
                    flash('danger', 'Veuillez indiquer un motif de rejet.');
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE entreprises SET statut_validation = 'rejetee', motif_rejet = ?, valide_par = ?, valide_le = NOW() WHERE id = ?")
                        ->execute([$motif, $admin['id'], $entrepriseId]);
                    $pdo->prepare("UPDATE users SET statut = 'rejete' WHERE id = ?")
                        ->execute([$ent['user_id']]);
                    $pdo->commit();

                    notify((int)$ent['user_id'], 'entreprise_rejetee', 'Votre demande d\'inscription entreprise a été rejetée : ' . $motif, '/index.php');
                    envoyerMail(
                        $ent['email'],
                        'Compte entreprise refusé',
                        "Bonjour,\n\nVotre demande pour {$ent['raison_sociale']} n'a pas été retenue.\nMotif : $motif"
                    );
                    journaliser('entreprise_rejetee', 'entreprise_id=' . $entrepriseId . ',motif=' . $motif);
                    flash('warning', 'Entreprise « ' . $ent['raison_sociale'] . ' » rejetée.');
                }
            } elseif ($action === 'suspendre') {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE entreprises SET statut_validation = 'suspendue', motif_rejet = ? WHERE id = ?")
                    ->execute([$motif !== '' ? $motif : 'Suspendue par l\'administration.', $entrepriseId]);
                $pdo->prepare("UPDATE users SET statut = 'suspendu' WHERE id = ?")
                    ->execute([$ent['user_id']]);
                $pdo->commit();

                journaliser('entreprise_suspendue', 'entreprise_id=' . $entrepriseId);
                flash('warning', 'Entreprise « ' . $ent['raison_sociale'] . ' » suspendue.');
            }
        }
    }
    $retour = postTexte('retour', 200);
    redirect($retour !== '' && str_starts_with($retour, '/admin/') ? $retour : '/admin/validation_entreprises.php');
}

$statutFiltre = (string)($_GET['statut'] ?? 'en_attente');
if (!in_array($statutFiltre, ['en_attente', 'validee', 'rejetee', 'suspendue', 'tous'], true)) {
    $statutFiltre = 'en_attente';
}
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($statutFiltre !== 'tous') {
    $where[] = 'e.statut_validation = ?';
    $params[] = $statutFiltre;
}
if ($q !== '') {
    $where[] = '(e.raison_sociale LIKE ? OR e.ice LIKE ? OR e.rc LIKE ? OR e.ville LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM entreprises e JOIN users u ON u.id = e.user_id $sqlWhere");
$countStmt->execute($params);
$p = paginer((int)$countStmt->fetchColumn(), 10);

$stmt = $pdo->prepare(
    "SELECT e.*, u.email, u.statut AS user_statut, u.email_verifie_at
     FROM entreprises e
     JOIN users u ON u.id = e.user_id
     $sqlWhere
     ORDER BY e.created_at DESC
     LIMIT {$p['parPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$entreprises = $stmt->fetchAll();

$badges = [
    'en_attente' => 'warning text-dark',
    'validee' => 'success',
    'rejetee' => 'danger',
    'suspendue' => 'secondary',
];

$pageTitle = 'Validation des entreprises';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Validation des entreprises</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<form class="row g-2 mb-4" method="get">
  <div class="col-md-3">
    <select class="form-select" name="statut">
      <option value="en_attente" <?= $statutFiltre === 'en_attente' ? 'selected' : '' ?>>En attente</option>
      <option value="validee" <?= $statutFiltre === 'validee' ? 'selected' : '' ?>>Validées</option>
      <option value="rejetee" <?= $statutFiltre === 'rejetee' ? 'selected' : '' ?>>Rejetées</option>
      <option value="suspendue" <?= $statutFiltre === 'suspendue' ? 'selected' : '' ?>>Suspendues</option>
      <option value="tous" <?= $statutFiltre === 'tous' ? 'selected' : '' ?>>Toutes</option>
    </select>
  </div>
  <div class="col-md-5">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher par nom, ICE, RC, ville ou email...">
  </div>
  <div class="col-md-2">
    <button class="btn btn-primary w-100" type="submit">Filtrer</button>
  </div>
</form>

<?php if ($entreprises === []): ?>
  <div class="alert alert-info">Aucune entreprise trouvée pour ce filtre.</div>
<?php else: ?>
  <?php foreach ($entreprises as $ent): ?>
    <div class="card mb-3">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
          <div>
            <h2 class="h5 mb-1"><?= e($ent['raison_sociale']) ?></h2>
            <div class="small text-muted">
              <?= e($ent['secteur'] ?? '') ?> · <?= e($ent['forme_juridique'] ?? '') ?> · <?= e($ent['ville'] ?? '') ?>
            </div>
          </div>
          <div class="text-end">
            <span class="badge bg-<?= e($badges[$ent['statut_validation']] ?? 'secondary') ?>"><?= e($ent['statut_validation']) ?></span>
            <?php if ($ent['email_verifie_at'] === null): ?>
              <span class="badge bg-light text-dark border">Email non vérifié</span>
            <?php else: ?>
              <span class="badge bg-light text-success border">Email vérifié</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="row small g-2 mb-3">
          <div class="col-md-4"><strong>ICE :</strong> <code><?= e($ent['ice']) ?></code></div>
          <div class="col-md-4"><strong>RC :</strong> <code><?= e($ent['rc']) ?></code></div>
          <div class="col-md-4"><strong>Email pro :</strong> <?= e($ent['email']) ?></div>
          <div class="col-md-4"><strong>Site web :</strong> <?= e($ent['site_web'] ?? '—') ?></div>
          <div class="col-md-4"><strong>Téléphone :</strong> <?= e($ent['telephone'] ?? '—') ?></div>
          <div class="col-md-4">
            <strong>Représentant :</strong>
            <?= e(trim(($ent['rep_prenom'] ?? '') . ' ' . ($ent['rep_nom'] ?? ''))) ?>
            (<?= e($ent['rep_fonction'] ?? '') ?>)
          </div>
        </div>

        <?php if (!empty($ent['description'])): ?>
          <p class="small text-muted mb-3"><?= e(mb_strimwidth((string)$ent['description'], 0, 260, '...')) ?></p>
        <?php endif; ?>

        <?php if (!empty($ent['motif_rejet'])): ?>
          <div class="alert alert-warning py-2 small mb-3">
            <strong>Motif :</strong> <?= e($ent['motif_rejet']) ?>
          </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 align-items-center">
          <?php if (!empty($ent['justificatif'])): ?>
            <a class="btn btn-outline-dark btn-sm" target="_blank" href="<?= e(BASE_URL) ?>/download.php?t=justificatif&id=<?= (int)$ent['id'] ?>">
              Voir le justificatif (PDF)
            </a>
          <?php endif; ?>

          <?php if ($ent['statut_validation'] !== 'validee'): ?>
            <form method="post" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="entreprise_id" value="<?= (int)$ent['id'] ?>">
              <input type="hidden" name="action" value="valider">
              <input type="hidden" name="retour" value="<?= e('/admin/validation_entreprises.php?statut=' . urlencode($statutFiltre)) ?>">
              <button class="btn btn-success btn-sm" type="submit">Valider l'entreprise</button>
            </form>
          <?php endif; ?>

          <?php if ($ent['statut_validation'] === 'en_attente'): ?>
            <form method="post" class="d-flex gap-2 align-items-center flex-grow-1">
              <?= csrf_field() ?>
              <input type="hidden" name="entreprise_id" value="<?= (int)$ent['id'] ?>">
              <input type="hidden" name="action" value="rejeter">
              <input type="hidden" name="retour" value="<?= e('/admin/validation_entreprises.php?statut=' . urlencode($statutFiltre)) ?>">
              <input class="form-control form-control-sm" type="text" name="motif_rejet" placeholder="Motif de rejet (obligatoire pour rejeter)" required>
              <button class="btn btn-outline-danger btn-sm text-nowrap" type="submit">Rejeter</button>
            </form>
          <?php elseif ($ent['statut_validation'] === 'validee'): ?>
            <form method="post" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="entreprise_id" value="<?= (int)$ent['id'] ?>">
              <input type="hidden" name="action" value="suspendre">
              <input type="hidden" name="retour" value="<?= e('/admin/validation_entreprises.php?statut=' . urlencode($statutFiltre)) ?>">
              <button class="btn btn-outline-secondary btn-sm" type="submit">Suspendre</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  <?php afficherPagination($p); ?>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
