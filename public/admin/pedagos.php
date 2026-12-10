<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 30);

    if ($action === 'creer_code') {
        $jours = postEntier('jours_validite') ?? 7;
        $jours = max(1, min(90, $jours));
        $code = 'PED-' . strtoupper(bin2hex(random_bytes(4)));

        $pdo->prepare('INSERT INTO invitations_pedago (code, expire_le, cree_par) VALUES (?, DATE_ADD(NOW(), INTERVAL ? DAY), ?)')
            ->execute([$code, $jours, $admin['id']]);
        journaliser('invitation_pedago_creee', 'code=' . $code . ',jours=' . $jours);
        flash('success', 'Code d\'invitation généré : ' . $code . ' (valable ' . $jours . ' jours).');
    } elseif ($action === 'supprimer_code') {
        $invId = postEntier('invitation_id');
        if ($invId !== null) {
            $pdo->prepare('DELETE FROM invitations_pedago WHERE id = ? AND utilise = 0')->execute([$invId]);
            journaliser('invitation_pedago_supprimee', 'id=' . $invId);
            flash('info', 'Code d\'invitation supprimé.');
        }
    } elseif ($action === 'valider_pedago') {
        $userId = postEntier('user_id');
        if ($userId !== null) {
            $pdo->prepare("UPDATE users SET statut = 'actif', email_verifie_at = COALESCE(email_verifie_at, NOW()) WHERE id = ? AND role = 'pedago'")
                ->execute([$userId]);
            notify($userId, 'compte_valide', 'Votre compte responsable pédagogique a été validé.', '/pedago/index.php');
            journaliser('pedago_valide', 'user_id=' . $userId);
            flash('success', 'Compte responsable pédagogique validé.');
        }
    }
    redirect('/admin/pedagos.php');
}

$invitations = $pdo->query(
    'SELECT i.*, u.email AS createur_email, (i.expire_le <= NOW()) AS expire
     FROM invitations_pedago i
     LEFT JOIN users u ON u.id = i.cree_par
     ORDER BY i.id DESC'
)->fetchAll();

$pedagos = $pdo->query(
    "SELECT rp.*, u.email, u.statut, et.nom AS etablissement_nom
     FROM responsables_pedago rp
     JOIN users u ON u.id = rp.user_id
     LEFT JOIN etablissements et ON et.id = rp.etablissement_id
     ORDER BY rp.id DESC"
)->fetchAll();

$pageTitle = 'Responsables pédagogiques & Invitations';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Responsables pédagogiques &amp; Invitations</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card mb-4">
      <div class="card-header fw-semibold">Générer un code d'invitation</div>
      <div class="card-body">
        <form method="post" class="row g-2 align-items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="creer_code">
          <div class="col-7">
            <label class="form-label" for="jours_validite">Validité (jours)</label>
            <input class="form-control" type="number" id="jours_validite" name="jours_validite" value="7" min="1" max="90" required>
          </div>
          <div class="col-5">
            <button class="btn btn-primary w-100" type="submit">Générer</button>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header fw-semibold">Codes d'invitation</div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Code</th><th>État</th><th>Expire le</th><th></th></tr></thead>
          <tbody>
            <?php if ($invitations === []): ?>
              <tr><td colspan="4" class="text-center text-muted py-3">Aucun code généré.</td></tr>
            <?php else: foreach ($invitations as $inv): ?>
              <tr>
                <td><code><?= e($inv['code']) ?></code></td>
                <td>
                  <?php if ((int)$inv['utilise'] === 1): ?>
                    <span class="badge bg-secondary">Utilisé</span>
                  <?php elseif ((int)$inv['expire'] === 1): ?>
                    <span class="badge bg-danger">Expiré</span>
                  <?php else: ?>
                    <span class="badge bg-success">Disponible</span>
                  <?php endif; ?>
                </td>
                <td class="small text-muted"><?= e($inv['expire_le']) ?></td>
                <td class="text-end">
                  <?php if ((int)$inv['utilise'] === 0): ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="supprimer_code">
                      <input type="hidden" name="invitation_id" value="<?= (int)$inv['id'] ?>">
                      <button class="btn btn-outline-danger btn-sm" type="submit">Suppr.</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card">
      <div class="card-header fw-semibold">Comptes responsables pédagogiques</div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Nom</th><th>Établissement / Dép.</th><th>Statut</th><th>Action</th></tr></thead>
          <tbody>
            <?php if ($pedagos === []): ?>
              <tr><td colspan="4" class="text-center text-muted py-3">Aucun responsable pédagogique inscrit.</td></tr>
            <?php else: foreach ($pedagos as $rp): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($rp['prenom'] . ' ' . $rp['nom']) ?></div>
                  <div class="small text-muted"><?= e($rp['email']) ?></div>
                </td>
                <td class="small">
                  <?= e($rp['etablissement_nom'] ?? '—') ?><br>
                  <span class="text-muted"><?= e(($rp['departement'] ?? '') . ' · ' . ($rp['grade'] ?? '')) ?></span>
                </td>
                <td><span class="badge bg-<?= $rp['statut'] === 'actif' ? 'success' : 'warning text-dark' ?>"><?= e($rp['statut']) ?></span></td>
                <td>
                  <?php if ($rp['statut'] === 'en_attente'): ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="valider_pedago">
                      <input type="hidden" name="user_id" value="<?= (int)$rp['user_id'] ?>">
                      <button class="btn btn-success btn-sm" type="submit">Valider</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
