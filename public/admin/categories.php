<?php
/**
 * Référentiel des catégories (domaines de stage) : liste, ajout, renommage, suppression (M5).
 * Sans JavaScript : formulaires HTML + PHP (motif PRG : POST → flash → redirect).
 *   ?modifier=ID   formulaire de renommage
 *   ?supprimer=ID  page de confirmation (refusée si une offre ou un étudiant utilise la catégorie)
 * Attention : competences.categorie contient le NOM de la catégorie (texte, pas une clé étrangère).
 * Un renommage met donc aussi à jour les compétences, dans la même transaction.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

const CATEGORIE_NOM_MAX = 100;

/** « 1 offre », « 3 offres », « 0 offre ». */
function refPluriel(int $n, string $mot): string
{
    return $n . ' ' . $mot . ($n > 1 ? 's' : '');
}

/** Catégorie avec ses compteurs d'utilisation, ou null. */
function refCategorie(PDO $pdo, int $id): ?array
{
    $q = $pdo->prepare(
        'SELECT c.id, c.nom,
                (SELECT COUNT(*) FROM offres o WHERE o.categorie_id = c.id) AS nb_offres,
                (SELECT COUNT(*) FROM etudiants e WHERE e.pref_domaine_id = c.id) AS nb_etudiants,
                (SELECT COUNT(*) FROM competences k WHERE k.categorie = c.nom) AS nb_competences
         FROM categories c WHERE c.id = ?'
    );
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/** Nom saisi : obligatoire, 100 caractères max. Retourne [nom, message d'erreur ou null]. */
function refNomSaisi(): array
{
    $nom = postTexte('nom', CATEGORIE_NOM_MAX + 1);
    if ($nom === '') {
        return [$nom, 'Le nom de la catégorie est obligatoire.'];
    }
    if (mb_strlen($nom) > CATEGORIE_NOM_MAX) {
        return [$nom, 'Le nom ne doit pas dépasser ' . CATEGORIE_NOM_MAX . ' caractères.'];
    }
    return [$nom, null];
}

/** Une autre catégorie porte-t-elle déjà ce nom ? (comparaison sans casse ni accents : collation de la table) */
function refNomPris(PDO $pdo, string $nom, int $saufId = 0): bool
{
    $q = $pdo->prepare('SELECT 1 FROM categories WHERE nom = ? AND id <> ?');
    $q->execute([$nom, $saufId]);
    return (bool)$q->fetchColumn();
}

// ======================================================================
// Traitement des formulaires (POST)
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);

    if ($action === 'ajouter') {
        [$nom, $erreur] = refNomSaisi();
        if ($erreur === null && refNomPris($pdo, $nom)) {
            $erreur = 'La catégorie « ' . $nom . ' » existe déjà.';
        }
        if ($erreur !== null) {
            flash('danger', $erreur);
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (nom) VALUES (?)')->execute([$nom]);
                journaliser('categorie_ajoutee', $nom);
                flash('success', 'Catégorie « ' . $nom . ' » ajoutée.');
            } catch (PDOException $ex) {
                flash('danger', $ex->getCode() === '23000' ? 'La catégorie « ' . $nom . ' » existe déjà.' : 'Ajout impossible, réessaie.');
            }
        }
        redirect('/admin/categories.php');
    }

    if ($action === 'modifier') {
        $id = postEntier('id') ?? 0;
        $cat = refCategorie($pdo, $id);
        if ($cat === null) {
            flash('danger', 'Catégorie introuvable.');
            redirect('/admin/categories.php');
        }
        [$nom, $erreur] = refNomSaisi();
        if ($erreur === null && refNomPris($pdo, $nom, $id)) {
            $erreur = 'La catégorie « ' . $nom . ' » existe déjà.';
        }
        if ($erreur !== null) {
            flash('danger', $erreur);
            redirect('/admin/categories.php?modifier=' . $id);
        }
        if ($nom !== $cat['nom']) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE categories SET nom = ? WHERE id = ?')->execute([$nom, $id]);
                // Les compétences désignent leur catégorie par son nom : on suit le renommage.
                $pdo->prepare('UPDATE competences SET categorie = ? WHERE categorie = ?')->execute([$nom, $cat['nom']]);
                $pdo->commit();
                journaliser('categorie_renommee', $cat['nom'] . ' → ' . $nom);
                flash('success', 'Catégorie renommée en « ' . $nom . ' ».');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('danger', $ex->getCode() === '23000' ? 'La catégorie « ' . $nom . ' » existe déjà.' : 'Renommage impossible, réessaie.');
                redirect('/admin/categories.php?modifier=' . $id);
            }
        } else {
            flash('info', 'Aucun changement.');
        }
        redirect('/admin/categories.php');
    }

    if ($action === 'supprimer') {
        $id = postEntier('id') ?? 0;
        $cat = refCategorie($pdo, $id);
        if ($cat === null) {
            flash('danger', 'Catégorie introuvable.');
        } elseif ((int)$cat['nb_offres'] > 0 || (int)$cat['nb_etudiants'] > 0) {
            flash('danger', 'Suppression refusée : « ' . $cat['nom'] . ' » est utilisée par '
                . refPluriel((int)$cat['nb_offres'], 'offre') . ' et ' . refPluriel((int)$cat['nb_etudiants'], 'étudiant') . '.');
        } else {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE competences SET categorie = NULL WHERE categorie = ?')->execute([$cat['nom']]);
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            $pdo->commit();
            journaliser('categorie_supprimee', $cat['nom']);
            flash('success', 'Catégorie « ' . $cat['nom'] . ' » supprimée.');
        }
        redirect('/admin/categories.php');
    }

    redirect('/admin/categories.php');
}

// ======================================================================
// Affichage
// ======================================================================
$idModifier = filter_var($_GET['modifier'] ?? null, FILTER_VALIDATE_INT) ?: null;
$idSupprimer = filter_var($_GET['supprimer'] ?? null, FILTER_VALIDATE_INT) ?: null;
$aModifier = $idModifier ? exigerTrouve(refCategorie($pdo, $idModifier), 'Catégorie introuvable.') : null;
$aSupprimer = $idSupprimer ? exigerTrouve(refCategorie($pdo, $idSupprimer), 'Catégorie introuvable.') : null;

$categories = $pdo->query(
    'SELECT c.id, c.nom,
            (SELECT COUNT(*) FROM offres o WHERE o.categorie_id = c.id) AS nb_offres,
            (SELECT COUNT(*) FROM etudiants e WHERE e.pref_domaine_id = c.id) AS nb_etudiants,
            (SELECT COUNT(*) FROM competences k WHERE k.categorie = c.nom) AS nb_competences
     FROM categories c ORDER BY c.nom'
)->fetchAll();

$pageTitle = 'Catégories';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1">Catégories</h1>
    <p class="text-muted mb-0">Domaines de stage utilisés par les offres, les préférences des étudiants et les compétences.</p>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/competences.php">Gérer les compétences</a>
</div>

<?php if ($aSupprimer): ?>
  <?php $bloquee = (int)$aSupprimer['nb_offres'] > 0 || (int)$aSupprimer['nb_etudiants'] > 0; ?>
  <div class="card mb-4 border-danger">
    <div class="card-header fw-semibold">Supprimer la catégorie « <?= e($aSupprimer['nom']) ?> »</div>
    <div class="card-body">
      <ul class="mb-3">
        <li><?= e(refPluriel((int)$aSupprimer['nb_offres'], 'offre')) ?></li>
        <li><?= e(refPluriel((int)$aSupprimer['nb_etudiants'], 'étudiant')) ?> l'ont en préférence</li>
        <li><?= e(refPluriel((int)$aSupprimer['nb_competences'], 'compétence')) ?> rattachée<?= (int)$aSupprimer['nb_competences'] > 1 ? 's' : '' ?></li>
      </ul>
      <?php if ($bloquee): ?>
        <div class="alert alert-danger mb-3">
          Suppression impossible : utilisée par <?= e(refPluriel((int)$aSupprimer['nb_offres'], 'offre')) ?>
          et <?= e(refPluriel((int)$aSupprimer['nb_etudiants'], 'étudiant')) ?>.
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/categories.php">Retour à la liste</a>
      <?php else: ?>
        <p>Cette action est définitive.<?php if ((int)$aSupprimer['nb_competences'] > 0): ?> Les compétences rattachées resteront, mais sans catégorie.<?php endif; ?></p>
        <form method="post" class="d-flex flex-wrap align-items-center gap-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="supprimer">
          <input type="hidden" name="id" value="<?= (int)$aSupprimer['id'] ?>">
          <button class="btn btn-danger" type="submit">Oui, supprimer</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/categories.php">Annuler</a>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php elseif ($aModifier): ?>
  <div class="card mb-4">
    <div class="card-header fw-semibold">Renommer la catégorie « <?= e($aModifier['nom']) ?> »</div>
    <div class="card-body">
      <form method="post" class="row g-2 align-items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="modifier">
        <input type="hidden" name="id" value="<?= (int)$aModifier['id'] ?>">
        <div class="col-md-7">
          <label class="form-label" for="nom">Nouveau nom</label>
          <input class="form-control" type="text" id="nom" name="nom" maxlength="<?= CATEGORIE_NOM_MAX ?>" required value="<?= e($aModifier['nom']) ?>">
          <?php if ((int)$aModifier['nb_competences'] > 0): ?>
            <div class="form-text"><?= e(refPluriel((int)$aModifier['nb_competences'], 'compétence')) ?> suivront le nouveau nom.</div>
          <?php endif; ?>
        </div>
        <div class="col-md-5 d-flex gap-2">
          <button class="btn btn-primary" type="submit">Enregistrer</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/categories.php">Annuler</a>
        </div>
      </form>
    </div>
  </div>
<?php else: ?>
  <div class="card mb-4">
    <div class="card-header fw-semibold">Ajouter une catégorie</div>
    <div class="card-body">
      <form method="post" class="row g-2 align-items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="ajouter">
        <div class="col-md-8">
          <label class="form-label" for="nom">Nom (<?= CATEGORIE_NOM_MAX ?> caractères max)</label>
          <input class="form-control" type="text" id="nom" name="nom" maxlength="<?= CATEGORIE_NOM_MAX ?>" required placeholder="ex. Cybersécurité">
        </div>
        <div class="col-md-4">
          <button class="btn btn-primary w-100" type="submit">Ajouter</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header fw-semibold"><?= e(refPluriel(count($categories), 'catégorie')) ?></div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Nom</th><th class="text-end">Offres</th><th class="text-end">Étudiants (préférence)</th><th class="text-end">Compétences</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($categories === []): ?>
          <tr><td colspan="5" class="text-center text-muted py-3">Aucune catégorie.</td></tr>
        <?php else: foreach ($categories as $c): ?>
          <tr>
            <td><?= e($c['nom']) ?></td>
            <td class="text-end"><?= (int)$c['nb_offres'] ?></td>
            <td class="text-end"><?= (int)$c['nb_etudiants'] ?></td>
            <td class="text-end">
              <a href="<?= e(BASE_URL) ?>/admin/competences.php?categorie=<?= e(rawurlencode($c['nom'])) ?>"><?= (int)$c['nb_competences'] ?></a>
            </td>
            <td class="text-end text-nowrap">
              <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/categories.php?modifier=<?= (int)$c['id'] ?>">Renommer</a>
              <a class="btn btn-outline-danger btn-sm" href="<?= e(BASE_URL) ?>/admin/categories.php?supprimer=<?= (int)$c['id'] ?>">Supprimer</a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
