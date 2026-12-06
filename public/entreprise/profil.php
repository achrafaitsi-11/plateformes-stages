<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$pdo = getPdo();
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $raisonSociale  = postTexte('raison_sociale', 150);
    $secteur        = postTexte('secteur', 100);
    $formeJuridique = postTexte('forme_juridique', 50);
    $ice            = preg_replace('/\s+/', '', postTexte('ice', 20));
    $rc             = postTexte('rc', 50);
    $adresse        = postTexte('adresse', 255);
    $ville          = postTexte('ville', 80);
    $siteWeb        = postTexte('site_web', 255);
    $telephone      = postTexte('telephone', 20);
    $description    = postTexte('description', 5000);
    $repNom         = postTexte('rep_nom', 80);
    $repPrenom      = postTexte('rep_prenom', 80);
    $repFonction    = postTexte('rep_fonction', 100);
    $repEmail       = postTexte('rep_email', 150);

    if ($raisonSociale === '') {
        $erreurs[] = 'La raison sociale est obligatoire.';
    }
    if (!preg_match('/^\d{15}$/', $ice)) {
        $erreurs[] = 'L\'ICE doit contenir exactement 15 chiffres.';
    }
    if ($rc === '') {
        $erreurs[] = 'Le numéro RC est obligatoire.';
    }
    if ($siteWeb !== '' && filter_var($siteWeb, FILTER_VALIDATE_URL) === false) {
        $erreurs[] = 'Le site web doit être une URL valide (ex. https://exemple.ma).';
    }
    if ($telephone !== '' && !telephoneValide($telephone)) {
        $erreurs[] = 'Numéro de téléphone marocain invalide (ex. 0612345678).';
    }
    if ($repEmail !== '' && !emailValide($repEmail)) {
        $erreurs[] = 'L\'email du représentant est invalide.';
    }

    // Unicité ICE / RC
    if (!$erreurs) {
        $s = $pdo->prepare('SELECT id FROM entreprises WHERE ice = ? AND id <> ?');
        $s->execute([$ice, $entrepriseId]);
        if ($s->fetch()) {
            $erreurs[] = 'Cet ICE est déjà utilisé par une autre entreprise.';
        }
        $s = $pdo->prepare('SELECT id FROM entreprises WHERE rc = ? AND id <> ?');
        $s->execute([$rc, $entrepriseId]);
        if ($s->fetch()) {
            $erreurs[] = 'Ce numéro RC est déjà utilisé par une autre entreprise.';
        }
    }

    // Upload logo optionnel
    $nouveauLogo = $entreprise['logo'];
    if (!$erreurs && isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $nouveauLogo = uploadFichier($_FILES['logo'], 'logos', ['image/jpeg', 'image/png'], MAX_LOGO_BYTES);
        } catch (RuntimeException $ex) {
            $erreurs[] = 'Logo : ' . $ex->getMessage();
        }
    }

    if (!$erreurs) {
        $identifiantsModifies = ($ice !== (string)$entreprise['ice']) || ($rc !== (string)$entreprise['rc']);

        if ($identifiantsModifies) {
            $sql = 'UPDATE entreprises
                    SET raison_sociale = ?, secteur = ?, forme_juridique = ?, ice = ?, rc = ?,
                        adresse = ?, ville = ?, site_web = ?, telephone = ?, logo = ?, description = ?,
                        rep_nom = ?, rep_prenom = ?, rep_fonction = ?, rep_email = ?,
                        statut_validation = \'en_attente\', motif_rejet = NULL, valide_par = NULL, valide_le = NULL
                    WHERE id = ?';
        } else {
            $sql = 'UPDATE entreprises
                    SET raison_sociale = ?, secteur = ?, forme_juridique = ?, ice = ?, rc = ?,
                        adresse = ?, ville = ?, site_web = ?, telephone = ?, logo = ?, description = ?,
                        rep_nom = ?, rep_prenom = ?, rep_fonction = ?, rep_email = ?
                    WHERE id = ?';
        }

        $pdo->prepare($sql)->execute([
            $raisonSociale,
            $secteur ?: null,
            $formeJuridique ?: null,
            $ice,
            $rc,
            $adresse ?: null,
            $ville ?: null,
            $siteWeb ?: null,
            $telephone ?: null,
            $nouveauLogo,
            $description ?: null,
            $repNom ?: null,
            $repPrenom ?: null,
            $repFonction ?: null,
            $repEmail ?: null,
            $entrepriseId,
        ]);

        if ($identifiantsModifies) {
            journaliser('entreprise_revalidation', 'ICE/RC modifié pour entreprise #' . $entrepriseId);
            flash('warning', 'Profil mis à jour. La modification de l\'ICE ou du RC nécessite une nouvelle validation par l\'administrateur.');
        } else {
            journaliser('entreprise_profil_maj', 'entreprise #' . $entrepriseId);
            flash('success', 'Profil entreprise enregistré.');
        }
        redirect('/entreprise/profil.php');
    }

    // Conserver les valeurs saisies en cas d'erreur
    $entreprise = array_merge($entreprise, [
        'raison_sociale'  => $raisonSociale,
        'secteur'         => $secteur,
        'forme_juridique' => $formeJuridique,
        'ice'             => $ice,
        'rc'              => $rc,
        'adresse'         => $adresse,
        'ville'           => $ville,
        'site_web'        => $siteWeb,
        'telephone'       => $telephone,
        'description'     => $description,
        'rep_nom'         => $repNom,
        'rep_prenom'      => $repPrenom,
        'rep_fonction'    => $repFonction,
        'rep_email'       => $repEmail,
    ]);
}

$badgesValidation = [
    'validee'    => ['Validée', 'success'],
    'en_attente' => ['En attente de validation', 'warning text-dark'],
    'rejetee'    => ['Rejetée', 'danger'],
    'suspendue'  => ['Suspendue', 'dark'],
];
[$valLibelle, $valClasse] = $badgesValidation[$entreprise['statut_validation']] ?? [$entreprise['statut_validation'], 'secondary'];

$pageTitle = 'Profil entreprise';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Profil de l'entreprise</h1>
  <span class="badge bg-<?= e($valClasse) ?> fs-6"><?= e($valLibelle) ?></span>
</div>

<?php if ($erreurs): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($erreurs as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card border-0 shadow-sm">
  <?= csrf_field() ?>
  <div class="card-body">
    <h2 class="h5 mb-3">Identité et coordonnées</h2>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label" for="raison_sociale">Raison sociale *</label>
        <input class="form-control" id="raison_sociale" name="raison_sociale" required maxlength="150" value="<?= e($entreprise['raison_sociale']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="secteur">Secteur d'activité</label>
        <input class="form-control" id="secteur" name="secteur" maxlength="100" value="<?= e($entreprise['secteur']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="forme_juridique">Forme juridique</label>
        <select class="form-select" id="forme_juridique" name="forme_juridique">
          <option value="">-- Choisir --</option>
          <?php foreach (['SARL', 'SA', 'SAS', 'SNC', 'Auto-entrepreneur', 'Association', 'Autre'] as $fj): ?>
            <option value="<?= e($fj) ?>"<?= $entreprise['forme_juridique'] === $fj ? ' selected' : '' ?>><?= e($fj) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label" for="ice">ICE (15 chiffres) *</label>
        <input class="form-control" id="ice" name="ice" required maxlength="15" pattern="\d{15}" value="<?= e($entreprise['ice']) ?>">
        <div class="form-text">Modifier l'ICE ou le RC redéclenche la validation administrateur.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="rc">Registre de Commerce (RC) *</label>
        <input class="form-control" id="rc" name="rc" required maxlength="50" value="<?= e($entreprise['rc']) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="telephone">Téléphone</label>
        <input class="form-control" id="telephone" name="telephone" maxlength="20" placeholder="0612345678" value="<?= e($entreprise['telephone']) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label" for="ville">Ville</label>
        <input class="form-control" id="ville" name="ville" maxlength="80" value="<?= e($entreprise['ville']) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="adresse">Adresse</label>
        <input class="form-control" id="adresse" name="adresse" maxlength="255" value="<?= e($entreprise['adresse']) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="site_web">Site web</label>
        <input class="form-control" id="site_web" name="site_web" type="url" maxlength="255" placeholder="https://..." value="<?= e($entreprise['site_web']) ?>">
      </div>

      <div class="col-md-8">
        <label class="form-label" for="description">Description de l'entreprise</label>
        <textarea class="form-control" id="description" name="description" rows="4" maxlength="5000"><?= e($entreprise['description']) ?></textarea>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="logo">Logo (JPG ou PNG, max 1 Mo)</label>
        <input class="form-control" id="logo" name="logo" type="file" accept="image/png,image/jpeg">
        <?php if (!empty($entreprise['logo'])): ?>
          <div class="mt-2">
            <img src="<?= e(BASE_URL) ?>/download.php?t=logo&amp;id=<?= $entrepriseId ?>" alt="Logo actuel" class="ent-logo-md rounded border bg-white">
          </div>
        <?php endif; ?>
      </div>
    </div>

    <hr class="my-4">
    <h2 class="h5 mb-3">Représentant</h2>
    <div class="row g-3">
      <div class="col-md-3">
        <label class="form-label" for="rep_prenom">Prénom</label>
        <input class="form-control" id="rep_prenom" name="rep_prenom" maxlength="80" value="<?= e($entreprise['rep_prenom']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="rep_nom">Nom</label>
        <input class="form-control" id="rep_nom" name="rep_nom" maxlength="80" value="<?= e($entreprise['rep_nom']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="rep_fonction">Fonction</label>
        <input class="form-control" id="rep_fonction" name="rep_fonction" maxlength="100" value="<?= e($entreprise['rep_fonction']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="rep_email">Email</label>
        <input class="form-control" id="rep_email" name="rep_email" type="email" maxlength="150" value="<?= e($entreprise['rep_email']) ?>">
      </div>
    </div>
  </div>
  <div class="card-footer bg-white d-flex justify-content-between">
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/index.php">Retour</a>
    <button class="btn btn-primary" type="submit">Enregistrer les modifications</button>
  </div>
</form>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
