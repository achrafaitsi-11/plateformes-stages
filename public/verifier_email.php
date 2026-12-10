<?php
require __DIR__ . '/../includes/bootstrap.php';

$resultat = null;
$token = trim((string)($_GET['token'] ?? ''));
if ($token !== '') {
    $resultat = verifierEmailParToken($token);
}

$renvoye = false;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    if (emailValide($email)) {
        $pdo = getPdo();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND statut = 'non_verifie'");
        $stmt->execute([$email]);
        $userId = $stmt->fetchColumn();
        if ($userId !== false) {
            $nouveauToken = creerTokenVerification();
            $pdo->prepare('UPDATE users SET token_verification = ? WHERE id = ?')
                ->execute([$nouveauToken, $userId]);
            envoyerEmailVerification($email, $nouveauToken);
            journaliser('verification_renvoi', 'user_id=' . $userId);
        }
    }
    // Réponse générique pour éviter l'énumération des comptes.
    $renvoye = true;
}

$pageTitle = 'Vérification de l\'email';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <h1 class="h3 mb-3">Vérification de l'adresse email</h1>

    <?php if ($resultat !== null): ?>
      <div class="alert alert-<?= $resultat['ok'] ? 'success' : 'danger' ?>">
        <?= e($resultat['message']) ?>
      </div>
      <?php if ($resultat['ok']): ?>
        <p><a class="btn btn-primary" href="<?= e(BASE_URL) ?>/login.php">Aller à la connexion</a></p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($renvoye): ?>
      <div class="alert alert-success">
        Si un compte non vérifié correspond à cette adresse, un nouveau lien de vérification vient d'être envoyé.
      </div>
    <?php endif; ?>

    <?php if ($resultat === null || !$resultat['ok']): ?>
      <div class="card">
        <div class="card-body">
          <h2 class="h6 mb-3">Renvoyer le lien de vérification</h2>
          <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label" for="email">Adresse email utilisée lors de l'inscription</label>
              <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" required>
            </div>
            <button class="btn btn-outline-primary w-100" type="submit">Renvoyer le lien</button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <p class="mt-3 small">
      <a href="<?= e(BASE_URL) ?>/login.php">Connexion</a> ·
      <a href="<?= e(BASE_URL) ?>/register.php">Inscription</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
