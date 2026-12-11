<?php
/**
 * T33 (M4) : candidature à une offre.
 * Règles : offre publiée et non expirée, une seule candidature par offre (clé unique en base),
 * au moins un CV (le tien), lettre de motivation obligatoire.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const LETTRE_MIN = 20;
const LETTRE_MAX = 5000;

$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($estPost) {
    csrf_check();
    $offreId = postEntier('offre_id');
} else {
    $offreId = etuGetEntier('offre');
}

$st = $pdo->prepare(
    'SELECT o.*, en.raison_sociale, en.user_id AS entreprise_user_id
     FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE o.id = ?'
);
$st->execute([$offreId ?? 0]);
$offre = exigerTrouve($st->fetch(), 'Offre introuvable.');
$retourOffre = '/etudiant/offre_detail.php?id=' . (int)$offre['id'];

if (!etuOffreOuverte($offre)) {
    flash('warning', "Cette offre n'accepte plus de candidatures.");
    redirect($retourOffre);
}

$deja = $pdo->prepare('SELECT id FROM candidatures WHERE etudiant_id = ? AND offre_id = ?');
$deja->execute([$etudiantId, $offre['id']]);
if ($deja->fetchColumn()) {
    flash('info', 'Tu as déjà postulé à cette offre.');
    redirect('/etudiant/candidatures.php');
}

$cvs = $pdo->prepare('SELECT id, nom, principal FROM cv WHERE etudiant_id = ? ORDER BY principal DESC, uploaded_at DESC, id DESC');
$cvs->execute([$etudiantId]);
$mesCv = $cvs->fetchAll();
if (!$mesCv) {
    flash('warning', "Dépose d'abord un CV : il est nécessaire pour postuler.");
    redirect('/etudiant/cv.php');
}

$erreurs = [];
$cvChoisi = (int)$mesCv[0]['id'];
$lettre = '';
$message = '';

if ($estPost) {
    $cvChoisi = (int)(postEntier('cv_id') ?? 0);
    $lettre = postTexte('lettre', LETTRE_MAX);
    $message = postTexte('message', 1000);

    // Le CV choisi doit m'appartenir (sinon quelqu'un pourrait joindre le CV d'un autre).
    $cvOk = false;
    foreach ($mesCv as $c) {
        if ((int)$c['id'] === $cvChoisi) {
            $cvOk = true;
        }
    }
    if (!$cvOk) {
        $erreurs[] = 'Choisis un de tes CV.';
    }
    if (mb_strlen($lettre) < LETTRE_MIN) {
        $erreurs[] = 'La lettre de motivation est obligatoire (' . LETTRE_MIN . ' caractères minimum).';
    }

    if (!$erreurs) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO candidatures (etudiant_id, offre_id, cv_id, lettre_motivation, message, statut)
                 VALUES (?, ?, ?, ?, ?, 'envoyee')"
            )->execute([$etudiantId, $offre['id'], $cvChoisi, $lettre, $message !== '' ? $message : null]);
            $candidatureId = (int)$pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO historique_candidature (candidature_id, ancien_statut, nouveau_statut, par_user_id)
                 VALUES (?, NULL, 'envoyee', ?)"
            )->execute([$candidatureId, $user['id']]);
            $pdo->commit();

            // Score de matching (M5) : un échec ne doit pas annuler la candidature déjà enregistrée.
            try {
                majScoreCandidature($candidatureId);
            } catch (Throwable $ex) {
                error_log('postuler.php (score matching) : ' . $ex->getMessage());
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23000 = clé unique : une candidature existe déjà (double clic, deux onglets...)
            if ($ex->getCode() === '23000') {
                flash('info', 'Tu as déjà postulé à cette offre.');
                redirect('/etudiant/candidatures.php');
            }
            error_log('postuler.php : ' . $ex->getMessage());
            $erreurs[] = "Impossible d'enregistrer la candidature, réessaie dans un instant.";
        }

        if (!$erreurs) {
            $s = $pdo->prepare('SELECT prenom, nom FROM etudiants WHERE id = ?');
            $s->execute([$etudiantId]);
            $moi = $s->fetch() ?: ['prenom' => '', 'nom' => ''];
            notify(
                (int)$offre['entreprise_user_id'],
                'candidature_nouvelle',
                'Nouvelle candidature de ' . trim($moi['prenom'] . ' ' . $moi['nom']) . ' pour « ' . $offre['titre'] . ' ».',
                '/entreprise/candidatures.php'
            );
            flash('success', 'Candidature envoyée à ' . $offre['raison_sociale'] . '.');
            redirect('/etudiant/candidatures.php');
        }
    }
}

$documents = etuListeJson($offre['documents_demandes']);
$pageTitle = 'Postuler';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) . e($retourOffre) ?>">&larr; Retour à l'offre</a></p>
<h1 class="h3">Postuler : <?= e($offre['titre']) ?></h1>
<p class="text-muted"><?= e($offre['raison_sociale']) ?> · candidature avant le <?= e(etuDate($offre['date_limite'])) ?></p>

<?php if ($erreurs): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($erreurs as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($documents): ?>
  <div class="alert alert-info">Documents demandés par l'entreprise : <?= e(implode(', ', $documents)) ?>.</div>
<?php endif; ?>

<form method="post" class="card card-body">
  <?= csrf_field() ?>
  <input type="hidden" name="offre_id" value="<?= (int)$offre['id'] ?>">
  <div class="mb-3">
    <label class="form-label" for="cv_id">CV joint *</label>
    <select class="form-select" id="cv_id" name="cv_id" required>
      <?php foreach ($mesCv as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $cvChoisi === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?><?= (int)$c['principal'] === 1 ? ' (principal)' : '' ?></option>
      <?php endforeach; ?>
    </select>
    <div class="form-text"><a href="<?= e(BASE_URL) ?>/etudiant/cv.php">Gérer mes CV</a></div>
  </div>
  <div class="mb-3">
    <label class="form-label" for="lettre">Lettre de motivation * (<?= LETTRE_MIN ?> caractères minimum)</label>
    <textarea class="form-control" id="lettre" name="lettre" rows="9" maxlength="<?= LETTRE_MAX ?>" required><?= e($lettre) ?></textarea>
  </div>
  <div class="mb-3">
    <label class="form-label" for="message">Message à l'entreprise (facultatif)</label>
    <textarea class="form-control" id="message" name="message" rows="3" maxlength="1000"><?= e($message) ?></textarea>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Envoyer ma candidature</button>
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) . e($retourOffre) ?>">Annuler</a>
  </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
