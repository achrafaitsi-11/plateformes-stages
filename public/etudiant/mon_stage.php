<?php
/**
 * T64 (M4) : « Mon stage ».
 * Une fois la candidature confirmée, M6 crée la ligne `stages` (creerStage). Cette page permet à l'étudiant de :
 *   - consulter les informations de son stage (entreprise, dates, encadrants, avancement) ;
 *   - tenir son journal d'activités (une entrée par semaine) ;
 *   - déposer son rapport de stage en PDF (versions successives).
 * Le responsable pédagogique (M6) commente le journal, valide le stage et le rapport.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const ETU_MAX_RAPPORT_BYTES = 10 * 1024 * 1024;                                  // 10 Mo
const ETU_STATUTS_JOURNAL_OUVERT = ['valide', 'en_cours', 'rapport_depose', 'rapport_en_revision'];
const ETU_STATUTS_RAPPORT_OUVERT = ['valide', 'en_cours', 'rapport_depose', 'rapport_en_revision'];

// ---- Mon stage le plus récent (un seul stage actif par étudiant en pratique) ----
$q = $pdo->prepare(
    'SELECT s.*, o.titre AS offre_titre, en.raison_sociale, en.ville AS ent_ville,
            rp.nom AS ped_nom, rp.prenom AS ped_prenom, rp.user_id AS ped_user_id
     FROM stages s
     JOIN offres o ON o.id = s.offre_id
     JOIN entreprises en ON en.id = s.entreprise_id
     LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
     WHERE s.etudiant_id = ?
     ORDER BY s.created_at DESC, s.id DESC LIMIT 1'
);
$q->execute([$etudiantId]);
$stage = $q->fetch() ?: null;

if ($stage !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);
    $stageId = (int)$stage['id'];   // on agit toujours sur MON stage, jamais sur un id reçu du navigateur

    if ($action === 'activite_ajouter') {
        $date = postTexte('semaine', 10);
        $texte = postTexte('description', 2000);
        if (!in_array($stage['statut'], ETU_STATUTS_JOURNAL_OUVERT, true)) {
            flash('warning', "Le journal n'est pas ouvert pour ce stage.");
        } elseif (!dateValide($date) || $date > date('Y-m-d')) {
            flash('danger', 'Choisis une date valide (pas dans le futur).');
        } elseif ($texte === '') {
            flash('danger', 'Décris tes activités de la semaine.');
        } else {
            // On range l'entrée sous le LUNDI de la semaine choisie.
            $lundi = date('Y-m-d', strtotime('monday this week', strtotime($date)));
            $pdo->prepare('INSERT INTO activites_stage (stage_id, semaine, description) VALUES (?, ?, ?)')
                ->execute([$stageId, $lundi, $texte]);
            flash('success', 'Activités enregistrées.');
        }
    } elseif ($action === 'activite_supprimer') {
        // Seulement les entrées de mon stage, et pas celles déjà commentées par l'encadrant.
        $pdo->prepare('DELETE FROM activites_stage WHERE id = ? AND stage_id = ? AND commentaire_encadrant IS NULL')
            ->execute([postEntier('id') ?? 0, $stageId]);
        flash('success', 'Entrée supprimée.');
    } elseif ($action === 'rapport_deposer') {
        if (!in_array($stage['statut'], ETU_STATUTS_RAPPORT_OUVERT, true)) {
            flash('warning', "Le dépôt du rapport n'est pas ouvert pour ce stage.");
            redirect('/etudiant/mon_stage.php');
        }
        $erreurUpload = $_FILES['rapport']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($erreurUpload === UPLOAD_ERR_INI_SIZE || $erreurUpload === UPLOAD_ERR_FORM_SIZE) {
            // PHP refuse avant même notre contrôle : limite upload_max_filesize du php.ini.
            flash('danger', 'Fichier trop volumineux pour la configuration PHP (upload_max_filesize).');
            redirect('/etudiant/mon_stage.php');
        }
        try {
            $stocke = uploadFichier($_FILES['rapport'] ?? [], 'rapports', ['application/pdf'], ETU_MAX_RAPPORT_BYTES);
        } catch (RuntimeException $ex) {
            flash('danger', $ex->getMessage());
            redirect('/etudiant/mon_stage.php');
        }
        try {
            $v = $pdo->prepare('SELECT COALESCE(MAX(version), 0) + 1 FROM rapports_stage WHERE stage_id = ?');
            $v->execute([$stageId]);
            $version = (int)$v->fetchColumn();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO rapports_stage (stage_id, fichier, version) VALUES (?, ?, ?)')->execute([$stageId, $stocke, $version]);
            // Premier dépôt : le stage passe à « rapport déposé ». Un nouveau dépôt pendant la révision garde son statut.
            // (À remplacer par la fonction de transition de M6 quand elle existera dans includes/stages.php.)
            if (in_array($stage['statut'], ['valide', 'en_cours'], true)) {
                $pdo->prepare("UPDATE stages SET statut = 'rapport_depose' WHERE id = ?")->execute([$stageId]);
            }
            $pdo->commit();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            @unlink(STORAGE_PATH . '/rapports/' . $stocke);   // pas de fichier orphelin
            error_log('mon_stage.php : ' . $ex->getMessage());
            flash('danger', "Impossible d'enregistrer le rapport.");
            redirect('/etudiant/mon_stage.php');
        }
        // On prévient le responsable pédagogique (si le stage en a un).
        if ($stage['ped_user_id']) {
            notify((int)$stage['ped_user_id'], 'stage', 'Rapport de stage déposé (version ' . $version . ') : ' . $stage['offre_titre'], '/pedago/stages.php');
        }
        flash('success', 'Rapport déposé (version ' . $version . ').');
    } else {
        erreur(400, 'Action inconnue.');
    }
    redirect('/etudiant/mon_stage.php');
}

// ---- Journal et rapports ----
$activites = $rapports = [];
$avancement = null;
if ($stage !== null) {
    $a = $pdo->prepare('SELECT * FROM activites_stage WHERE stage_id = ? ORDER BY semaine DESC, id DESC');
    $a->execute([$stage['id']]);
    $activites = $a->fetchAll();
    $r = $pdo->prepare('SELECT * FROM rapports_stage WHERE stage_id = ? ORDER BY version DESC');
    $r->execute([$stage['id']]);
    $rapports = $r->fetchAll();

    // Avancement = part du temps écoulé entre la date de début et la date de fin.
    if ($stage['date_debut'] && $stage['date_fin'] && $stage['date_fin'] > $stage['date_debut']) {
        $debut = strtotime($stage['date_debut']);
        $fin = strtotime($stage['date_fin']);
        $avancement = (int)max(0, min(100, round((time() - $debut) / ($fin - $debut) * 100)));
    }
}

$pageTitle = 'Mon stage';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-3">Mon stage</h1>

<?php if ($stage === null): ?>
  <div class="alert alert-light border">
    Tu n'as pas encore de stage. Il est créé automatiquement quand tu confirmes une candidature acceptée :
    consulte <a href="<?= e(BASE_URL) ?>/etudiant/candidatures.php">mes candidatures</a>.
  </div>
<?php else: ?>
  <div class="card card-body mb-4">
    <div class="d-flex justify-content-between flex-wrap gap-2">
      <div>
        <h2 class="h5 mb-1"><?= e($stage['sujet'] ?: $stage['offre_titre']) ?></h2>
        <div class="text-muted"><?= e($stage['raison_sociale']) ?><?= $stage['ent_ville'] ? ' · ' . e($stage['ent_ville']) : '' ?></div>
      </div>
      <div><?= etuStageBadge((string)$stage['statut']) ?></div>
    </div>
    <hr>
    <div class="row g-3">
      <div class="col-md-4"><strong>Début :</strong> <?= e(etuDate($stage['date_debut'])) ?><br><strong>Fin :</strong> <?= e(etuDate($stage['date_fin'])) ?></div>
      <div class="col-md-4"><strong>Encadrant entreprise :</strong><br>
        <?= $stage['encadrant_entreprise_nom'] ? e($stage['encadrant_entreprise_nom']) : '<span class="text-muted">Pas encore désigné</span>' ?></div>
      <div class="col-md-4"><strong>Encadrant pédagogique :</strong><br>
        <?= $stage['ped_nom'] ? e($stage['ped_prenom'] . ' ' . $stage['ped_nom']) : '<span class="text-muted">Pas encore désigné</span>' ?>
        <?php if ($stage['ped_user_id']): ?>
          <br><a class="btn btn-sm btn-outline-primary mt-1" href="<?= e(BASE_URL) ?>/conversation.php?s=<?= (int)$stage['id'] ?>&amp;avec=<?= (int)$stage['ped_user_id'] ?>">Écrire à mon encadrant</a>
        <?php endif; ?></div>
    </div>
    <?php if ($avancement !== null): ?>
      <div class="mt-3"><div class="small text-muted mb-1">Temps écoulé</div><?= etuBarreProgression($avancement) ?></div>
    <?php endif; ?>
    <?php if ($stage['statut'] === 'a_valider'): ?>
      <div class="alert alert-info mt-3 mb-0">Ton stage attend la validation de ton responsable pédagogique.</div>
    <?php endif; ?>
  </div>

  <!-- ===================== Journal d'activités ===================== -->
  <section class="card mb-4">
    <div class="card-header">Journal d'activités (<?= count($activites) ?>)</div>
    <ul class="list-group list-group-flush">
      <?php foreach ($activites as $act): ?>
        <li class="list-group-item">
          <div class="d-flex justify-content-between gap-3">
            <div>
              <strong>Semaine du <?= e(etuDate($act['semaine'])) ?></strong>
              <div class="texte-prewrap"><?= e($act['description']) ?></div>
              <?php if ($act['commentaire_encadrant']): ?>
                <div class="alert alert-secondary py-1 px-2 mt-2 mb-0 small"><strong>Commentaire de l'encadrant :</strong> <?= e($act['commentaire_encadrant']) ?></div>
              <?php endif; ?>
            </div>
            <?php if (!$act['commentaire_encadrant'] && in_array($stage['statut'], ETU_STATUTS_JOURNAL_OUVERT, true)): ?>
              <form method="post" data-confirm="Supprimer cette entrée ?">
                <?= csrf_field() ?><input type="hidden" name="action" value="activite_supprimer"><input type="hidden" name="id" value="<?= (int)$act['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
              </form>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
      <?php if (!$activites): ?><li class="list-group-item text-muted">Aucune entrée pour l'instant.</li><?php endif; ?>
    </ul>
    <?php if (in_array($stage['statut'], ETU_STATUTS_JOURNAL_OUVERT, true)): ?>
      <form method="post" class="card-body border-top row g-2">
        <?= csrf_field() ?><input type="hidden" name="action" value="activite_ajouter">
        <div class="col-md-3">
          <label class="form-label" for="semaine">Semaine concernée</label>
          <input class="form-control" type="date" id="semaine" name="semaine" max="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="col-md-9">
          <label class="form-label" for="description">Ce que j'ai fait cette semaine</label>
          <textarea class="form-control" id="description" name="description" rows="3" maxlength="2000" required></textarea>
        </div>
        <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Ajouter au journal</button></div>
      </form>
    <?php endif; ?>
  </section>

  <!-- ===================== Rapport de stage ===================== -->
  <section class="card mb-4">
    <div class="card-header">Rapport de stage</div>
    <ul class="list-group list-group-flush">
      <?php foreach ($rapports as $rap): [$lib, $couleur] = ETU_STATUTS_RAPPORT[$rap['statut']] ?? [$rap['statut'], 'secondary']; ?>
        <li class="list-group-item d-flex justify-content-between flex-wrap gap-2">
          <div>
            <strong>Version <?= (int)$rap['version'] ?></strong> <span class="badge bg-<?= e($couleur) ?>"><?= e($lib) ?></span>
            <div class="small text-muted">Déposé le <?= e(etuDate($rap['depose_le'])) ?></div>
            <?php if ($rap['commentaire']): ?><div class="small texte-prewrap">Commentaire : <?= e($rap['commentaire']) ?></div><?php endif; ?>
          </div>
          <a class="btn btn-sm btn-outline-secondary align-self-start" target="_blank" rel="noopener"
             href="<?= e(BASE_URL) ?>/download.php?t=rapport&amp;id=<?= (int)$rap['id'] ?>">Ouvrir</a>
        </li>
      <?php endforeach; ?>
      <?php if (!$rapports): ?><li class="list-group-item text-muted">Aucun rapport déposé.</li><?php endif; ?>
    </ul>
    <?php if (in_array($stage['statut'], ETU_STATUTS_RAPPORT_OUVERT, true)): ?>
      <form method="post" enctype="multipart/form-data" class="card-body border-top row g-2 align-items-end">
        <?= csrf_field() ?><input type="hidden" name="action" value="rapport_deposer">
        <div class="col-md-8">
          <label class="form-label" for="rapport">Nouveau rapport (PDF, 10 Mo maximum)</label>
          <input class="form-control" type="file" id="rapport" name="rapport" accept="application/pdf,.pdf" required>
        </div>
        <div class="col-md-4 d-grid"><button class="btn btn-primary" type="submit">Déposer</button></div>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>
<script src="<?= e(asset('js/confirm.js')) ?>"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
