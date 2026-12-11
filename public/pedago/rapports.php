<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

// Traitement POST : mise à jour du statut d'un rapport + commentaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rapportId = postEntier('rapport_id');
    $nouveauStatut = postTexte('statut', 20);
    $commentaire = postTexte('commentaire', 2000);

    if ($rapportId === null || !array_key_exists($nouveauStatut, RAPPORTS_STATUTS_META)) {
        flash('danger', 'Paramètres de rapport invalides.');
        redirect('/pedago/rapports.php');
    }

    $stmtR = $pdo->prepare(
        'SELECT r.id, r.stage_id, r.version, s.statut AS stage_statut, s.sujet, e.user_id AS etu_user_id
         FROM rapports_stage r
         JOIN stages s ON s.id = r.stage_id
         JOIN etudiants e ON e.id = s.etudiant_id
         WHERE r.id = ?'
    );
    $stmtR->execute([$rapportId]);
    $rapport = exigerTrouve($stmtR->fetch(), 'Rapport introuvable.');
    autoriser(pedagoPeutVoirStage($pedagoId, (int)$rapport['stage_id']));

    $pdo->prepare('UPDATE rapports_stage SET statut = ?, commentaire = ? WHERE id = ?')
        ->execute([$nouveauStatut, $commentaire !== '' ? $commentaire : null, $rapportId]);

    // Synchronisation du statut du stage selon la décision sur le rapport
    $stageId = (int)$rapport['stage_id'];
    try {
        if ($nouveauStatut === 'en_revision' && $rapport['stage_statut'] === 'rapport_depose') {
            transitionStatutStage($stageId, 'rapport_en_revision');
        } elseif ($nouveauStatut === 'valide' && in_array($rapport['stage_statut'], ['rapport_depose', 'rapport_en_revision'], true)) {
            transitionStatutStage($stageId, 'rapport_valide');
        }
    } catch (RuntimeException $ex) {
        // Si le stage était déjà dans un statut ultérieur, on conserve l'état du stage sans bloquer.
    }

    $libelleStatut = RAPPORTS_STATUTS_META[$nouveauStatut][0] ?? $nouveauStatut;
    notify(
        (int)$rapport['etu_user_id'],
        'rapport',
        'Votre rapport (v' . (int)$rapport['version'] . ') est passé au statut : ' . $libelleStatut . '.',
        '/etudiant/mon_stage.php'
    );
    journaliser('rapport_statut', 'rapport #' . $rapportId . ' -> ' . $nouveauStatut);
    flash('success', 'Statut du rapport mis à jour (' . $libelleStatut . ').');

    $retourStage = filter_input(INPUT_GET, 'stage_id', FILTER_VALIDATE_INT);
    redirect('/pedago/rapports.php' . ($retourStage ? '?stage_id=' . $retourStage : ''));
}

$statutFiltre = (string)($_GET['statut'] ?? '');
$stageFiltre = filter_input(INPUT_GET, 'stage_id', FILTER_VALIDATE_INT) ?: 0;

// Périmètre : seulement les rapports des étudiants de ce responsable
[$sqlPerimetre, $params] = pedagoPerimetreSql($pedagoId, 'e', 's');
$where = [$sqlPerimetre];
if ($statutFiltre !== '' && array_key_exists($statutFiltre, RAPPORTS_STATUTS_META)) {
    $where[] = 'r.statut = ?';
    $params[] = $statutFiltre;
}
if ($stageFiltre > 0) {
    $where[] = 'r.stage_id = ?';
    $params[] = $stageFiltre;
}

$sqlFrom = 'FROM rapports_stage r
            JOIN stages s ON s.id = r.stage_id
            JOIN etudiants e ON e.id = s.etudiant_id
            JOIN entreprises en ON en.id = s.entreprise_id
            JOIN offres o ON o.id = s.offre_id
            WHERE ' . implode(' AND ', $where);

$stmtCount = $pdo->prepare('SELECT COUNT(*) ' . $sqlFrom);
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$p = paginer($total, 10);

$stmt = $pdo->prepare(
    'SELECT r.*, s.sujet, s.statut AS stage_statut,
            e.id AS etudiant_id, e.nom AS etu_nom, e.prenom AS etu_prenom, e.cne,
            en.raison_sociale, o.titre AS offre_titre
     ' . $sqlFrom . '
     ORDER BY FIELD(r.statut, "depose", "en_revision", "a_corriger", "valide"), r.depose_le DESC
     LIMIT ? OFFSET ?'
);
$pos = 1;
foreach ($params as $val) {
    $stmt->bindValue($pos++, $val);
}
$stmt->bindValue($pos++, $p['parPage'], PDO::PARAM_INT);
$stmt->bindValue($pos, $p['offset'], PDO::PARAM_INT);
$stmt->execute();
$rapports = $stmt->fetchAll();

$pageTitle = 'Rapports de stage';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Rapports de stage</h1>
    <small class="text-muted"><?= $total ?> rapport(s) déposé(s)</small>
  </div>
  <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/stages.php">Retour aux stages</a>
</div>

<form method="get" class="card card-body mb-4">
  <div class="row g-2 align-items-end">
    <?php if ($stageFiltre > 0): ?>
      <input type="hidden" name="stage_id" value="<?= $stageFiltre ?>">
    <?php endif; ?>
    <div class="col-md-4">
      <label class="form-label small mb-1" for="rap-statut">Statut du rapport</label>
      <select id="rap-statut" class="form-select form-select-sm" name="statut">
        <option value="">Tous les statuts</option>
        <?php foreach (RAPPORTS_STATUTS_META as $code => [$lib, $_]): ?>
          <option value="<?= e($code) ?>"<?= $statutFiltre === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary">Filtrer</button>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/rapports.php">Tous les rapports</a>
    </div>
  </div>
</form>

<?php if (!$rapports): ?>
  <div class="alert alert-light border">Aucun rapport à afficher.</div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($rapports as $r): ?>
      <div class="col-12">
        <div class="card card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
              <h2 class="h6 mb-1">
                <?= e($r['etu_prenom'] . ' ' . $r['etu_nom']) ?> (<?= e($r['cne']) ?>) — Version <?= (int)$r['version'] ?>
              </h2>
              <div class="small text-muted">
                <?= e($r['raison_sociale']) ?> · <?= e($r['sujet'] ?: $r['offre_titre']) ?> ·
                Déposé le <?= e(date('d/m/Y H:i', strtotime((string)$r['depose_le']))) ?>
              </div>
            </div>
            <div class="d-flex gap-2 align-items-center">
              <?= badgeStatutRapport((string)$r['statut']) ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/download.php?t=rapport&amp;id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">Télécharger PDF</a>
              <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/etudiant_suivi.php?id=<?= (int)$r['etudiant_id'] ?>">Suivi</a>
            </div>
          </div>

          <form method="post" class="row g-2 align-items-end mt-1">
            <?= csrf_field() ?>
            <input type="hidden" name="rapport_id" value="<?= (int)$r['id'] ?>">
            <div class="col-md-3">
              <label class="form-label small mb-1" for="st-<?= (int)$r['id'] ?>">Décision</label>
              <select id="st-<?= (int)$r['id'] ?>" name="statut" class="form-select form-select-sm">
                <?php foreach (RAPPORTS_STATUTS_META as $code => [$lib, $_]): ?>
                  <option value="<?= e($code) ?>"<?= $r['statut'] === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-7">
              <label class="form-label small mb-1" for="cm-<?= (int)$r['id'] ?>">Commentaire pédagogique</label>
              <input id="cm-<?= (int)$r['id'] ?>" type="text" name="commentaire" class="form-control form-control-sm" value="<?= e((string)($r['commentaire'] ?? '')) ?>" placeholder="Remarques, corrections demandées, appréciation…">
            </div>
            <div class="col-md-2">
              <button type="submit" class="btn btn-sm btn-primary w-100">Enregistrer</button>
            </div>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="mt-3"><?php afficherPagination($p); ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
