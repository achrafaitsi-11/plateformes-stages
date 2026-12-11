<?php
/**
 * Statistiques de la plateforme (M5) : chiffres clés, 4 graphiques Chart.js,
 * et bouton « Recalculer les scores » de matching.
 * Les données passent au JS par des attributs data-* (JSON échappé) :
 * aucun script inline (CSP), le code est dans assets/js/statistiques.js.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

// ---- Recalcul de tous les scores de matching (POST + CSRF) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'recalculer_scores') {
    csrf_check();
    $n = recalculerTousLesScores();
    journaliser('matching_recalcul', $n . ' candidature(s) mise(s) à jour');
    flash('success', 'Scores de matching recalculés : ' . $n . ' candidature' . ($n > 1 ? 's' : '') . ' mise' . ($n > 1 ? 's' : '') . ' à jour.');
    redirect('/admin/statistiques.php');
}

// ---- Chiffres clés ----
$cles = [
    'etudiants'   => (int)$pdo->query('SELECT COUNT(*) FROM etudiants')->fetchColumn(),
    'entreprises' => (int)$pdo->query("SELECT COUNT(*) FROM entreprises WHERE statut_validation = 'validee'")->fetchColumn(),
    'offres'      => (int)$pdo->query("SELECT COUNT(*) FROM offres WHERE statut = 'publiee'")->fetchColumn(),
    'candidatures'=> (int)$pdo->query('SELECT COUNT(*) FROM candidatures')->fetchColumn(),
    'stages'      => (int)$pdo->query('SELECT COUNT(*) FROM stages')->fetchColumn(),
];
// Étudiants placés : candidature acceptée (ou confirmée) ou stage non refusé / non annulé.
$places = (int)$pdo->query(
    "SELECT COUNT(*) FROM etudiants e
     WHERE EXISTS (SELECT 1 FROM candidatures c WHERE c.etudiant_id = e.id AND c.statut IN ('acceptee', 'confirmee'))
        OR EXISTS (SELECT 1 FROM stages s WHERE s.etudiant_id = e.id AND s.statut NOT IN ('refuse', 'annule'))"
)->fetchColumn();
$tauxPlacement = $cles['etudiants'] > 0 ? (int)round(100 * $places / $cles['etudiants']) : 0;

// ---- Graphique 1 : offres publiées par domaine ----
$parDomaine = $pdo->query(
    "SELECT COALESCE(cat.nom, 'Sans domaine') AS libelle, COUNT(*) AS n
     FROM offres o LEFT JOIN categories cat ON cat.id = o.categorie_id
     WHERE o.statut = 'publiee'
     GROUP BY libelle ORDER BY n DESC, libelle"
)->fetchAll();

// ---- Graphique 2 : candidatures par statut (ordre du cycle de vie) ----
$nbParStatut = $pdo->query('SELECT statut, COUNT(*) FROM candidatures GROUP BY statut')->fetchAll(PDO::FETCH_KEY_PAIR);
$statutsLibelles = [];
$statutsValeurs = [];
foreach (STATUTS_CANDIDATURE_META as $statut => [$libelle]) {
    $statutsLibelles[] = $libelle;
    $statutsValeurs[] = (int)($nbParStatut[$statut] ?? 0);
}

// ---- Graphique 3 : candidatures par mois (12 derniers mois, mois vides à 0) ----
$debut = date('Y-m-01', strtotime('first day of -11 months'));
$q = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS mois, COUNT(*) AS n
     FROM candidatures WHERE created_at >= ? GROUP BY mois"
);
$q->execute([$debut]);
$nbParMois = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$nomsMois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$moisLibelles = [];
$moisValeurs = [];
for ($i = 0; $i < 12; $i++) {
    $t = strtotime($debut . " +$i months");
    $moisLibelles[] = $nomsMois[(int)date('n', $t)] . ' ' . date('y', $t);
    $moisValeurs[] = (int)($nbParMois[date('Y-m', $t)] ?? 0);
}

// ---- Graphique 4 : répartition des scores de matching ----
$tranches = $pdo->query(
    "SELECT SUM(score_matching IS NOT NULL AND score_matching < 50)  AS faible,
            SUM(score_matching BETWEEN 50 AND 74)                     AS moyen,
            SUM(score_matching >= 75)                                 AS fort,
            SUM(score_matching IS NULL)                               AS sans
     FROM candidatures"
)->fetch();
$scoresValeurs = [(int)$tranches['faible'], (int)$tranches['moyen'], (int)$tranches['fort'], (int)$tranches['sans']];

/** JSON sûr à placer dans un attribut HTML (en plus de e()). */
function statJson(array $donnees): string
{
    return e(json_encode($donnees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE));
}

// [titre, type, libellés, valeurs, unité au singulier (le JS ajoute le pluriel), codes (couleurs sémantiques)]
$graphiques = [
    ['Offres publiées par domaine', 'bar-h', array_column($parDomaine, 'libelle'), array_map('intval', array_column($parDomaine, 'n')), 'offre', []],
    ['Candidatures par statut', 'doughnut', $statutsLibelles, $statutsValeurs, 'candidature', array_keys(STATUTS_CANDIDATURE_META)],
    ['Candidatures par mois (12 derniers mois)', 'line', $moisLibelles, $moisValeurs, 'candidature', []],
    ['Répartition des scores de matching', 'doughnut', ['0-49', '50-74', '75-100', 'Sans score'], $scoresValeurs, 'candidature', ['score_faible', 'score_moyen', 'score_fort', 'score_sans']],
];

$cartes = [
    ['Étudiants', $cles['etudiants'], 'inscrits'],
    ['Entreprises validées', $cles['entreprises'], 'comptes actifs'],
    ['Offres publiées', $cles['offres'], 'en ligne'],
    ['Candidatures', $cles['candidatures'], 'au total'],
    ['Stages', $cles['stages'], 'conventions'],
    ['Taux de placement', $tauxPlacement . ' %', $places . ' étudiant' . ($places > 1 ? 's' : '') . ' placé' . ($places > 1 ? 's' : '')],
];

$pageTitle = 'Statistiques';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h1 class="h3 mb-1">Statistiques</h1>
    <p class="text-muted mb-0">Vue d'ensemble de la plateforme : comptes, offres, candidatures et matching.</p>
  </div>
  <form method="post" class="d-flex align-items-center gap-2">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="recalculer_scores">
    <button class="btn btn-outline-primary" type="submit">Recalculer les scores</button>
  </form>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($cartes as [$libelle, $valeur, $sous]): ?>
    <div class="col-6 col-md-4 col-xl-2">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e($libelle) ?></div>
          <div class="fs-2 fw-bold"><?= e((string)$valeur) ?></div>
          <div class="small text-muted"><?= e($sous) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($graphiques as $i => [$titre, $type, $libelles, $valeurs, $unite, $codes]): ?>
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header fw-semibold"><?= e($titre) ?></div>
        <div class="card-body">
          <?php if (array_sum($valeurs) === 0): ?>
            <p class="text-muted mb-0">Pas encore de données.</p>
          <?php else: ?>
            <div class="stat-graphique">
              <canvas id="graphique-<?= (int)$i ?>" class="js-stat-graphique" role="img" aria-label="<?= e($titre) ?>"
                      data-type="<?= e($type) ?>" data-unite="<?= e($unite) ?>"
                      data-libelles="<?= statJson($libelles) ?>" data-valeurs="<?= statJson($valeurs) ?>"
                      <?php if ($codes): ?>data-codes="<?= statJson($codes) ?>"<?php endif; ?>></canvas>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/statistiques.js" defer></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
