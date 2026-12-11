<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

// Traitement POST : affectation rapide d'un encadrant pédagogique
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 30);
    $stageId = postEntier('stage_id');

    if ($action === 'assigner_encadrant' && $stageId !== null) {
        $stmtS = $pdo->prepare('SELECT id, etudiant_id FROM stages WHERE id = ?');
        $stmtS->execute([$stageId]);
        $stageCible = exigerTrouve($stmtS->fetch(), 'Stage introuvable.');
        autoriser(pedagoPeutVoirStage($pedagoId, $stageId));

        $nouvelEncadrantId = postEntier('encadrant_pedago_id');
        if ($nouvelEncadrantId !== null && $nouvelEncadrantId > 0) {
            $stmtP = $pdo->prepare('SELECT id FROM responsables_pedago WHERE id = ?');
            $stmtP->execute([$nouvelEncadrantId]);
            exigerTrouve($stmtP->fetch(), 'Encadrant pédagogique introuvable.');
            autoriser(encadrantAssignable($nouvelEncadrantId, (int)$stageCible['etudiant_id']));
        } else {
            $nouvelEncadrantId = null;
        }

        $pdo->prepare('UPDATE stages SET encadrant_pedago_id = ? WHERE id = ?')
            ->execute([$nouvelEncadrantId, $stageId]);
        journaliser('stage_encadrant', 'stage #' . $stageId . ' -> pedago #' . ($nouvelEncadrantId ?? 'aucun'));
        flash('success', 'Encadrant pédagogique mis à jour.');
    }
    redirect('/pedago/stages.php');
}

// Filtres GET
$statutFiltre = (string)($_GET['statut'] ?? '');
$filiereFiltre = filter_input(INPUT_GET, 'filiere_id', FILTER_VALIDATE_INT) ?: 0;
$scopeFiltre = (string)($_GET['scope'] ?? '');
$recherche = trim((string)($_GET['q'] ?? ''));

// Périmètre : seulement les stages des étudiants de ce responsable
[$sqlPerimetre, $params] = pedagoPerimetreSql($pedagoId, 'e', 's');
$where = [$sqlPerimetre];

if ($statutFiltre !== '' && array_key_exists($statutFiltre, STAGES_STATUTS_META)) {
    $where[] = 's.statut = ?';
    $params[] = $statutFiltre;
}
if ($filiereFiltre > 0) {
    $where[] = 'e.filiere_id = ?';
    $params[] = $filiereFiltre;
}
if ($scopeFiltre === 'moi') {
    $where[] = 's.encadrant_pedago_id = ?';
    $params[] = $pedagoId;
} elseif ($scopeFiltre === 'sans') {
    $where[] = 's.encadrant_pedago_id IS NULL';
}
if ($recherche !== '') {
    $like = '%' . $recherche . '%';
    $where[] = '(e.nom LIKE ? OR e.prenom LIKE ? OR e.cne LIKE ? OR en.raison_sociale LIKE ? OR s.sujet LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

$sqlFrom = 'FROM stages s
            JOIN etudiants e ON e.id = s.etudiant_id
            JOIN entreprises en ON en.id = s.entreprise_id
            JOIN offres o ON o.id = s.offre_id
            LEFT JOIN filieres f ON f.id = e.filiere_id
            LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
            WHERE ' . implode(' AND ', $where);

// Export CSV des stages filtrés
if (($_GET['export'] ?? '') === 'csv') {
    $stmtCsv = $pdo->prepare(
        'SELECT e.cne, e.nom, e.prenom, f.code AS filiere, en.raison_sociale,
                COALESCE(s.sujet, o.titre) AS sujet, s.date_debut, s.date_fin, s.statut,
                CONCAT_WS(" ", rp.prenom, rp.nom) AS encadrant_pedago
         ' . $sqlFrom . '
         ORDER BY s.created_at DESC'
    );
    $stmtCsv->execute($params);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="stages-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['CNE', 'Nom', 'Prénom', 'Filière', 'Entreprise', 'Sujet', 'Début', 'Fin', 'Statut', 'Encadrant pédagogique'], ';');
    foreach ($stmtCsv->fetchAll() as $row) {
        $row['statut'] = STAGES_STATUTS_META[$row['statut']][0] ?? $row['statut'];
        fputcsv($out, array_values($row), ';');
    }
    fclose($out);
    exit;
}

$stmtCount = $pdo->prepare('SELECT COUNT(*) ' . $sqlFrom);
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$p = paginer($total, 10);

$stmt = $pdo->prepare(
    'SELECT s.*, o.titre AS offre_titre,
            e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom, e.cne,
            f.code AS filiere_code,
            en.raison_sociale,
            rp.nom AS ped_nom, rp.prenom AS ped_prenom
     ' . $sqlFrom . '
     ORDER BY FIELD(s.statut, "a_valider", "rapport_depose", "rapport_en_revision", "valide", "en_cours", "rapport_valide", "termine", "refuse", "annule"), s.created_at DESC
     LIMIT ? OFFSET ?'
);
$pos = 1;
foreach ($params as $val) {
    $stmt->bindValue($pos++, $val);
}
$stmt->bindValue($pos++, $p['parPage'], PDO::PARAM_INT);
$stmt->bindValue($pos, $p['offset'], PDO::PARAM_INT);
$stmt->execute();
$stages = $stmt->fetchAll();

$filieres = $pdo->query('SELECT id, code, nom AS libelle FROM filieres ORDER BY code')->fetchAll();
$etabPedago = pedagoEtablissementId($pedagoId);
if ($etabPedago !== null) {
    $stmtPeds = $pdo->prepare('SELECT id, nom, prenom FROM responsables_pedago WHERE etablissement_id = ? ORDER BY nom, prenom');
    $stmtPeds->execute([$etabPedago]);
    $pedagos = $stmtPeds->fetchAll();
} else {
    $pedagos = $pdo->query('SELECT id, nom, prenom FROM responsables_pedago ORDER BY nom, prenom')->fetchAll();
}

$pageTitle = 'Suivi des stages';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Suivi des stages</h1>
    <small class="text-muted"><?= $total ?> stage(s) trouvé(s)</small>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-success" href="<?= e(BASE_URL) ?>/pedago/stages.php?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>">Exporter CSV</a>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">Liste des étudiants</a>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/rapports.php">Rapports</a>
  </div>
</div>

<form method="get" class="card card-body mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small mb-1" for="filtre-q">Recherche</label>
      <input id="filtre-q" type="text" class="form-control form-control-sm" name="q" value="<?= e($recherche) ?>" placeholder="Étudiant, CNE, entreprise, sujet…">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1" for="filtre-statut">Statut</label>
      <select id="filtre-statut" class="form-select form-select-sm" name="statut">
        <option value="">Tous les statuts</option>
        <?php foreach (STAGES_STATUTS_META as $code => [$lib, $_]): ?>
          <option value="<?= e($code) ?>"<?= $statutFiltre === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1" for="filtre-filiere">Filière</label>
      <select id="filtre-filiere" class="form-select form-select-sm" name="filiere_id">
        <option value="">Toutes</option>
        <?php foreach ($filieres as $f): ?>
          <option value="<?= (int)$f['id'] ?>"<?= $filiereFiltre === (int)$f['id'] ? ' selected' : '' ?>><?= e($f['code']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1" for="filtre-scope">Encadrement</label>
      <select id="filtre-scope" class="form-select form-select-sm" name="scope">
        <option value="">Tous</option>
        <option value="moi"<?= $scopeFiltre === 'moi' ? ' selected' : '' ?>>Mes stages</option>
        <option value="sans"<?= $scopeFiltre === 'sans' ? ' selected' : '' ?>>Sans encadrant</option>
      </select>
    </div>
    <div class="col-md-2 d-flex gap-1">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Filtrer</button>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/stages.php">Reset</a>
    </div>
  </div>
</form>

<?php if (!$stages): ?>
  <div class="alert alert-light border">Aucun stage ne correspond à vos critères.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Étudiant</th>
          <th>Entreprise &amp; Sujet</th>
          <th>Période</th>
          <th>Encadrant péda</th>
          <th>Statut</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($stages as $s): ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($s['etu_prenom'] . ' ' . $s['etu_nom']) ?></div>
              <div class="small text-muted">
                <?= e($s['cne']) ?>
                <?= $s['filiere_code'] ? ' · ' . e($s['filiere_code']) : '' ?>
              </div>
            </td>
            <td>
              <div><?= e($s['raison_sociale']) ?></div>
              <div class="small text-muted"><?= e($s['sujet'] ?: $s['offre_titre']) ?></div>
            </td>
            <td class="small">
              <?= $s['date_debut'] ? e(date('d/m/Y', strtotime((string)$s['date_debut']))) : '—' ?>
              &rarr;
              <?= $s['date_fin'] ? e(date('d/m/Y', strtotime((string)$s['date_fin']))) : '—' ?>
            </td>
            <td>
              <form method="post" class="d-flex gap-1 align-items-center">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assigner_encadrant">
                <input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>">
                <select name="encadrant_pedago_id" class="form-select form-select-sm" aria-label="Encadrant pédagogique">
                  <option value="0">— Non assigné —</option>
                  <?php foreach ($pedagos as $ped): ?>
                    <option value="<?= (int)$ped['id'] ?>"<?= (int)$s['encadrant_pedago_id'] === (int)$ped['id'] ? ' selected' : '' ?>>
                      <?= e($ped['prenom'] . ' ' . $ped['nom']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Enregistrer">OK</button>
              </form>
            </td>
            <td><?= badgeStatutStage((string)$s['statut']) ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiant_suivi.php?id=<?= (int)$s['etudiant_id'] ?>">Suivi</a>
              <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/pedago/valider_stage.php?id=<?= (int)$s['id'] ?>">Gérer</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php afficherPagination($p); ?>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
