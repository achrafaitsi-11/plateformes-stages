<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$user = currentUser();
$pdo = getPdo();

// Action rapide POST (ex. passer en examen / présélectionner)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $candId = postEntier('candidature_id');
    $nouveauStatut = postTexte('statut', 30);

    if ($candId !== null && in_array($nouveauStatut, ['en_cours_examen', 'preselectionnee'], true)) {
        $stmt = $pdo->prepare(
            'SELECT c.id, o.entreprise_id FROM candidatures c
             JOIN offres o ON o.id = c.offre_id
             WHERE c.id = ?'
        );
        $stmt->execute([$candId]);
        $row = exigerTrouve($stmt->fetch(), 'Candidature introuvable.');
        autoriser((int)$row['entreprise_id'] === $entrepriseId);

        try {
            changerStatutCandidature($candId, $nouveauStatut, (int)$user['id']);
            flash('success', 'Statut de la candidature mis à jour.');
        } catch (RuntimeException|InvalidArgumentException $ex) {
            flash('warning', $ex->getMessage());
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
    redirect('/entreprise/candidatures.php' . $qs);
}

// Listes pour les filtres
$stmtOffres = $pdo->prepare('SELECT id, titre FROM offres WHERE entreprise_id = ? ORDER BY created_at DESC');
$stmtOffres->execute([$entrepriseId]);
$mesOffres = $stmtOffres->fetchAll();

$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
$competences = $pdo->query('SELECT id, nom FROM competences ORDER BY nom')->fetchAll();

// Filtres GET
$offreId = filter_input(INPUT_GET, 'offre_id', FILTER_VALIDATE_INT) ?: null;
$statut = (string)($_GET['statut'] ?? '');
$filiereId = filter_input(INPUT_GET, 'filiere_id', FILTER_VALIDATE_INT) ?: null;
$niveau = trim((string)($_GET['niveau'] ?? ''));
$competenceId = filter_input(INPUT_GET, 'competence_id', FILTER_VALIDATE_INT) ?: null;
$scoreMin = filter_input(INPUT_GET, 'score_min', FILTER_VALIDATE_INT);
$scoreMin = ($scoreMin !== false && $scoreMin !== null) ? max(0, min(100, $scoreMin)) : null;
$dateDe = trim((string)($_GET['date_de'] ?? ''));
$dateA = trim((string)($_GET['date_a'] ?? ''));
$tri = (string)($_GET['tri'] ?? 'recentes');

$where = ['o.entreprise_id = ?'];
$params = [$entrepriseId];

if ($offreId !== null) {
    $where[] = 'c.offre_id = ?';
    $params[] = $offreId;
}
if ($statut !== '' && array_key_exists($statut, STATUTS_CANDIDATURE_META)) {
    $where[] = 'c.statut = ?';
    $params[] = $statut;
}
if ($filiereId !== null) {
    $where[] = 'e.filiere_id = ?';
    $params[] = $filiereId;
}
if ($niveau !== '') {
    $where[] = 'e.niveau = ?';
    $params[] = $niveau;
}
if ($competenceId !== null) {
    $where[] = 'EXISTS (SELECT 1 FROM competences_etudiant ce WHERE ce.etudiant_id = e.id AND ce.competence_id = ?)';
    $params[] = $competenceId;
}
if ($scoreMin !== null) {
    $where[] = 'c.score_matching >= ?';
    $params[] = $scoreMin;
}
if ($dateDe !== '' && dateValide($dateDe)) {
    $where[] = 'c.created_at >= ?';
    $params[] = $dateDe . ' 00:00:00';
}
if ($dateA !== '' && dateValide($dateA)) {
    $where[] = 'c.created_at <= ?';
    $params[] = $dateA . ' 23:59:59';
}

$orderBy = match ($tri) {
    'anciennes' => 'c.created_at ASC, c.id ASC',
    'score'     => 'c.score_matching IS NULL, c.score_matching DESC, c.created_at DESC',
    default     => 'c.created_at DESC, c.id DESC',
};

$whereSql = implode(' AND ', $where);
$fromSql = 'FROM candidatures c
            JOIN offres o ON o.id = c.offre_id
            JOIN etudiants e ON e.id = c.etudiant_id
            JOIN users u ON u.id = e.user_id
            LEFT JOIN filieres f ON f.id = e.filiere_id';

// Export CSV des candidatures filtrées (§5.6)
if (($_GET['export'] ?? '') === 'csv') {
    $stmtCsv = $pdo->prepare(
        "SELECT e.prenom, e.nom, u.email, e.telephone, f.code AS filiere, e.niveau,
                o.titre AS offre, c.statut, c.score_matching, c.created_at
         $fromSql
         WHERE $whereSql
         ORDER BY $orderBy"
    );
    $stmtCsv->execute($params);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="candidatures-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Prénom', 'Nom', 'Email', 'Téléphone', 'Filière', 'Niveau', 'Offre', 'Statut', 'Score (%)', 'Date'], ';');
    foreach ($stmtCsv->fetchAll() as $r) {
        fputcsv($out, [
            $r['prenom'],
            $r['nom'],
            $r['email'],
            $r['telephone'] ?? '',
            $r['filiere'] ?? '',
            $r['niveau'] ?? '',
            $r['offre'],
            STATUTS_CANDIDATURE_META[$r['statut']][0] ?? $r['statut'],
            $r['score_matching'] ?? '',
            $r['created_at'],
        ], ';');
    }
    fclose($out);
    exit;
}

$stmtCount = $pdo->prepare("SELECT COUNT(*) $fromSql WHERE $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$p = paginer($total, 10);

$stmt = $pdo->prepare(
    "SELECT c.id, c.statut, c.score_matching, c.created_at, c.date_entretien,
            o.id AS offre_id, o.titre AS offre_titre,
            e.nom, e.prenom, e.niveau, f.code AS filiere_code
     $fromSql
     WHERE $whereSql
     ORDER BY $orderBy
     LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']
);
$stmt->execute($params);
$candidatures = $stmt->fetchAll();

$csvParams = $_GET;
$csvParams['export'] = 'csv';
$csvUrl = BASE_URL . '/entreprise/candidatures.php?' . http_build_query($csvParams);

$pageTitle = 'Candidatures reçues';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Candidatures reçues</h1>
    <small class="text-muted"><?= $total ?> candidature(s)</small>
  </div>
  <?php if ($total > 0): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e($csvUrl) ?>">Exporter CSV</a>
  <?php endif; ?>
</div>

<form method="get" class="card border-0 shadow-sm mb-4">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small" for="offre_id">Offre</label>
      <select class="form-select form-select-sm" id="offre_id" name="offre_id">
        <option value="">Toutes mes offres</option>
        <?php foreach ($mesOffres as $mo): ?>
          <option value="<?= (int)$mo['id'] ?>"<?= $offreId === (int)$mo['id'] ? ' selected' : '' ?>><?= e($mo['titre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="statut">Statut</label>
      <select class="form-select form-select-sm" id="statut" name="statut">
        <option value="">Tous</option>
        <?php foreach (STATUTS_CANDIDATURE_META as $code => [$lib, $_]): ?>
          <option value="<?= e($code) ?>"<?= $statut === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="filiere_id">Filière</label>
      <select class="form-select form-select-sm" id="filiere_id" name="filiere_id">
        <option value="">Toutes</option>
        <?php foreach ($filieres as $f): ?>
          <option value="<?= (int)$f['id'] ?>"<?= $filiereId === (int)$f['id'] ? ' selected' : '' ?>><?= e($f['code'] . ' — ' . $f['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="niveau">Niveau</label>
      <select class="form-select form-select-sm" id="niveau" name="niveau">
        <option value="">Tous</option>
        <?php foreach (['1ere annee', '2eme annee', '3eme annee', 'Master', 'Licence'] as $niv): ?>
          <option value="<?= e($niv) ?>"<?= $niveau === $niv ? ' selected' : '' ?>><?= e($niv) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small" for="competence_id">Compétence</label>
      <select class="form-select form-select-sm" id="competence_id" name="competence_id">
        <option value="">Toutes</option>
        <?php foreach ($competences as $comp): ?>
          <option value="<?= (int)$comp['id'] ?>"<?= $competenceId === (int)$comp['id'] ? ' selected' : '' ?>><?= e($comp['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="score_min">Score min (%)</label>
      <input class="form-control form-control-sm" id="score_min" name="score_min" type="number" min="0" max="100" value="<?= $scoreMin !== null ? $scoreMin : '' ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="date_de">Du</label>
      <input class="form-control form-control-sm" id="date_de" name="date_de" type="date" value="<?= e($dateDe) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="date_a">Au</label>
      <input class="form-control form-control-sm" id="date_a" name="date_a" type="date" value="<?= e($dateA) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small" for="tri">Trier par</label>
      <select class="form-select form-select-sm" id="tri" name="tri">
        <option value="recentes"<?= $tri === 'recentes' ? ' selected' : '' ?>>Plus récentes</option>
        <option value="anciennes"<?= $tri === 'anciennes' ? ' selected' : '' ?>>Plus anciennes</option>
        <option value="score"<?= $tri === 'score' ? ' selected' : '' ?>>Score de matching</option>
      </select>
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-sm btn-primary flex-grow-1" type="submit">Filtrer</button>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php">Réinitialiser</a>
    </div>
  </div>
</form>

<?php if (!$candidatures): ?>
  <div class="alert alert-light border">Aucune candidature ne correspond à ces filtres.</div>
<?php else: ?>
  <div class="card border-0 shadow-sm mb-3">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Candidat</th>
            <th>Offre</th>
            <th class="text-center">Score</th>
            <th>Date</th>
            <th>Statut</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($candidatures as $c): ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= e($c['prenom'] . ' ' . $c['nom']) ?></div>
                <small class="text-muted"><?= e(trim(($c['filiere_code'] ?? '') . ' · ' . ($c['niveau'] ?? ''), ' ·')) ?></small>
              </td>
              <td>
                <div class="text-truncate ent-col-titre" title="<?= e($c['offre_titre']) ?>"><?= e($c['offre_titre']) ?></div>
              </td>
              <td class="text-center"><?= badgeScoreMatching($c['score_matching'] !== null ? (int)$c['score_matching'] : null) ?></td>
              <td><small><?= e(date('d/m/Y', strtotime((string)$c['created_at']))) ?></small></td>
              <td><?= badgeStatutCandidature((string)$c['statut']) ?></td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$c['id'] ?>">Profil &amp; traiter</a>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$c['id'] ?>">Message</a>
                <?php if ($c['statut'] === 'envoyee'): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="candidature_id" value="<?= (int)$c['id'] ?>">
                    <input type="hidden" name="statut" value="preselectionnee">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Présélectionner</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php afficherPagination($p); ?>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
