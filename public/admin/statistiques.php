<?php
/**
 * Statistiques de la plateforme (M5) : chiffres clés, 4 graphiques Chart.js,
 * et bouton « Recalculer les scores » de matching.
 * Les données passent au JS par des attributs data-* (JSON échappé) :
 * aucun script inline (CSP), le code est dans assets/js/statistiques.js.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/stats_plateforme.php';
require_once __DIR__ . '/../../includes/etu_graphiques.php';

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
$placement = statPlacement($pdo);   // même calcul que le tableau de bord admin
$cles = [
    'etudiants'   => $placement['total'],
    'entreprises' => (int)$pdo->query("SELECT COUNT(*) FROM entreprises WHERE statut_validation = 'validee'")->fetchColumn(),
    'offres'      => (int)$pdo->query("SELECT COUNT(*) FROM offres WHERE statut = 'publiee'")->fetchColumn(),
    'candidatures'=> (int)$pdo->query('SELECT COUNT(*) FROM candidatures')->fetchColumn(),
    'stages'      => (int)$pdo->query('SELECT COUNT(*) FROM stages')->fetchColumn(),
];
$places = $placement['places'];
$tauxPlacement = $placement['taux'];

// ---- Graphique 1 : offres publiées par domaine ----
$parDomaine = statOffresParDomaine($pdo);

// ---- Graphique 2 : candidatures par statut (ordre du cycle de vie) ----
$nbParStatut = $pdo->query('SELECT statut, COUNT(*) FROM candidatures GROUP BY statut')->fetchAll(PDO::FETCH_KEY_PAIR);
$statutsLibelles = [];
$statutsValeurs = [];
foreach (STATUTS_CANDIDATURE_META as $statut => [$libelle]) {
    $statutsLibelles[] = $libelle;
    $statutsValeurs[] = (int)($nbParStatut[$statut] ?? 0);
}

// ---- Graphique 3 : candidatures par mois (12 derniers mois, mois vides à 0) ----
['etiquettes' => $moisLibelles, 'valeurs' => $moisValeurs] = statCandidaturesParMois($pdo);

// ---- Graphique 4 : répartition des scores de matching ----
$tranches = $pdo->query(
    "SELECT SUM(score_matching IS NOT NULL AND score_matching < 50)  AS faible,
            SUM(score_matching BETWEEN 50 AND 74)                     AS moyen,
            SUM(score_matching >= 75)                                 AS fort,
            SUM(score_matching IS NULL)                               AS sans
     FROM candidatures"
)->fetch();
$scoresValeurs = [(int)$tranches['faible'], (int)$tranches['moyen'], (int)$tranches['fort'], (int)$tranches['sans']];

// Candidatures par statut → anneau ; scores → barres
$couleurs = ['glacier', 'accent', 'sombre', 'rouge', 'glacier-soft', 'glacier-deep', 'ambre', 'violet', 'vert'];
$partsStatut = []; $k = 0;
foreach ($statutsLibelles as $i => $lib) {
    if ($statutsValeurs[$i] > 0) {
        $partsStatut[] = [$lib, $statutsValeurs[$i], $couleurs[$k++ % count($couleurs)]];
    }
}
$pageTitle = 'Statistiques';
require __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/stats_ui.php';
$actions = '<form method="post" class="d-flex align-items-center gap-2">' . csrf_field()
         . '<input type="hidden" name="action" value="recalculer_scores">'
         . '<button class="btn btn-outline-primary" type="submit">Recalculer les scores</button></form>';
?>
<?= statEntete('Statistiques', "Vue d'ensemble de la plateforme : comptes, offres, candidatures et matching.", $actions) ?>

<div class="row g-4 mb-4">
  <?= statKpi('Étudiants', $cles['etudiants'], 'inscrits', 'utilisateurs') ?>
  <?= statKpi('Entreprises validées', $cles['entreprises'], 'comptes actifs', 'offres') ?>
  <?= statKpi('Offres publiées', $cles['offres'], 'en ligne', 'stage') ?>
  <?= statKpi('Taux de placement', $tauxPlacement, $places . ' étudiant' . ($places > 1 ? 's' : '') . ' placé' . ($places > 1 ? 's' : ''), 'cible', ' %') ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Candidatures par mois', $cles['candidatures'] . ' au total', etuSvgAires($moisLibelles, $moisValeurs, 'candidature(s)', 'mois'), array_sum($moisValeurs) === 0) ?>
  <?= statCarte('col-xl-5', 'Candidatures par statut', $cles['stages'] . ' stage(s)', etuSvgDonut($partsStatut, 'AU TOTAL'), $partsStatut === []) ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Offres publiées par domaine', 'Classement', etuHtmlClassement(array_column($parDomaine, 'libelle'), array_map('intval', array_column($parDomaine, 'n')), 'offre'), $parDomaine === []) ?>
  <?= statCarte('col-xl-5', 'Scores de matching', 'Répartition', etuHtmlBarres(['0-49', '50-74', '75-100', 'Sans score'], $scoresValeurs, 'candidature'), array_sum($scoresValeurs) === 0) ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
