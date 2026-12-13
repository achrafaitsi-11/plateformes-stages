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
require_once __DIR__ . '/../../includes/dash_ui.php';
$base = e(BASE_URL) . '/admin';
$aTraiter = $stats['entreprises_attente'] + $stats['etudiants_attente'] + $stats['pedagos_attente'];
?>

<div class="etu-dash">

  <!-- ===== Zone d'accueil ===== -->
  <section class="etu-scene" aria-label="Accueil">
    <span class="etu-scene-mot" aria-hidden="true">NEXORA</span>
    <div class="etu-scene-texte">
      <p class="etu-surtitre">Espace administrateur · <?= e(dashDateFr()) ?></p>
      <h1 class="etu-titre">Supervision de la <span class="etu-accent">plateforme</span></h1>
      <p class="etu-soustitre">Comptes, validations et paramètres, en un coup d'œil.</p>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" href="<?= $base ?>/statistiques.php">Statistiques</a>
        <a class="btn btn-outline-secondary" href="<?= $base ?>/utilisateurs.php">Utilisateurs</a>
        <a class="btn btn-outline-secondary" href="<?= $base ?>/journal_audit.php">Journal d'audit</a>
      </div>
    </div>

    <div class="etu-tuiles" aria-label="Indicateurs clés">
      <div class="etu-tuiles-grille">
        <a class="etu-tuile" href="<?= $base ?>/validation_entreprises.php?statut=en_attente">
          <strong><?= (int)$stats['entreprises_attente'] ?></strong><span>Entreprises en attente</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/validation_etudiants.php?statut=en_attente">
          <strong><?= (int)$stats['etudiants_attente'] ?></strong><span>Étudiants en attente</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/utilisateurs.php">
          <strong><?= (int)$stats['utilisateurs_total'] ?></strong><span>Utilisateurs inscrits</span>
        </a>
        <a class="etu-tuile" href="<?= $base ?>/offres_moderation.php">
          <strong><?= (int)$stats['offres_publiees'] ?></strong><span>Offres publiées</span>
        </a>
      </div>
      <?php if ($aTraiter > 0): ?>
        <a class="etu-tuile-alerte" href="<?= $base ?>/validation_entreprises.php?statut=en_attente">
          <i></i><span><?= (int)$aTraiter ?> demande(s) à traiter</span><b>Ouvrir</b>
        </a>
      <?php endif; ?>
    </div>
  </section>

  <!-- ===== Rangée du bas : taux de placement + candidatures par mois ===== -->
  <div class="etu-bas">
    <section class="etu-panneau etu-mix etu-vient-bas" style="--i:0">
      <header class="etu-panneau-tete">
        <div><h2>Taux de placement</h2><p><?= (int)$placement['places'] ?> placé(s) sur <?= (int)$placement['total'] ?></p></div>
        <a class="etu-rond-mini" href="<?= $base ?>/statistiques.php" title="Statistiques"><?= etuIcone('fleche') ?></a>
      </header>
      <div class="etu-mix-corps justify-content-center"><?= etuSvgAnneau((int)$placement['taux']) ?></div>
    </section>

    <section class="etu-panneau etu-activite etu-vient-bas" style="--i:1">
      <header class="etu-panneau-tete">
        <div><h2>Candidatures par mois</h2><p>12 derniers mois</p></div>
        <a class="etu-rond-mini" href="<?= $base ?>/statistiques.php" title="Statistiques"><?= etuIcone('fleche') ?></a>
      </header>
      <div class="etu-glisse"><div class="etu-vue" style="--k:1">
        <?php if (array_sum($parMois['valeurs']) === 0): ?>
          <p class="etu-vide">Aucune candidature sur les 12 derniers mois.</p>
        <?php else: ?>
          <?= etuSvgAires($parMois['etiquettes'], $parMois['valeurs'], 'candidature(s)', 'mois') ?>
        <?php endif; ?>
      </div></div>
    </section>
  </div>

  <!-- ===== Colonne de droite ===== -->
  <aside class="etu-droite" aria-label="Indicateurs">

    <?= dashPanneauDroiteDebut("Vue d'ensemble", '', BASE_URL . '/admin/statistiques.php', 0) ?>
      <div class="etu-kpis">
        <?= dashKpi('Étudiants actifs', $stats['etudiants_actifs'], $stats['etudiants_attente'] . ' en attente') ?>
        <?= dashKpi('Entreprises', $stats['entreprises_validees'], $stats['entreprises_attente'] . ' en attente') ?>
        <?= dashKpi('Offres publiées', $stats['offres_publiees'], 'En ligne') ?>
        <?= dashKpi('Stages', $stats['stages_total'], 'Conventions') ?>
      </div>
    </section>

    <?= dashPanneauDroiteDebut('Accès rapides', '', BASE_URL . '/admin/utilisateurs.php', 1, 'etu-messages') ?>
      <?= dashLienIcone(BASE_URL . '/admin/validation_entreprises.php', 'valider', 'Validation des entreprises', 'Demandes d\'inscription', (int)$stats['entreprises_attente']) ?>
      <?= dashLienIcone(BASE_URL . '/admin/pedagos.php', 'utilisateurs', 'Responsables pédagogiques', 'Comptes et codes d\'invitation', (int)$stats['pedagos_attente']) ?>
      <?= dashLienIcone(BASE_URL . '/admin/parametres.php', 'reglages', 'Paramètres', 'Domaines autorisés, réglages') ?>
    </section>

    <?= dashPanneauDroiteDebut('Dernières actions', 'Journal d\'audit', BASE_URL . '/admin/journal_audit.php', 2, 'etu-messages') ?>
      <?php foreach (array_slice($logsRecents, 0, 3) as $l): ?>
        <?= dashLigne(
            BASE_URL . '/admin/journal_audit.php',
            (string)($l['email'] ?? 'système'),
            etuIlYa((string)$l['created_at']),
            e((string)$l['action'])
        ) ?>
      <?php endforeach; ?>
    </section>
  </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
