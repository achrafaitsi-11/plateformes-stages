<?php
require __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    redirect(dashboardPath(currentUser()['role']));
}

$pdo = getPdo();
$etablissements = $pdo->query('SELECT id, nom, ville FROM etablissements ORDER BY nom')->fetchAll();
$grades = ['Professeur', 'Enseignant-chercheur', 'Maître de conférences', 'Chef de filière', 'Encadrant pédagogique', 'Autre'];

$erreurs = [];
$inscrit = false;
$v = [
    'nom' => '',
    'prenom' => '',
    'email' => '',
    'telephone' => '',
    'etablissement_id' => '',
    'departement' => '',
    'grade' => '',
    'code_invitation' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $v['nom'] = postTexte('nom', 80);
    $v['prenom'] = postTexte('prenom', 80);
    $v['email'] = mb_strtolower(postTexte('email', 150));
    $v['telephone'] = postTexte('telephone', 20);
    $etabId = postEntier('etablissement_id');
    $v['etablissement_id'] = $etabId !== null ? (string)$etabId : '';
    $v['departement'] = postTexte('departement', 100);
    $v['grade'] = postTexte('grade', 60);
    $v['code_invitation'] = postTexte('code_invitation', 32);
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
    } elseif (!domaineAutorise($v['email'], 'pedago')) {
        $erreurs[] = 'Vous devez utiliser une adresse email institutionnelle autorisée.';
    } elseif (emailExiste($v['email'])) {
        $erreurs[] = 'Un compte existe déjà avec cette adresse email.';
    }

    if (!telephoneValide($v['telephone'])) {
        $erreurs[] = 'Numéro de téléphone marocain invalide.';
    }

    if ($etabId === null) {
        $erreurs[] = 'Veuillez choisir un établissement.';
    } else {
        $stEtab = $pdo->prepare('SELECT 1 FROM etablissements WHERE id = ?');
        $stEtab->execute([$etabId]);
        if ($stEtab->fetchColumn() === false) {
            $erreurs[] = 'Établissement invalide.';
        }
    }

    if ($v['departement'] === '') {
        $erreurs[] = 'Le département / filière encadrée est obligatoire.';
    }
    if (!in_array($v['grade'], $grades, true)) {
        $erreurs[] = 'Veuillez choisir un grade / une fonction.';
    }

    $invitationId = null;
    if ($v['code_invitation'] === '') {
        $erreurs[] = 'Le code d\'invitation est obligatoire.';
    } else {
        $stInv = $pdo->prepare('SELECT id FROM invitations_pedago WHERE code = ? AND utilise = 0 AND expire_le > NOW()');
        $stInv->execute([$v['code_invitation']]);
        $inv = $stInv->fetchColumn();
        if ($inv === false) {
            $erreurs[] = 'Code d\'invitation invalide, expiré ou déjà utilisé.';
        } else {
            $invitationId = (int)$inv;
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

    $justifNom = null;
    if ($erreurs === [] && !empty($_FILES['justificatif']['tmp_name'])) {
        try {
            $justifNom = uploadFichier(
                $_FILES['justificatif'],
                'justificatifs',
                ['application/pdf', 'image/jpeg', 'image/png'],
                MAX_JUSTIFICATIF_BYTES
            );
        } catch (RuntimeException $e) {
            $erreurs[] = 'Pièce justificative : ' . $e->getMessage();
        }
    }

    if ($erreurs === []) {
        $token = creerTokenVerification();
        try {
            $pdo->beginTransaction();

            $upd = $pdo->prepare('UPDATE invitations_pedago SET utilise = 1 WHERE id = ? AND utilise = 0 AND expire_le > NOW()');
            $upd->execute([$invitationId]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('Code d\'invitation déjà utilisé.');
            }

            $pdo->prepare("INSERT INTO users (email, password_hash, role, statut, token_verification) VALUES (?, ?, 'pedago', 'non_verifie', ?)")
                ->execute([$v['email'], password_hash($password, PASSWORD_DEFAULT), $token]);
            $userId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO responsables_pedago (user_id, nom, prenom, telephone, etablissement_id, departement, grade, justificatif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $userId,
                $v['nom'],
                $v['prenom'],
                $v['telephone'],
                $etabId,
                $v['departement'],
                $v['grade'],
                $justifNom,
            ]);
            $pdo->commit();

            envoyerEmailVerification($v['email'], $token);
            journaliser('inscription_pedago', 'user_id=' . $userId);
            $inscrit = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($justifNom !== null) {
                @unlink(STORAGE_PATH . '/justificatifs/' . $justifNom);
            }
            $erreurs[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Une erreur est survenue lors de l\'enregistrement. Veuillez réessayer.';
        }
    }
}

$pageTitle = 'Inscription responsable pédagogique';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="h3 mb-3">Inscription — Responsable pédagogique</h1>

    <?php if ($inscrit): ?>
      <div class="alert alert-success">
        Votre compte a été créé. Veuillez confirmer votre adresse email via le lien envoyé à
        <strong><?= e($v['email']) ?></strong>. Votre compte devra ensuite être validé par l'administration.
      </div>
      <p>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/login.php?profil=pedago">Aller à la connexion</a>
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
            <label class="form-label" for="email">Email institutionnel *</label>
            <input class="form-control" type="email" id="email" name="email" value="<?= e($v['email']) ?>" placeholder="prenom.nom@ucd.ac.ma" required>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="telephone">Téléphone *</label>
            <input class="form-control" type="tel" id="telephone" name="telephone" value="<?= e($v['telephone']) ?>" placeholder="0612345678" required>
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
            <label class="form-label" for="departement">Département / filière *</label>
            <input class="form-control" type="text" id="departement" name="departement" value="<?= e($v['departement']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="grade">Grade / fonction *</label>
            <select class="form-select" id="grade" name="grade" required>
              <option value="">Choisir...</option>
              <?php foreach ($grades as $g): ?>
                <option value="<?= e($g) ?>" <?= $v['grade'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="code_invitation">Code d'invitation *</label>
            <input class="form-control" type="text" id="code_invitation" name="code_invitation" value="<?= e($v['code_invitation']) ?>" required>
            <div class="form-text">Fourni par l'administration (usage unique).</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="justificatif">Pièce justificative (PDF, JPG ou PNG, max 3 Mo)</label>
            <input class="form-control" type="file" id="justificatif" name="justificatif" accept="application/pdf,image/jpeg,image/png">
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
          <button class="btn btn-primary" type="submit">Créer mon compte</button>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/register.php">Changer de profil</a>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
