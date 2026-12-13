<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);
[$sqlS, $pS] = pedagoPerimetreSql($pedagoId, 'e', 's');
[$sqlE, $pE] = pedagoPerimetreSql($pedagoId, 'e', null);

$un = static function (string $sql, array $p) use ($pdo): int {
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return (int)$s->fetchColumn();
};
$nbEtu = $un("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id WHERE u.statut = 'actif' AND " . $sqlE, $pE);
$nbPlaces = $un("SELECT COUNT(DISTINCT s.etudiant_id) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id WHERE s.statut NOT IN ('refuse','annule') AND " . $sqlE, $pE);
$taux = $nbEtu > 0 ? (int)round(100 * $nbPlaces / $nbEtu) : 0;
$nbCand = $un('SELECT COUNT(*) FROM candidatures c JOIN etudiants e ON e.id = c.etudiant_id WHERE ' . $sqlE, $pE);
$nbStages = $un('SELECT COUNT(*) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id WHERE ' . $sqlS, $pS);
$nbTermines = $un("SELECT COUNT(*) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id WHERE s.statut IN ('rapport_valide','termine') AND " . $sqlS, $pS);

$q = $pdo->prepare('SELECT s.statut, COUNT(*) FROM stages s JOIN etudiants e ON e.id = s.etudiant_id WHERE ' . $sqlS . ' GROUP BY s.statut');
$q->execute($pS);
$parStatut = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$couleurs = ['ambre', 'glacier', 'violet', 'vert', 'rouge', 'sombre', 'accent'];
$parts = []; $k = 0;
foreach ($parStatut as $st => $n) {
    $parts[] = [ETU_STATUTS_STAGE[$st][0] ?? (string)$st, (int)$n, $couleurs[$k++ % count($couleurs)]];
}

$q = $pdo->prepare("SELECT COALESCE(f.code,'Autre') code, COUNT(DISTINCT e.id) etu, COUNT(DISTINCT CASE WHEN s.statut NOT IN ('refuse','annule') THEN e.id END) places
    FROM etudiants e JOIN users u ON u.id = e.user_id LEFT JOIN filieres f ON f.id = e.filiere_id LEFT JOIN stages s ON s.etudiant_id = e.id
    WHERE u.statut = 'actif' AND " . $sqlE . ' GROUP BY f.id, f.code ORDER BY etu DESC LIMIT 8');
$q->execute($pE);
$fil = $q->fetchAll();
$filL = array_column($fil, 'code');
$filTaux = array_map(static fn($r) => $r['etu'] > 0 ? (int)round(100 * $r['places'] / $r['etu']) : 0, $fil);

$q = $pdo->prepare("SELECT COALESCE(en.raison_sociale,'—') nom, COUNT(*) n FROM stages s JOIN etudiants e ON e.id = s.etudiant_id LEFT JOIN entreprises en ON en.id = s.entreprise_id WHERE s.statut NOT IN ('refuse','annule') AND " . $sqlS . ' GROUP BY en.id, en.raison_sociale ORDER BY n DESC LIMIT 8');
$q->execute($pS);
$ent = $q->fetchAll();

$debut = date('Y-m-01', strtotime('first day of -11 months'));
$q = $pdo->prepare("SELECT DATE_FORMAT(c.created_at,'%Y-%m') m, COUNT(*) n FROM candidatures c JOIN etudiants e ON e.id = c.etudiant_id WHERE c.created_at >= ? AND " . $sqlE . ' GROUP BY m');
$q->execute(array_merge([$debut], $pE));
$parMois = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$noms = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$moisL = []; $moisV = [];
for ($i = 0; $i < 12; $i++) {
    $t = strtotime($debut . " +$i months");
    $moisL[] = $noms[(int)date('n', $t)] . ' ' . date('y', $t);
    $moisV[] = (int)($parMois[date('Y-m', $t)] ?? 0);
}

$pageTitle = 'Statistiques';
require __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/stats_ui.php';
?>
<?= statEntete('Statistiques', 'Le placement et le suivi des stages de vos étudiants.') ?>

<div class="row g-4 mb-4">
  <?= statKpi('Étudiants suivis', $nbEtu, $nbPlaces . ' en stage', 'utilisateurs') ?>
  <?= statKpi('Taux de placement', $taux, $nbPlaces . ' sur ' . $nbEtu, 'cible', ' %') ?>
  <?= statKpi('Stages', $nbStages, $nbTermines . ' terminé(s)', 'stage') ?>
  <?= statKpi('Candidatures', $nbCand, 'déposées par vos étudiants', 'stats') ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Candidatures de vos étudiants', '12 derniers mois', etuSvgAires($moisL, $moisV, 'candidature(s)', 'mois'), array_sum($moisV) === 0) ?>
  <?= statCarte('col-xl-5', 'Avancement des stages', 'Répartition', etuSvgDonut($parts, 'AU TOTAL'), $parts === []) ?>
</div>

<div class="row g-4 mb-4">
  <?= statCarte('col-xl-7', 'Taux de placement par filière', 'En %', etuHtmlBarres($filL, $filTaux, '%'), $fil === []) ?>
  <?= statCarte('col-xl-5', 'Entreprises d\'accueil', 'Top 8', etuHtmlClassement(array_column($ent, 'nom'), array_map('intval', array_column($ent, 'n')), 'stagiaire'), $ent === []) ?>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
