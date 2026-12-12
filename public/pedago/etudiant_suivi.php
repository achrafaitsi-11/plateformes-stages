<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';

$user = requireRole('pedago');
$pdo = getPdo();
$pedagoId = currentProfileId('responsables_pedago');
autoriser($pedagoId !== null);

$etudiantId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$etudiantId) {
    erreur(404, 'Étudiant introuvable.');
}

$stmtEtu = $pdo->prepare(
    'SELECT e.*, u.email, f.code AS filiere_code, f.nom AS filiere_libelle,
            etab.nom AS etab_nom,
            rp.nom AS ped_nom, rp.prenom AS ped_prenom
     FROM etudiants e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     LEFT JOIN etablissements etab ON etab.id = e.etablissement_id
     LEFT JOIN responsables_pedago rp ON rp.id = e.encadrant_pedago_id
     WHERE e.id = ?'
);
$stmtEtu->execute([$etudiantId]);
$etudiant = exigerTrouve($stmtEtu->fetch(), 'Étudiant introuvable.');
autoriser(pedagoPeutVoirEtudiant($pedagoId, (int)$etudiantId));

// Stage le plus récent de l'étudiant
$stmtStage = $pdo->prepare(
    'SELECT s.*, o.titre AS offre_titre, en.raison_sociale, en.ville AS ent_ville,
            rp.nom AS stage_ped_nom, rp.prenom AS stage_ped_prenom
     FROM stages s
     JOIN offres o ON o.id = s.offre_id
     JOIN entreprises en ON en.id = s.entreprise_id
     LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
     WHERE s.etudiant_id = ?
     ORDER BY s.created_at DESC, s.id DESC
     LIMIT 1'
);
$stmtStage->execute([$etudiantId]);
$stage = $stmtStage->fetch() ?: null;

// Traitement POST : commentaire sur une entrée du journal d'activités
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $stage !== null) {
    csrf_check();
    $action = postTexte('action', 30);

    if ($action === 'commenter_activite') {
        $activiteId = postEntier('activite_id');
        $commentaire = postTexte('commentaire_encadrant', 2000);

        if ($activiteId === null) {
            flash('danger', 'Entrée du journal invalide.');
        } else {
            $stmtAct = $pdo->prepare('SELECT id, semaine FROM activites_stage WHERE id = ? AND stage_id = ?');
            $stmtAct->execute([$activiteId, (int)$stage['id']]);
            $act = exigerTrouve($stmtAct->fetch(), 'Entrée du journal introuvable.');

            $pdo->prepare('UPDATE activites_stage SET commentaire_encadrant = ? WHERE id = ? AND stage_id = ?')
                ->execute([$commentaire !== '' ? $commentaire : null, $activiteId, (int)$stage['id']]);

            if ($commentaire !== '') {
                notify(
                    (int)$etudiant['user_id'],
                    'stage',
                    'Votre encadrant pédagogique a commenté votre journal (semaine du ' . date('d/m/Y', strtotime((string)$act['semaine'])) . ').',
                    '/etudiant/mon_stage.php'
                );
            }
            journaliser('activite_commentee', 'activite #' . $activiteId);
            flash('success', 'Commentaire enregistré.');
        }
    }
    redirect('/pedago/etudiant_suivi.php?id=' . $etudiantId);
}

// CV principal de l'étudiant
$stmtCv = $pdo->prepare('SELECT id, nom FROM cv WHERE etudiant_id = ? ORDER BY principal DESC, id DESC LIMIT 1');
$stmtCv->execute([$etudiantId]);
$cv = $stmtCv->fetch() ?: null;

// Compétences, langues et certifications de l'étudiant (tables M4/M5)
$stmtComp = $pdo->prepare(
    'SELECT c.nom, ce.niveau
     FROM competences_etudiant ce
     JOIN competences c ON c.id = ce.competence_id
     WHERE ce.etudiant_id = ?
     ORDER BY c.nom'
);
$stmtComp->execute([$etudiantId]);
$competences = $stmtComp->fetchAll();

$stmtLang = $pdo->prepare('SELECT langue, niveau FROM langues_etudiant WHERE etudiant_id = ? ORDER BY langue');
$stmtLang->execute([$etudiantId]);
$langues = $stmtLang->fetchAll();

$stmtCert = $pdo->prepare('SELECT id, intitule, organisme, fichier FROM certifications WHERE etudiant_id = ? ORDER BY id DESC');
$stmtCert->execute([$etudiantId]);
$certifications = $stmtCert->fetchAll();

$activites = [];
$rapports = [];
$avancement = null;
if ($stage !== null) {
    $stmtA = $pdo->prepare('SELECT * FROM activites_stage WHERE stage_id = ? ORDER BY semaine DESC, id DESC');
    $stmtA->execute([(int)$stage['id']]);
    $activites = $stmtA->fetchAll();

    $stmtR = $pdo->prepare('SELECT * FROM rapports_stage WHERE stage_id = ? ORDER BY version DESC');
    $stmtR->execute([(int)$stage['id']]);
    $rapports = $stmtR->fetchAll();

    if ($stage['date_debut'] && $stage['date_fin'] && $stage['date_fin'] > $stage['date_debut']) {
        $debut = strtotime((string)$stage['date_debut']);
        $fin = strtotime((string)$stage['date_fin']);
        $avancement = (int)max(0, min(100, round((time() - $debut) / ($fin - $debut) * 100)));
    }
}

$pageTitle = 'Suivi : ' . $etudiant['prenom'] . ' ' . $etudiant['nom'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="h3 mb-0"><?= e($etudiant['prenom'] . ' ' . $etudiant['nom']) ?></h1>
    <small class="text-muted">
      CNE : <?= e($etudiant['cne']) ?>
      <?= $etudiant['etab_nom'] ? ' · ' . e($etudiant['etab_nom']) : '' ?>
      <?= $etudiant['filiere_code'] ? ' · ' . e($etudiant['filiere_code']) : '' ?>
      <?= $etudiant['niveau'] ? ' · ' . e($etudiant['niveau']) : '' ?>
      <?= $etudiant['annee_universitaire'] ? ' (' . e($etudiant['annee_universitaire']) . ')' : '' ?>
    </small>
  </div>
  <div class="d-flex gap-2">
    <?php if ($cv): ?>
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/download.php?t=cv&amp;id=<?= (int)$cv['id'] ?>" target="_blank" rel="noopener">Télécharger CV</a>
    <?php endif; ?>
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/pedago/etudiants.php">&larr; Étudiants</a>
  </div>
</div>

<div class="card card-body mb-4 small">
  <div class="row g-3">
    <div class="col-md-4">
      <strong>Contact :</strong><br>
      <?= e($etudiant['email']) ?>
      <?= $etudiant['telephone'] ? '<br>' . e($etudiant['telephone']) : '' ?>
      <?= $etudiant['ville'] ? '<br>' . e($etudiant['ville']) : '' ?>
    </div>
    <div class="col-md-4">
      <strong>Compétences :</strong><br>
      <?php if (!$competences): ?>
        <span class="text-muted">Aucune compétence renseignée</span>
      <?php else: ?>
        <?php foreach ($competences as $comp): ?>
          <span class="badge bg-secondary me-1 mb-1"><?= e($comp['nom']) ?></span>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <div class="col-md-4">
      <strong>Langues &amp; certifications :</strong><br>
      <?php if ($langues): ?>
        <?= implode(', ', array_map(static fn(array $l): string => e($l['langue'] . ' (' . $l['niveau'] . ')'), $langues)) ?><br>
      <?php endif; ?>
      <?php foreach ($certifications as $cert): ?>
        <div>
          <?= e($cert['intitule']) ?><?= $cert['organisme'] ? ' (' . e($cert['organisme']) . ')' : '' ?>
          <?php if (!empty($cert['fichier'])): ?>
            — <a href="<?= e(BASE_URL) ?>/download.php?t=certification&amp;id=<?= (int)$cert['id'] ?>" target="_blank" rel="noopener">PDF</a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$langues && !$certifications): ?>
        <span class="text-muted">Non renseigné</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($stage === null): ?>
  <div class="alert alert-light border">
    Cet étudiant n'a pas encore de stage enregistré.
  </div>
<?php else: ?>
  <div class="card card-body mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2 class="h5 mb-1"><?= e($stage['sujet'] ?: $stage['offre_titre']) ?></h2>
        <div class="text-muted">
          <?= e($stage['raison_sociale']) ?><?= $stage['ent_ville'] ? ' · ' . e($stage['ent_ville']) : '' ?>
        </div>
      </div>
      <div class="d-flex gap-2 align-items-center">
        <?= badgeStatutStage((string)$stage['statut']) ?>
        <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/pedago/valider_stage.php?id=<?= (int)$stage['id'] ?>">Valider / Évaluer</a>
        <?php $stConv = stageConversation((int)$stage['id']); ?>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$stage['id'] ?>&amp;avec=<?= (int)$stConv['etudiant_user_id'] ?>">Écrire à l'étudiant</a>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$stage['id'] ?>&amp;avec=<?= (int)$stConv['entreprise_user_id'] ?>">Écrire à l'entreprise</a>
      </div>
    </div>

    <div class="row g-3 small">
      <div class="col-md-4">
        <strong>Période :</strong><br>
        <?= $stage['date_debut'] ? e(date('d/m/Y', strtotime((string)$stage['date_debut']))) : '—' ?>
        &rarr;
        <?= $stage['date_fin'] ? e(date('d/m/Y', strtotime((string)$stage['date_fin']))) : '—' ?>
      </div>
      <div class="col-md-4">
        <strong>Encadrant entreprise :</strong><br>
        <?= e($stage['encadrant_entreprise_nom'] ?: 'Non renseigné') ?>
        <?= $stage['encadrant_entreprise_email'] ? ' (' . e($stage['encadrant_entreprise_email']) . ')' : '' ?>
      </div>
      <div class="col-md-4">
        <strong>Encadrant pédagogique :</strong><br>
        <?= $stage['stage_ped_nom'] ? e($stage['stage_ped_prenom'] . ' ' . $stage['stage_ped_nom']) : 'Non assigné' ?>
      </div>
    </div>
    <?php if ($avancement !== null): ?>
      <div class="mt-3">
        <div class="small text-muted mb-1">Temps écoulé</div>
        <?= etuBarreProgression($avancement) ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header"><strong>Journal d'activités (<?= count($activites) ?>)</strong></div>
        <div class="card-body">
          <?php if (!$activites): ?>
            <p class="text-muted mb-0">Aucune activité saisie par l'étudiant pour le moment.</p>
          <?php else: ?>
            <?php foreach ($activites as $act): ?>
              <div class="border rounded p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <strong>Semaine du <?= e(date('d/m/Y', strtotime((string)$act['semaine']))) ?></strong>
                  <span class="small text-muted"><?= e(date('d/m/Y', strtotime((string)$act['created_at']))) ?></span>
                </div>
                <p class="mb-2"><?= nl2br(e((string)$act['description'])) ?></p>
                <form method="post" class="mt-2">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="commenter_activite">
                  <input type="hidden" name="activite_id" value="<?= (int)$act['id'] ?>">
                  <label class="form-label small mb-1" for="comm-<?= (int)$act['id'] ?>">Commentaire de l'encadrant</label>
                  <div class="input-group input-group-sm">
                    <textarea id="comm-<?= (int)$act['id'] ?>" name="commentaire_encadrant" class="form-control" rows="2" placeholder="Ajouter une remarque ou validation de semaine…"><?= e((string)($act['commentaire_encadrant'] ?? '')) ?></textarea>
                    <button type="submit" class="btn btn-outline-primary">Enregistrer</button>
                  </div>
                </form>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
          <strong>Rapports déposés (<?= count($rapports) ?>)</strong>
          <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/pedago/rapports.php?stage_id=<?= (int)$stage['id'] ?>">Gérer</a>
        </div>
        <div class="card-body">
          <?php if (!$rapports): ?>
            <p class="text-muted mb-0">Aucun rapport déposé pour ce stage.</p>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($rapports as $r): ?>
                <div class="list-group-item px-0">
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong>Version <?= (int)$r['version'] ?></strong>
                    <?= badgeStatutRapport((string)$r['statut']) ?>
                  </div>
                  <div class="small text-muted mb-2">Déposé le <?= e(date('d/m/Y H:i', strtotime((string)$r['depose_le']))) ?></div>
                  <?php if (!empty($r['commentaire'])): ?>
                    <div class="small mb-2"><em><?= nl2br(e((string)$r['commentaire'])) ?></em></div>
                  <?php endif; ?>
                  <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/download.php?t=rapport&amp;id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">Télécharger PDF</a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
