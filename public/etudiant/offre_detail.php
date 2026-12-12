<?php
/** T32 (M4) : détail complet d'une offre, profil de l'entreprise et bouton « Postuler ». */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

$id = etuGetEntier('id');
$st = $pdo->prepare(
    'SELECT o.*, c.nom AS categorie, en.id AS ent_id, en.raison_sociale, en.secteur, en.ville AS ent_ville,
            en.site_web, en.description AS ent_description, en.logo
     FROM offres o
     JOIN entreprises en ON en.id = o.entreprise_id
     LEFT JOIN categories c ON c.id = o.categorie_id
     WHERE o.id = ?'
);
$st->execute([$id ?? 0]);
$offre = exigerTrouve($st->fetch(), 'Offre introuvable.');

// Ma candidature éventuelle sur cette offre
$mc = $pdo->prepare('SELECT id, statut FROM candidatures WHERE etudiant_id = ? AND offre_id = ?');
$mc->execute([$etudiantId, $offre['id']]);
$maCandidature = $mc->fetch() ?: null;

// Un brouillon ou une offre masquée n'est visible que par son entreprise : 404 pour les autres.
if ($offre['statut'] !== 'publiee' && $maCandidature === null) {
    erreur(404, 'Offre introuvable.');
}

if ($offre['statut'] === 'publiee') {
    $pdo->prepare('UPDATE offres SET vues = vues + 1 WHERE id = ?')->execute([$offre['id']]);
}

// Compétences demandées, avec celles que je possède déjà
$cs = $pdo->prepare(
    'SELECT c.id, c.nom, oc.obligatoire, (ce.etudiant_id IS NOT NULL) AS possedee
     FROM offre_competences oc
     JOIN competences c ON c.id = oc.competence_id
     LEFT JOIN competences_etudiant ce ON ce.competence_id = c.id AND ce.etudiant_id = ?
     WHERE oc.offre_id = ? ORDER BY oc.obligatoire DESC, c.nom'
);
$cs->execute([$etudiantId, $offre['id']]);
$competences = $cs->fetchAll();

// Cette offre est-elle dans mes favoris ?
$fv = $pdo->prepare('SELECT 1 FROM favoris WHERE etudiant_id = ? AND offre_id = ?');
$fv->execute([$etudiantId, $offre['id']]);
$estFavori = (bool)$fv->fetchColumn();

// Offres similaires (même domaine)
$similaires = [];
if ($offre['categorie_id'] !== null) {
    $sm = $pdo->prepare(
        "SELECT o.id, o.titre, en.raison_sociale FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         WHERE o.categorie_id = ? AND o.id <> ? AND o.statut = 'publiee'
           AND (o.date_limite IS NULL OR o.date_limite >= CURDATE())
         ORDER BY o.created_at DESC LIMIT 3"
    );
    $sm->execute([$offre['categorie_id'], $offre['id']]);
    $similaires = $sm->fetchAll();
}

$ouverte = etuOffreOuverte($offre);
$avantages = etuListeJson($offre['avantages']);
$filieres = etuListeJson($offre['filieres_visees']);
$niveaux = etuListeJson($offre['niveaux_vises']);
$langues = etuListeJson($offre['langues_exigees']);
$documents = etuListeJson($offre['documents_demandes']);
$siteWeb = etuUrlSure($offre['site_web']);

$pageTitle = $offre['titre'];
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>/offres.php">&larr; Retour aux offres</a></p>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card card-body mb-3">
      <h1 class="h3"><?= e($offre['titre']) ?></h1>
      <div class="text-muted mb-3"><?= e($offre['raison_sociale']) ?><?= $offre['ville'] ? ' · ' . e($offre['ville']) : '' ?></div>
      <div class="mb-3">
        <span class="badge text-bg-light border"><?= e(ETU_TYPES_STAGE[$offre['type_stage']] ?? $offre['type_stage']) ?></span>
        <span class="badge text-bg-light border"><?= e(ETU_MODES[$offre['mode']] ?? $offre['mode']) ?></span>
        <?php if ($offre['categorie']): ?><span class="badge text-bg-light border"><?= e($offre['categorie']) ?></span><?php endif; ?>
        <?php if (!$ouverte): ?><span class="badge bg-danger">Candidatures fermées</span><?php endif; ?>
      </div>

      <h2 class="h5">Description</h2>
      <p class="texte-prewrap"><?= e($offre['description']) ?></p>
      <?php if ($offre['objectifs']): ?>
        <h2 class="h5">Objectifs</h2>
        <p class="texte-prewrap"><?= e($offre['objectifs']) ?></p>
      <?php endif; ?>

      <?php if ($competences): ?>
        <h2 class="h5">Compétences demandées</h2>
        <p class="mb-1">
          <?php foreach ($competences as $c): ?>
            <span class="badge <?= $c['possedee'] ? 'bg-success' : ($c['obligatoire'] ? 'bg-secondary' : 'text-bg-light border') ?>">
              <?= e($c['nom']) ?><?= $c['obligatoire'] ? '' : ' (souhaitée)' ?><?= $c['possedee'] ? ' ✓' : '' ?>
            </span>
          <?php endforeach; ?>
        </p>
        <p class="small text-muted">En vert : les compétences déjà présentes dans ton profil.</p>
      <?php endif; ?>

      <?php if ($filieres || $niveaux || $langues || $documents || $avantages): ?>
        <h2 class="h5">Profil et conditions</h2>
        <dl class="row mb-0">
          <?php if ($filieres): ?><dt class="col-sm-4">Filières visées</dt><dd class="col-sm-8"><?= e(implode(', ', $filieres)) ?></dd><?php endif; ?>
          <?php if ($niveaux): ?><dt class="col-sm-4">Niveaux visés</dt><dd class="col-sm-8"><?= e(implode(', ', $niveaux)) ?></dd><?php endif; ?>
          <?php if ($langues): ?><dt class="col-sm-4">Langues</dt><dd class="col-sm-8"><?= e(implode(', ', $langues)) ?></dd><?php endif; ?>
          <?php if ($documents): ?><dt class="col-sm-4">Documents demandés</dt><dd class="col-sm-8"><?= e(implode(', ', $documents)) ?></dd><?php endif; ?>
          <?php if ($avantages): ?><dt class="col-sm-4">Avantages</dt><dd class="col-sm-8"><?= e(implode(', ', $avantages)) ?></dd><?php endif; ?>
        </dl>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card card-body mb-3">
      <h2 class="h5">En bref</h2>
      <ul class="list-unstyled mb-3">
        <li><strong>Durée :</strong> <?= e(etuDuree($offre['duree_semaines'] !== null ? (int)$offre['duree_semaines'] : null)) ?></li>
        <li><strong>Début :</strong> <?= e(etuDate($offre['date_debut'])) ?></li>
        <li><strong>Fin :</strong> <?= e(etuDate($offre['date_fin'])) ?></li>
        <li><strong>Candidature avant le :</strong> <?= e(etuDate($offre['date_limite'])) ?></li>
        <li><strong>Postes :</strong> <?= (int)$offre['nb_postes'] ?></li>
        <li><strong>Rémunération :</strong> <?= e(etuRemuneration($offre)) ?></li>
        <?php if ($offre['adresse']): ?><li><strong>Adresse :</strong> <?= e($offre['adresse']) ?></li><?php endif; ?>
      </ul>
      <div class="etu-actions-offre">
      <?php if ($maCandidature): ?>
        <div class="alert alert-info mb-2 w-100">Tu as déjà postulé : <?= etuStatutBadge((string)$maCandidature['statut']) ?></div>
        <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php">Voir mes candidatures</a>
      <?php elseif ($ouverte): ?>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/etudiant/postuler.php?offre=<?= (int)$offre['id'] ?>">Postuler</a>
      <?php else: ?>
        <button class="btn btn-secondary" type="button" disabled>Candidatures fermées</button>
      <?php endif; ?>
      <?php if ($offre['statut'] === 'publiee' || $estFavori): ?>
        <span><?= etuBoutonFavori((int)$offre['id'], $estFavori) ?></span>
      <?php endif; ?>
      </div>
    </div>

    <div class="card card-body mb-3">
      <h2 class="h5">L'entreprise</h2>
      <?php if ($offre['logo']): ?>
        <img class="mb-2 etu-logo" alt="Logo de <?= e($offre['raison_sociale']) ?>" src="<?= e(BASE_URL) ?>/download.php?t=logo&amp;id=<?= (int)$offre['ent_id'] ?>">
      <?php endif; ?>
      <p class="mb-1"><strong><?= e($offre['raison_sociale']) ?></strong></p>
      <p class="text-muted mb-2"><?= e(trim(($offre['secteur'] ?? '') . ($offre['ent_ville'] ? ' · ' . $offre['ent_ville'] : ''), ' ·')) ?></p>
      <?php if ($offre['ent_description']): ?><p class="small texte-prewrap"><?= e($offre['ent_description']) ?></p><?php endif; ?>
      <?php if ($siteWeb): ?><a class="small" target="_blank" rel="noopener noreferrer" href="<?= e($siteWeb) ?>">Site web</a><?php endif; ?>
      <div class="mt-3">
        <a class="btn btn-outline-danger btn-sm" href="<?= e(BASE_URL) ?>/signaler_entreprise.php?entreprise=<?= (int)$offre['ent_id'] ?>&amp;offre=<?= (int)$offre['id'] ?>">Signaler cette entreprise</a>
      </div>
    </div>

    <?php if ($similaires): ?>
      <div class="card card-body">
        <h2 class="h6">Offres similaires</h2>
        <ul class="list-unstyled mb-0">
          <?php foreach ($similaires as $s): ?>
            <li class="mb-1"><a href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$s['id'] ?>"><?= e($s['titre']) ?></a>
              <div class="small text-muted"><?= e($s['raison_sociale']) ?></div></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
