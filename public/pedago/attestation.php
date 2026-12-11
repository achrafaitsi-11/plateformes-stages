<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$user = requireRole(['pedago', 'etudiant', 'admin']);
$pdo = getPdo();

$stageId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$stageId) {
    erreur(404, 'Stage introuvable.');
}

$stmt = $pdo->prepare(
    'SELECT s.*, o.titre AS offre_titre, o.type_stage,
            e.nom AS etu_nom, e.prenom AS etu_prenom, e.cne, e.niveau,
            f.nom AS filiere_libelle, f.code AS filiere_code,
            etab.nom AS etab_nom, etab.ville AS etab_ville,
            en.raison_sociale, en.ville AS ent_ville,
            rp.nom AS ped_nom, rp.prenom AS ped_prenom, rp.grade AS ped_grade
     FROM stages s
     JOIN offres o ON o.id = s.offre_id
     JOIN etudiants e ON e.id = s.etudiant_id
     JOIN entreprises en ON en.id = s.entreprise_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     LEFT JOIN etablissements etab ON etab.id = e.etablissement_id
     LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
     WHERE s.id = ?'
);
$stmt->execute([$stageId]);
$stage = exigerTrouve($stmt->fetch(), 'Stage introuvable.');

if ($user['role'] === 'etudiant') {
    autoriser((int)$stage['etudiant_id'] === currentProfileId('etudiants'));
} elseif ($user['role'] === 'pedago') {
    $pedagoIdAtt = currentProfileId('responsables_pedago');
    autoriser($pedagoIdAtt !== null && pedagoPeutVoirStage($pedagoIdAtt, (int)$stageId));
}

if (!in_array($stage['statut'], ['rapport_valide', 'termine'], true)) {
    flash('warning', "L'attestation est disponible une fois le rapport validé ou le stage terminé.");
    redirect($user['role'] === 'etudiant' ? '/etudiant/mon_stage.php' : '/pedago/valider_stage.php?id=' . $stageId);
}

$typeLibelle = TYPES_STAGE[$stage['type_stage']] ?? 'Stage';
$pageTitle = 'Attestation de stage';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 d-print-none">
  <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/<?= $user['role'] === 'etudiant' ? 'etudiant/mon_stage.php' : 'pedago/valider_stage.php?id=' . $stageId ?>">&larr; Retour</a>
  <button type="button" class="btn btn-primary" data-action="imprimer-attestation">Imprimer / Enregistrer en PDF</button>
</div>

<div class="card border p-4 p-md-5 bg-white text-dark mx-auto nx-attestation">
  <div class="text-center border-bottom pb-3 mb-4">
    <div class="text-uppercase small fw-semibold text-secondary">
      <?= e($stage['etab_nom'] ?: 'ENSA El Jadida') ?>
      <?= $stage['etab_ville'] ? ' — ' . e($stage['etab_ville']) : '' ?>
    </div>
    <h1 class="h3 fw-bold mt-2 mb-1">ATTESTATION DE VALIDATION DE STAGE</h1>
    <div class="small text-secondary">Référence : STAGE-<?= str_pad((string)$stageId, 5, '0', STR_PAD_LEFT) ?></div>
  </div>

  <p class="lh-lg">
    Le responsable pédagogique soussigné atteste que l'étudiant(e)
    <strong><?= e($stage['etu_prenom'] . ' ' . $stage['etu_nom']) ?></strong>
    (CNE : <strong><?= e($stage['cne']) ?></strong>),
    inscrit(e) en <strong><?= e($stage['filiere_libelle'] ?: ($stage['filiere_code'] ?: 'cycle d\'ingénieur')) ?></strong>
    <?= $stage['niveau'] ? '(' . e($stage['niveau']) . ')' : '' ?>,
    a effectué avec succès son <strong><?= e($typeLibelle) ?></strong> au sein de l'organisme
    <strong><?= e($stage['raison_sociale']) ?></strong><?= $stage['ent_ville'] ? ' (' . e($stage['ent_ville']) . ')' : '' ?>.
  </p>

  <div class="border rounded p-3 my-4 bg-light">
    <div><strong>Sujet :</strong> <?= e($stage['sujet'] ?: $stage['offre_titre']) ?></div>
    <div>
      <strong>Période :</strong>
      du <?= $stage['date_debut'] ? e(date('d/m/Y', strtotime((string)$stage['date_debut']))) : '—' ?>
      au <?= $stage['date_fin'] ? e(date('d/m/Y', strtotime((string)$stage['date_fin']))) : '—' ?>
    </div>
    <?php if (!empty($stage['encadrant_entreprise_nom'])): ?>
      <div><strong>Encadrant entreprise :</strong> <?= e($stage['encadrant_entreprise_nom']) ?></div>
    <?php endif; ?>
    <?php if (!empty($stage['ped_nom'])): ?>
      <div>
        <strong>Encadrant pédagogique :</strong>
        <?= e($stage['ped_prenom'] . ' ' . $stage['ped_nom']) ?>
        <?= $stage['ped_grade'] ? ' (' . e($stage['ped_grade']) . ')' : '' ?>
      </div>
    <?php endif; ?>
    <div><strong>Statut final :</strong> <?= e(STAGES_STATUTS_META[$stage['statut']][0] ?? $stage['statut']) ?></div>
  </div>

  <?php if (!empty($stage['evaluation_pedago'])): ?>
    <div class="mb-4">
      <strong>Appréciation pédagogique :</strong>
      <p class="mb-0 mt-1"><?= nl2br(e((string)$stage['evaluation_pedago'])) ?></p>
    </div>
  <?php endif; ?>

  <div class="d-flex justify-content-between align-items-end mt-5 pt-3">
    <div class="small text-secondary">
      Fait le <?= e(date('d/m/Y')) ?>
    </div>
    <div class="text-end">
      <div class="fw-semibold">Le Responsable Pédagogique</div>
      <div class="small text-secondary mt-4">Signature et cachet</div>
    </div>
  </div>
</div>

<script src="<?= e(BASE_URL) ?>/assets/js/pedago.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
