<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$pdo = getPdo();

// Expiration automatique des offres échues (T61)
expirerOffresEchues($entrepriseId);

const STATUTS_STAGE_META = [
    'a_valider'           => ['À valider (péda)',  'warning text-dark'],
    'valide'              => ['Validé',            'info'],
    'en_cours'            => ['En cours',          'primary'],
    'rapport_depose'      => ['Rapport déposé',    'secondary'],
    'rapport_en_revision' => ['En révision',       'info'],
    'rapport_valide'      => ['Rapport validé',    'success'],
    'termine'             => ['Terminé',           'success'],
    'refuse'              => ['Refusé',            'danger'],
    'annule'              => ['Annulé',            'dark'],
];

// Mise à jour de l'encadrant entreprise et/ou de l'évaluation de fin de stage (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $stageId = postEntier('stage_id');
    if ($stageId !== null) {
        $stmt = $pdo->prepare('SELECT id, entreprise_id FROM stages WHERE id = ?');
        $stmt->execute([$stageId]);
        $stage = exigerTrouve($stmt->fetch(), 'Stage introuvable.');
        autoriser((int)$stage['entreprise_id'] === $entrepriseId);

        $encNom = postTexte('encadrant_entreprise_nom', 150);
        $encEmail = postTexte('encadrant_entreprise_email', 150);
        $eval = postTexte('evaluation_entreprise', 5000);

        if ($encEmail !== '' && !emailValide($encEmail)) {
            flash('danger', 'L\'email de l\'encadrant entreprise est invalide.');
        } else {
            $pdo->prepare(
                'UPDATE stages
                 SET encadrant_entreprise_nom = ?, encadrant_entreprise_email = ?, evaluation_entreprise = ?
                 WHERE id = ? AND entreprise_id = ?'
            )->execute([$encNom ?: null, $encEmail ?: null, $eval ?: null, $stageId, $entrepriseId]);
            journaliser('stage_maj_entreprise', 'stage #' . $stageId);
            flash('success', 'Informations du stagiaire enregistrées.');
        }
    }
    redirect('/entreprise/stagiaires.php');
}

$statutFiltre = (string)($_GET['statut'] ?? '');
$where = ['s.entreprise_id = ?'];
$params = [$entrepriseId];
if ($statutFiltre !== '' && array_key_exists($statutFiltre, STATUTS_STAGE_META)) {
    $where[] = 's.statut = ?';
    $params[] = $statutFiltre;
}

$stmt = $pdo->prepare(
    'SELECT s.*,
            o.titre AS offre_titre,
            e.nom AS etu_nom, e.prenom AS etu_prenom, e.telephone AS etu_tel,
            u.email AS etu_email,
            f.code AS filiere_code,
            rp.nom AS pedago_nom, rp.prenom AS pedago_prenom, rp.user_id AS pedago_user_id
     FROM stages s
     JOIN offres o ON o.id = s.offre_id
     JOIN etudiants e ON e.id = s.etudiant_id
     JOIN users u ON u.id = e.user_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY s.created_at DESC'
);
$stmt->execute($params);
$stages = $stmt->fetchAll();

// Candidatures acceptées ou confirmées en attente de création de stage (coordination M6)
$stmtAttente = $pdo->prepare(
    "SELECT c.id, c.statut, o.titre AS offre_titre, e.nom, e.prenom
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     JOIN etudiants e ON e.id = c.etudiant_id
     LEFT JOIN stages s ON s.candidature_id = c.id
     WHERE o.entreprise_id = ? AND c.statut IN ('acceptee', 'confirmee') AND s.id IS NULL
     ORDER BY c.updated_at DESC"
);
$stmtAttente->execute([$entrepriseId]);
$enAttenteStage = $stmtAttente->fetchAll();

$pageTitle = 'Mes stagiaires';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Gestion des stagiaires</h1>
    <small class="text-muted"><?= count($stages) ?> stage(s) enregistré(s)</small>
  </div>
  <form method="get" class="d-flex gap-2">
    <select class="form-select form-select-sm" name="statut">
      <option value="">Tous les statuts</option>
      <?php foreach (STATUTS_STAGE_META as $code => [$lib, $_]): ?>
        <option value="<?= e($code) ?>"<?= $statutFiltre === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary" type="submit">Filtrer</button>
  </form>
</div>

<?php if ($enAttenteStage): ?>
  <div class="alert alert-info">
    <strong>Candidatures acceptées en attente de confirmation / création de stage :</strong>
    <ul class="mb-0 mt-1 small">
      <?php foreach ($enAttenteStage as $a): ?>
        <li>
          <a href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$a['id'] ?>"><?= e($a['prenom'] . ' ' . $a['nom']) ?></a>
          — <?= e($a['offre_titre']) ?> (<?= badgeStatutCandidature((string)$a['statut']) ?>)
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if (!$stages): ?>
  <div class="alert alert-light border">
    Aucun stage en cours ou terminé pour le moment. Un stage apparaît ici dès qu'un étudiant accepté confirme sa candidature.
  </div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($stages as $s):
      [$sLib, $sCls] = STATUTS_STAGE_META[$s['statut']] ?? [$s['statut'], 'secondary'];
    ?>
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
              <strong><?= e($s['etu_prenom'] . ' ' . $s['etu_nom']) ?></strong>
              <?php if ($s['filiere_code']): ?><span class="text-muted small"> (<?= e($s['filiere_code']) ?>)</span><?php endif; ?>
            </div>
            <span class="badge bg-<?= e($sCls) ?>"><?= e($sLib) ?></span>
          </div>
          <div class="card-body">
            <div class="small mb-3">
              <div><strong>Sujet / offre :</strong> <?= e($s['sujet'] ?: $s['offre_titre']) ?></div>
              <div>
                <strong>Période :</strong>
                <?= $s['date_debut'] ? e(date('d/m/Y', strtotime((string)$s['date_debut']))) : '—' ?>
                &rarr;
                <?= $s['date_fin'] ? e(date('d/m/Y', strtotime((string)$s['date_fin']))) : '—' ?>
              </div>
              <div><strong>Contact stagiaire :</strong> <?= e($s['etu_email']) ?><?= $s['etu_tel'] ? ' · ' . e($s['etu_tel']) : '' ?></div>
              <div>
                <strong>Encadrant pédagogique :</strong>
                <?= $s['pedago_nom'] ? e($s['pedago_prenom'] . ' ' . $s['pedago_nom']) : '<span class="text-muted">Non assigné</span>' ?>
                <?php if (!empty($s['pedago_user_id'])): ?>
                  <br><a class="small" href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$s['id'] ?>&amp;avec=<?= (int)$s['pedago_user_id'] ?>">Écrire à l'encadrant</a>
                <?php endif; ?>
              </div>
            </div>

            <form method="post" class="border-top pt-3">
              <?= csrf_field() ?>
              <input type="hidden" name="stage_id" value="<?= (int)$s['id'] ?>">
              <div class="row g-2 mb-2">
                <div class="col-md-6">
                  <label class="form-label small" for="enc_nom_<?= (int)$s['id'] ?>">Encadrant entreprise</label>
                  <input class="form-control form-control-sm" id="enc_nom_<?= (int)$s['id'] ?>" name="encadrant_entreprise_nom" maxlength="150" value="<?= e($s['encadrant_entreprise_nom'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label small" for="enc_email_<?= (int)$s['id'] ?>">Email encadrant</label>
                  <input class="form-control form-control-sm" id="enc_email_<?= (int)$s['id'] ?>" name="encadrant_entreprise_email" type="email" maxlength="150" value="<?= e($s['encadrant_entreprise_email'] ?? '') ?>">
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label small" for="eval_<?= (int)$s['id'] ?>">Évaluation de fin de stage</label>
                <textarea class="form-control form-control-sm" id="eval_<?= (int)$s['id'] ?>" name="evaluation_entreprise" rows="3" maxlength="5000" placeholder="Appréciation du travail, assiduité, compétences acquises..."><?= e($s['evaluation_entreprise'] ?? '') ?></textarea>
              </div>
              <div class="d-flex justify-content-between align-items-center">
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$s['candidature_id'] ?>">Message</a>
                <button class="btn btn-sm btn-primary" type="submit">Enregistrer</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
