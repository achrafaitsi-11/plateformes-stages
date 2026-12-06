<?php
/**
 * T30 (M4) : gestion des CV de l'étudiant (PDF).
 * Actions : ajouter, définir comme CV principal, supprimer.
 * Les fichiers sont stockés hors de la racine web (uploadFichier) et servis par download.php?t=cv.
 */
require __DIR__ . '/../../includes/bootstrap.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const MAX_CV_PAR_ETUDIANT = 5;

/** Charge un CV par son id et vérifie qu'il appartient à l'étudiant connecté (anti-IDOR). */
function chargerMonCv(PDO $pdo, ?int $id, int $etudiantId): array
{
    $s = $pdo->prepare('SELECT * FROM cv WHERE id = ?');
    $s->execute([$id ?? 0]);
    $cv = exigerTrouve($s->fetch(), 'CV introuvable.');
    autoriser((int)$cv['etudiant_id'] === $etudiantId);
    return $cv;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);

    if ($action === 'ajouter') {
        $c = $pdo->prepare('SELECT COUNT(*) FROM cv WHERE etudiant_id = ?');
        $c->execute([$etudiantId]);
        $nbCv = (int)$c->fetchColumn();
        if ($nbCv >= MAX_CV_PAR_ETUDIANT) {
            flash('warning', 'Tu as atteint la limite de ' . MAX_CV_PAR_ETUDIANT . ' CV : supprime-en un avant d\'en ajouter.');
            redirect('/etudiant/cv.php');
        }

        // Nom affiché : celui saisi, sinon le nom du fichier envoyé.
        $nom = postTexte('nom', 150);
        if ($nom === '') {
            $orig = (string)pathinfo((string)($_FILES['cv']['name'] ?? ''), PATHINFO_FILENAME);
            $nom = mb_substr(trim((string)preg_replace('/[^\p{L}\p{N} ._\-()]/u', '', $orig)), 0, 150);
        }
        if ($nom === '') {
            $nom = 'CV';
        }

        try {
            $stocke = uploadFichier($_FILES['cv'] ?? [], 'cv', ['application/pdf'], MAX_CV_BYTES);
        } catch (RuntimeException $ex) {
            flash('danger', $ex->getMessage());
            redirect('/etudiant/cv.php');
        }

        try {
            // Le premier CV déposé devient automatiquement le CV principal.
            $ins = $pdo->prepare('INSERT INTO cv (etudiant_id, fichier, nom, principal) VALUES (?, ?, ?, ?)');
            $ins->execute([$etudiantId, $stocke, $nom, $nbCv === 0 ? 1 : 0]);
        } catch (PDOException $ex) {
            @unlink(STORAGE_PATH . '/cv/' . $stocke); // pas de fichier orphelin si l'enregistrement échoue
            flash('danger', "Impossible d'enregistrer le CV.");
            redirect('/etudiant/cv.php');
        }
        flash('success', 'CV ajouté.');
        redirect('/etudiant/cv.php');
    }

    if ($action === 'principal') {
        $cv = chargerMonCv($pdo, postEntier('id'), $etudiantId);
        $pdo->prepare('UPDATE cv SET principal = (id = ?) WHERE etudiant_id = ?')->execute([$cv['id'], $etudiantId]);
        flash('success', 'CV principal mis à jour.');
        redirect('/etudiant/cv.php');
    }

    if ($action === 'supprimer') {
        $cv = chargerMonCv($pdo, postEntier('id'), $etudiantId);

        // Un CV déjà joint à une candidature reste disponible pour l'entreprise : on ne le supprime pas.
        $u = $pdo->prepare('SELECT COUNT(*) FROM candidatures WHERE cv_id = ?');
        $u->execute([$cv['id']]);
        if ((int)$u->fetchColumn() > 0) {
            flash('warning', 'Ce CV est joint à une candidature : il ne peut pas être supprimé.');
            redirect('/etudiant/cv.php');
        }

        $pdo->prepare('DELETE FROM cv WHERE id = ? AND etudiant_id = ?')->execute([$cv['id'], $etudiantId]);
        if ((int)$cv['principal'] === 1) {
            // Un autre CV prend le relais comme principal (le plus récent).
            $pdo->prepare('UPDATE cv SET principal = 1 WHERE etudiant_id = ? ORDER BY uploaded_at DESC, id DESC LIMIT 1')
                ->execute([$etudiantId]);
        }
        // On efface le fichier seulement si plus aucun CV ne l'utilise.
        $r = $pdo->prepare('SELECT COUNT(*) FROM cv WHERE fichier = ?');
        $r->execute([$cv['fichier']]);
        if ((int)$r->fetchColumn() === 0) {
            $chemin = STORAGE_PATH . '/cv/' . basename((string)$cv['fichier']);
            if (is_file($chemin)) {
                @unlink($chemin);
            }
        }
        flash('success', 'CV supprimé.');
        redirect('/etudiant/cv.php');
    }

    erreur(400, 'Action inconnue.');
}

$l = $pdo->prepare('SELECT id, nom, principal, uploaded_at FROM cv WHERE etudiant_id = ? ORDER BY principal DESC, uploaded_at DESC, id DESC');
$l->execute([$etudiantId]);
$cvs = $l->fetchAll();

$pageTitle = 'Mon CV';
require __DIR__ . '/../../includes/header.php';
$maxMo = rtrim(rtrim(number_format(MAX_CV_BYTES / 1048576, 1, '.', ''), '0'), '.');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Mes CV</h1>
  <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/etudiant/profil.php">Mon profil</a>
</div>

<div class="card mb-4">
  <div class="card-header">Mes CV (<?= count($cvs) ?>/<?= MAX_CV_PAR_ETUDIANT ?>)</div>
  <?php if (!$cvs): ?>
    <div class="card-body text-muted">Aucun CV pour l'instant. Dépose ton premier CV ci-dessous : il sera joint à tes candidatures.</div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($cvs as $cv): ?>
        <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong><?= e($cv['nom']) ?></strong>
            <?php if ((int)$cv['principal'] === 1): ?><span class="badge bg-success ms-2">CV principal</span><?php endif; ?>
            <div class="small text-muted">Déposé le <?= e(date('d/m/Y', strtotime((string)$cv['uploaded_at']))) ?></div>
          </div>
          <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"
               href="<?= e(BASE_URL) ?>/download.php?t=cv&amp;id=<?= (int)$cv['id'] ?>">Ouvrir</a>
            <?php if ((int)$cv['principal'] !== 1): ?>
              <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="principal">
                <input type="hidden" name="id" value="<?= (int)$cv['id'] ?>">
                <button class="btn btn-sm btn-outline-success" type="submit">Définir comme principal</button>
              </form>
            <?php endif; ?>
            <form method="post" class="d-inline" data-confirm="Supprimer ce CV ?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="supprimer">
              <input type="hidden" name="id" value="<?= (int)$cv['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<form method="post" enctype="multipart/form-data" class="card card-body">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="ajouter">
  <h2 class="h5">Ajouter un CV</h2>
  <div class="row g-3 align-items-end">
    <div class="col-md-5">
      <label class="form-label" for="cv">Fichier PDF (<?= e($maxMo) ?> Mo maximum) *</label>
      <input class="form-control" type="file" id="cv" name="cv" accept="application/pdf,.pdf" required>
    </div>
    <div class="col-md-5">
      <label class="form-label" for="nom">Nom du CV (facultatif)</label>
      <input class="form-control" id="nom" name="nom" maxlength="150" placeholder="Ex. CV développement web">
    </div>
    <div class="col-md-2 d-grid">
      <button class="btn btn-primary" type="submit">Envoyer</button>
    </div>
  </div>
</form>
<script src="<?= e(BASE_URL) ?>/assets/js/confirm.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
