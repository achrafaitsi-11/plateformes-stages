<?php
/**
 * T31 (M4) : recherche des offres de stage avec filtres, tri et pagination.
 * Page à la racine de public/ : c'est le lien « Offres » du menu étudiant (menuPourRole).
 */
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

// ---- Lecture des filtres (tout vient de $_GET : on valide chaque valeur) ----
$q            = etuGetTexte('q', 100);
$categorieId  = etuGetEntier('categorie');
$ville        = etuGetTexte('ville', 80);
$entrepriseId = etuGetEntier('entreprise');
$types        = etuGetListe('types', array_keys(ETU_TYPES_STAGE));
$modes        = etuGetListe('modes', array_keys(ETU_MODES));
$remunere     = in_array($_GET['remunere'] ?? '', ['0', '1'], true) ? (string)$_GET['remunere'] : '';
$dureeMin     = etuGetEntier('duree_min');
$dureeMax     = etuGetEntier('duree_max');
$debutApres   = etuGetTexte('debut_apres', 10);
$competences  = etuGetEntiers('competences');
$tris = [
    'recent' => ['Plus récentes', 'o.created_at DESC, o.id DESC'],
    'debut'  => ['Date de début', 'o.date_debut IS NULL, o.date_debut ASC, o.id DESC'],
    'duree'  => ['Durée croissante', 'o.duree_semaines IS NULL, o.duree_semaines ASC, o.id DESC'],
    'limite' => ['Date limite proche', 'o.date_limite IS NULL, o.date_limite ASC, o.id DESC'],
];
$tri = array_key_exists($_GET['tri'] ?? '', $tris) ? (string)$_GET['tri'] : 'recent';

// ---- Construction de la requête (requêtes préparées : jamais de valeur collée dans le SQL) ----
$where = ["o.statut = 'publiee'", '(o.date_limite IS NULL OR o.date_limite >= CURDATE())', "en.statut_validation = 'validee'"];
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(o.titre LIKE ? OR o.description LIKE ? OR en.raison_sociale LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($categorieId !== null) {
    $where[] = 'o.categorie_id = ?';
    $params[] = $categorieId;
}
if ($ville !== '') {
    $where[] = 'o.ville = ?';
    $params[] = $ville;
}
if ($entrepriseId !== null) {
    $where[] = 'o.entreprise_id = ?';
    $params[] = $entrepriseId;
}
if ($types) {
    $where[] = 'o.type_stage IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
    array_push($params, ...$types);
}
if ($modes) {
    $where[] = 'o.mode IN (' . implode(',', array_fill(0, count($modes), '?')) . ')';
    array_push($params, ...$modes);
}
if ($remunere !== '') {
    $where[] = 'o.remunere = ?';
    $params[] = (int)$remunere;
}
if ($dureeMin !== null) {
    $where[] = 'o.duree_semaines >= ?';
    $params[] = $dureeMin;
}
if ($dureeMax !== null) {
    $where[] = 'o.duree_semaines <= ?';
    $params[] = $dureeMax;
}
if ($debutApres !== '' && dateValide($debutApres)) {
    $where[] = 'o.date_debut >= ?';
    $params[] = $debutApres;
} else {
    $debutApres = '';
}
if ($competences) {
    $where[] = 'EXISTS (SELECT 1 FROM offre_competences oc WHERE oc.offre_id = o.id AND oc.competence_id IN ('
             . implode(',', array_fill(0, count($competences), '?')) . '))';
    array_push($params, ...$competences);
}
$whereSql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE $whereSql");
$cnt->execute($params);
$p = paginer((int)$cnt->fetchColumn(), 8);

$sql = "SELECT o.id, o.titre, o.type_stage, o.mode, o.ville, o.duree_semaines, o.date_debut, o.date_limite,
               o.remunere, o.montant, en.id AS entreprise_id, en.raison_sociale, c.nom AS categorie,
               ca.id AS candidature_id, ca.statut AS candidature_statut,
               (fa.offre_id IS NOT NULL) AS est_favori
        FROM offres o
        JOIN entreprises en ON en.id = o.entreprise_id
        LEFT JOIN categories c ON c.id = o.categorie_id
        LEFT JOIN candidatures ca ON ca.offre_id = o.id AND ca.etudiant_id = ?
        LEFT JOIN favoris fa ON fa.offre_id = o.id AND fa.etudiant_id = ?
        WHERE $whereSql
        ORDER BY {$tris[$tri][1]}
        LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset'];
$st = $pdo->prepare($sql);
$st->execute(array_merge([$etudiantId, $etudiantId], $params));
$offres = $st->fetchAll();

// Compétences requises des offres affichées (une seule requête pour toute la page)
$compParOffre = [];
if ($offres) {
    $ids = array_map(fn($o) => (int)$o['id'], $offres);
    $cs = $pdo->prepare(
        'SELECT oc.offre_id, oc.obligatoire, c.nom FROM offre_competences oc
         JOIN competences c ON c.id = oc.competence_id
         WHERE oc.offre_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
         ORDER BY oc.obligatoire DESC, c.nom'
    );
    $cs->execute($ids);
    foreach ($cs->fetchAll() as $r) {
        $compParOffre[(int)$r['offre_id']][] = $r;
    }
}

// Listes des filtres (uniquement ce qui existe vraiment dans les offres publiées)
$optCategories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();
$optVilles = $pdo->query("SELECT DISTINCT ville FROM offres WHERE statut = 'publiee' AND ville IS NOT NULL AND ville <> '' ORDER BY ville")->fetchAll(PDO::FETCH_COLUMN);
$optEntreprises = $pdo->query(
    "SELECT DISTINCT en.id, en.raison_sociale FROM entreprises en
     JOIN offres o ON o.entreprise_id = en.id AND o.statut = 'publiee'
     WHERE en.statut_validation = 'validee' ORDER BY en.raison_sociale"
)->fetchAll();
$optCompetences = $pdo->query(
    "SELECT DISTINCT c.id, c.nom FROM competences c
     JOIN offre_competences oc ON oc.competence_id = c.id
     JOIN offres o ON o.id = oc.offre_id AND o.statut = 'publiee'
     ORDER BY c.nom"
)->fetchAll();

$filtresActifs = ($q !== '' || $categorieId || $ville !== '' || $entrepriseId || $types || $modes || $remunere !== ''
    || $dureeMin || $dureeMax || $debutApres !== '' || $competences);

$pageTitle = 'Offres de stage';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-3">Offres de stage</h1>
<div class="row g-4">
  <div class="col-lg-3">
    <form method="get" class="card card-body etu-filtres">
      <div class="mb-3">
        <label class="form-label" for="q">Mot-clé</label>
        <input class="form-control" id="q" name="q" maxlength="100" placeholder="titre, entreprise, mission..." value="<?= e($q) ?>">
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
      <div class="mb-3">
        <label class="form-label" for="ville">Ville</label>
        <select class="form-select" id="ville" name="ville">
          <option value="">Toutes</option>
          <?php foreach ($optVilles as $v): ?>
            <option value="<?= e($v) ?>" <?= $ville === $v ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="entreprise">Entreprise</label>
        <select class="form-select" id="entreprise" name="entreprise">
          <option value="">Toutes</option>
          <?php foreach ($optEntreprises as $en): ?>
            <option value="<?= (int)$en['id'] ?>" <?= $entrepriseId === (int)$en['id'] ? 'selected' : '' ?>><?= e($en['raison_sociale']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <fieldset class="mb-3">
        <legend class="form-label fs-6">Type de stage</legend>
        <?php foreach (ETU_TYPES_STAGE as $cle => $lib): ?>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="types[]" id="type_<?= e($cle) ?>" value="<?= e($cle) ?>" <?= in_array($cle, $types, true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="type_<?= e($cle) ?>"><?= e($lib) ?></label>
          </div>
        <?php endforeach; ?>
      </fieldset>
      <fieldset class="mb-3">
        <legend class="form-label fs-6">Mode</legend>
        <?php foreach (ETU_MODES as $cle => $lib): ?>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="modes[]" id="mode_<?= e($cle) ?>" value="<?= e($cle) ?>" <?= in_array($cle, $modes, true) ? 'checked' : '' ?>>
            <label class="form-check-label" for="mode_<?= e($cle) ?>"><?= e($lib) ?></label>
          </div>
        <?php endforeach; ?>
      </fieldset>
      <div class="mb-3">
        <label class="form-label" for="remunere">Rémunération</label>
        <select class="form-select" id="remunere" name="remunere">
          <option value="">Indifférent</option>
          <option value="1" <?= $remunere === '1' ? 'selected' : '' ?>>Rémunéré</option>
          <option value="0" <?= $remunere === '0' ? 'selected' : '' ?>>Non rémunéré</option>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label">Durée (en semaines)</label>
        <div class="input-group">
          <input class="form-control" type="number" min="1" max="104" name="duree_min" placeholder="min" value="<?= $dureeMin !== null ? (int)$dureeMin : '' ?>">
          <input class="form-control" type="number" min="1" max="104" name="duree_max" placeholder="max" value="<?= $dureeMax !== null ? (int)$dureeMax : '' ?>">
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="debut_apres">Début à partir du</label>
        <input class="form-control" type="date" id="debut_apres" name="debut_apres" value="<?= e($debutApres) ?>">
      </div>
      <?php if ($optCompetences): ?>
      <div class="mb-3">
        <label class="form-label" for="competences">Compétences (au moins une)</label>
        <select class="form-select" id="competences" name="competences[]" multiple size="6">
          <?php foreach ($optCompetences as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $competences, true) ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">Ctrl + clic pour en choisir plusieurs.</div>
      </div>
      <?php endif; ?>
      <div class="mb-3">
        <label class="form-label" for="tri">Trier par</label>
        <select class="form-select" id="tri" name="tri">
          <?php foreach ($tris as $cle => [$lib]): ?>
            <option value="<?= e($cle) ?>" <?= $tri === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-grid gap-2">
        <button class="btn btn-primary" type="submit">Filtrer</button>
        <?php if ($filtresActifs): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/offres.php">Réinitialiser</a><?php endif; ?>
      </div>
    </form>
  </div>

  <div class="col-lg-9">
    <p class="text-muted"><?= (int)$p['total'] ?> offre<?= $p['total'] > 1 ? 's' : '' ?> trouvée<?= $p['total'] > 1 ? 's' : '' ?></p>
    <?php if (!$offres): ?>
      <div class="alert alert-light border">Aucune offre ne correspond à ces critères. Essaie d'enlever un filtre.</div>
    <?php endif; ?>
    <?php foreach ($offres as $o): ?>
      <div class="card mb-3 etu-offre">
        <div class="card-body">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <h2 class="h5 mb-1">
              <a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>"><?= e($o['titre']) ?></a>
            </h2>
            <div class="d-flex gap-2 align-items-center">
              <?php if ($o['candidature_id']): ?>
                <span>Déjà postulé : <?= etuStatutBadge((string)$o['candidature_statut']) ?></span>
              <?php endif; ?>
              <?= etuBoutonFavori((int)$o['id'], (bool)$o['est_favori']) ?>
            </div>
          </div>
          <div class="text-muted mb-2"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></div>
          <div class="mb-2">
            <span class="badge text-bg-light border"><?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?></span>
            <span class="badge text-bg-light border"><?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?></span>
            <?php if ($o['categorie']): ?><span class="badge text-bg-light border"><?= e($o['categorie']) ?></span><?php endif; ?>
          </div>
          <div class="small text-muted mb-2">
            <?= e(etuDuree($o['duree_semaines'] !== null ? (int)$o['duree_semaines'] : null)) ?>
            · début le <?= e(etuDate($o['date_debut'])) ?>
            · <?= e(etuRemuneration($o)) ?>
            · candidature avant le <?= e(etuDate($o['date_limite'])) ?>
          </div>
          <?php if (!empty($compParOffre[(int)$o['id']])): ?>
            <div>
              <?php foreach (array_slice($compParOffre[(int)$o['id']], 0, 6) as $c): ?>
                <span class="badge <?= $c['obligatoire'] ? 'bg-secondary' : 'text-bg-light border' ?>"><?= e($c['nom']) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php afficherPagination($p); ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
