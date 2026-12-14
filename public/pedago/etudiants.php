<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

$filiereFiltre = filter_input(INPUT_GET, 'filiere_id', FILTER_VALIDATE_INT) ?: 0;
$situationFiltre = (string)($_GET['situation'] ?? '');
$recherche = trim((string)($_GET['q'] ?? ''));

$where = ["u.statut = 'actif'"];
$params = [];

if ($filiereFiltre > 0) {
    $where[] = 'e.filiere_id = ?';
    $params[] = $filiereFiltre;
}
if ($situationFiltre === 'en_stage') {
    $where[] = 's.id IS NOT NULL';
} elseif ($situationFiltre === 'sans_stage') {
    $where[] = 's.id IS NULL';
} elseif ($situationFiltre === 'mes_etudiants') {
    $where[] = '(s.encadrant_pedago_id = ? OR e.encadrant_pedago_id = ?)';
    $params[] = $pedagoId;
    $params[] = $pedagoId;
}
if ($recherche !== '') {
    $like = '%' . $recherche . '%';
    $where[] = '(e.nom LIKE ? OR e.prenom LIKE ? OR e.cne LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}

$sqlFrom = 'FROM etudiants e
            JOIN users u ON u.id = e.user_id
            LEFT JOIN filieres f ON f.id = e.filiere_id
            LEFT JOIN stages s ON s.id = (
                SELECT s2.id FROM stages s2 WHERE s2.etudiant_id = e.id ORDER BY s2.created_at DESC, s2.id DESC LIMIT 1
            )
            LEFT JOIN entreprises en ON en.id = s.entreprise_id
            WHERE ' . implode(' AND ', $where);

$stmtCount = $pdo->prepare('SELECT COUNT(*) ' . $sqlFrom);
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$p = paginer($total, 12);

$stmt = $pdo->prepare(
    'SELECT e.id, e.nom, e.prenom, e.cne, e.niveau, e.annee_universitaire,
            u.email, f.code AS filiere_code,
            s.id AS stage_id, s.statut AS stage_statut, s.sujet AS stage_sujet,
            en.raison_sociale AS entreprise_nom
     ' . $sqlFrom . '
     ORDER BY e.nom ASC, e.prenom ASC
     LIMIT ? OFFSET ?'
);
$pos = 1;
foreach ($params as $val) {
    $stmt->bindValue($pos++, $val);
}
$stmt->bindValue($pos++, $p['parPage'], PDO::PARAM_INT);
$stmt->bindValue($pos, $p['offset'], PDO::PARAM_INT);
$stmt->execute();
$etudiants = $stmt->fetchAll();

$filieres = $pdo->query(
    'SELECT f.id, f.code, f.nom AS libelle, et.nom AS etab_nom
     FROM filieres f
     LEFT JOIN etablissements et ON et.id = f.etablissement_id
     ORDER BY f.code, et.nom'
)->fetchAll();

$pageTitle = 'Étudiants & suivi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Étudiants</h1>
    <small class="text-muted"><?= $total ?> étudiant(s) actif(s)</small>
  </div>
  <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/stages.php">Voir tous les stages</a>
</div>

<form method="get" class="card card-body mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-4">
      <label class="form-label small mb-1" for="etu-q">Recherche</label>
      <input id="etu-q" type="text" class="form-control form-control-sm" name="q" value="<?= e($recherche) ?>" placeholder="Nom, prénom, CNE, email…">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1" for="etu-filiere">Filière</label>
      <select id="etu-filiere" class="form-select form-select-sm" name="filiere_id">
        <option value="">Toutes les filières</option>
        <?php foreach ($filieres as $f): ?>
          <option value="<?= (int)$f['id'] ?>"<?= $filiereFiltre === (int)$f['id'] ? ' selected' : '' ?>><?= e($f['code'] . ' — ' . $f['libelle'] . ($f['etab_nom'] ? ' (' . $f['etab_nom'] . ')' : '')) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1" for="etu-situation">Situation</label>
      <select id="etu-situation" class="form-select form-select-sm" name="situation">
        <option value="">Tous</option>
        <option value="en_stage"<?= $situationFiltre === 'en_stage' ? ' selected' : '' ?>>Avec stage</option>
        <option value="sans_stage"<?= $situationFiltre === 'sans_stage' ? ' selected' : '' ?>>Sans stage</option>
        <option value="mes_etudiants"<?= $situationFiltre === 'mes_etudiants' ? ' selected' : '' ?>>Sous mon encadrement</option>
      </select>
    </div>
    <div class="col-md-2 d-flex gap-1">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Filtrer</button>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">Reset</a>
    </div>
  </div>
</form>

<?php if (!$etudiants): ?>
  <div class="alert alert-light border">Aucun étudiant trouvé.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Étudiant</th>
          <th>Filière / Niveau</th>
          <th>Stage actuel</th>
          <th>Statut</th>
          <th class="text-end">Suivi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($etudiants as $e): ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($e['prenom'] . ' ' . $e['nom']) ?></div>
              <div class="small text-muted"><?= e($e['cne']) ?> · <?= e($e['email']) ?></div>
            </td>
            <td class="small">
              <?= $e['filiere_code'] ? e($e['filiere_code']) : '—' ?>
              <?= $e['niveau'] ? ' · ' . e($e['niveau']) : '' ?>
            </td>
            <td class="small">
              <?php if ($e['stage_id']): ?>
                <div><?= e($e['entreprise_nom']) ?></div>
                <div class="text-muted"><?= e($e['stage_sujet'] ?: 'Stage') ?></div>
              <?php else: ?>
                <span class="text-muted">Aucun stage enregistré</span>
              <?php endif; ?>
            </td>
            <td>
              <?= $e['stage_statut'] ? badgeStatutStage((string)$e['stage_statut']) : '<span class="badge bg-secondary">En recherche</span>' ?>
            </td>
            <td class="text-end">
              <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/pedago/etudiant_suivi.php?id=<?= (int)$e['id'] ?>">Fiche de suivi</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php afficherPagination($p); ?>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
