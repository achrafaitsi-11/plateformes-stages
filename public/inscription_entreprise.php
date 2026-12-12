<?php
require __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    redirect(dashboardPath(currentUser()['role']));
}

$pdo = getPdo();
$secteurs = [
    'Informatique', 'Cybersécurité', 'Réseaux & Télécoms', 'Finance & Banque',
    'Industrie', 'Conseil', 'Commerce & Marketing', 'BTP & Génie Civil', 'Santé', 'Autre',
];
$formesJuridiques = ['SARL', 'SA', 'SAS', 'SNC', 'Auto-entrepreneur', 'Association', 'Autre'];

$erreurs = [];
$inscrit = false;
$v = [
    'raison_sociale' => '',
    'secteur' => '',
    'forme_juridique' => '',
    'ice' => '',
    'rc' => '',
    'adresse' => '',
    'ville' => '',
    'site_web' => '',
    'email' => '',
    'telephone' => '',
    'rep_nom' => '',
    'rep_prenom' => '',
    'rep_fonction' => '',
    'rep_email' => '',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $v['raison_sociale'] = postTexte('raison_sociale', 150);
    $v['secteur'] = postTexte('secteur', 100);
    $v['forme_juridique'] = postTexte('forme_juridique', 50);
    $v['ice'] = preg_replace('/\s+/', '', postTexte('ice', 20));
    $v['rc'] = postTexte('rc', 50);
    $v['adresse'] = postTexte('adresse', 255);
    $v['ville'] = postTexte('ville', 80);
    $v['site_web'] = postTexte('site_web', 255);
    $v['email'] = mb_strtolower(postTexte('email', 150));
    $v['telephone'] = postTexte('telephone', 20);
    $v['rep_nom'] = postTexte('rep_nom', 80);
    $v['rep_prenom'] = postTexte('rep_prenom', 80);
    $v['rep_fonction'] = postTexte('rep_fonction', 100);
    $v['rep_email'] = mb_strtolower(postTexte('rep_email', 150));
    $v['description'] = postTexte('description', 3000);
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
    $cgu = isset($_POST['cgu']);

    if ($v['raison_sociale'] === '') {
        $erreurs[] = 'La raison sociale est obligatoire.';
    }
    if (!in_array($v['secteur'], $secteurs, true)) {
        $erreurs[] = 'Veuillez choisir un secteur d\'activité.';
    }
    if (!in_array($v['forme_juridique'], $formesJuridiques, true)) {
        $erreurs[] = 'Veuillez choisir une forme juridique.';
    }

    if (!iceValide($v['ice'])) {
        $erreurs[] = 'L\'ICE doit contenir exactement 15 chiffres.';
    } else {
        $st = $pdo->prepare('SELECT 1 FROM entreprises WHERE ice = ?');
        $st->execute([$v['ice']]);
        if ($st->fetchColumn() !== false) {
            $erreurs[] = 'Cet ICE est déjà enregistré.';
        }
    }

    if ($v['rc'] === '') {
        $erreurs[] = 'Le numéro de Registre de Commerce (RC) est obligatoire.';
    } else {
        $st = $pdo->prepare('SELECT 1 FROM entreprises WHERE rc = ?');
        $st->execute([$v['rc']]);
        if ($st->fetchColumn() !== false) {
            $erreurs[] = 'Ce numéro RC est déjà enregistré.';
        }
    }

    if ($v['adresse'] === '' || $v['ville'] === '') {
        $erreurs[] = 'L\'adresse complète et la ville sont obligatoires.';
    }

    $siteValide = filter_var($v['site_web'], FILTER_VALIDATE_URL) !== false
        && preg_match('/^https?:\/\//i', $v['site_web']) === 1;
    if (!$siteValide) {
        $erreurs[] = 'Le site web doit être une URL valide (http:// ou https://).';
    }

    if (!emailValide($v['email'])) {
        $erreurs[] = 'Email professionnel invalide.';
    } elseif (domaineBlacklisteEntreprise($v['email'])) {
        $erreurs[] = 'Les adresses email gratuites (gmail, yahoo, hotmail...) sont refusées pour les entreprises.';
    } elseif ($siteValide && !domaineCorrespondSite($v['email'], $v['site_web'])) {
        $erreurs[] = 'Le domaine de l\'email professionnel doit correspondre à celui du site web.';
    } elseif (emailExiste($v['email'])) {
        $erreurs[] = 'Un compte existe déjà avec cette adresse email.';
    }

    if (!telephoneValide($v['telephone'])) {
        $erreurs[] = 'Numéro de téléphone marocain invalide.';
    }

    if (!nomPropreValide($v['rep_nom']) || !nomPropreValide($v['rep_prenom']) || $v['rep_fonction'] === '') {
        $erreurs[] = 'Les informations du représentant (nom, prénom, fonction) sont obligatoires.';
    }
    if (!emailValide($v['rep_email'])) {
        $erreurs[] = 'Email du représentant invalide.';
    }
    if ($v['description'] === '') {
        $erreurs[] = 'La description de l\'entreprise est obligatoire.';
    }

    if (($errMdp = validerMotDePasse($password)) !== null) {
        $erreurs[] = $errMdp;
    } elseif ($password !== $passwordConfirm) {
        $erreurs[] = 'La confirmation du mot de passe ne correspond pas.';
    }

    if (!$cgu) {
        $erreurs[] = 'Vous devez accepter les conditions d\'utilisation.';
    }

    if (empty($_FILES['justificatif']['tmp_name'])) {
        $erreurs[] = 'Le justificatif d\'existence (extrait RC ou attestation ICE en PDF) est obligatoire.';
    }

    $logoNom = null;
    $justifNom = null;
    if ($erreurs === []) {
        try {
            $justifNom = uploadFichier($_FILES['justificatif'], 'justificatifs', ['application/pdf'], MAX_JUSTIFICATIF_BYTES);
            if (!empty($_FILES['logo']['tmp_name'])) {
                $logoNom = uploadFichier($_FILES['logo'], 'logos', ['image/jpeg', 'image/png'], MAX_LOGO_BYTES);
            }
        } catch (RuntimeException $e) {
            if ($justifNom !== null) {
                @unlink(STORAGE_PATH . '/justificatifs/' . $justifNom);
            }
            $erreurs[] = $e->getMessage();
        }
    }

    if ($erreurs === []) {
        $token = creerTokenVerification();
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO users (email, password_hash, role, statut, token_verification) VALUES (?, ?, 'entreprise', 'non_verifie', ?)")
                ->execute([$v['email'], password_hash($password, PASSWORD_DEFAULT), $token]);
            $userId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO entreprises (user_id, raison_sociale, secteur, forme_juridique, ice, rc, adresse, ville, site_web, telephone, logo, description, rep_nom, rep_prenom, rep_fonction, rep_email, justificatif, statut_validation)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'en_attente\')'
            )->execute([
                $userId,
                $v['raison_sociale'],
                $v['secteur'],
                $v['forme_juridique'],
                $v['ice'],
                $v['rc'],
                $v['adresse'],
                $v['ville'],
                $v['site_web'],
                $v['telephone'],
                $logoNom,
                $v['description'],
                $v['rep_nom'],
                $v['rep_prenom'],
                $v['rep_fonction'],
                $v['rep_email'],
                $justifNom,
            ]);
            $pdo->commit();

            envoyerEmailVerification($v['email'], $token);
            journaliser('inscription_entreprise', 'user_id=' . $userId);
            $inscrit = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($justifNom !== null) {
                @unlink(STORAGE_PATH . '/justificatifs/' . $justifNom);
            }
            if ($logoNom !== null) {
                @unlink(STORAGE_PATH . '/logos/' . $logoNom);
            }
            $erreurs[] = 'Une erreur est survenue lors de l\'enregistrement. Veuillez réessayer.';
        }
    }
}

$pageTitle = 'Inscription entreprise';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9">
    <h1 class="h3 mb-3">Inscription — Entreprise</h1>

    <?php if ($inscrit): ?>
      <div class="alert alert-success">
        Votre demande d'inscription a été enregistrée. Veuillez d'abord confirmer votre adresse email via le lien envoyé à
        <strong><?= e($v['email']) ?></strong>. Votre compte sera ensuite soumis à la validation de l'administration.
      </div>
      <p>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/login.php?profil=entreprise">Aller à la connexion</a>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/verifier_email.php">Renvoyer le lien</a>
      </p>
    <?php else: ?>
      <?php if ($erreurs): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach ($erreurs as $err): ?>
              <li><?= e($err) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <h2 class="h5 mt-2 mb-3">Informations légales &amp; coordonnées</h2>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="raison_sociale">Nom de l'entreprise *</label>
            <input class="form-control" type="text" id="raison_sociale" name="raison_sociale" value="<?= e($v['raison_sociale']) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="secteur">Secteur d'activité *</label>
            <select class="form-select" id="secteur" name="secteur" required>
              <option value="">Choisir...</option>
              <?php foreach ($secteurs as $s): ?>
                <option value="<?= e($s) ?>" <?= $v['secteur'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="forme_juridique">Forme juridique *</label>
            <select class="form-select" id="forme_juridique" name="forme_juridique" required>
              <option value="">Choisir...</option>
              <?php foreach ($formesJuridiques as $fj): ?>
                <option value="<?= e($fj) ?>" <?= $v['forme_juridique'] === $fj ? 'selected' : '' ?>><?= e($fj) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="ice">ICE (15 chiffres) *</label>
            <input class="form-control" type="text" id="ice" name="ice" value="<?= e($v['ice']) ?>" maxlength="15" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="rc">Registre de Commerce (RC) *</label>
            <input class="form-control" type="text" id="rc" name="rc" value="<?= e($v['rc']) ?>" required>
          </div>
          <div class="col-md-8">
            <label class="form-label" for="adresse">Adresse complète *</label>
            <input class="form-control" type="text" id="adresse" name="adresse" value="<?= e($v['adresse']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="ville">Ville *</label>
            <input class="form-control" type="text" id="ville" name="ville" value="<?= e($v['ville']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="site_web">Site web *</label>
            <input class="form-control" type="url" id="site_web" name="site_web" value="<?= e($v['site_web']) ?>" placeholder="https://www.societe.ma" required>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="email">Email professionnel *</label>
            <input class="form-control" type="email" id="email" name="email" value="<?= e($v['email']) ?>" placeholder="contact@societe.ma" required>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="telephone">Téléphone *</label>
            <input class="form-control" type="tel" id="telephone" name="telephone" value="<?= e($v['telephone']) ?>" placeholder="0522000000" required>
          </div>
          <div class="col-12">
            <label class="form-label" for="description">Description de l'entreprise *</label>
            <textarea class="form-control" id="description" name="description" rows="3" required><?= e($v['description']) ?></textarea>
          </div>
        </div>

        <h2 class="h5 mt-4 mb-3">Représentant</h2>
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label" for="rep_nom">Nom *</label>
            <input class="form-control" type="text" id="rep_nom" name="rep_nom" value="<?= e($v['rep_nom']) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="rep_prenom">Prénom *</label>
            <input class="form-control" type="text" id="rep_prenom" name="rep_prenom" value="<?= e($v['rep_prenom']) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="rep_fonction">Fonction *</label>
            <input class="form-control" type="text" id="rep_fonction" name="rep_fonction" value="<?= e($v['rep_fonction']) ?>" placeholder="RH, Directeur..." required>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="rep_email">Email du représentant *</label>
            <input class="form-control" type="email" id="rep_email" name="rep_email" value="<?= e($v['rep_email']) ?>" required>
          </div>
        </div>

        <h2 class="h5 mt-4 mb-3">Pièces et sécurité</h2>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="justificatif">Extrait RC ou attestation ICE (PDF, max 3 Mo) *</label>
            <input class="form-control" type="file" id="justificatif" name="justificatif" accept="application/pdf" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="logo">Logo (JPG/PNG, max 1 Mo)</label>
            <input class="form-control" type="file" id="logo" name="logo" accept="image/jpeg,image/png">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="password">Mot de passe *</label>
            <input class="form-control" type="password" id="password" name="password" required>
            <div class="form-text">8 caractères minimum, avec au moins une lettre et un chiffre.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="password_confirm">Confirmation du mot de passe *</label>
            <input class="form-control" type="password" id="password_confirm" name="password_confirm" required>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="cgu" name="cgu" required>
              <label class="form-check-label" for="cgu">J'accepte les conditions d'utilisation *</label>
            </div>
          </div>
        </div>

        <div class="mt-4 d-flex gap-2">
          <button class="btn btn-primary" type="submit">Créer le compte entreprise</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/register.php">Changer de profil</a>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
