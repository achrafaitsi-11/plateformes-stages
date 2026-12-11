<?php
/**
 * Référentiel des compétences : liste paginée avec recherche et filtre, ajout, modification, suppression (M5).
 * Sans JavaScript : formulaires HTML + PHP (motif PRG : POST → flash → redirect).
 *   GET  q, categorie, page   recherche par nom, filtre par catégorie (gardés dans la pagination et après un POST)
 *   ?modifier=ID              formulaire de modification (nom + catégorie)
 *   ?supprimer=ID             page de confirmation (refusée si la compétence est utilisée)
 * competences.categorie contient le NOM d'une catégorie (texte, voir admin/categories.php).
 */
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

const COMPETENCE_NOM_MAX = 100;

function refPluriel(int $n, string $mot): string
{
    return $n . ' ' . $mot . ($n > 1 ? 's' : '');
}

/** Compétence avec ses compteurs d'utilisation, ou null. */
function refCompetence(PDO $pdo, int $id): ?array
{
    $q = $pdo->prepare(
        'SELECT k.id, k.nom, k.categorie,
                (SELECT COUNT(*) FROM offre_competences oc WHERE oc.competence_id = k.id) AS nb_offres,
                (SELECT COUNT(*) FROM competences_etudiant ce WHERE ce.competence_id = k.id) AS nb_etudiants
         FROM competences k WHERE k.id = ?'
    );
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/** Noms des catégories existantes (pour le <select> et la validation). */
$nomsCategories = $pdo->query('SELECT nom FROM categories ORDER BY nom')->fetchAll(PDO::FETCH_COLUMN);

/** Filtres de la liste (GET, ou champs cachés après un POST), nettoyés. */
function refFiltres(array $source, array $nomsCategories): array
{
    $q = is_string($source['q'] ?? null) ? mb_substr(trim($source['q']), 0, 100) : '';
    $cat = is_string($source['categorie'] ?? null) ? trim($source['categorie']) : '';
    if ($cat !== '' && !in_array($cat, $nomsCategories, true)) {
        $cat = '';
    }
    $page = filter_var($source['page'] ?? null, FILTER_VALIDATE_INT) ?: 1;
    return ['q' => $q, 'categorie' => $cat, 'page' => max(1, $page)];
}

/** URL de la liste avec les filtres (sans les valeurs vides). */
function refUrlListe(array $f, array $extra = []): string
{
    $params = array_filter($extra + ['q' => $f['q'], 'categorie' => $f['categorie'], 'page' => $f['page'] > 1 ? $f['page'] : ''],
        fn($v) => $v !== '' && $v !== null);
    return '/admin/competences.php' . ($params ? '?' . http_build_query($params) : '');
}

/** Champs saisis : nom (obligatoire, 100 max) + catégorie existante. Retourne [nom, catégorie, erreur ou null]. */
function refSaisie(array $nomsCategories): array
{
    $nom = postTexte('nom', COMPETENCE_NOM_MAX + 1);
    $cat = postTexte('categorie', 101);
    if ($nom === '') {
        return [$nom, $cat, 'Le nom de la compétence est obligatoire.'];
    }
    if (mb_strlen($nom) > COMPETENCE_NOM_MAX) {
        return [$nom, $cat, 'Le nom ne doit pas dépasser ' . COMPETENCE_NOM_MAX . ' caractères.'];
    }
    if (!in_array($cat, $nomsCategories, true)) {
        return [$nom, $cat, 'Choisis une catégorie dans la liste.'];
    }
    return [$nom, $cat, null];
}

function refNomPris(PDO $pdo, string $nom, int $saufId = 0): bool
{
    $q = $pdo->prepare('SELECT 1 FROM competences WHERE nom = ? AND id <> ?');
    $q->execute([$nom, $saufId]);
    return (bool)$q->fetchColumn();
}

// ======================================================================
// Traitement des formulaires (POST)
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);
    $filtres = refFiltres($_POST, $nomsCategories);   // pour revenir sur la même page de la liste

    if ($action === 'ajouter') {
        [$nom, $cat, $erreur] = refSaisie($nomsCategories);
        if ($erreur === null && refNomPris($pdo, $nom)) {
            $erreur = 'La compétence « ' . $nom . ' » existe déjà.';
        }
        if ($erreur !== null) {
            flash('danger', $erreur);
        } else {
            try {
                $pdo->prepare('INSERT INTO competences (nom, categorie) VALUES (?, ?)')->execute([$nom, $cat]);
                journaliser('competence_ajoutee', $nom . ' (' . $cat . ')');
                flash('success', 'Compétence « ' . $nom . ' » ajoutée dans « ' . $cat . ' ».');
            } catch (PDOException $ex) {
                flash('danger', $ex->getCode() === '23000' ? 'La compétence « ' . $nom . ' » existe déjà.' : 'Ajout impossible, réessaie.');
            }
        }
        redirect(refUrlListe($filtres));
    }

    if ($action === 'modifier') {
        $id = postEntier('id') ?? 0;
        $comp = refCompetence($pdo, $id);
        if ($comp === null) {
            flash('danger', 'Compétence introuvable.');
            redirect(refUrlListe($filtres));
        }
        [$nom, $cat, $erreur] = refSaisie($nomsCategories);
        if ($erreur === null && refNomPris($pdo, $nom, $id)) {
            $erreur = 'La compétence « ' . $nom . ' » existe déjà.';
        }
        if ($erreur !== null) {
            flash('danger', $erreur);
            redirect(refUrlListe($filtres, ['modifier' => $id]));
        }
        if ($nom === $comp['nom'] && $cat === (string)$comp['categorie']) {
            flash('info', 'Aucun changement.');
            redirect(refUrlListe($filtres));
        }
        try {
            $pdo->prepare('UPDATE competences SET nom = ?, categorie = ? WHERE id = ?')->execute([$nom, $cat, $id]);
            journaliser('competence_modifiee', $comp['nom'] . ' (' . ($comp['categorie'] ?? 'sans catégorie') . ') → ' . $nom . ' (' . $cat . ')');
            flash('success', 'Compétence « ' . $nom . ' » enregistrée.');
        } catch (PDOException $ex) {
            flash('danger', $ex->getCode() === '23000' ? 'La compétence « ' . $nom . ' » existe déjà.' : 'Modification impossible, réessaie.');
            redirect(refUrlListe($filtres, ['modifier' => $id]));
        }
        redirect(refUrlListe($filtres));
    }

    if ($action === 'supprimer') {
        $id = postEntier('id') ?? 0;
        $comp = refCompetence($pdo, $id);
        if ($comp === null) {
            flash('danger', 'Compétence introuvable.');
        } elseif ((int)$comp['nb_offres'] > 0 || (int)$comp['nb_etudiants'] > 0) {
            flash('danger', 'Suppression refusée : « ' . $comp['nom'] . ' » est utilisée par '
                . refPluriel((int)$comp['nb_offres'], 'offre') . ' et ' . refPluriel((int)$comp['nb_etudiants'], 'étudiant') . '.');
        } else {
            $pdo->prepare('DELETE FROM competences WHERE id = ?')->execute([$id]);
            journaliser('competence_supprimee', $comp['nom']);
            flash('success', 'Compétence « ' . $comp['nom'] . ' » supprimée.');
        }
        redirect(refUrlListe($filtres));
    }

    redirect(refUrlListe($filtres));
}

// ======================================================================
// Affichage
// ======================================================================
$filtres = refFiltres($_GET, $nomsCategories);
$idModifier = filter_var($_GET['modifier'] ?? null, FILTER_VALIDATE_INT) ?: null;
$idSupprimer = filter_var($_GET['supprimer'] ?? null, FILTER_VALIDATE_INT) ?: null;
$aModifier = $idModifier ? exigerTrouve(refCompetence($pdo, $idModifier), 'Compétence introuvable.') : null;
$aSupprimer = $idSupprimer ? exigerTrouve(refCompetence($pdo, $idSupprimer), 'Compétence introuvable.') : null;

$where = [];
$params = [];
if ($filtres['q'] !== '') {
    $where[] = 'k.nom LIKE ?';
    $params[] = '%' . addcslashes($filtres['q'], '%_\\') . '%';
}
if ($filtres['categorie'] !== '') {
    $where[] = 'k.categorie = ?';
    $params[] = $filtres['categorie'];
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM competences k $whereSql");
$cnt->execute($params);
$p = paginer((int)$cnt->fetchColumn(), 20);

$st = $pdo->prepare(
    "SELECT k.id, k.nom, k.categorie,
            (SELECT COUNT(*) FROM offre_competences oc WHERE oc.competence_id = k.id) AS nb_offres,
            (SELECT COUNT(*) FROM competences_etudiant ce WHERE ce.competence_id = k.id) AS nb_etudiants
     FROM competences k $whereSql
     ORDER BY k.nom
     LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']
);
$st->execute($params);
$competences = $st->fetchAll();

$filtresActifs = $filtres['q'] !== '' || $filtres['categorie'] !== '';
$filtres['page'] = $p['page'];

/** Champs cachés qui gardent les filtres de la liste dans un formulaire POST. */
function refChampsFiltres(array $f): string
{
    return '<input type="hidden" name="q" value="' . e($f['q']) . '">'
         . '<input type="hidden" name="categorie" value="' . e($f['categorie']) . '">'
         . '<input type="hidden" name="page" value="' . (int)$f['page'] . '">';
}

/** <option> des catégories, avec la valeur sélectionnée. */
function refOptionsCategories(array $noms, string $choisie): string
{
    $html = '';
    foreach ($noms as $n) {
        $html .= '<option value="' . e($n) . '"' . ($n === $choisie ? ' selected' : '') . '>' . e($n) . '</option>';
    }
    return $html;
}

$pageTitle = 'Compétences';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1">Compétences</h1>
    <p class="text-muted mb-0">Référentiel utilisé par les offres, les profils étudiants et le matching.</p>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/categories.php">Gérer les catégories</a>
</div>

<?php if ($aSupprimer): ?>
  <?php $bloquee = (int)$aSupprimer['nb_offres'] > 0 || (int)$aSupprimer['nb_etudiants'] > 0; ?>
  <div class="card mb-4 border-danger">
    <div class="card-header fw-semibold">Supprimer la compétence « <?= e($aSupprimer['nom']) ?> »</div>
    <div class="card-body">
      <ul class="mb-3">
        <li>Catégorie : <?= e($aSupprimer['categorie'] ?? 'aucune') ?></li>
        <li>Demandée par <?= e(refPluriel((int)$aSupprimer['nb_offres'], 'offre')) ?></li>
        <li>Déclarée par <?= e(refPluriel((int)$aSupprimer['nb_etudiants'], 'étudiant')) ?></li>
      </ul>
      <?php if ($bloquee): ?>
        <div class="alert alert-danger mb-3">
          Suppression impossible : utilisée par <?= e(refPluriel((int)$aSupprimer['nb_offres'], 'offre')) ?>
          et <?= e(refPluriel((int)$aSupprimer['nb_etudiants'], 'étudiant')) ?>.
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . refUrlListe($filtres)) ?>">Retour à la liste</a>
      <?php else: ?>
        <p>Cette action est définitive.</p>
        <form method="post" class="d-flex flex-wrap align-items-center gap-2">
          <?= csrf_field() ?>
          <?= refChampsFiltres($filtres) ?>
          <input type="hidden" name="action" value="supprimer">
          <input type="hidden" name="id" value="<?= (int)$aSupprimer['id'] ?>">
          <button class="btn btn-danger" type="submit">Oui, supprimer</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . refUrlListe($filtres)) ?>">Annuler</a>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($aModifier): ?>
  <div class="card mb-4">
    <div class="card-header fw-semibold">Modifier la compétence « <?= e($aModifier['nom']) ?> »</div>
    <div class="card-body">
      <form method="post" class="row g-2 align-items-end">
        <?= csrf_field() ?>
        <?= refChampsFiltres($filtres) ?>
        <input type="hidden" name="action" value="modifier">
        <input type="hidden" name="id" value="<?= (int)$aModifier['id'] ?>">
        <div class="col-md-5">
          <label class="form-label" for="nom">Nom</label>
          <input class="form-control" type="text" id="nom" name="nom" maxlength="<?= COMPETENCE_NOM_MAX ?>" required value="<?= e($aModifier['nom']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label" for="categorie-comp">Catégorie</label>
          <select class="form-select" id="categorie-comp" name="categorie" required>
            <?php if ($aModifier['categorie'] === null || !in_array($aModifier['categorie'], $nomsCategories, true)): ?>
              <option value="" selected disabled>Choisir une catégorie</option>
            <?php endif; ?>
            <?= refOptionsCategories($nomsCategories, (string)$aModifier['categorie']) ?>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button class="btn btn-primary" type="submit">Enregistrer</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . refUrlListe($filtres)) ?>">Annuler</a>
        </div>
      </form>
    </div>
  </div>
<?php else: ?>
  <div class="card mb-4">
    <div class="card-header fw-semibold">Ajouter une compétence</div>
    <div class="card-body">
      <?php if (!$nomsCategories): ?>
        <p class="mb-0">Crée d'abord une catégorie dans <a href="<?= e(BASE_URL) ?>/admin/categories.php">Catégories</a>.</p>
      <?php else: ?>
        <form method="post" class="row g-2 align-items-end">
          <?= csrf_field() ?>
          <?= refChampsFiltres($filtres) ?>
          <input type="hidden" name="action" value="ajouter">
          <div class="col-md-5">
            <label class="form-label" for="nom">Nom (<?= COMPETENCE_NOM_MAX ?> caractères max)</label>
            <input class="form-control" type="text" id="nom" name="nom" maxlength="<?= COMPETENCE_NOM_MAX ?>" required placeholder="ex. Docker">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="categorie-comp">Catégorie</label>
            <select class="form-select" id="categorie-comp" name="categorie" required>
              <option value="" selected disabled>Choisir une catégorie</option>
              <?= refOptionsCategories($nomsCategories, '') ?>
            </select>
          </div>
          <div class="col-md-3">
            <button class="btn btn-primary w-100" type="submit">Ajouter</button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<form method="get" class="card card-body mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-md-5">
      <label class="form-label" for="q">Rechercher par nom</label>
      <input class="form-control" type="search" id="q" name="q" maxlength="100" value="<?= e($filtres['q']) ?>" placeholder="ex. SQL">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="categorie-filtre">Catégorie</label>
      <select class="form-select" id="categorie-filtre" name="categorie">
        <option value="">Toutes</option>
        <?= refOptionsCategories($nomsCategories, $filtres['categorie']) ?>
      </select>
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button class="btn btn-primary" type="submit">Filtrer</button>
      <?php if ($filtresActifs): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/competences.php">Réinitialiser</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="card">
  <div class="card-header fw-semibold">
    <?= e(refPluriel((int)$p['total'], 'compétence')) ?><?= $filtresActifs ? ' trouvée' . ($p['total'] > 1 ? 's' : '') : '' ?>
    <?php if ($p['pages'] > 1): ?><span class="text-muted fw-normal"> · page <?= (int)$p['page'] ?> sur <?= (int)$p['pages'] ?></span><?php endif; ?>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Nom</th><th>Catégorie</th><th class="text-end">Offres</th><th class="text-end">Étudiants</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($competences === []): ?>
          <tr><td colspan="5" class="text-center text-muted py-3">Aucune compétence ne correspond.</td></tr>
        <?php else: foreach ($competences as $k): ?>
          <tr>
            <td><?= e($k['nom']) ?></td>
            <td class="small"><?= $k['categorie'] !== null ? e($k['categorie']) : '<span class="text-muted">Sans catégorie</span>' ?></td>
            <td class="text-end"><?= (int)$k['nb_offres'] ?></td>
            <td class="text-end"><?= (int)$k['nb_etudiants'] ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL . refUrlListe($filtres, ['modifier' => (int)$k['id']])) ?>">Modifier</a>
              <a class="btn btn-outline-danger btn-sm" href="<?= e(BASE_URL . refUrlListe($filtres, ['supprimer' => (int)$k['id']])) ?>">Supprimer</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<div class="mt-3"><?php afficherPagination($p); ?></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
