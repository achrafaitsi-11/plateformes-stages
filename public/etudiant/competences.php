<?php
/**
 * T35 (M4) : compétences du profil, avec un niveau pour chacune.
 * Les compétences viennent du référentiel géré par M5 (table competences) :
 * l'étudiant choisit dans la liste, il ne peut pas en inventer.
 * Les compétences servent au matching (M5) : offre_competences <-> competences_etudiant.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const ETU_NIVEAUX_COMPETENCE = [
    'debutant'      => 'Débutant',
    'intermediaire' => 'Intermédiaire',
    'avance'        => 'Avancé',
];
const ETU_MAX_COMPETENCES = 30;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);
    $competenceId = postEntier('competence_id');
    $niveau = postTexte('niveau', 20);

    if ($action === 'ajouter' || $action === 'modifier') {
        if (!isset(ETU_NIVEAUX_COMPETENCE[$niveau])) {
            flash('danger', 'Niveau invalide.');
            redirect('/etudiant/competences.php');
        }
        // La compétence doit exister dans le référentiel.
        $q = $pdo->prepare('SELECT 1 FROM competences WHERE id = ?');
        $q->execute([$competenceId ?? 0]);
        if (!$q->fetchColumn()) {
            flash('danger', 'Compétence inconnue.');
            redirect('/etudiant/competences.php');
        }
        if ($action === 'ajouter') {
            $c = $pdo->prepare('SELECT COUNT(*) FROM competences_etudiant WHERE etudiant_id = ?');
            $c->execute([$etudiantId]);
            if ((int)$c->fetchColumn() >= ETU_MAX_COMPETENCES) {
                flash('warning', 'Limite de ' . ETU_MAX_COMPETENCES . ' compétences atteinte.');
                redirect('/etudiant/competences.php');
            }
            // Ajoute, ou met à jour le niveau si la compétence était déjà dans le profil.
            $pdo->prepare('INSERT INTO competences_etudiant (etudiant_id, competence_id, niveau) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE niveau = VALUES(niveau)')
                ->execute([$etudiantId, $competenceId, $niveau]);
            flash('success', 'Compétence ajoutée.');
        } else {
            $pdo->prepare('UPDATE competences_etudiant SET niveau = ? WHERE etudiant_id = ? AND competence_id = ?')
                ->execute([$niveau, $etudiantId, $competenceId]);
            flash('success', 'Niveau mis à jour.');
        }
    } elseif ($action === 'retirer') {
        // WHERE etudiant_id = moi : impossible de retirer la compétence d'un autre étudiant.
        $pdo->prepare('DELETE FROM competences_etudiant WHERE etudiant_id = ? AND competence_id = ?')
            ->execute([$etudiantId, $competenceId ?? 0]);
        flash('success', 'Compétence retirée.');
    } else {
        erreur(400, 'Action inconnue.');
    }
    redirect('/etudiant/competences.php');
}

// Mes compétences
$m = $pdo->prepare('SELECT c.id, c.nom, c.categorie, ce.niveau
                    FROM competences_etudiant ce JOIN competences c ON c.id = ce.competence_id
                    WHERE ce.etudiant_id = ? ORDER BY c.categorie, c.nom');
$m->execute([$etudiantId]);
$mesCompetences = $m->fetchAll();
$mesIds = array_column($mesCompetences, 'id');

// Référentiel : celles que je n'ai pas encore, regroupées par catégorie
$referentiel = $pdo->query('SELECT id, nom, categorie FROM competences ORDER BY categorie, nom')->fetchAll();
$disponibles = array_values(array_filter($referentiel, fn($c) => !in_array($c['id'], $mesIds, false)));
$parCategorie = [];
foreach ($disponibles as $c) {
    $parCategorie[$c['categorie'] ?: 'Autres'][] = $c;
}

$pageTitle = 'Mes compétences';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-3">Mon profil</h1>
<?php etuNavProfil('competences'); ?>

<div class="card mb-4">
  <div class="card-header">Mes compétences (<?= count($mesCompetences) ?>/<?= ETU_MAX_COMPETENCES ?>)</div>
  <?php if (!$mesCompetences): ?>
    <div class="card-body text-muted">Aucune compétence pour l'instant. Ajoute celles que tu maîtrises : elles servent à te proposer des offres adaptées.</div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($mesCompetences as $c): ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
          <span><strong><?= e($c['nom']) ?></strong> <small class="text-muted"><?= e((string)$c['categorie']) ?></small></span>
          <div class="d-flex gap-2">
            <form method="post" class="d-flex gap-2">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="modifier">
              <input type="hidden" name="competence_id" value="<?= (int)$c['id'] ?>">
              <select class="form-select form-select-sm" name="niveau" aria-label="Niveau">
                <?php foreach (ETU_NIVEAUX_COMPETENCE as $cle => $lib): ?>
                  <option value="<?= e($cle) ?>" <?= $c['niveau'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-sm btn-outline-primary" type="submit">Mettre à jour</button>
            </form>
            <form method="post" data-confirm="Retirer cette compétence ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="retirer">
              <input type="hidden" name="competence_id" value="<?= (int)$c['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<div class="card card-body">
  <h2 class="h5">Ajouter une compétence</h2>
  <?php if (!$referentiel): ?>
    <p class="text-muted mb-0">Le référentiel de compétences est vide : il est rempli par M5 (<code>seed_referentiels.sql</code>).</p>
  <?php elseif (!$disponibles): ?>
    <p class="text-muted mb-0">Tu as déjà ajouté toutes les compétences du référentiel.</p>
  <?php else: ?>
    <form method="post" class="row g-3 align-items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="ajouter">
      <div class="col-md-6">
        <label class="form-label" for="competence_id">Compétence</label>
        <select class="form-select" id="competence_id" name="competence_id" required>
          <option value="">-- Choisir --</option>
          <?php foreach ($parCategorie as $categorie => $liste): ?>
            <optgroup label="<?= e($categorie) ?>">
              <?php foreach ($liste as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['nom']) ?></option><?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="niveau">Niveau</label>
        <select class="form-select" id="niveau" name="niveau" required>
          <?php foreach (ETU_NIVEAUX_COMPETENCE as $cle => $lib): ?><option value="<?= e($cle) ?>"><?= e($lib) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit">Ajouter</button></div>
    </form>
  <?php endif; ?>
</div>
<script src="<?= e(BASE_URL) ?>/assets/js/confirm.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
