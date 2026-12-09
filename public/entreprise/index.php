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

$notifications = listerNotifications((int)$user['id'], 5);

$pageTitle = 'Tableau de bord entreprise';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div class="d-flex align-items-center gap-3">
    <?php if (!empty($entreprise['logo'])): ?>
      <img src="<?= e(BASE_URL) ?>/download.php?t=logo&amp;id=<?= $entrepriseId ?>" alt="Logo" class="ent-logo-sm rounded border bg-white">
    <?php endif; ?>
    <div>
      <h1 class="h3 mb-0"><?= e($entreprise['raison_sociale']) ?></h1>
      <small class="text-muted"><?= e($entreprise['secteur'] ?: 'Espace entreprise') ?><?= $entreprise['ville'] ? ' · ' . e($entreprise['ville']) : '' ?></small>
    </div>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/profil.php">Mon profil</a>
    <?php if ($entreprise['statut_validation'] === 'validee'): ?>
      <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/entreprise/offre_nouvelle.php">+ Publier une offre</a>
    <?php else: ?>
      <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/entreprise/offre_nouvelle.php">+ Nouveau brouillon</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($entreprise['statut_validation'] !== 'validee'): ?>
  <div class="alert alert-warning">
    <strong>Compte entreprise en statut « <?= e($entreprise['statut_validation']) ?> » :</strong>
    vous pouvez préparer des brouillons d'offres, mais la publication n'est autorisée qu'après validation par un administrateur.
    <?php if (!empty($entreprise['motif_rejet'])): ?>
      <br>Motif indiqué : <?= e($entreprise['motif_rejet']) ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card h-100 border-0 shadow-sm ent-kpi-card">
      <div class="card-body">
        <div class="text-muted small">Offres actives</div>
        <div class="display-6 fw-bold text-primary"><?= $nbOffresActives ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/entreprise/offres.php?statut=publiee">Voir mes offres &rarr;</a>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card h-100 border-0 shadow-sm ent-kpi-card">
      <div class="card-body">
        <div class="text-muted small">Candidatures reçues</div>
        <div class="display-6 fw-bold"><?= $nbCandidaturesTotal ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php">Toutes les candidatures &rarr;</a>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card h-100 border-0 shadow-sm ent-kpi-card">
      <div class="card-body">
        <div class="text-muted small">Non traitées</div>
        <div class="display-6 fw-bold text-warning"><?= $nbCandidaturesNonTraitees ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php?statut=envoyee">Traiter maintenant &rarr;</a>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card h-100 border-0 shadow-sm ent-kpi-card">
      <div class="card-body">
        <div class="text-muted small">Stagiaires en cours</div>
        <div class="display-6 fw-bold text-success"><?= $nbStagiairesEnCours ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/entreprise/stagiaires.php">Gérer les stagiaires &rarr;</a>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0">Dernières candidatures reçues</h2>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php">Tout voir</a>
      </div>
      <div class="card-body p-0">
        <?php if (!$dernieresCandidatures): ?>
          <p class="text-muted p-3 mb-0">Aucune candidature reçue pour le moment.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Candidat</th>
                  <th>Offre</th>
                  <th>Statut</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($dernieresCandidatures as $c): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($c['prenom'] . ' ' . $c['nom']) ?></div>
                      <small class="text-muted"><?= e(trim(($c['filiere_code'] ?? '') . ' ' . ($c['niveau'] ?? ''))) ?></small>
                    </td>
                    <td>
                      <div class="text-truncate ent-col-titre"><?= e($c['offre_titre']) ?></div>
                      <small class="text-muted"><?= e(date('d/m/Y', strtotime((string)$c['created_at']))) ?></small>
                    </td>
                    <td><?= badgeStatutCandidature((string)$c['statut']) ?></td>
                    <td class="text-end">
                      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$c['id'] ?>">Ouvrir</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white">
        <h2 class="h6 mb-0">Candidatures par offre</h2>
      </div>
      <div class="card-body">
        <?php if (!$offresStats): ?>
          <p class="text-muted mb-0">Publiez votre première offre pour suivre les candidatures ici.</p>
        <?php else: ?>
          <?php foreach ($offresStats as $o):
            $pct = (int)round(((int)$o['nb_candidatures'] / $maxCand) * 100);
          ?>
            <div class="mb-3">
              <div class="d-flex justify-content-between small mb-1">
                <a class="text-decoration-none text-dark fw-medium text-truncate me-2" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php?offre_id=<?= (int)$o['id'] ?>">
                  <?= e($o['titre']) ?>
                </a>
                <span class="text-muted text-nowrap"><?= (int)$o['nb_candidatures'] ?> candidature(s)</span>
              </div>
              <div class="progress ent-progress">
                <div class="progress-bar" role="progressbar" style="width: <?= $pct ?>%" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0">Prochains entretiens</h2>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/entretiens.php">Agenda</a>
      </div>
      <div class="list-group list-group-flush">
        <?php if (!$prochainsEntretiens): ?>
          <div class="list-group-item text-muted">Aucun entretien à venir.</div>
        <?php else: ?>
          <?php foreach ($prochainsEntretiens as $ent): ?>
            <a class="list-group-item list-group-item-action" href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$ent['id'] ?>">
              <div class="d-flex justify-content-between">
                <strong><?= e($ent['prenom'] . ' ' . $ent['nom']) ?></strong>
                <span class="badge bg-warning text-dark"><?= e(date('d/m H:i', strtotime((string)$ent['date_entretien']))) ?></span>
              </div>
              <div class="small text-muted"><?= e($ent['offre_titre']) ?></div>
              <?php if (!empty($ent['lieu_entretien'])): ?>
                <div class="small text-muted"><?= e($ent['lieu_entretien']) ?></div>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0">Notifications récentes</h2>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/notifications.php">Toutes</a>
      </div>
      <div class="list-group list-group-flush">
        <?php if (!$notifications): ?>
          <div class="list-group-item text-muted">Aucune notification.</div>
        <?php else: ?>
          <?php foreach ($notifications as $n): ?>
            <a class="list-group-item list-group-item-action<?= (int)$n['lue'] === 0 ? ' fw-semibold' : '' ?>"
               href="<?= e(BASE_URL) ?>/notification_ouvrir.php?id=<?= (int)$n['id'] ?>">
              <div class="small"><?= e($n['message']) ?></div>
              <small class="text-muted"><?= e(date('d/m/Y H:i', strtotime((string)$n['created_at']))) ?></small>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
