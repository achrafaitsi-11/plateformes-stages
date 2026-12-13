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

$pageTitle = 'Tableau de bord pédagogique';
require __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/dash_ui.php';
$base = e(BASE_URL) . '/pedago';
?>

<div class="etu-dash">

  <!-- ===== Zone d'accueil ===== -->
  <section class="etu-scene" aria-label="Accueil">
    <span class="etu-scene-mot" aria-hidden="true">NEXORA</span>
    <div class="etu-scene-texte">
      <p class="etu-surtitre">Espace pédagogique · <?= e(dashDateFr()) ?></p>
      <h1 class="etu-titre">Bonjour <span class="etu-accent"><?= e($pedago['prenom']) ?></span></h1>
      <p class="etu-soustitre"><?= e(trim(($pedago['grade'] ?: '') . ($pedago['departement'] ? ' · ' . $pedago['departement'] : ''), ' ·')) ?: 'Le suivi de vos étudiants, en un coup d\'œil.' ?></p>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" href="<?= $base ?>/stages.php">Suivi des stages</a>
        <a class="btn btn-outline-secondary" href="<?= $base ?>/etudiants.php">Étudiants</a>
        <a class="btn btn-outline-secondary" href="<?= $base ?>/rapports.php">Rapports</a>
      </div>
    </div>

    <div class="etu-tuiles" aria-label="Indicateurs clés">
      <div class="etu-tuiles-grille">
        <a class="etu-tuile" href="<?= $base ?>/stages.php?statut=a_valider">
          <strong><?= (int)$nbAValider ?></strong><span>Stages à valider</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/stages.php">
          <strong><?= (int)$nbEnCours ?></strong><span>Stages en cours</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/rapports.php">
          <strong><?= (int)$nbRapportsARelire ?></strong><span>Rapports à examiner</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/etudiants.php">
          <strong><?= (int)$tauxPlacement ?>%</strong><span>Taux de placement</span>
        </a>
      </div>
      <?php if ($nbAValider > 0): ?>
        <a class="etu-tuile-alerte" href="<?= $base ?>/stages.php?statut=a_valider">
          <i></i><span><?= (int)$nbAValider ?> stage(s) en attente de validation</span><b>Examiner</b>
        </a>
      <?php endif; ?>
    </div>
  </section>

  <!-- ===== Rangée du bas : anneau des stages + stages par filière ===== -->
  <div class="etu-bas">
    <?= dashPanneauMix('Répartition des stages', 'Suivi par avancement', BASE_URL . '/pedago/stages.php', $partsDonut, 'au total') ?>
    <?= dashPanneauBarres('Stages par filière', 'Répartition des étudiants en stage', BASE_URL . '/pedago/etudiants.php', $filiereLabels, $filiereValeurs, 'stage') ?>
  </div>

  <!-- ===== Colonne de droite ===== -->
  <aside class="etu-droite" aria-label="Indicateurs">

    <?= dashPanneauDroiteDebut("Vue d'ensemble", '', BASE_URL . '/pedago/stages.php', 0) ?>
      <div class="etu-kpis">
        <?= dashKpi('Étudiants', $nbEtudiantsTotal, $nbEtudiantsPlaces . ' en stage') ?>
        <?= dashKpi('Mes stages', $nbMesStages, 'Sous mon encadrement') ?>
        <?= dashKpi('Stages total', $nbTotalStages, $nbTermines . ' terminé(s)') ?>
        <?= dashKpiJauge('Taux de placement', $tauxPlacement, $nbEtudiantsPlaces . ' sur ' . $nbEtudiantsTotal) ?>
      </div>
    </section>

    <?= dashPanneauDroiteDebut('Stages à valider', $stagesAValider ? '' : 'Aucun stage en attente', BASE_URL . '/pedago/stages.php?statut=a_valider', 1, 'etu-messages') ?>
      <?php foreach (array_slice($stagesAValider, 0, 3) as $st): ?>
        <?= dashLigne(
            BASE_URL . '/pedago/valider_stage.php?id=' . (int)$st['id'],
            trim($st['etu_prenom'] . ' ' . $st['etu_nom']),
            (string)($st['filiere_code'] ?? ''),
            e($st['raison_sociale'] . ' · ' . $st['sujet'])
        ) ?>
      <?php endforeach; ?>
    </section>

    <?= dashPanneauDroiteDebut('À relire', ($rapportsARelire || $activitesSansCommentaire) ? 'Rapports et journaux' : 'Rien à relire pour le moment', BASE_URL . '/pedago/rapports.php', 2, 'etu-messages') ?>
      <?php foreach (array_slice($rapportsARelire, 0, 2) as $r): ?>
        <?= dashLigne(
            BASE_URL . '/pedago/rapports.php?stage_id=' . (int)$r['stage_id'],
            trim($r['etu_prenom'] . ' ' . $r['etu_nom']),
            'Rapport v' . (int)$r['version'],
            e($r['raison_sociale'])
        ) ?>
      <?php endforeach; ?>
      <?php foreach (array_slice($activitesSansCommentaire, 0, 2) as $a): ?>
        <?= dashLigne(
            BASE_URL . '/pedago/etudiant_suivi.php?id=' . (int)$a['etudiant_id'],
            trim($a['etu_prenom'] . ' ' . $a['etu_nom']),
            'Journal',
            e(mb_strimwidth((string)$a['description'], 0, 48, '…'))
        ) ?>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
