<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$user = currentUser();
$pdo = getPdo();

$candId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$candId) {
    erreur(404, 'Candidature introuvable.');
}

// Charger la candidature et vérifier que l'offre appartient bien à cette entreprise (anti-IDOR + confidentialité §2)
$stmt = $pdo->prepare(
    'SELECT c.*,
            o.titre AS offre_titre, o.entreprise_id, o.type_stage, o.mode, o.ville AS offre_ville,
            e.nom, e.prenom, e.telephone, e.ville AS etu_ville, e.niveau, e.annee_universitaire,
            e.bio, e.github, e.linkedin, e.portfolio, e.disponibilite,
            u.email AS etu_email,
            etab.nom AS etablissement_nom,
            f.code AS filiere_code, f.nom AS filiere_nom,
            cv.nom AS cv_nom
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     JOIN etudiants e ON e.id = c.etudiant_id
     JOIN users u ON u.id = e.user_id
     LEFT JOIN etablissements etab ON etab.id = e.etablissement_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     LEFT JOIN cv ON cv.id = c.cv_id
     WHERE c.id = ?'
);
$stmt->execute([$candId]);
$cand = exigerTrouve($stmt->fetch(), 'Candidature introuvable.');
autoriser((int)$cand['entreprise_id'] === $entrepriseId);

// Traitement des actions POST (T58)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 30);

    if ($action === 'sauver_note') {
        $note = postTexte('note_entreprise', 3000);
        $pdo->prepare('UPDATE candidatures SET note_entreprise = ? WHERE id = ?')
            ->execute([$note ?: null, $candId]);
        flash('success', 'Note privée enregistrée.');
        redirect('/entreprise/candidat_profil.php?id=' . $candId);
    }

    try {
        if ($action === 'en_cours_examen') {
            changerStatutCandidature($candId, 'en_cours_examen', (int)$user['id']);
            flash('success', 'Candidature passée en cours d\'examen.');
        } elseif ($action === 'preselectionnee') {
            changerStatutCandidature($candId, 'preselectionnee', (int)$user['id']);
            flash('success', 'Candidat présélectionné.');
        } elseif ($action === 'entretien_planifie') {
            $dateEnt = postTexte('date_entretien', 30);
            $lieuEnt = postTexte('lieu_entretien', 255);
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $dateEnt);
            if ($dt === false) {
                flash('danger', 'Veuillez saisir une date et heure d\'entretien valides.');
                redirect('/entreprise/candidat_profil.php?id=' . $candId);
            }
            if ($lieuEnt === '') {
                flash('danger', 'Veuillez préciser le lieu ou le lien visioconférence de l\'entretien.');
                redirect('/entreprise/candidat_profil.php?id=' . $candId);
            }
            $dateSql = $dt->format('Y-m-d H:i:s');
            changerStatutCandidature($candId, 'entretien_planifie', (int)$user['id'], [
                'date_entretien' => $dateSql,
                'lieu_entretien' => $lieuEnt,
            ]);
            journaliser('entretien_planifie', 'candidature #' . $candId . ' le ' . $dateSql);
            flash('success', 'Entretien planifié et candidat notifié.');
        } elseif ($action === 'acceptee') {
            changerStatutCandidature($candId, 'acceptee', (int)$user['id']);
            journaliser('candidature_acceptee', 'candidature #' . $candId);
            flash('success', 'Candidature acceptée ! L\'étudiant a été notifié pour confirmer le stage.');
        } elseif ($action === 'refusee') {
            $motif = postTexte('motif_refus', 2000);
            if ($motif === '') {
                flash('danger', 'Un motif de refus est obligatoire.');
                redirect('/entreprise/candidat_profil.php?id=' . $candId);
            }
            changerStatutCandidature($candId, 'refusee', (int)$user['id'], ['motif_refus' => $motif]);
            journaliser('candidature_refusee', 'candidature #' . $candId);
            flash('success', 'Candidature refusée et candidat notifié.');
        }
    } catch (RuntimeException|InvalidArgumentException $ex) {
        flash('warning', $ex->getMessage());
    }

    redirect('/entreprise/candidat_profil.php?id=' . $candId);
}

$etudiantId = (int)$cand['etudiant_id'];
$offreId = (int)$cand['offre_id'];

// Compétences de l'étudiant et compétences requises par l'offre
$stmtCompEtu = $pdo->prepare(
    'SELECT comp.id, comp.nom, ce.niveau
     FROM competences_etudiant ce
     JOIN competences comp ON comp.id = ce.competence_id
     WHERE ce.etudiant_id = ?
     ORDER BY comp.nom'
);
$stmtCompEtu->execute([$etudiantId]);
$compEtudiant = $stmtCompEtu->fetchAll();

$stmtCompOffre = $pdo->prepare('SELECT competence_id, obligatoire FROM offre_competences WHERE offre_id = ?');
$stmtCompOffre->execute([$offreId]);
$compOffreMap = [];
foreach ($stmtCompOffre->fetchAll() as $r) {
    $compOffreMap[(int)$r['competence_id']] = (int)$r['obligatoire'];
}

// Expériences, projets, certifications, langues
$stmtExp = $pdo->prepare('SELECT * FROM experiences WHERE etudiant_id = ? ORDER BY date_debut DESC');
$stmtExp->execute([$etudiantId]);
$experiences = $stmtExp->fetchAll();

$stmtProj = $pdo->prepare('SELECT * FROM projets WHERE etudiant_id = ? ORDER BY id DESC');
$stmtProj->execute([$etudiantId]);
$projets = $stmtProj->fetchAll();

$stmtCert = $pdo->prepare('SELECT * FROM certifications WHERE etudiant_id = ? ORDER BY date_obtention DESC');
$stmtCert->execute([$etudiantId]);
$certifications = $stmtCert->fetchAll();

$stmtLang = $pdo->prepare('SELECT langue, niveau FROM langues_etudiant WHERE etudiant_id = ? ORDER BY langue');
$stmtLang->execute([$etudiantId]);
$langues = $stmtLang->fetchAll();

// Historique des candidatures de cet étudiant chez cette entreprise
$stmtAutres = $pdo->prepare(
    'SELECT c.id, c.statut, c.created_at, o.titre
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     WHERE c.etudiant_id = ? AND o.entreprise_id = ?
     ORDER BY c.created_at DESC'
);
$stmtAutres->execute([$etudiantId, $entrepriseId]);
$historiqueEntreprise = $stmtAutres->fetchAll();

// Historique des statuts de cette candidature
$stmtHist = $pdo->prepare(
    'SELECT h.ancien_statut, h.nouveau_statut, h.date, u.email AS auteur_email
     FROM historique_candidature h
     LEFT JOIN users u ON u.id = h.par_user_id
     WHERE h.candidature_id = ?
     ORDER BY h.date DESC, h.id DESC'
);
$stmtHist->execute([$candId]);
$historiqueStatuts = $stmtHist->fetchAll();

$urlSure = static function (?string $u): ?string {
    if (!$u) {
        return null;
    }
    return preg_match('#^https?://#i', $u) === 1 ? $u : null;
};

$transitionsDispos = TRANSITIONS_CANDIDATURE[(string)$cand['statut']] ?? [];
$motifsPredefinis = [
    'Profil non adapté aux prérequis techniques du stage.',
    'Le poste a déjà été pourvu.',
    'Disponibilité ou durée de stage incompatible avec nos besoins.',
    'Niveau d\'études ou filière ne correspondant pas à l\'offre.',
];

$pageTitle = 'Candidat : ' . $cand['prenom'] . ' ' . $cand['nom'];
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0"><?= e($cand['prenom'] . ' ' . $cand['nom']) ?></h1>
    <small class="text-muted">Candidature pour : <strong><?= e($cand['offre_titre']) ?></strong></small>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= $candId ?>">Contacter le candidat</a>
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php">Retour à la liste</a>
  </div>
</div>

<div class="row g-4">
  <!-- Colonne gauche : Profil complet -->
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
          <div>
            <h2 class="h5 mb-1">Informations générales</h2>
            <div class="text-muted small">
              <?= e($cand['etablissement_nom'] ?? 'Établissement non renseigné') ?>
              <?= $cand['filiere_nom'] ? ' · ' . e($cand['filiere_code'] . ' — ' . $cand['filiere_nom']) : '' ?>
              <?= $cand['niveau'] ? ' · ' . e($cand['niveau']) : '' ?>
            </div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <?= badgeScoreMatching($cand['score_matching'] !== null ? (int)$cand['score_matching'] : null) ?>
            <?= badgeStatutCandidature((string)$cand['statut']) ?>
          </div>
        </div>

        <div class="row g-2 small mb-3">
          <div class="col-md-6"><strong>Email :</strong> <?= e($cand['etu_email']) ?></div>
          <div class="col-md-6"><strong>Téléphone :</strong> <?= e($cand['telephone'] ?: 'Non renseigné') ?></div>
          <div class="col-md-6"><strong>Ville :</strong> <?= e($cand['etu_ville'] ?: 'Non renseignée') ?></div>
          <div class="col-md-6"><strong>Disponibilité :</strong> <?= $cand['disponibilite'] ? e(date('d/m/Y', strtotime((string)$cand['disponibilite']))) : 'Non renseignée' ?></div>
        </div>

        <?php if (!empty($cand['bio'])): ?>
          <p class="texte-prewrap small bg-light p-3 rounded mb-3"><?= e($cand['bio']) ?></p>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2">
          <?php if (!empty($cand['cv_id'])): ?>
            <a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e(BASE_URL) ?>/download.php?t=cv&amp;id=<?= (int)$cand['cv_id'] ?>">
              Ouvrir le CV (PDF)<?= $cand['cv_nom'] ? ' — ' . e($cand['cv_nom']) : '' ?>
            </a>
          <?php else: ?>
            <span class="badge bg-secondary">Aucun CV joint</span>
          <?php endif; ?>

          <?php if ($gh = $urlSure($cand['github'])): ?>
            <a class="btn btn-sm btn-outline-dark" target="_blank" rel="noopener" href="<?= e($gh) ?>">GitHub</a>
          <?php endif; ?>
          <?php if ($li = $urlSure($cand['linkedin'])): ?>
            <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="<?= e($li) ?>">LinkedIn</a>
          <?php endif; ?>
          <?php if ($pf = $urlSure($cand['portfolio'])): ?>
            <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= e($pf) ?>">Portfolio</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Lettre de motivation & message -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white"><h2 class="h6 mb-0">Lettre de motivation</h2></div>
      <div class="card-body">
        <?php if (!empty($cand['lettre_motivation'])): ?>
          <p class="texte-prewrap mb-0"><?= e($cand['lettre_motivation']) ?></p>
        <?php else: ?>
          <p class="text-muted mb-0">Aucune lettre de motivation rédigée.</p>
        <?php endif; ?>
        <?php if (!empty($cand['message'])): ?>
          <hr>
          <div class="small text-muted mb-1">Message complémentaire :</div>
          <p class="texte-prewrap mb-0"><?= e($cand['message']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Compétences & Langues -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white"><h2 class="h6 mb-0">Compétences &amp; langues</h2></div>
      <div class="card-body">
        <?php if (!$compEtudiant): ?>
          <p class="text-muted small">Aucune compétence renseignée par le candidat.</p>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach ($compEtudiant as $ce):
              $match = array_key_exists((int)$ce['id'], $compOffreMap);
              $cls = $match ? 'bg-success' : 'bg-secondary';
            ?>
              <span class="badge <?= $cls ?>"><?= e($ce['nom']) ?> (<?= e($ce['niveau']) ?>)<?= $match ? ' ✓' : '' ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($langues): ?>
          <div class="small">
            <strong>Langues :</strong>
            <?= e(implode(' · ', array_map(static fn(array $l): string => $l['langue'] . ' (' . $l['niveau'] . ')', $langues))) ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Expériences, Projets, Certifications -->
    <?php if ($experiences || $projets || $certifications): ?>
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Parcours (expériences, projets, certifications)</h2></div>
        <div class="card-body">
          <?php if ($experiences): ?>
            <h3 class="h6">Expériences</h3>
            <ul class="list-unstyled mb-3">
              <?php foreach ($experiences as $exp): ?>
                <li class="mb-2">
                  <strong><?= e($exp['poste']) ?></strong><?= $exp['entreprise'] ? ' — ' . e($exp['entreprise']) : '' ?>
                  <?php if ($exp['date_debut']): ?>
                    <span class="text-muted small">(<?= e($exp['date_debut']) ?><?= $exp['date_fin'] ? ' → ' . e($exp['date_fin']) : ' → présent' ?>)</span>
                  <?php endif; ?>
                  <?php if ($exp['description']): ?><div class="small text-muted"><?= e($exp['description']) ?></div><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <?php if ($projets): ?>
            <h3 class="h6">Projets</h3>
            <ul class="list-unstyled mb-3">
              <?php foreach ($projets as $pr): ?>
                <li class="mb-2">
                  <strong><?= e($pr['titre']) ?></strong>
                  <?php if ($pr['technologies']): ?><span class="badge bg-light text-dark border ms-1"><?= e($pr['technologies']) ?></span><?php endif; ?>
                  <?php if ($pr['description']): ?><div class="small text-muted"><?= e($pr['description']) ?></div><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <?php if ($certifications): ?>
            <h3 class="h6">Certifications</h3>
            <ul class="list-unstyled mb-0">
              <?php foreach ($certifications as $cert): ?>
                <li class="small">
                  <strong><?= e($cert['intitule']) ?></strong><?= $cert['organisme'] ? ' — ' . e($cert['organisme']) : '' ?>
                  <?= $cert['date_obtention'] ? ' (' . e($cert['date_obtention']) . ')' : '' ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Historique des statuts -->
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-white"><h2 class="h6 mb-0">Historique de cette candidature</h2></div>
      <div class="card-body">
        <?php if (!$historiqueStatuts): ?>
          <p class="text-muted small mb-0">Aucun changement de statut enregistré.</p>
        <?php else: ?>
          <ul class="list-unstyled small mb-0">
            <?php foreach ($historiqueStatuts as $h): ?>
              <li class="mb-1">
                <span class="text-muted"><?= e(date('d/m/Y H:i', strtotime((string)$h['date']))) ?></span> —
                <?= $h['ancien_statut'] ? e($h['ancien_statut']) . ' &rarr; ' : '' ?>
                <?= badgeStatutCandidature((string)$h['nouveau_statut']) ?>
                <?php if ($h['auteur_email']): ?><span class="text-muted">(par <?= e($h['auteur_email']) ?>)</span><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Colonne droite : Traitement de la candidature (T58) -->
  <div class="col-lg-4">
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white"><h2 class="h6 mb-0">Traiter la candidature</h2></div>
      <div class="card-body">
        <?php if ($cand['statut'] === 'entretien_planifie' && !empty($cand['date_entretien'])): ?>
          <div class="alert alert-warning small">
            <strong>Entretien prévu :</strong><br>
            <?= e(date('d/m/Y à H:i', strtotime((string)$cand['date_entretien']))) ?><br>
            <?= e($cand['lieu_entretien'] ?? '') ?>
          </div>
        <?php endif; ?>

        <?php if ($cand['statut'] === 'refusee' && !empty($cand['motif_refus'])): ?>
          <div class="alert alert-danger small">
            <strong>Motif du refus :</strong><br>
            <?= e($cand['motif_refus']) ?>
          </div>
        <?php endif; ?>

        <?php if (!$transitionsDispos): ?>
          <p class="text-muted small mb-0">Cette candidature est dans un état final (<?= e(STATUTS_CANDIDATURE_META[$cand['statut']][0] ?? $cand['statut']) ?>).</p>
        <?php else: ?>
          <div class="d-grid gap-2 mb-3">
            <?php if (in_array('en_cours_examen', $transitionsDispos, true)): ?>
              <form method="post">
                <?= csrf_field() ?>
                <button class="btn btn-outline-info w-100 btn-sm" type="submit" name="action" value="en_cours_examen">Marquer « En cours d'examen »</button>
              </form>
            <?php endif; ?>

            <?php if (in_array('preselectionnee', $transitionsDispos, true)): ?>
              <form method="post">
                <?= csrf_field() ?>
                <button class="btn btn-outline-primary w-100 btn-sm" type="submit" name="action" value="preselectionnee">Présélectionner</button>
              </form>
            <?php endif; ?>

            <?php if (in_array('acceptee', $transitionsDispos, true)): ?>
              <form method="post" data-confirm="Accepter cette candidature ? L'étudiant sera notifié pour confirmer le stage.">
                <?= csrf_field() ?>
                <button class="btn btn-success w-100 btn-sm" type="submit" name="action" value="acceptee">Accepter la candidature</button>
              </form>
            <?php endif; ?>
          </div>

          <?php if (in_array('entretien_planifie', $transitionsDispos, true)): ?>
            <hr>
            <form method="post" class="mb-3">
              <?= csrf_field() ?>
              <h3 class="h6">Planifier un entretien</h3>
              <div class="mb-2">
                <label class="form-label small" for="date_entretien">Date et heure *</label>
                <input class="form-control form-control-sm" id="date_entretien" name="date_entretien" type="datetime-local" required>
              </div>
              <div class="mb-2">
                <label class="form-label small" for="lieu_entretien">Lieu ou lien visio *</label>
                <input class="form-control form-control-sm" id="lieu_entretien" name="lieu_entretien" maxlength="255" placeholder="Locaux ou lien Meet/Zoom" required>
              </div>
              <button class="btn btn-warning btn-sm w-100" type="submit" name="action" value="entretien_planifie">Planifier l'entretien</button>
            </form>
          <?php endif; ?>

          <?php if (in_array('refusee', $transitionsDispos, true)): ?>
            <hr>
            <form method="post" data-confirm="Confirmer le refus de cette candidature ?">
              <?= csrf_field() ?>
              <h3 class="h6 text-danger">Refuser la candidature</h3>
              <div class="mb-2">
                <label class="form-label small" for="motif_predefini">Motif prédéfini</label>
                <select class="form-select form-select-sm" id="motif_predefini">
                  <option value="">-- Choisir (optionnel) --</option>
                  <?php foreach ($motifsPredefinis as $mp): ?>
                    <option value="<?= e($mp) ?>"><?= e($mp) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-2">
                <label class="form-label small" for="motif_refus">Motif détaillé *</label>
                <textarea class="form-control form-control-sm" id="motif_refus" name="motif_refus" rows="3" maxlength="2000" required></textarea>
              </div>
              <button class="btn btn-outline-danger btn-sm w-100" type="submit" name="action" value="refusee">Refuser avec ce motif</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Notes privées de l'entreprise -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header bg-white"><h2 class="h6 mb-0">Notes privées (visibles uniquement par votre entreprise)</h2></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <textarea class="form-control form-control-sm mb-2" name="note_entreprise" rows="4" maxlength="3000" placeholder="Impressions d'entretien, points forts..."><?= e($cand['note_entreprise'] ?? '') ?></textarea>
          <button class="btn btn-outline-secondary btn-sm w-100" type="submit" name="action" value="sauver_note">Enregistrer la note</button>
        </form>
      </div>
    </div>

    <!-- Autres candidatures de ce candidat chez l'entreprise -->
    <?php if (count($historiqueEntreprise) > 1): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><h2 class="h6 mb-0">Ses candidatures chez vous</h2></div>
        <div class="list-group list-group-flush small">
          <?php foreach ($historiqueEntreprise as $hc): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center<?= (int)$hc['id'] === $candId ? ' active' : '' ?>"
               href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$hc['id'] ?>">
              <span class="text-truncate me-2"><?= e($hc['titre']) ?></span>
              <?= badgeStatutCandidature((string)$hc['statut']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script src="<?= e(BASE_URL) ?>/assets/js/entreprise.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
