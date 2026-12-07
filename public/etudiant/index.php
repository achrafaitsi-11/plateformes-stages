<?php
/**
 * Tableau de bord étudiant (cahier des charges §6.1).
 * Vue d'ensemble : complétude du profil, candidatures par statut, entretien à venir,
 * acceptations à confirmer, stage en cours et dernières offres.
 * Page en lecture seule : aucune action POST ici, les actions se font dans les pages dédiées.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

$s = $pdo->prepare('SELECT prenom, nom FROM etudiants WHERE id = ?');
$s->execute([$etudiantId]);
$etu = exigerTrouve($s->fetch(), 'Profil étudiant introuvable.');

$completude = etuCompletude($pdo, $etudiantId);

// Candidatures par statut
$q = $pdo->prepare('SELECT statut, COUNT(*) FROM candidatures WHERE etudiant_id = ? GROUP BY statut');
$q->execute([$etudiantId]);
$parStatut = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$totalCandidatures = array_sum(array_map('intval', $parStatut));

// Acceptations en attente de ma confirmation
$q = $pdo->prepare(
    "SELECT c.id, o.titre, en.raison_sociale FROM candidatures c
     JOIN offres o ON o.id = c.offre_id JOIN entreprises en ON en.id = o.entreprise_id
     WHERE c.etudiant_id = ? AND c.statut = 'acceptee' ORDER BY c.updated_at DESC"
);
$q->execute([$etudiantId]);
$aConfirmer = $q->fetchAll();

// Prochain entretien (le plus proche dans le futur)
$q = $pdo->prepare(
    "SELECT c.date_entretien, c.lieu_entretien, o.titre, en.raison_sociale FROM candidatures c
     JOIN offres o ON o.id = c.offre_id JOIN entreprises en ON en.id = o.entreprise_id
     WHERE c.etudiant_id = ? AND c.statut = 'entretien_planifie' AND c.date_entretien >= NOW()
     ORDER BY c.date_entretien ASC LIMIT 1"
);
$q->execute([$etudiantId]);
$entretien = $q->fetch() ?: null;

// Stage en cours (le plus récent, hors refusé / annulé)
$q = $pdo->prepare(
    "SELECT s.statut, s.date_debut, s.date_fin, o.titre, en.raison_sociale FROM stages s
     JOIN offres o ON o.id = s.offre_id JOIN entreprises en ON en.id = s.entreprise_id
     WHERE s.etudiant_id = ? AND s.statut NOT IN ('refuse', 'annule') ORDER BY s.created_at DESC LIMIT 1"
);
$q->execute([$etudiantId]);
$stage = $q->fetch() ?: null;

// Dernières offres ouvertes.
// TODO (avec M5, T68) : remplacer par les offres RECOMMANDÉES, triées par calculerScore().
$dernieres = $pdo->query(
    "SELECT o.id, o.titre, o.ville, en.raison_sociale FROM offres o
     JOIN entreprises en ON en.id = o.entreprise_id
     WHERE o.statut = 'publiee' AND (o.date_limite IS NULL OR o.date_limite >= CURDATE())
       AND en.statut_validation = 'validee'
     ORDER BY o.created_at DESC, o.id DESC LIMIT 3"
)->fetchAll();

$nbNotifs = nombreNotificationsNonLues((int)$user['id']);

$pageTitle = 'Tableau de bord';
require __DIR__ . '/../../includes/header.php';
?>
<?php
// Date du jour en français pour le bandeau d'accueil (sans dépendre de l'extension intl).
$jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$aujourdhui = $jours[(int)date('w')] . ' ' . (int)date('j') . ' ' . $mois[(int)date('n')] . ' ' . date('Y');
?>
<!-- Bandeau d'accueil : salutation, date et deux raccourcis -->
<section class="etu-hero mb-4">
  <p class="etu-surtitre">Espace étudiant · <?= e($aujourdhui) ?></p>
  <h1 class="etu-titre">Bonjour <span class="etu-accent"><?= e($etu['prenom']) ?></span></h1>
  <p class="etu-soustitre">Voici où en est ta recherche de stage aujourd'hui.</p>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/offres.php">Explorer les offres</a>
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/profil.php">Compléter mon profil</a>
  </div>
</section>

<?php foreach ($aConfirmer as $c): ?>
  <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Bonne nouvelle :</strong> <?= e($c['raison_sociale']) ?> a accepté ta candidature « <?= e($c['titre']) ?> ». Confirme ou décline la proposition.</span>
    <a class="btn btn-sm btn-success" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=acceptee">Répondre</a>
  </div>
<?php endforeach; ?>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card h-100 card-body etu-carte">
      <h2 class="h6 text-muted">Mon profil</h2>
      <div class="mb-2"><?= etuBarreProgression((int)$completude['pourcent']) ?></div>
      <?php if ($completude['manquants']): ?>
        <small>Prochaine étape : <a href="<?= e(BASE_URL . $completude['manquants'][0][1]) ?>"><?= e($completude['manquants'][0][0]) ?></a></small>
      <?php else: ?>
        <small class="text-success">Profil complet, bravo !</small>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100 card-body etu-carte">
      <h2 class="h6 text-muted">Mes candidatures</h2>
      <!-- data-count : le chiffre défile de 0 à sa valeur (assets/js/etudiant.js) -->
      <div class="display-6" data-count="<?= (int)$totalCandidatures ?>"><?= (int)$totalCandidatures ?></div>
      <div class="small">
        <?php foreach ($parStatut as $statut => $n): ?>
          <a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=<?= e((string)$statut) ?>"><?= etuStatutBadge((string)$statut) ?> <?= (int)$n ?></a>
        <?php endforeach; ?>
        <?php if (!$parStatut): ?><span class="text-muted">Aucune pour l'instant.</span><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100 card-body etu-carte">
      <h2 class="h6 text-muted">Prochain entretien</h2>
      <?php if ($entretien): ?>
        <div><strong><?= e(date('d/m/Y à H:i', strtotime((string)$entretien['date_entretien']))) ?></strong></div>
        <div class="small"><?= e($entretien['titre']) ?> · <?= e($entretien['raison_sociale']) ?></div>
        <?php if ($entretien['lieu_entretien']): ?><div class="small text-muted"><?= e($entretien['lieu_entretien']) ?></div><?php endif; ?>
      <?php else: ?>
        <span class="text-muted">Aucun entretien prévu.</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-md-6">
    <div class="card h-100 card-body etu-carte">
      <h2 class="h6 text-muted">Mon stage</h2>
      <?php if ($stage): ?>
        <div><strong><?= e($stage['titre']) ?></strong> <?= etuStageBadge((string)$stage['statut']) ?></div>
        <div class="small"><?= e($stage['raison_sociale']) ?> · du <?= e(etuDate($stage['date_debut'])) ?> au <?= e(etuDate($stage['date_fin'])) ?></div>
        <a class="small" href="<?= e(BASE_URL) ?>/etudiant/mon_stage.php">Ouvrir mon suivi de stage</a>
      <?php else: ?>
        <span class="text-muted">Pas encore de stage. Il apparaît ici dès que tu confirmes une candidature acceptée.</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card h-100 card-body etu-carte">
      <h2 class="h6 text-muted">Dernières offres</h2>
      <?php foreach ($dernieres as $o): ?>
        <div class="mb-1"><a href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>"><?= e($o['titre']) ?></a>
          <span class="small text-muted">· <?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></span></div>
      <?php endforeach; ?>
      <?php if (!$dernieres): ?><span class="text-muted">Aucune offre ouverte pour le moment.</span><?php endif; ?>
      <a class="small mt-1" href="<?= e(BASE_URL) ?>/offres.php">Voir toutes les offres</a>
    </div>
  </div>
</div>
<?php if ($nbNotifs > 0): ?>
  <p class="mt-4 mb-0"><a href="<?= e(BASE_URL) ?>/notifications.php">Tu as <?= (int)$nbNotifs ?> notification<?= $nbNotifs > 1 ? 's' : '' ?> non lue<?= $nbNotifs > 1 ? 's' : '' ?>.</a></p>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
