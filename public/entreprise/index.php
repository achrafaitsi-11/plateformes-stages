<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$user = currentUser();
$pdo = getPdo();

// Expiration automatique des offres échues (T61)
expirerOffresEchues($entrepriseId);

// Compteurs du tableau de bord
$stmt = $pdo->prepare("SELECT COUNT(*) FROM offres WHERE entreprise_id = ? AND statut = 'publiee'");
$stmt->execute([$entrepriseId]);
$nbOffresActives = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     WHERE o.entreprise_id = ?'
);
$stmt->execute([$entrepriseId]);
$nbCandidaturesTotal = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     WHERE o.entreprise_id = ? AND c.statut IN ('envoyee', 'en_cours_examen')"
);
$stmt->execute([$entrepriseId]);
$nbCandidaturesNonTraitees = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM stages
     WHERE entreprise_id = ? AND statut IN ('valide', 'en_cours', 'rapport_depose', 'rapport_en_revision', 'rapport_valide')"
);
$stmt->execute([$entrepriseId]);
$nbStagiairesEnCours = (int)$stmt->fetchColumn();

// Candidatures par offre (pour le graphique / répartition)
$stmt = $pdo->prepare(
    'SELECT o.id, o.titre, o.statut, COUNT(c.id) AS nb_candidatures
     FROM offres o
     LEFT JOIN candidatures c ON c.offre_id = o.id
     WHERE o.entreprise_id = ?
     GROUP BY o.id, o.titre, o.statut
     ORDER BY nb_candidatures DESC, o.created_at DESC
     LIMIT 6'
);
$stmt->execute([$entrepriseId]);
$offresStats = $stmt->fetchAll();
$maxCand = max(1, ...array_map(static fn(array $r): int => (int)$r['nb_candidatures'], $offresStats ?: [['nb_candidatures' => 1]]));

// Dernières candidatures reçues
$stmt = $pdo->prepare(
    'SELECT c.id, c.statut, c.created_at, c.score_matching,
            o.titre AS offre_titre,
            e.nom, e.prenom, e.niveau, f.code AS filiere_code
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     JOIN etudiants e ON e.id = c.etudiant_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     WHERE o.entreprise_id = ?
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT 5'
);
$stmt->execute([$entrepriseId]);
$dernieresCandidatures = $stmt->fetchAll();

// Entretiens à venir
$stmt = $pdo->prepare(
    "SELECT c.id, c.date_entretien, c.lieu_entretien, o.titre AS offre_titre, e.nom, e.prenom
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     JOIN etudiants e ON e.id = c.etudiant_id
     WHERE o.entreprise_id = ? AND c.statut = 'entretien_planifie' AND c.date_entretien IS NOT NULL AND c.date_entretien >= NOW()
     ORDER BY c.date_entretien ASC
     LIMIT 4"
);
$stmt->execute([$entrepriseId]);
$prochainsEntretiens = $stmt->fetchAll();

// Candidatures par statut (anneau) et candidatures reçues par jour (histogramme)
$stmt = $pdo->prepare(
    'SELECT c.statut, COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id
     WHERE o.entreprise_id = ? GROUP BY c.statut'
);
$stmt->execute([$entrepriseId]);
$parStatut = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Tableau de bord entreprise';
require __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/dash_ui.php';

$activiteJ = dashActiviteJours(
    $pdo,
    'SELECT DATE(c.created_at) AS jour, COUNT(*) FROM candidatures c JOIN offres o ON o.id = c.offre_id
     WHERE o.entreprise_id = ? AND c.created_at >= ? GROUP BY jour',
    [$entrepriseId]
);
$cetteSemaine = array_sum(array_slice($activiteJ['valeurs'], -7));
$mix = dashMixCandidatures($parStatut);
$retenues = (int)$mix[1][1];
$tauxRetenus = $nbCandidaturesTotal > 0 ? (int)round(100 * $retenues / $nbCandidaturesTotal) : 0;
$base = e(BASE_URL) . '/entreprise';
?>

<?php if ($entreprise['statut_validation'] !== 'validee'): ?>
  <div class="alert alert-warning mb-3">
    <strong>Compte entreprise en statut « <?= e($entreprise['statut_validation']) ?> » :</strong>
    vous pouvez préparer des brouillons d'offres, mais la publication n'est autorisée qu'après validation par un administrateur.
    <?php if (!empty($entreprise['motif_rejet'])): ?>
      <br>Motif indiqué : <?= e($entreprise['motif_rejet']) ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="etu-dash">

  <!-- ===== Zone d'accueil : texte à gauche, tuiles d'indicateurs à droite ===== -->
  <section class="etu-scene" aria-label="Accueil">
    <span class="etu-scene-mot" aria-hidden="true">NEXORA</span>
    <div class="etu-scene-texte">
      <p class="etu-surtitre">Espace entreprise · <?= e(dashDateFr()) ?></p>
      <h1 class="etu-titre"><span class="etu-accent"><?= e($entreprise['raison_sociale']) ?></span></h1>
      <p class="etu-soustitre"><?= e($entreprise['secteur'] ?: 'Vos offres et vos candidats, en un coup d\'œil.') ?><?= $entreprise['ville'] ? ' · ' . e($entreprise['ville']) : '' ?></p>
      <div class="d-flex gap-2 flex-wrap">
        <?php if ($entreprise['statut_validation'] === 'validee'): ?>
          <a class="btn btn-primary" href="<?= $base ?>/offre_nouvelle.php">+ Publier une offre</a>
        <?php else: ?>
          <a class="btn btn-outline-primary" href="<?= $base ?>/offre_nouvelle.php">+ Nouveau brouillon</a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= $base ?>/profil.php">Mon profil</a>
      </div>
    </div>

    <div class="etu-tuiles" aria-label="Indicateurs clés">
      <div class="etu-tuiles-grille">
        <a class="etu-tuile" href="<?= $base ?>/offres.php?statut=publiee">
          <strong><?= (int)$nbOffresActives ?></strong><span>Offres actives</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/candidatures.php">
          <strong><?= (int)$nbCandidaturesTotal ?></strong><span>Candidatures reçues</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/candidatures.php?statut=envoyee">
          <strong><?= (int)$nbCandidaturesNonTraitees ?></strong><span>Non traitées</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/stagiaires.php">
          <strong><?= (int)$nbStagiairesEnCours ?></strong><span>Stagiaires en cours</span>
        </a>
      </div>
      <?php if ($nbCandidaturesNonTraitees > 0): ?>
        <a class="etu-tuile-alerte" href="<?= $base ?>/candidatures.php?statut=envoyee">
          <i></i><span><?= (int)$nbCandidaturesNonTraitees ?> candidature(s) à traiter</span><b>Ouvrir</b>
        </a>
      <?php endif; ?>
    </div>
  </section>

  <!-- ===== Rangée du bas : anneau des candidatures + histogramme des candidatures reçues ===== -->
  <div class="etu-bas">
    <?= dashPanneauMix('Candidatures reçues', 'Répartition par état', BASE_URL . '/entreprise/candidatures.php', $mix, 'au total') ?>
    <?= dashPanneauActivite('Activité', 'Candidatures reçues, jour par jour', $activiteJ, 'candidature(s)') ?>
  </div>

  <!-- ===== Colonne de droite ===== -->
  <aside class="etu-droite" aria-label="Indicateurs">

    <?= dashPanneauDroiteDebut("Vue d'ensemble", '', BASE_URL . '/entreprise/candidatures.php', 0) ?>
      <div class="etu-kpis">
        <?= dashKpi('Candidatures', $nbCandidaturesTotal, $cetteSemaine > 0 ? '+' . $cetteSemaine . ' cette sem.' : 'Aucune cette sem.') ?>
        <?= dashKpi('Entretiens', count($prochainsEntretiens), $prochainsEntretiens ? 'À venir' : 'À planifier') ?>
        <?= dashKpi('Offres actives', $nbOffresActives, $nbStagiairesEnCours . ' stagiaire(s)') ?>
        <?= dashKpiJauge('Candidats retenus', $tauxRetenus, $retenues . ' sur ' . $nbCandidaturesTotal) ?>
      </div>
    </section>

    <?= dashPanneauDroiteDebut('Prochains entretiens', $prochainsEntretiens ? '' : 'Aucun entretien à venir', BASE_URL . '/entreprise/entretiens.php', 1, 'etu-messages') ?>
      <?php foreach (array_slice($prochainsEntretiens, 0, 3) as $en): ?>
        <?= dashLigne(
            BASE_URL . '/entreprise/candidat_profil.php?id=' . (int)$en['id'],
            trim($en['prenom'] . ' ' . $en['nom']),
            date('d/m à H\hi', strtotime((string)$en['date_entretien'])),
            e($en['offre_titre'])
        ) ?>
      <?php endforeach; ?>
    </section>

    <?= dashPanneauDroiteDebut('Dernières candidatures', '', BASE_URL . '/entreprise/candidatures.php', 2, 'etu-messages') ?>
      <?php if (!$dernieresCandidatures): ?>
        <p class="etu-vide">Aucune candidature reçue pour le moment.</p>
      <?php endif; ?>
      <?php foreach (array_slice($dernieresCandidatures, 0, 4) as $c): ?>
        <?= dashLigne(
            BASE_URL . '/entreprise/candidat_profil.php?id=' . (int)$c['id'],
            trim($c['prenom'] . ' ' . $c['nom']),
            etuIlYa((string)$c['created_at']),
            e($c['offre_titre'])
        ) ?>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
