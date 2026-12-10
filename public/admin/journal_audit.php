<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

$actionFiltre = trim((string)($_GET['action'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($actionFiltre !== '') {
    $where[] = 'j.action = ?';
    $params[] = $actionFiltre;
}
if ($q !== '') {
    $where[] = '(u.email LIKE ? OR j.detail LIKE ? OR j.ip LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM journal_audit j LEFT JOIN users u ON u.id = j.user_id $sqlWhere");
$countStmt->execute($params);
$p = paginer((int)$countStmt->fetchColumn(), 25);

$stmt = $pdo->prepare(
    "SELECT j.*, u.email, u.role
     FROM journal_audit j
     LEFT JOIN users u ON u.id = j.user_id
     $sqlWhere
     ORDER BY j.id DESC
     LIMIT {$p['parPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actionsDispo = $pdo->query('SELECT DISTINCT action FROM journal_audit ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Journal d\'audit';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Journal d'audit</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<form class="row g-2 mb-4" method="get">
  <div class="col-md-4">
    <select class="form-select" name="action">
      <option value="">Toutes les actions</option>
      <?php foreach ($actionsDispo as $act): ?>
        <option value="<?= e($act) ?>" <?= $actionFiltre === $act ? 'selected' : '' ?>><?= e($act) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-6">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Email, détail ou adresse IP...">
  </div>
  <div class="col-md-2">
    <button class="btn btn-primary w-100" type="submit">Filtrer</button>
  </div>
</form>

<div class="card">
  <div class="table-responsive">
    <table class="table table-sm table-hover mb-0">
      <thead>
        <tr>
          <th>Date</th>
          <th>Utilisateur</th>
          <th>Action</th>
          <th>Détail</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($logs === []): ?>
          <tr><td colspan="5" class="text-center text-muted py-3">Aucune trace trouvée.</td></tr>
        <?php else: foreach ($logs as $l): ?>
          <tr>
            <td class="text-nowrap small"><?= e($l['created_at']) ?></td>
            <td class="small">
              <?= e($l['email'] ?? 'Visiteur') ?>
              <?php if (!empty($l['role'])): ?><span class="text-muted">(<?= e($l['role']) ?>)</span><?php endif; ?>
            </td>
            <td><code><?= e($l['action']) ?></code></td>
            <td class="small text-muted"><?= e($l['detail'] ?? '') ?></td>
            <td class="small text-muted"><?= e($l['ip'] ?? '') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php afficherPagination($p); ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
