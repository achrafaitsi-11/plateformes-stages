<?php
/**
 * T34 + T63 (M4) : suivi de mes candidatures.
 * Actions : retirer, confirmer une acceptation, décliner une acceptation.
 * Tout changement de statut passe par changerStatutCandidature() (M3) : historique et notification inclus.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

/** action => [statuts de départ autorisés, nouveau statut, message de succès] */
const ETU_ACTIONS_CANDIDATURE = [
    'retirer'   => [['envoyee', 'en_cours_examen', 'preselectionnee', 'entretien_planifie'], 'retiree', 'Candidature retirée.'],
    'confirmer' => [['acceptee'], 'confirmee', "Acceptation confirmée : ton stage va être créé."],
    'decliner'  => [['acceptee'], 'retiree', 'Proposition déclinée.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);
    if (!isset(ETU_ACTIONS_CANDIDATURE[$action])) {
        erreur(400, 'Action inconnue.');
    }
    [$departs, $nouveauStatut, $succes] = ETU_ACTIONS_CANDIDATURE[$action];

    $s = $pdo->prepare('SELECT id, etudiant_id, statut FROM candidatures WHERE id = ?');
    $s->execute([postEntier('id') ?? 0]);
    $cand = exigerTrouve($s->fetch(), 'Candidature introuvable.');
    autoriser((int)$cand['etudiant_id'] === $etudiantId);   // anti-IDOR : seulement MES candidatures

    if (!in_array($cand['statut'], $departs, true)) {
        flash('warning', "Cette action n'est plus possible pour cette candidature (statut actuel : " . (ETU_STATUTS_CANDIDATURE[$cand['statut']][0] ?? $cand['statut']) . ').');
        redirect('/etudiant/candidatures.php');
    }

    try {
        changerStatutCandidature((int)$cand['id'], $nouveauStatut, (int)$user['id']);
        flash('success', $succes);
    } catch (LogicException $ex) {
        // Fonction pas encore livrée par M3 (stub) : on le dit clairement plutôt que d'afficher une erreur brute.
        flash('warning', "Cette action sera disponible dès que changerStatutCandidature() (M3) sera livrée.");
    } catch (Throwable $ex) {
        error_log('candidatures.php : ' . $ex->getMessage());
        flash('danger', "Action impossible pour le moment.");
    }
    redirect('/etudiant/candidatures.php');
}

// ---- Filtre par statut + compteurs ----
$parStatut = $pdo->prepare('SELECT statut, COUNT(*) FROM candidatures WHERE etudiant_id = ? GROUP BY statut');
$parStatut->execute([$etudiantId]);
$compteurs = $parStatut->fetchAll(PDO::FETCH_KEY_PAIR);
$total = array_sum(array_map('intval', $compteurs));

$filtre = etuGetTexte('statut', 30);
if (!array_key_exists($filtre, ETU_STATUTS_CANDIDATURE)) {
    $filtre = '';
}

$sql = 'SELECT ca.id, ca.statut, ca.created_at, ca.motif_refus, ca.date_entretien, ca.lieu_entretien,
               o.id AS offre_id, o.titre, en.raison_sociale,
               (SELECT COUNT(*) FROM stages s WHERE s.candidature_id = ca.id) AS a_un_stage
        FROM candidatures ca
        JOIN offres o ON o.id = ca.offre_id
        JOIN entreprises en ON en.id = o.entreprise_id
        WHERE ca.etudiant_id = ?' . ($filtre !== '' ? ' AND ca.statut = ?' : '') . '
        ORDER BY ca.created_at DESC, ca.id DESC';
$st = $pdo->prepare($sql);
$st->execute($filtre !== '' ? [$etudiantId, $filtre] : [$etudiantId]);
$candidatures = $st->fetchAll();

$pageTitle = 'Mes candidatures';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Mes candidatures</h1>
  <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/offres.php">Chercher des offres</a>
</div>

<ul class="nav nav-pills mb-3">
  <li class="nav-item"><a class="nav-link <?= $filtre === '' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php">Toutes (<?= (int)$total ?>)</a></li>
  <?php foreach (ETU_STATUTS_CANDIDATURE as $cle => [$lib]): if (empty($compteurs[$cle])) { continue; } ?>
    <li class="nav-item"><a class="nav-link <?= $filtre === $cle ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=<?= e($cle) ?>"><?= e($lib) ?> (<?= (int)$compteurs[$cle] ?>)</a></li>
  <?php endforeach; ?>
</ul>

<?php if (!$candidatures): ?>
  <div class="alert alert-light border">
    <?= $total === 0 ? "Tu n'as encore postulé à aucune offre." : 'Aucune candidature avec ce statut.' ?>
  </div>
<?php endif; ?>

<?php foreach ($candidatures as $c):
  $actions = [];
  foreach (ETU_ACTIONS_CANDIDATURE as $cle => [$departs]) {
      if (in_array($c['statut'], $departs, true)) {
          $actions[] = $cle;
      }
  } ?>
  <div class="card mb-3 etu-candidature">
    <div class="card-body">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
          <h2 class="h5 mb-1"><a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$c['offre_id'] ?>"><?= e($c['titre']) ?></a></h2>
          <div class="text-muted"><?= e($c['raison_sociale']) ?> · envoyée le <?= e(etuDate($c['created_at'])) ?></div>
        </div>
        <div><?= etuStatutBadge((string)$c['statut']) ?></div>
      </div>

      <?php if ($c['statut'] === 'entretien_planifie' && $c['date_entretien']): ?>
        <div class="alert alert-warning mt-3 mb-0">
          <strong>Entretien le <?= e(date('d/m/Y à H:i', (int)strtotime((string)$c['date_entretien']))) ?></strong>
          <?= $c['lieu_entretien'] ? ' : ' . e($c['lieu_entretien']) : '' ?>
        </div>
      <?php endif; ?>
      <?php if ($c['statut'] === 'refusee' && $c['motif_refus']): ?>
        <div class="alert alert-light border mt-3 mb-0"><strong>Motif :</strong> <?= e($c['motif_refus']) ?></div>
      <?php endif; ?>
      <?php if ($c['statut'] === 'acceptee'): ?>
        <div class="alert alert-success mt-3 mb-0">Bonne nouvelle : l'entreprise t'a accepté(e). Confirme pour lancer ton stage, ou décline si tu as choisi une autre offre.</div>
      <?php endif; ?>

      <div class="d-flex flex-wrap gap-2 mt-3">
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$c['id'] ?>">Messages</a>
        <?php if ($c['statut'] === 'confirmee' && (int)$c['a_un_stage'] > 0): ?>
          <a class="btn btn-sm btn-success" href="<?= e(BASE_URL) ?>/etudiant/mon_stage.php">Voir mon stage</a>
        <?php endif; ?>
        <?php foreach ($actions as $a):
          $libelles = ['retirer' => ['Retirer', 'outline-danger', 'Retirer cette candidature ?'],
                       'confirmer' => ['Confirmer mon stage', 'success', "Confirmer ce stage ? Cette décision engage ta candidature."],
                       'decliner' => ['Décliner', 'outline-danger', 'Décliner cette proposition ?']];
          [$lib, $style, $conf] = $libelles[$a]; ?>
          <form method="post" class="d-inline" data-confirm="<?= e($conf) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= e($a) ?>">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn btn-sm btn-<?= e($style) ?>" type="submit"><?= e($lib) ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<script src="<?= e(BASE_URL) ?>/assets/js/confirm.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
