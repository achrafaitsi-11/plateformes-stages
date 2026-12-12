<?php
require __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    redirect(dashboardPath(currentUser()['role']));
}

// Un onglet par profil (cahier des charges 3.3, option 1). L'administrateur peut utiliser n'importe lequel.
$onglets = [
    'etudiant'   => ['libelle' => 'Étudiant', 'aide' => 'Email universitaire'],
    'entreprise' => ['libelle' => 'Entreprise', 'aide' => 'Email professionnel'],
    'pedago'     => ['libelle' => 'Resp. pédagogique', 'aide' => 'Email institutionnel'],
];
$profil = (string)($_POST['profil'] ?? $_GET['profil'] ?? 'etudiant');
if (!isset($onglets[$profil])) {
    $profil = 'etudiant';
}

$erreur = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $erreur = login($email, (string)($_POST['password'] ?? ''), $profil);
    if ($erreur === null) {
        redirect(dashboardPath(currentUser()['role']));
    }
}

$pageTitle = 'Connexion';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="text-center mb-4">
      <img src="<?= e(BASE_URL) ?>/assets/img/nexora/nexora-logo-inline-dark.svg" alt="NEXORA" height="30" class="d-block mx-auto mb-2">
      <p class="small text-muted mb-0">Your next opportunity starts here.</p>
    </div>
    <h1 class="h3 mb-3">Connexion</h1>
    <ul class="nav nav-tabs mb-3" role="tablist">
      <?php foreach ($onglets as $cle => $o): ?>
        <li class="nav-item" role="presentation">
          <a class="nav-link<?= $cle === $profil ? ' active' : '' ?>" role="tab"
             aria-selected="<?= $cle === $profil ? 'true' : 'false' ?>"
             href="<?= e(BASE_URL) ?>/login.php?profil=<?= e($cle) ?>">
            <?= e($o['libelle']) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($erreur): ?>
      <div class="alert alert-danger"><?= e($erreur) ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="profil" value="<?= e($profil) ?>">
      <div class="mb-3">
        <label class="form-label" for="email">Email <span class="text-muted small">(<?= e($onglets[$profil]['aide']) ?>)</span></label>
        <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label" for="password">Mot de passe</label>
        <input class="form-control" type="password" id="password" name="password" required>
      </div>
      <button class="btn btn-primary w-100" type="submit">Se connecter</button>
    </form>
    <p class="mt-3 small">
      <a href="<?= e(BASE_URL) ?>/forgot_password.php">Mot de passe oublié ?</a> ·
      <a href="<?= e(BASE_URL) ?>/register.php">Créer un compte</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
