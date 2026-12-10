<?php
require __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    redirect(dashboardPath(currentUser()['role']));
}

$pdo = getPdo();
$etablissements = $pdo->query('SELECT id, nom, ville FROM etablissements ORDER BY nom')->fetchAll();
$filieres = $pdo->query('SELECT id, etablissement_id, code, nom FROM filieres ORDER BY nom')->fetchAll();

$niveaux = ['1ere annee', '2eme annee', '3eme annee', 'Master 1', 'Master 2'];

$erreurs = [];
$inscrit = false;
$v = [
    'nom' => '',
    'prenom' => '',
    'email' => '',
    'telephone' => '',
    'cne' => '',
    'etablissement_id' => '',
    'filiere_id' => '',
    'niveau' => '',
    'date_naissance' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $v['nom'] = postTexte('nom', 80);
    $v['prenom'] = postTexte('prenom', 80);
    $v['email'] = mb_strtolower(postTexte('email', 150));
    $v['telephone'] = postTexte('telephone', 20);
    $v['cne'] = strtoupper(postTexte('cne', 20));
    $etabId = postEntier('etablissement_id');
    $filiereId = postEntier('filiere_id');
    $v['etablissement_id'] = $etabId !== null ? (string)$etabId : '';
    $v['filiere_id'] = $filiereId !== null ? (string)$filiereId : '';
    $v['niveau'] = postTexte('niveau', 30);
    $v['date_naissance'] = postTexte('date_naissance', 10);
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
    $cgu = isset($_POST['cgu']);

    if (!nomPropreValide($v['nom'])) {
        $erreurs[] = 'Le nom est invalide (lettres uniquement, 2 à 80 caractères).';
    }
    if (!nomPropreValide($v['prenom'])) {
        $erreurs[] = 'Le prénom est invalide (lettres uniquement, 2 à 80 caractères).';
    }
    if (!emailValide($v['email'])) {
        $erreurs[] = 'Adresse email invalide.';
    } elseif (!domaineAutorise($v['email'], 'etudiant')) {
        $erreurs[] = 'Vous devez utiliser une adresse email universitaire autorisée (les adresses personnelles sont refusées).';
    } elseif (emailExiste($v['email'])) {
        $erreurs[] = 'Un compte existe déjà avec cette adresse email.';
    }

    if (!telephoneValide($v['telephone'])) {
        $erreurs[] = 'Numéro de téléphone marocain invalide (ex. 0612345678).';
    }
    if (!cneValide($v['cne'])) {
        $erreurs[] = 'Numéro d\'étudiant / CNE invalide (6 à 20 caractères alphanumériques).';
    } else {
        $stCne = $pdo->prepare('SELECT 1 FROM etudiants WHERE cne = ?');
        $stCne->execute([$v['cne']]);
        if ($stCne->fetchColumn() !== false) {
            $erreurs[] = 'Ce CNE / numéro d\'étudiant est déjà utilisé.';
        }
    }

    if ($etabId === null) {
        $erreurs[] = 'Veuillez choisir un établissement.';
    } else {
        $stFiliere = $pdo->prepare('SELECT 1 FROM filieres WHERE id = ? AND etablissement_id = ?');
        $stFiliere->execute([$filiereId ?? 0, $etabId]);
        if ($filiereId === null || $stFiliere->fetchColumn() === false) {
            $erreurs[] = 'Veuillez choisir une filière valide pour cet établissement.';
        }
    }

    if (!in_array($v['niveau'], $niveaux, true)) {
        $erreurs[] = 'Veuillez choisir un niveau d\'études valide.';
    }

    if ($v['date_naissance'] !== '') {
        if (!dateValide($v['date_naissance']) || $v['date_naissance'] >= date('Y-m-d')) {
            $erreurs[] = 'La date de naissance est invalide.';
        }
    }

    if (($errMdp = validerMotDePasse($password)) !== null) {
        $erreurs[] = $errMdp;
    } elseif ($password !== $passwordConfirm) {
        $erreurs[] = 'La confirmation du mot de passe ne correspond pas.';
    }

    if (!$cgu) {
        $erreurs[] = 'Vous devez accepter les conditions d\'utilisation.';
    }

    if (empty($_FILES['certificat_scolarite']['tmp_name'])) {
        $erreurs[] = 'Le certificat de scolarité (PDF) est obligatoire.';
    }

    $certificatNom = null;
    if ($erreurs === []) {
        try {
            $certificatNom = uploadFichier($_FILES['certificat_scolarite'], 'justificatifs', ['application/pdf'], MAX_CV_BYTES);
        } catch (RuntimeException $e) {
            $erreurs[] = 'Certificat de scolarité : ' . $e->getMessage();
        }
    }

    if ($erreurs === []) {
        $token = creerTokenVerification();
        $annee = date('n') >= 9 ? (date('Y') . '-' . (date('Y') + 1)) : ((date('Y') - 1) . '-' . date('Y'));
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO users (email, password_hash, role, statut, token_verification) VALUES (?, ?, 'etudiant', 'non_verifie', ?)")
                ->execute([$v['email'], password_hash($password, PASSWORD_DEFAULT), $token]);
            $userId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO etudiants (user_id, nom, prenom, cne, telephone, date_naissance, etablissement_id, filiere_id, niveau, annee_universitaire, certificat_scolarite)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $userId,
                $v['nom'],
                $v['prenom'],
                $v['cne'],
                $v['telephone'],
                $v['date_naissance'] !== '' ? $v['date_naissance'] : null,
                $etabId,
                $filiereId,
                $v['niveau'],
                $annee,
                $certificatNom,
            ]);
            $pdo->commit();

            envoyerEmailVerification($v['email'], $token);
            journaliser('inscription_etudiant', 'user_id=' . $userId);
            $inscrit = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($certificatNom !== null) {
                @unlink(STORAGE_PATH . '/justificatifs/' . $certificatNom);
            }
            $erreurs[] = 'Une erreur est survenue lors de l\'enregistrement. Veuillez réessayer.';
        }
    }
}

$pageTitle = 'Inscription étudiant';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="h3 mb-3">Inscription — Étudiant</h1>

    <?php if ($inscrit): ?>
      <div class="alert alert-success">
        Votre compte étudiant a été créé. Un lien de vérification vient d'être envoyé à <strong><?= e($v['email']) ?></strong>.
        Veuillez confirmer votre email avant de vous connecter.
      </div>
      <p>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/login.php">Aller à la connexion</a>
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
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="nom">Nom *</label>
            <input class="form-control" type="text" id="nom" name="nom" value="<?= e($v['nom']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="prenom">Prénom *</label>
            <input class="form-control" type="text" id="prenom" name="prenom" value="<?= e($v['prenom']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="email">Email universitaire *</label>
            <input class="form-control" type="email" id="email" name="email" value="<?= e($v['email']) ?>" placeholder="prenom.nom@etu.ucd.ac.ma" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="telephone">Téléphone *</label>
            <input class="form-control" type="tel" id="telephone" name="telephone" value="<?= e($v['telephone']) ?>" placeholder="0612345678" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="cne">CNE / Numéro d'étudiant *</label>
            <input class="form-control" type="text" id="cne" name="cne" value="<?= e($v['cne']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="date_naissance">Date de naissance</label>
            <input class="form-control" type="date" id="date_naissance" name="date_naissance" value="<?= e($v['date_naissance']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="etablissement_id">Établissement *</label>
            <select class="form-select" id="etablissement_id" name="etablissement_id" required>
              <option value="">Choisir...</option>
              <?php foreach ($etablissements as $etab): ?>
                <option value="<?= (int)$etab['id'] ?>" <?= $v['etablissement_id'] === (string)$etab['id'] ? 'selected' : '' ?>>
                  <?= e($etab['nom']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="filiere_id">Filière *</label>
            <select class="form-select" id="filiere_id" name="filiere_id" required>
              <option value="">Choisir...</option>
              <?php foreach ($filieres as $fil): ?>
                <option value="<?= (int)$fil['id'] ?>"
                        data-etablissement="<?= (int)$fil['etablissement_id'] ?>"
                        <?= $v['filiere_id'] === (string)$fil['id'] ? 'selected' : '' ?>>
                  <?= e($fil['code'] . ' — ' . $fil['nom']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="niveau">Niveau d'études *</label>
            <select class="form-select" id="niveau" name="niveau" required>
              <option value="">Choisir...</option>
              <?php foreach ($niveaux as $niv): ?>
                <option value="<?= e($niv) ?>" <?= $v['niveau'] === $niv ? 'selected' : '' ?>><?= e($niv) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label" for="certificat_scolarite">Certificat de scolarité (PDF, max 2 Mo) *</label>
            <input class="form-control" type="file" id="certificat_scolarite" name="certificat_scolarite" accept="application/pdf" required>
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
          <button class="btn btn-primary" type="submit">Créer mon compte étudiant</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/register.php">Changer de profil</a>
        </div>
      </form>
      <script src="<?= e(BASE_URL) ?>/assets/js/inscription.js" defer></script>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
