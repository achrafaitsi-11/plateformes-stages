<?php
/**
 * Matching (M5) : offres ouvertes auxquelles l'étudiant n'a pas encore postulé,
 * classées par score de compatibilité (detailScore() de includes/matching.php),
 * avec le détail critère par critère et les compétences obligatoires manquantes.
 * Page en lecture seule. Filtres GET : score minimum (0, 50, 75) et catégorie.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
require_once __DIR__ . '/../../includes/etu_stats.php';   // ETU_SQL_OFFRE_OUVERTE
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

// Étudiant chargé une seule fois (préférences + filière + compétences).
$etudiant = exigerTrouve(chargerEtudiantMatching($etudiantId), 'Profil étudiant introuvable.');

// ---- Filtres (validés) ----
const MATCHING_SEUILS = [0 => 'Tous les scores', 50 => '50 % et plus', 75 => '75 % et plus'];
$scoreMin = (int)($_GET['score_min'] ?? 0);
if (!array_key_exists($scoreMin, MATCHING_SEUILS)) {
    $scoreMin = 0;
}
$categorieId = etuGetEntier('categorie');

// ---- Offres ouvertes non encore postulées (filtre catégorie en SQL) ----
$params = [$etudiantId];
$filtreCategorie = '';
if ($categorieId !== null) {
    $filtreCategorie = ' AND o.categorie_id = ?';
    $params[] = $categorieId;
}
$q = $pdo->prepare(
    "SELECT o.id, o.titre, o.ville, o.mode, o.type_stage, o.categorie_id, o.remunere, o.montant,
            o.duree_semaines, o.niveaux_vises, o.filieres_visees, en.raison_sociale, cat.nom AS categorie
     FROM offres o
     JOIN entreprises en ON en.id = o.entreprise_id
     LEFT JOIN categories cat ON cat.id = o.categorie_id
     LEFT JOIN candidatures c ON c.offre_id = o.id AND c.etudiant_id = ?
     WHERE " . ETU_SQL_OFFRE_OUVERTE . " AND c.id IS NULL" . $filtreCategorie . "
     ORDER BY o.created_at DESC"
);
$q->execute($params);
$offres = $q->fetchAll();

// ---- Compétences de toutes ces offres, avec leur nom, en une seule requête ----
$competences = [];   // [offre_id => [competence_id => obligatoire]]
$nomsCompetences = [];   // [competence_id => nom]
if ($offres) {
    $ids = array_map(fn($o) => (int)$o['id'], $offres);
    $q = $pdo->prepare(
        'SELECT oc.offre_id, oc.competence_id, oc.obligatoire, co.nom
         FROM offre_competences oc JOIN competences co ON co.id = oc.competence_id
         WHERE oc.offre_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
    );
    $q->execute($ids);
    foreach ($q->fetchAll() as $l) {
        $competences[(int)$l['offre_id']][(int)$l['competence_id']] = (int)$l['obligatoire'];
        $nomsCompetences[(int)$l['competence_id']] = $l['nom'];
    }
}

// ---- Score de chaque offre, filtre score minimum, tri décroissant ----
$resultats = [];
foreach ($offres as $o) {
    $o['competences'] = $competences[(int)$o['id']] ?? [];
    $o['detail'] = detailScore($etudiant, $o);
    if ($o['detail']['score'] >= $scoreMin) {
        $resultats[] = $o;
    }
}
usort($resultats, fn($a, $b) => $b['detail']['score'] <=> $a['detail']['score'] ?: (int)$b['id'] <=> (int)$a['id']);

$p = paginer(count($resultats), 8);
$pageOffres = array_slice($resultats, $p['offset'], $p['parPage']);

$optCategories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();
$filtresActifs = $scoreMin > 0 || $categorieId !== null;

$pageTitle = 'Matching';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-1">Offres qui me correspondent</h1>
<p class="text-muted mb-3">Score calculé d'après tes compétences, ton niveau, ta filière et tes préférences de stage.
  <a href="<?= e(BASE_URL) ?>/etudiant/preferences.php">Mes préférences</a> ·
  <a href="<?= e(BASE_URL) ?>/etudiant/competences.php">Mes compétences</a></p>

<div class="row g-4">
  <div class="col-lg-3">
    <form method="get" class="card card-body etu-filtres">
      <div class="mb-3">
        <label class="form-label" for="score_min">Score minimum</label>
        <select class="form-select" id="score_min" name="score_min">
          <?php foreach (MATCHING_SEUILS as $seuil => $libelle): ?>
            <option value="<?= (int)$seuil ?>" <?= $scoreMin === $seuil ? 'selected' : '' ?>><?= e($libelle) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="categorie">Domaine</label>
        <select class="form-select" id="categorie" name="categorie">
          <option value="">Tous</option>
          <?php foreach ($optCategories as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $categorieId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-grid gap-2">
        <button class="btn btn-primary" type="submit">Filtrer</button>
        <?php if ($filtresActifs): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/matching.php">Réinitialiser</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="col-lg-9">
    <p class="text-muted"><?= (int)$p['total'] ?> offre<?= $p['total'] > 1 ? 's' : '' ?> trouvée<?= $p['total'] > 1 ? 's' : '' ?></p>
    <?php if (!$pageOffres): ?>
      <div class="alert alert-light border">Aucune offre ne correspond à ces critères. Essaie de baisser le score minimum ou d'enlever le domaine.</div>
    <?php endif; ?>
    <?php foreach ($pageOffres as $o): $d = $o['detail']; ?>
      <div class="card mb-3 etu-offre">
        <div class="card-body">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <h2 class="h5 mb-1">
              <a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>"><?= e($o['titre']) ?></a>
            </h2>
            <span class="fs-5" title="Score de compatibilité"><?= badgeScoreMatching((int)$d['score']) ?></span>
          </div>
          <div class="text-muted mb-2"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></div>
          <div class="mb-2">
            <span class="badge text-bg-light border"><?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?></span>
            <span class="badge text-bg-light border"><?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?></span>
            <?php if ($o['categorie']): ?><span class="badge text-bg-light border"><?= e($o['categorie']) ?></span><?php endif; ?>
          </div>

          <div class="row row-cols-2 row-cols-md-4 g-2 small mb-2">
            <?php foreach ($d['criteres'] as $cr): ?>
              <div class="col">
                <div class="border rounded px-2 py-1 h-100">
                  <div class="text-muted"><?= e($cr['libelle']) ?></div>
                  <?php if ($cr['evalue']): ?>
                    <strong><?= e(str_replace('.', ',', (string)$cr['points'])) ?></strong> / <?= (int)$cr['max'] ?>
                  <?php else: ?>
                    <span class="text-muted fst-italic">non évalué</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if ($d['obligatoires_manquantes']): ?>
            <div class="small mb-2">
              <span class="text-danger">Compétences obligatoires manquantes :</span>
              <?php foreach ($d['obligatoires_manquantes'] as $cid): ?>
                <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?= e($nomsCompetences[(int)$cid] ?? ('#' . (int)$cid)) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>">Voir l'offre</a>
            <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/etudiant/postuler.php?offre=<?= (int)$o['id'] ?>">Postuler</a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php afficherPagination($p); ?>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
