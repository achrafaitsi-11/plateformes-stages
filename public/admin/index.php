<?php
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_graphiques.php';
require_once __DIR__ . '/../../includes/stats_plateforme.php';

$admin = requireRole('admin');
$pdo = getPdo();

$stats = [
    'entreprises_attente' => (int)$pdo->query("SELECT COUNT(*) FROM entreprises WHERE statut_validation = 'en_attente'")->fetchColumn(),
    'entreprises_validees' => (int)$pdo->query("SELECT COUNT(*) FROM entreprises WHERE statut_validation = 'validee'")->fetchColumn(),
    'etudiants_attente' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'etudiant' AND statut = 'en_attente'")->fetchColumn(),
    'etudiants_actifs' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'etudiant' AND statut = 'actif'")->fetchColumn(),
    'pedagos_attente' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'pedago' AND statut = 'en_attente'")->fetchColumn(),
    'utilisateurs_total' => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'offres_publiees' => (int)$pdo->query("SELECT COUNT(*) FROM offres WHERE statut = 'publiee'")->fetchColumn(),
    'stages_total' => (int)$pdo->query("SELECT COUNT(*) FROM stages")->fetchColumn(),
];

$logsRecents = $pdo->query(
    'SELECT j.created_at, j.action, j.detail, j.ip, u.email
     FROM journal_audit j
     LEFT JOIN users u ON u.id = j.user_id
     ORDER BY j.id DESC
     LIMIT 8'
)->fetchAll();

// Graphiques (M5, T69) : mêmes fonctions que admin/statistiques.php
$parMois = statCandidaturesParMois($pdo);
$topDomaines = array_slice(statOffresParDomaine($pdo), 0, 8);
$placement = statPlacement($pdo);

$pageTitle = 'Tableau de bord Admin';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="h3 mb-1">Espace Administrateur</h1>
    <p class="text-muted mb-0">Supervision des comptes, validations et paramètres de la plateforme.</p>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-3">
    <div class="card border-warning h-100">
      <div class="card-body">
        <div class="text-muted small">Entreprises en attente</div>
        <div class="fs-2 fw-bold text-warning"><?= $stats['entreprises_attente'] ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/admin/validation_entreprises.php?statut=en_attente">Traiter les demandes →</a>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card border-info h-100">
      <div class="card-body">
        <div class="text-muted small">Étudiants en attente</div>
        <div class="fs-2 fw-bold text-info"><?= $stats['etudiants_attente'] ?></div>
        <a class="small text-decoration-none" href="<?= e(BASE_URL) ?>/admin/validation_etudiants.php?statut=en_attente">Vérifier les comptes →</a>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-muted small">Utilisateurs inscrits</div>
        <div class="fs-2 fw-bold"><?= $stats['utilisateurs_total'] ?></div>
        <div class="small text-muted"><?= $stats['etudiants_actifs'] ?> étudiants actifs · <?= $stats['entreprises_validees'] ?> entreprises validées</div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-muted small">Activité stages</div>
        <div class="fs-2 fw-bold"><?= $stats['offres_publiees'] ?></div>
        <div class="small text-muted">offres publiées · <?= $stats['stages_total'] ?> stages</div>
      </div>
    </div>
  </div>
</div>

<!-- Graphiques en SVG / HTML générés par PHP (aucun JavaScript) -->
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
  <h2 class="h5 mb-0">Activité de la plateforme</h2>
  <a class="small" href="<?= e(BASE_URL) ?>/admin/statistiques.php">Voir toutes les statistiques</a>
</div>
<div class="row g-3 mb-4">
  <div class="col-xl-5">
    <div class="card h-100">
      <div class="card-body">
        <h3 class="h6 card-title">Candidatures par mois (12 derniers mois)</h3>
        <?php if (array_sum($parMois['valeurs']) === 0): ?>
          <p class="text-muted mb-0">Aucune candidature sur les 12 derniers mois.</p>
        <?php else: ?>
          <?= etuSvgAires($parMois['etiquettes'], $parMois['valeurs'], 'candidature(s)', 'mois') ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-md-8 col-xl-5">
    <div class="card h-100">
      <div class="card-body">
        <h3 class="h6 card-title">Offres publiées par domaine (top 8)</h3>
        <?php if (!$topDomaines): ?>
          <p class="text-muted mb-0">Aucune offre publiée.</p>
        <?php else: ?>
          <?= etuHtmlClassement(array_column($topDomaines, 'libelle'), array_column($topDomaines, 'n'), 'offre') ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-md-4 col-xl-2">
    <div class="card h-100">
      <div class="card-body d-flex flex-column align-items-center text-center">
        <h3 class="h6 card-title">Taux de placement</h3>
        <?= etuSvgAnneau($placement['taux']) ?>
        <div class="small text-muted mt-2"><?= $placement['places'] ?> étudiant<?= $placement['places'] > 1 ? 's' : '' ?> placé<?= $placement['places'] > 1 ? 's' : '' ?> sur <?= $placement['total'] ?></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h2 class="h6 card-title">Validation des comptes</h2>
        <div class="d-grid gap-2 mt-3">
          <a class="btn btn-outline-primary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/validation_entreprises.php">
            Validation des entreprises
            <?php if ($stats['entreprises_attente'] > 0): ?><span class="badge bg-warning text-dark float-end"><?= $stats['entreprises_attente'] ?></span><?php endif; ?>
          </a>
          <a class="btn btn-outline-primary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/validation_etudiants.php">
            Validation des étudiants
            <?php if ($stats['etudiants_attente'] > 0): ?><span class="badge bg-info text-dark float-end"><?= $stats['etudiants_attente'] ?></span><?php endif; ?>
          </a>
          <a class="btn btn-outline-secondary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/utilisateurs.php">Gestion des utilisateurs</a>
        </div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h2 class="h6 card-title">Référentiels &amp; accès</h2>
        <div class="d-grid gap-2 mt-3">
          <a class="btn btn-outline-primary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/pedagos.php">
            Responsables péda &amp; codes d'invitation
            <?php if ($stats['pedagos_attente'] > 0): ?><span class="badge bg-warning text-dark float-end"><?= $stats['pedagos_attente'] ?></span><?php endif; ?>
          </a>
          <a class="btn btn-outline-secondary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/domaines.php">Domaines email autorisés / blacklist</a>
          <a class="btn btn-outline-secondary btn-sm text-start" href="<?= e(BASE_URL) ?>/admin/parametres.php">Paramètres de la plateforme</a>
        </div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h2 class="h6 card-title">Sécurité &amp; suivi</h2>
        <p class="small text-muted mb-3">Consultez l'historique complet des connexions, inscriptions et validations.</p>
        <a class="btn btn-outline-dark btn-sm w-100" href="<?= e(BASE_URL) ?>/admin/journal_audit.php">Ouvrir le journal d'audit</a>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-semibold">Dernières actions (journal d'audit)</span>
    <a class="small" href="<?= e(BASE_URL) ?>/admin/journal_audit.php">Tout voir</a>
  </div>
  <div class="table-responsive">
    <table class="table table-sm table-hover mb-0">
      <thead>
        <tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détail</th><th>IP</th></tr>
      </thead>
      <tbody>
        <?php if ($logsRecents === []): ?>
          <tr><td colspan="5" class="text-center text-muted py-3">Aucune entrée pour le moment.</td></tr>
        <?php else: foreach ($logsRecents as $l): ?>
          <tr>
            <td class="text-nowrap small"><?= e($l['created_at']) ?></td>
            <td class="small"><?= e($l['email'] ?? '—') ?></td>
            <td><code><?= e($l['action']) ?></code></td>
            <td class="small text-muted"><?= e($l['detail'] ?? '') ?></td>
            <td class="small text-muted"><?= e($l['ip'] ?? '') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
