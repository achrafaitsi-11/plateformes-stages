<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

$stageId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$stageId) {
    erreur(404, 'Stage introuvable.');
}

$stmt = $pdo->prepare(
    'SELECT s.*, o.titre AS offre_titre, o.type_stage, o.mode, o.ville AS offre_ville,
            e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom, e.cne, e.user_id AS etu_user_id,
            f.code AS filiere_code, f.nom AS filiere_libelle,
            en.raison_sociale, en.ville AS ent_ville, en.secteur,
            rp.nom AS ped_nom, rp.prenom AS ped_prenom
     FROM stages s
     JOIN offres o ON o.id = s.offre_id
     JOIN etudiants e ON e.id = s.etudiant_id
     JOIN entreprises en ON en.id = s.entreprise_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
     WHERE s.id = ?'
);
$stmt->execute([$stageId]);
$stage = exigerTrouve($stmt->fetch(), 'Stage introuvable.');
autoriser(pedagoPeutVoirStage($pedagoId, (int)$stageId));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 30);

    if ($action === 'maj_infos') {
        $sujet = postTexte('sujet', 255);
        $dateDebut = postTexte('date_debut', 10);
        $dateFin = postTexte('date_fin', 10);
        $encadrantId = postEntier('encadrant_pedago_id');

        if ($dateDebut !== '' && !dateValide($dateDebut)) {
            flash('danger', 'Date de début invalide.');
        } elseif ($dateFin !== '' && !dateValide($dateFin)) {
            flash('danger', 'Date de fin invalide.');
        } elseif ($dateDebut !== '' && $dateFin !== '' && $dateFin < $dateDebut) {
            flash('danger', 'La date de fin doit être postérieure à la date de début.');
        } else {
            if ($encadrantId !== null && $encadrantId > 0) {
                $chk = $pdo->prepare('SELECT id FROM responsables_pedago WHERE id = ?');
                $chk->execute([$encadrantId]);
                exigerTrouve($chk->fetch(), 'Encadrant pédagogique introuvable.');
                autoriser(encadrantAssignable($encadrantId, (int)$stage['etudiant_id']));
            } else {
                $encadrantId = null;
            }
            $pdo->prepare('UPDATE stages SET sujet = ?, date_debut = ?, date_fin = ?, encadrant_pedago_id = ? WHERE id = ?')
                ->execute([
                    $sujet !== '' ? $sujet : null,
                    $dateDebut !== '' ? $dateDebut : null,
                    $dateFin !== '' ? $dateFin : null,
                    $encadrantId,
                    $stageId,
                ]);
            journaliser('stage_maj_pedago', 'stage #' . $stageId);
            flash('success', 'Informations du stage enregistrées.');
        }
    } elseif ($action === 'changer_statut') {
        $nouveauStatut = postTexte('nouveau_statut', 30);
        $motif = postTexte('motif', 500);
        try {
            transitionStatutStage($stageId, $nouveauStatut, $motif !== '' ? $motif : null);
            flash('success', 'Statut du stage mis à jour.');
        } catch (Throwable $ex) {
            flash('danger', $ex->getMessage());
        }
    } elseif ($action === 'evaluer') {
        $evaluation = postTexte('evaluation_pedago', 5000);
        $cloturer = isset($_POST['marquer_termine']);

        $pdo->prepare('UPDATE stages SET evaluation_pedago = ? WHERE id = ?')
            ->execute([$evaluation !== '' ? $evaluation : null, $stageId]);
        journaliser('stage_evaluation_pedago', 'stage #' . $stageId);

        if ($cloturer && $stage['statut'] !== 'termine') {
            try {
                transitionStatutStage($stageId, 'termine', 'Évaluation pédagogique finalisée');
            } catch (Throwable $ex) {
                flash('warning', 'Évaluation enregistrée, mais transition vers Terminé impossible : ' . $ex->getMessage());
                redirect('/pedago/valider_stage.php?id=' . $stageId);
            }
        }
        flash('success', 'Évaluation pédagogique enregistrée.');
    }

    redirect('/pedago/valider_stage.php?id=' . $stageId);
}

$pedagos = pedagosAssignables((int)$stage['etudiant_id']);
$transitionsPossibles = STAGES_TRANSITIONS[$stage['statut']] ?? [];
$peutAttester = in_array($stage['statut'], ['rapport_valide', 'termine'], true);

$pageTitle = 'Gestion du stage #' . $stageId;
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="h3 mb-0">Gestion &amp; validation du stage</h1>
    <small class="text-muted">
      <?= e($stage['etu_prenom'] . ' ' . $stage['etu_nom']) ?> (<?= e($stage['cne']) ?>) · <?= e($stage['raison_sociale']) ?>
    </small>
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <?= badgeStatutStage((string)$stage['statut']) ?>
    <?php if ($peutAttester): ?>
      <a class="btn btn-sm btn-success" href="<?= e(BASE_URL) ?>/pedago/attestation.php?id=<?= $stageId ?>">Attestation imprimable</a>
    <?php endif; ?>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiant_suivi.php?id=<?= (int)$stage['etudiant_id'] ?>">Journal &amp; suivi</a>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/stages.php">&larr; Stages</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header"><strong>Informations du stage</strong></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="maj_infos">
          <div class="mb-3">
            <label class="form-label" for="stage-sujet">Sujet du stage</label>
            <input id="stage-sujet" type="text" name="sujet" class="form-control" maxlength="255" value="<?= e((string)($stage['sujet'] ?: $stage['offre_titre'])) ?>">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-md-6">
              <label class="form-label" for="stage-debut">Date de début</label>
              <input id="stage-debut" type="date" name="date_debut" class="form-control" value="<?= e((string)($stage['date_debut'] ?? '')) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="stage-fin">Date de fin</label>
              <input id="stage-fin" type="date" name="date_fin" class="form-control" value="<?= e((string)($stage['date_fin'] ?? '')) ?>">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="stage-pedago">Encadrant pédagogique</label>
            <select id="stage-pedago" name="encadrant_pedago_id" class="form-select">
              <option value="0">— Non assigné —</option>
              <?php foreach ($pedagos as $ped): ?>
                <option value="<?= (int)$ped['id'] ?>"<?= (int)$stage['encadrant_pedago_id'] === (int)$ped['id'] ? ' selected' : '' ?>>
                  <?= e($ped['prenom'] . ' ' . $ped['nom']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="small text-muted mb-3">
            <strong>Encadrant entreprise :</strong>
            <?= e($stage['encadrant_entreprise_nom'] ?: 'Non renseigné') ?>
            <?= $stage['encadrant_entreprise_email'] ? ' (' . e($stage['encadrant_entreprise_email']) . ')' : '' ?>
          </div>
          <button type="submit" class="btn btn-primary">Enregistrer les informations</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card mb-4">
      <div class="card-header"><strong>Validation &amp; transitions de statut</strong></div>
      <div class="card-body">
        <?php if (!$transitionsPossibles): ?>
          <p class="text-muted mb-0">Aucune transition supplémentaire disponible depuis le statut actuel.</p>
        <?php else: ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="changer_statut">
            <div class="mb-3">
              <label class="form-label" for="nouveau-statut">Nouveau statut</label>
              <select id="nouveau-statut" name="nouveau_statut" class="form-select">
                <?php foreach ($transitionsPossibles as $st): ?>
                  <option value="<?= e($st) ?>"><?= e(STAGES_STATUTS_META[$st][0] ?? $st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="motif-statut">Note / motif (optionnel)</label>
              <input id="motif-statut" type="text" name="motif" class="form-control" maxlength="500" placeholder="Ex. Sujet validé, convention conforme…">
            </div>
            <button type="submit" class="btn btn-warning">Appliquer la transition</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><strong>Évaluations de fin de stage</strong></div>
      <div class="card-body">
        <div class="mb-3">
          <div class="small fw-semibold text-muted mb-1">Appréciation de l'entreprise :</div>
          <div class="border rounded p-2 small">
            <?= $stage['evaluation_entreprise'] ? nl2br(e((string)$stage['evaluation_entreprise'])) : '<span class="text-muted">Pas encore renseignée par l\'entreprise.</span>' ?>
          </div>
        </div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="evaluer">
          <div class="mb-3">
            <label class="form-label" for="eval-pedago">Évaluation pédagogique</label>
            <textarea id="eval-pedago" name="evaluation_pedago" class="form-control" rows="4" placeholder="Appréciation globale, qualité du travail et de la soutenance…"><?= e((string)($stage['evaluation_pedago'] ?? '')) ?></textarea>
          </div>
          <?php if (in_array('termine', $transitionsPossibles, true)): ?>
            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" id="marquer-termine" name="marquer_termine" value="1">
              <label class="form-check-label" for="marquer-termine">Clôturer le stage (statut « Terminé »)</label>
            </div>
          <?php endif; ?>
          <button type="submit" class="btn btn-success">Enregistrer l'évaluation</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
