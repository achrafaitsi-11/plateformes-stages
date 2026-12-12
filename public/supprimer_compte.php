<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = requireRole(['etudiant', 'entreprise', 'pedago', 'admin']);
$pdo = getPdo();
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $password = (string)($_POST['password'] ?? '');
    $confirmer = isset($_POST['confirmer']);

    if (!$confirmer) {
        $erreurs[] = 'Veuillez cocher la case de confirmation.';
    }

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $hash = (string)$stmt->fetchColumn();

    if ($password === '' || !password_verify($password, $hash)) {
        $erreurs[] = 'Mot de passe actuel incorrect.';
    }

    if (compteAStage((int)$user['id'])) {
        $erreurs[] = 'Votre compte est lié à un stage : il ne peut pas être supprimé. Contactez l\'administration.';
    }

    if ($user['role'] === 'admin') {
        $nbAdmins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND statut = 'actif'")->fetchColumn();
        if ($nbAdmins <= 1) {
            $erreurs[] = 'Impossible de supprimer le dernier compte administrateur actif.';
        }
    }

    if ($erreurs === []) {
        $userId = (int)$user['id'];
        $email = $user['email'];
        journaliser('compte_supprime_par_utilisateur', 'user_id=' . $userId . ',email=' . $email);
        // Déconnexion avant la suppression : logout() journalise avec l'id de session,
        // qui ne doit plus pointer vers un compte supprimé.
        logout();
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        session_start();
        flash('info', 'Votre compte a été supprimé définitivement.');
        redirect('/index.php');
    }
}

$pageTitle = 'Supprimer mon compte';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <div class="card border-danger">
      <div class="card-header bg-danger text-white fw-semibold">Suppression définitive du compte</div>
      <div class="card-body">
        <p class="small text-muted">
          Cette action est irréversible : votre compte (<strong><?= e($user['email']) ?></strong>) et toutes vos données associées seront supprimés définitivement.
        </p>

        <?php if ($erreurs !== []): ?>
          <div class="alert alert-danger">
            <ul class="mb-0">
              <?php foreach ($erreurs as $err): ?>
                <li><?= e($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="password">Mot de passe actuel</label>
            <input class="form-control" type="password" id="password" name="password" required>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="confirmer" name="confirmer" required>
            <label class="form-check-label small" for="confirmer">
              Je comprends que la suppression de mon compte est définitive.
            </label>
          </div>
          <div class="d-flex justify-content-between">
            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . dashboardPath($user['role'])) ?>">Annuler</a>
            <button class="btn btn-danger" type="submit">Supprimer mon compte</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
