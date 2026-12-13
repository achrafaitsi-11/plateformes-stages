<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';

$entreprise = exigerEntrepriseConnectee();
$eid = (int)$entreprise['id'];
$pdo = getPdo();

$un = static function (string $sql, array $p) use ($pdo): int {
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return (int)$s->fetchColumn();
};
$nbOffres = $un("SELECT COUNT(*) FROM offres WHERE entreprise_id = ? AND statut = 'publiee'", [$eid]);
$nbCand = $un('SELECT COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE o.entreprise_id = ?', [$eid]);
$nbExam = $un("SELECT COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE o.entreprise_id = ? AND c.statut <> 'envoyee'", [$eid]);
$nbRetenues = $un("SELECT COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE o.entreprise_id = ? AND c.statut IN ('preselectionnee','entretien_planifie','acceptee','confirmee')", [$eid]);
$nbStages = $un("SELECT COUNT(*) FROM stages WHERE entreprise_id = ? AND statut NOT IN ('refuse','annule')", [$eid]);
$tauxExam = $nbCand > 0 ? (int)round(100 * $nbExam / $nbCand) : 0;
$tauxRetenu = $nbCand > 0 ? (int)round(100 * $nbRetenues / $nbCand) : 0;

// Candidatures par mois (12 derniers mois)
$debut = date('Y-m-01', strtotime('first day of -11 months'));
$q = $pdo->prepare("SELECT DATE_FORMAT(c.created_at,'%Y-%m') m, COUNT(*) n FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE o.entreprise_id = ? AND c.created_at >= ? GROUP BY m");
$q->execute([$eid, $debut]);
$parMois = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$noms = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$moisL = []; $moisV = [];
for ($i = 0; $i < 12; $i++) {
    $t = strtotime($debut . " +$i months");
    $moisL[] = $noms[(int)date('n', $t)] . ' ' . date('y', $t);
    $moisV[] = (int)($parMois[date('Y-m', $t)] ?? 0);
}

// Par statut
$q = $pdo->prepare('SELECT c.statut, COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE o.entreprise_id = ? GROUP BY c.statut');
$q->execute([$eid]);
$parStatut = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$couleursStatut = ['glacier', 'accent', 'sombre', 'rouge', 'glacier-soft', 'glacier-deep'];
$partsStatut = []; $k = 0;
foreach ($parStatut as $st => $n) {
    $partsStatut[] = [ETU_STATUTS_CANDIDATURE[$st][0] ?? (string)$st, (int)$n, $couleursStatut[$k++ % count($couleursStatut)]];
}

// Offres les plus demandées
$q = $pdo->prepare('SELECT o.titre, COUNT(c.id) n FROM offres o LEFT JOIN candidatures c ON c.offre_id = o.id WHERE o.entreprise_id = ? GROUP BY o.id, o.titre ORDER BY n DESC, o.titre LIMIT 8');
$q->execute([$eid]);
$top = $q->fetchAll();

// Provenance par filière
$q = $pdo->prepare("SELECT COALESCE(f.code,'Autre') code, COUNT(*) n FROM candidatures c JOIN offres o ON o.id = c.offre_id JOIN etudiants e ON e.id = c.etudiant_id LEFT JOIN filieres f ON f.id = e.filiere_id WHERE o.entreprise_id = ? GROUP BY f.id, f.code ORDER BY n DESC LIMIT 8");
$q->execute([$eid]);
$filieres = $q->fetchAll();

$pageTitle = 'Statistiques';
require __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/stats_ui.php';
?>
<?= statEntete('Statistiques', 'Le suivi de vos offres et des candidatures reçues.') ?>

<div class="row g-4 mb-4">
  <?= statKpi('Offres publiées', $nbOffres, 'en ligne actuellement', 'offres') ?>
  <?= statKpi('Candidatures reçues', $nbCand, $nbRetenues . ' retenue(s)', 'stats') ?>
  <?= statKpi('Taux d\'examen', $tauxExam, $nbExam . ' candidature(s) examinée(s)', 'messages', ' %') ?>
  <?= statKpi('Stagiaires', $nbStages, 'stages liés à votre entreprise', 'stage') ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Candidatures par mois', '12 derniers mois', etuSvgAires($moisL, $moisV, 'candidature(s)', 'mois'), array_sum($moisV) === 0) ?>
  <?= statCarte('col-xl-5', 'Statuts des candidatures', $tauxRetenu . ' % retenues', etuSvgDonut($partsStatut, 'AU TOTAL'), $partsStatut === []) ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Offres les plus demandées', 'Top 8', etuHtmlClassement(array_column($top, 'titre'), array_map('intval', array_column($top, 'n')), 'candidature'), $top === [], 'Publiez une offre pour voir ses statistiques.') ?>
  <?= statCarte('col-xl-5', 'Origine des candidats', 'Par filière', etuHtmlBarres(array_column($filieres, 'code'), array_map('intval', array_column($filieres, 'n')), 'candidat'), $filieres === []) ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
