<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_graphiques.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

$stmtPed = $pdo->prepare('SELECT * FROM responsables_pedago WHERE id = ?');
$stmtPed->execute([$pedagoId]);
$pedago = exigerTrouve($stmtPed->fetch(), 'Profil pédagogique introuvable.');

// Compteurs globaux
// Périmètre : seulement les étudiants de ce responsable
[$sqlPerimetre, $paramsPerimetre] = pedagoPerimetreSql($pedagoId, 'e', 's');
$compterStages = static function (string $statuts) use ($pdo, $sqlPerimetre, $paramsPerimetre): int {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id
         WHERE s.statut IN (' . $statuts . ') AND ' . $sqlPerimetre
    );
    $stmt->execute($paramsPerimetre);
    return (int)$stmt->fetchColumn();
};
$nbAValider = $compterStages("'a_valider'");
$nbEnCours = $compterStages("'valide', 'en_cours'");
$nbRapportAttente = $compterStages("'rapport_depose', 'rapport_en_revision'");
$nbTermines = $compterStages("'rapport_valide', 'termine'");
$stmtNbRap = $pdo->prepare(
    "SELECT COUNT(*) FROM rapports_stage r JOIN stages s ON s.id = r.stage_id JOIN etudiants e ON e.id = s.etudiant_id
     WHERE r.statut IN ('depose', 'en_revision') AND " . $sqlPerimetre
);
$stmtNbRap->execute($paramsPerimetre);
$nbRapportsARelire = (int)$stmtNbRap->fetchColumn();
$nbTotalStages = $nbAValider + $nbEnCours + $nbRapportAttente + $nbTermines;

$stmtMesStages = $pdo->prepare('SELECT COUNT(*) FROM stages WHERE encadrant_pedago_id = ?');
$stmtMesStages->execute([$pedagoId]);
$nbMesStages = (int)$stmtMesStages->fetchColumn();

[$sqlPerimetreEtu, $paramsPerimetreEtu] = pedagoPerimetreSql($pedagoId, 'e', null);
$stmtNbEtu = $pdo->prepare("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id WHERE u.statut = 'actif' AND " . $sqlPerimetreEtu);
$stmtNbEtu->execute($paramsPerimetreEtu);
$nbEtudiantsTotal = (int)$stmtNbEtu->fetchColumn();
$stmtNbPlaces = $pdo->prepare(
    "SELECT COUNT(DISTINCT s.etudiant_id) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id
     WHERE s.statut NOT IN ('refuse', 'annule') AND " . $sqlPerimetreEtu
);
$stmtNbPlaces->execute($paramsPerimetreEtu);
$nbEtudiantsPlaces = (int)$stmtNbPlaces->fetchColumn();
$tauxPlacement = $nbEtudiantsTotal > 0 ? (int)round($nbEtudiantsPlaces / $nbEtudiantsTotal * 100) : 0;

// Données pour le donut (répartition des stages)
$partsDonut = [
    ['À valider',          $nbAValider,       'ambre'],
    ['En cours',           $nbEnCours,        'glacier'],
    ['Rapport en attente', $nbRapportAttente, 'violet'],
    ['Validés / Terminés', $nbTermines,       'vert'],
];

// Données pour l'histogramme (stages par filière)
$stmtFilieresStats = $pdo->prepare(
    "SELECT COALESCE(f.code, 'Autre') AS code, COUNT(s.id) AS nb
     FROM stages s
     JOIN etudiants e ON e.id = s.etudiant_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     WHERE " . $sqlPerimetre . "
     GROUP BY f.id, f.code
     ORDER BY nb DESC, code ASC
     LIMIT 6"
);
$stmtFilieresStats->execute($paramsPerimetre);
$filieresStats = $stmtFilieresStats->fetchAll();
$filiereLabels = array_map(static fn(array $r): string => (string)$r['code'], $filieresStats);
$filiereValeurs = array_map(static fn(array $r): int => (int)$r['nb'], $filieresStats);

// Stages à valider en priorité
$stmtStagesAValider = $pdo->prepare(
    "SELECT s.id, s.sujet, s.date_debut, s.date_fin, s.created_at,
            e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom,
            f.code AS filiere_code,
            en.raison_sociale
     FROM stages s
     JOIN etudiants e ON e.id = s.etudiant_id
     JOIN entreprises en ON en.id = s.entreprise_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     WHERE s.statut = 'a_valider' AND " . $sqlPerimetre . "
     ORDER BY s.created_at ASC
     LIMIT 6"
);
$stmtStagesAValider->execute($paramsPerimetre);
$stagesAValider = $stmtStagesAValider->fetchAll();

// Rapports récents à examiner
$stmtRapportsARelire = $pdo->prepare(
    "SELECT r.id, r.version, r.statut, r.depose_le, r.stage_id,
            s.sujet, e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom,
            en.raison_sociale
     FROM rapports_stage r
     JOIN stages s ON s.id = r.stage_id
     JOIN etudiants e ON e.id = s.etudiant_id
     JOIN entreprises en ON en.id = s.entreprise_id
     WHERE r.statut IN ('depose', 'en_revision') AND " . $sqlPerimetre . "
     ORDER BY r.depose_le DESC
     LIMIT 6"
);
$stmtRapportsARelire->execute($paramsPerimetre);
$rapportsARelire = $stmtRapportsARelire->fetchAll();

// Entrées du journal sans commentaire encadrant
$stmtActivitesSansCommentaire = $pdo->prepare(
    "SELECT a.id, a.semaine, a.description, a.stage_id,
            e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom
     FROM activites_stage a
     JOIN stages s ON s.id = a.stage_id
     JOIN etudiants e ON e.id = s.etudiant_id
     WHERE a.commentaire_encadrant IS NULL AND " . $sqlPerimetre . "
     ORDER BY a.semaine DESC, a.id DESC
     LIMIT 5"
);
$stmtActivitesSansCommentaire->execute($paramsPerimetre);
$activitesSansCommentaire = $stmtActivitesSansCommentaire->fetchAll();

$notifications = listerNotifications((int)$user['id'], 5);

$pageTitle = 'Tableau de bord pédagogique';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="h3 mb-0">Espace pédagogique</h1>
    <small class="text-muted">
      <?= e($pedago['prenom'] . ' ' . $pedago['nom']) ?>
      <?= $pedago['grade'] ? ' · ' . e($pedago['grade']) : '' ?>
      <?= $pedago['departement'] ? ' · ' . e($pedago['departement']) : '' ?>
    </small>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/pedago/stages.php">Suivi des stages</a>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">Étudiants</a>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/rapports.php">Rapports</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card card-body h-100">
      <div class="text-muted small">Stages à valider</div>
      <div class="fs-3 fw-bold text-warning"><?= $nbAValider ?></div>
      <a class="small text-decoration-none mt-1" href="<?= e(BASE_URL) ?>/pedago/stages.php?statut=a_valider">Voir la file &rarr;</a>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card card-body h-100">
      <div class="text-muted small">Stages en cours</div>
      <div class="fs-3 fw-bold text-primary"><?= $nbEnCours + $nbRapportAttente ?></div>
      <div class="small text-muted mt-1">Dont <?= $nbMesStages ?> sous votre encadrement</div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card card-body h-100">
      <div class="text-muted small">Rapports à examiner</div>
      <div class="fs-3 fw-bold text-info"><?= $nbRapportsARelire ?></div>
      <a class="small text-decoration-none mt-1" href="<?= e(BASE_URL) ?>/pedago/rapports.php">Ouvrir les rapports &rarr;</a>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card card-body h-100">
      <div class="text-muted small">Taux de placement</div>
      <div class="fs-3 fw-bold text-success"><?= $tauxPlacement ?> %</div>
      <div class="small text-muted mt-1"><?= $nbEtudiantsPlaces ?> / <?= $nbEtudiantsTotal ?> étudiants placés</div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="card card-body h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h2 class="h6 mb-0">Répartition des stages</h2>
          <small class="text-muted">Suivi par avancement</small>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/stages.php">Détails</a>
      </div>
      <div class="d-flex flex-wrap align-items-center gap-4">
        <?= etuSvgDonut($partsDonut, 'AU TOTAL') ?>
        <div class="flex-grow-1 small">
          <?php foreach ($partsDonut as [$lib, $val, $col]):
            $pct = $nbTotalStages > 0 ? (int)round($val / $nbTotalStages * 100) : 0;
          ?>
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span><?= e($lib) ?></span>
              <span class="fw-semibold"><?= (int)$val ?> (<?= $pct ?>%)</span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card card-body h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h2 class="h6 mb-0">Stages par filière</h2>
          <small class="text-muted">Répartition des étudiants en stage</small>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">Étudiants</a>
      </div>
      <?php if (!$filiereLabels): ?>
        <p class="text-muted mb-0">Aucune donnée par filière pour le moment.</p>
      <?php else: ?>
        <?= etuHtmlBarres($filiereLabels, $filiereValeurs, 'stages') ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Stages en attente de validation</strong>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/stages.php?statut=a_valider">Tous</a>
      </div>
      <div class="card-body">
        <?php if (!$stagesAValider): ?>
          <p class="text-muted mb-0">Aucun stage en attente de validation.</p>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($stagesAValider as $s): ?>
              <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                <div>
                  <div class="fw-semibold">
                    <?= e($s['etu_prenom'] . ' ' . $s['etu_nom']) ?>
                    <?php if ($s['filiere_code']): ?>
                      <span class="badge bg-secondary ms-1"><?= e($s['filiere_code']) ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="small text-muted"><?= e($s['raison_sociale']) ?> — <?= e($s['sujet'] ?: 'Sujet à préciser') ?></div>
                </div>
                <a class="btn btn-sm btn-warning" href="<?= e(BASE_URL) ?>/pedago/valider_stage.php?id=<?= (int)$s['id'] ?>">Examiner</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Rapports à relire</strong>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/rapports.php">Tous</a>
      </div>
      <div class="card-body">
        <?php if (!$rapportsARelire): ?>
          <p class="text-muted mb-0">Aucun rapport en attente d'examen.</p>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($rapportsARelire as $r): ?>
              <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                <div>
                  <div class="fw-semibold">
                    <?= e($r['etu_prenom'] . ' ' . $r['etu_nom']) ?>
                    <span class="small text-muted">(v<?= (int)$r['version'] ?>)</span>
                  </div>
                  <div class="small text-muted"><?= e($r['raison_sociale']) ?> · déposé le <?= e(date('d/m/Y', strtotime((string)$r['depose_le']))) ?></div>
                </div>
                <div class="d-flex gap-1 align-items-center">
                  <?= badgeStatutRapport((string)$r['statut']) ?>
                  <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/rapports.php?stage_id=<?= (int)$r['stage_id'] ?>">Voir</a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Journal d'activités à commenter</strong>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">Étudiants</a>
      </div>
      <div class="card-body">
        <?php if (!$activitesSansCommentaire): ?>
          <p class="text-muted mb-0">Toutes les entrées récentes du journal ont été commentées.</p>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($activitesSansCommentaire as $a): ?>
              <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                <div>
                  <div class="fw-semibold">
                    <?= e($a['etu_prenom'] . ' ' . $a['etu_nom']) ?>
                    <span class="small text-muted">· Semaine du <?= e(date('d/m/Y', strtotime((string)$a['semaine']))) ?></span>
                  </div>
                  <div class="small text-muted"><?= e(mb_strimwidth((string)$a['description'], 0, 120, '…')) ?></div>
                </div>
                <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiant_suivi.php?id=<?= (int)$a['etudiant_id'] ?>">Suivre</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Notifications récentes</strong>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/notifications.php">Tout voir</a>
      </div>
      <div class="card-body">
        <?php if (!$notifications): ?>
          <p class="text-muted mb-0">Aucune notification.</p>
        <?php else: ?>
          <ul class="list-unstyled mb-0 small">
            <?php foreach ($notifications as $n): ?>
              <li class="mb-2 pb-2 border-bottom">
                <div><?= e($n['message']) ?></div>
                <span class="text-muted"><?= e(date('d/m/Y H:i', strtotime((string)$n['created_at']))) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
