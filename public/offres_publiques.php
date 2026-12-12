<?php
/**
 * Offres publiques (M5) : liste paginée et détail d'une offre, accessibles sans compte.
 *   ?id=N        détail d'une offre ouverte (404 sinon)
 *   ?postuler=N  étudiant connecté → etudiant/offre_detail.php ; sinon → login.php avec un message
 *   sinon        liste avec filtres GET : q (titre/description), categorie, ville, type
 * Seules les offres ouvertes sont visibles (ETU_SQL_OFFRE_OUVERTE). Jamais d'email, téléphone,
 * adresse exacte ni donnée d'étudiant.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/etu_helpers.php';
require_once __DIR__ . '/../includes/etu_stats.php';   // ETU_SQL_OFFRE_OUVERTE
$pdo = getPdo();
$user = currentUser();
$cond = ETU_SQL_OFFRE_OUVERTE;
$estEtudiant = $user !== null && $user['role'] === 'etudiant';

// ---- Bouton « Postuler » ----
$postuler = etuGetEntier('postuler');
if ($postuler !== null) {
    if ($estEtudiant) {
        redirect('/etudiant/offre_detail.php?id=' . $postuler);
    }
    flash('info', 'Connecte-toi avec ton compte étudiant pour postuler à cette offre. Pas encore de compte ? Inscris-toi, c\'est gratuit.');
    redirect('/login.php');
}

/** Lien du bouton « Postuler », ou null pour un compte qui n'est pas étudiant. */
function lienPostuler(int $offreId, ?array $user): ?string
{
    if ($user === null) {
        return BASE_URL . '/offres_publiques.php?postuler=' . $offreId;
    }
    return $user['role'] === 'etudiant' ? BASE_URL . '/etudiant/offre_detail.php?id=' . $offreId : null;
}

// ======================================================================
// Détail d'une offre
// ======================================================================
$id = etuGetEntier('id');
if ($id !== null) {
    $st = $pdo->prepare(
        "SELECT o.id, o.titre, o.type_stage, o.description, o.objectifs, o.duree_semaines, o.date_debut,
                o.date_limite, o.nb_postes, o.mode, o.ville, o.remunere, o.montant, o.filieres_visees,
                o.niveaux_vises, en.id AS ent_id, en.raison_sociale, en.secteur, cat.nom AS categorie
         FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN categories cat ON cat.id = o.categorie_id
         WHERE o.id = ? AND $cond"
    );
    $st->execute([$id]);
    $offre = exigerTrouve($st->fetch(), 'Offre introuvable ou fermée.');

    $cs = $pdo->prepare(
        'SELECT c.nom, oc.obligatoire FROM offre_competences oc JOIN competences c ON c.id = oc.competence_id
         WHERE oc.offre_id = ? ORDER BY oc.obligatoire DESC, c.nom'
    );
    $cs->execute([$offre['id']]);
    $competences = $cs->fetchAll();
    $lien = lienPostuler((int)$offre['id'], $user);

    $pageTitle = $offre['titre'];
    require __DIR__ . '/../includes/header.php';
    ?>
    <div class="accueil accueil-page">
      <a class="accueil-lien accueil-retour" href="<?= e(BASE_URL) ?>/offres_publiques.php"><span aria-hidden="true">←</span> Toutes les offres</a>
      <div class="row g-4">
        <div class="col-lg-8">
          <article class="card card-body">
            <span class="accueil-badge mb-3"><?= e($offre['categorie'] ?? 'Offre de stage') ?></span>
            <h1 class="accueil-detail-titre"><?= e($offre['titre']) ?></h1>
            <p class="text-muted mb-3"><?= e($offre['raison_sociale']) ?><?= $offre['secteur'] ? ' · ' . e($offre['secteur']) : '' ?><?= $offre['ville'] ? ' · ' . e($offre['ville']) : '' ?></p>
            <div class="accueil-offre-tags mb-4">
              <span class="accueil-tag"><?= e(ETU_TYPES_STAGE[$offre['type_stage']] ?? $offre['type_stage']) ?></span>
              <span class="accueil-tag"><?= e(ETU_MODES[$offre['mode']] ?? $offre['mode']) ?></span>
              <span class="accueil-tag"><?= $offre['remunere'] ? 'Rémunéré' : 'Non rémunéré' ?></span>
            </div>
            <h2 class="h5">Description</h2>
            <p class="texte-prewrap"><?= e($offre['description']) ?></p>
            <?php if ($offre['objectifs']): ?>
              <h2 class="h5 mt-3">Objectifs</h2>
              <p class="texte-prewrap"><?= e($offre['objectifs']) ?></p>
            <?php endif; ?>
            <?php if ($competences): ?>
              <h2 class="h5 mt-3">Compétences demandées</h2>
              <div class="accueil-offre-tags">
                <?php foreach ($competences as $c): ?>
                  <span class="accueil-tag<?= $c['obligatoire'] ? ' accueil-tag-fort' : '' ?>"><?= e($c['nom']) ?><?= $c['obligatoire'] ? ' · obligatoire' : '' ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </article>
        </div>
        <div class="col-lg-4">
          <aside class="card card-body accueil-detail-infos">
            <dl>
              <dt>Durée</dt><dd><?= e(etuDuree($offre['duree_semaines'] !== null ? (int)$offre['duree_semaines'] : null)) ?></dd>
              <dt>Début</dt><dd><?= e(etuDate($offre['date_debut'])) ?></dd>
              <dt>Rémunération</dt><dd><?= e(etuRemuneration($offre)) ?></dd>
              <dt>Postes</dt><dd><?= (int)$offre['nb_postes'] ?></dd>
              <?php if ($niv = etuListeJson($offre['niveaux_vises'])): ?><dt>Niveaux visés</dt><dd><?= e(implode(', ', $niv)) ?></dd><?php endif; ?>
              <?php if ($fil = etuListeJson($offre['filieres_visees'])): ?><dt>Filières visées</dt><dd><?= e(implode(', ', $fil)) ?></dd><?php endif; ?>
              <dt>Date limite</dt><dd><?= $offre['date_limite'] ? e(etuDate($offre['date_limite'])) : 'Aucune' ?></dd>
            </dl>
            <?php if ($lien !== null): ?>
              <a class="btn btn-primary w-100" href="<?= e($lien) ?>">Postuler</a>
              <?php if ($user === null): ?><p class="small text-muted mt-2 mb-0">Il faut un compte étudiant pour postuler.</p><?php endif; ?>
            <?php else: ?>
              <p class="small text-muted mb-0">La candidature est réservée aux comptes étudiants.</p>
            <?php endif; ?>
            <?php if ($user !== null && in_array($user['role'], ['etudiant', 'pedago'], true)): ?>
              <a class="btn btn-outline-danger btn-sm w-100 mt-3" href="<?= e(BASE_URL) ?>/signaler_entreprise.php?entreprise=<?= (int)$offre['ent_id'] ?>&amp;offre=<?= (int)$offre['id'] ?>">Signaler cette entreprise</a>
            <?php endif; ?>
          </aside>
        </div>
      </div>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ======================================================================
// Liste des offres ouvertes
// ======================================================================
$q           = etuGetTexte('q', 100);
$categorieId = etuGetEntier('categorie');
$ville       = etuGetTexte('ville', 80);
$type        = is_string($_GET['type'] ?? null) && array_key_exists($_GET['type'], ETU_TYPES_STAGE) ? $_GET['type'] : '';   // is_string : ?type[]=x ne doit pas planter

$where = [$cond];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(o.titre LIKE ? OR o.description LIKE ?)';
    array_push($params, $like, $like);
}
if ($categorieId !== null) {
    $where[] = 'o.categorie_id = ?';
    $params[] = $categorieId;
}
if ($ville !== '') {
    $where[] = 'o.ville = ?';
    $params[] = $ville;
}
if ($type !== '') {
    $where[] = 'o.type_stage = ?';
    $params[] = $type;
}
$whereSql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE $whereSql");
$cnt->execute($params);
$p = paginer((int)$cnt->fetchColumn(), 9);

$st = $pdo->prepare(
    "SELECT o.id, o.titre, o.ville, o.type_stage, o.mode, o.duree_semaines, o.remunere, o.date_limite,
            en.raison_sociale, cat.nom AS categorie
     FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
     LEFT JOIN categories cat ON cat.id = o.categorie_id
     WHERE $whereSql
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']
);
$st->execute($params);
$offres = $st->fetchAll();

$optCategories = $pdo->query(
    "SELECT DISTINCT cat.id, cat.nom FROM categories cat
     JOIN offres o ON o.categorie_id = cat.id JOIN entreprises en ON en.id = o.entreprise_id
     WHERE $cond ORDER BY cat.nom"
)->fetchAll();
$optVilles = $pdo->query(
    "SELECT DISTINCT o.ville FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
     WHERE $cond AND o.ville IS NOT NULL AND o.ville <> '' ORDER BY o.ville"
)->fetchAll(PDO::FETCH_COLUMN);
$filtresActifs = $q !== '' || $categorieId !== null || $ville !== '' || $type !== '';

$pageTitle = 'Offres de stage';
require __DIR__ . '/../includes/header.php';
?>
<div class="accueil accueil-page">
  <div class="accueil-section-entete">
    <span class="accueil-badge">Offres ouvertes</span>
    <h1 class="accueil-page-titre">Les offres de <span class="accueil-degrade">stage</span></h1>
    <p>Offres publiées par des entreprises validées, dont la date limite n'est pas dépassée.</p>
  </div>

  <form method="get" class="offres-pub-filtres" role="search" aria-label="Filtrer les offres">
    <div class="offres-pub-filtre offres-pub-filtre-large">
      <label class="form-label" for="q">Mot-clé</label>
      <input class="form-control" id="q" name="q" maxlength="100" placeholder="titre, mission..." value="<?= e($q) ?>">
    </div>
    <div class="offres-pub-filtre">
      <label class="form-label" for="categorie">Domaine</label>
      <select class="form-select" id="categorie" name="categorie">
        <option value="">Tous</option>
        <?php foreach ($optCategories as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= $categorieId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="offres-pub-filtre">
      <label class="form-label" for="ville">Ville</label>
      <select class="form-select" id="ville" name="ville">
        <option value="">Toutes</option>
        <?php foreach ($optVilles as $v): ?>
          <option value="<?= e($v) ?>" <?= $ville === $v ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="offres-pub-filtre">
      <label class="form-label" for="type">Type de stage</label>
      <select class="form-select" id="type" name="type">
        <option value="">Tous</option>
        <?php foreach (ETU_TYPES_STAGE as $cle => $lib): ?>
          <option value="<?= e($cle) ?>" <?= $type === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="offres-pub-filtre offres-pub-filtre-boutons">
      <button class="btn btn-primary" type="submit">Filtrer</button>
      <?php if ($filtresActifs): ?><a class="offres-pub-reinit" href="<?= e(BASE_URL) ?>/offres_publiques.php">Réinitialiser</a><?php endif; ?>
    </div>
  </form>

  <p class="offres-pub-compte" aria-live="polite">
    <?= (int)$p['total'] ?> offre<?= $p['total'] > 1 ? 's' : '' ?> trouvée<?= $p['total'] > 1 ? 's' : '' ?>
    <?php if ($p['pages'] > 1): ?> · page <?= (int)$p['page'] ?> sur <?= (int)$p['pages'] ?><?php endif; ?>
  </p>
  <?php if (!$offres): ?>
    <div class="alert alert-light border">Aucune offre ne correspond à ces critères. Essaie d'enlever un filtre.</div>
  <?php else: ?>
    <div class="offres-pub-grille">
      <?php foreach ($offres as $o): $lien = lienPostuler((int)$o['id'], $user); $urlDetail = BASE_URL . '/offres_publiques.php?id=' . (int)$o['id']; ?>
        <article class="offres-pub-carte">
          <div class="offres-pub-entete">
            <span class="offres-pub-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$o['raison_sociale'], 0, 1))) ?></span>
            <div class="offres-pub-entete-texte">
              <h2 class="offres-pub-titre"><a class="text-decoration-none" href="<?= e($urlDetail) ?>" title="<?= e($o['titre']) ?>"><?= e($o['titre']) ?></a></h2>
              <p class="offres-pub-entreprise"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></p>
            </div>
          </div>
          <ul class="offres-pub-badges" aria-label="Caractéristiques">
            <li class="offres-pub-badge"><?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?></li>
            <li class="offres-pub-badge"><?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?></li>
            <?php if ($o['categorie']): ?><li class="offres-pub-badge offres-pub-badge-domaine"><?= e($o['categorie']) ?></li><?php endif; ?>
          </ul>
          <dl class="offres-pub-infos">
            <div><dt>Durée</dt><dd><?= $o['duree_semaines'] !== null ? (int)$o['duree_semaines'] . ' sem.' : 'Non précisée' ?></dd></div>
            <div><dt>Rémunération</dt><dd><?= $o['remunere'] ? 'Rémunéré' : 'Non rémunéré' ?></dd></div>
            <div><dt>Date limite</dt><dd><?= $o['date_limite'] ? e(etuDate($o['date_limite'])) : 'Aucune' ?></dd></div>
          </dl>
          <div class="offres-pub-boutons">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e($urlDetail) ?>">Voir le détail<span class="visually-hidden"> : <?= e($o['titre']) ?></span></a>
            <?php if ($lien !== null): ?><a class="btn btn-sm btn-primary" href="<?= e($lien) ?>">Postuler<span class="visually-hidden"> : <?= e($o['titre']) ?></span></a><?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php afficherPagination($p, true); ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
