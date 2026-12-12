<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $userId = postEntier('user_id');
    $action = postTexte('action', 20);

    if ($userId !== null && in_array($action, ['activer', 'suspendre', 'debloquer', 'bannir', 'supprimer', 'reset_mdp'], true)) {
        if ($userId === (int)$admin['id'] && in_array($action, ['suspendre', 'bannir', 'supprimer'], true)) {
            flash('danger', 'Vous ne pouvez pas suspendre, bannir ou supprimer votre propre compte administrateur.');
        } else {
            $stmt = $pdo->prepare('SELECT id, email, role FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                if ($action === 'activer') {
                    $pdo->prepare("UPDATE users SET statut = 'actif', email_verifie_at = COALESCE(email_verifie_at, NOW()), tentatives_echec = 0, bloque_jusqua = NULL WHERE id = ?")
                        ->execute([$userId]);
                    if ($u['role'] === 'entreprise') {
                        $pdo->prepare("UPDATE entreprises SET statut_validation = 'validee', valide_par = ?, valide_le = NOW() WHERE user_id = ?")
                            ->execute([$admin['id'], $userId]);
                    }
                    journaliser('utilisateur_active', 'user_id=' . $userId);
                    flash('success', 'Compte ' . $u['email'] . ' activé.');
                } elseif ($action === 'suspendre') {
                    $pdo->prepare("UPDATE users SET statut = 'suspendu' WHERE id = ?")->execute([$userId]);
                    if ($u['role'] === 'entreprise') {
                        $pdo->prepare("UPDATE entreprises SET statut_validation = 'suspendue' WHERE user_id = ?")->execute([$userId]);
                    }
                    journaliser('utilisateur_suspendu', 'user_id=' . $userId);
                    flash('warning', 'Compte ' . $u['email'] . ' suspendu.');
                } elseif ($action === 'bannir') {
                    $pdo->prepare("UPDATE users SET statut = 'rejete' WHERE id = ?")->execute([$userId]);
                    if ($u['role'] === 'entreprise') {
                        $pdo->prepare("UPDATE entreprises SET statut_validation = 'rejetee', motif_rejet = 'Compte banni par l\'administration.' WHERE user_id = ?")
                            ->execute([$userId]);
                    }
                    notify($userId, 'compte_banni', 'Votre compte a été banni par l\'administration.', '/index.php');
                    envoyerMail($u['email'], 'Compte banni', "Bonjour,\n\nVotre compte sur la plateforme NEXORA a été banni par l'administration.");
                    journaliser('utilisateur_banni', 'user_id=' . $userId);
                    flash('danger', 'Compte ' . $u['email'] . ' banni.');
                } elseif ($action === 'supprimer') {
                    if (compteAStage($userId)) {
                        flash('danger', 'Le compte ' . $u['email'] . ' est lié à un stage et ne peut pas être supprimé. Utilisez « Bannir » à la place.');
                    } else {
                        try {
                            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
                            journaliser('utilisateur_supprime', 'user_id=' . $userId . ',email=' . $u['email']);
                            flash('warning', 'Compte ' . $u['email'] . ' supprimé définitivement.');
                        } catch (PDOException $ex) {
                            flash('danger', 'Le compte ' . $u['email'] . ' n\'a pas pu être supprimé (données liées). Utilisez « Bannir » à la place.');
                        }
                    }
                } elseif ($action === 'reset_mdp') {
                    $jeton = creerJetonReset($userId);
                    $lien = appUrl('/reset_password.php?token=' . $jeton);
                    envoyerMail(
                        $u['email'],
                        'Réinitialisation de votre mot de passe',
                        "Bonjour,\n\nUn administrateur a demandé la réinitialisation de votre mot de passe.\nLien valable 30 minutes :\n$lien",
                        $lien
                    );
                    journaliser('admin_reset_mdp', 'user_id=' . $userId);
                    flash('info', 'Lien de réinitialisation généré pour ' . $u['email'] . ' : ' . $lien);
                } elseif ($action === 'debloquer') {
                    $pdo->prepare('UPDATE users SET tentatives_echec = 0, bloque_jusqua = NULL WHERE id = ?')->execute([$userId]);
                    journaliser('utilisateur_debloque', 'user_id=' . $userId);
                    flash('success', 'Blocage temporaire levé pour ' . $u['email'] . '.');
                }
            }
        }
    }
    $retour = postTexte('retour', 200);
    redirect($retour !== '' && str_starts_with($retour, '/admin/') ? $retour : '/admin/utilisateurs.php');
}

$roleFiltre = (string)($_GET['role'] ?? 'tous');
if (!in_array($roleFiltre, ['tous', 'etudiant', 'entreprise', 'pedago', 'admin'], true)) {
    $roleFiltre = 'tous';
}
$statutFiltre = (string)($_GET['statut'] ?? 'tous');
if (!in_array($statutFiltre, ['tous', 'non_verifie', 'en_attente', 'actif', 'rejete', 'suspendu'], true)) {
    $statutFiltre = 'tous';
}
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($roleFiltre !== 'tous') {
    $where[] = 'role = ?';
    $params[] = $roleFiltre;
}
if ($statutFiltre !== 'tous') {
    $where[] = 'statut = ?';
    $params[] = $statutFiltre;
}
if ($q !== '') {
    $where[] = 'email LIKE ?';
    $params[] = '%' . $q . '%';
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users $sqlWhere");
$countStmt->execute($params);
$p = paginer((int)$countStmt->fetchColumn(), 20);

$stmt = $pdo->prepare(
    "SELECT id, email, role, statut, derniere_connexion, created_at,
            (bloque_jusqua IS NOT NULL AND bloque_jusqua > NOW()) AS est_bloque
     FROM users
     $sqlWhere
     ORDER BY created_at DESC
     LIMIT {$p['parPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$statutBadge = [
    'non_verifie' => 'secondary',
    'en_attente' => 'warning text-dark',
    'actif' => 'success',
    'rejete' => 'danger',
    'suspendu' => 'dark',
];

$pageTitle = 'Gestion des utilisateurs';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Gestion des utilisateurs</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<form class="row g-2 mb-4" method="get">
  <div class="col-md-3">
    <select class="form-select" name="role">
      <option value="tous" <?= $roleFiltre === 'tous' ? 'selected' : '' ?>>Tous les rôles</option>
      <option value="etudiant" <?= $roleFiltre === 'etudiant' ? 'selected' : '' ?>>Étudiants</option>
      <option value="entreprise" <?= $roleFiltre === 'entreprise' ? 'selected' : '' ?>>Entreprises</option>
      <option value="pedago" <?= $roleFiltre === 'pedago' ? 'selected' : '' ?>>Responsables péda</option>
      <option value="admin" <?= $roleFiltre === 'admin' ? 'selected' : '' ?>>Administrateurs</option>
    </select>
  </div>
  <div class="col-md-3">
    <select class="form-select" name="statut">
      <option value="tous" <?= $statutFiltre === 'tous' ? 'selected' : '' ?>>Tous les statuts</option>
      <option value="actif" <?= $statutFiltre === 'actif' ? 'selected' : '' ?>>Actif</option>
      <option value="en_attente" <?= $statutFiltre === 'en_attente' ? 'selected' : '' ?>>En attente</option>
      <option value="non_verifie" <?= $statutFiltre === 'non_verifie' ? 'selected' : '' ?>>Non vérifié</option>
      <option value="rejete" <?= $statutFiltre === 'rejete' ? 'selected' : '' ?>>Rejeté</option>
      <option value="suspendu" <?= $statutFiltre === 'suspendu' ? 'selected' : '' ?>>Suspendu</option>
    </select>
  </div>
  <div class="col-md-4">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher par email...">
  </div>
  <div class="col-md-2">
    <button class="btn btn-primary w-100" type="submit">Filtrer</button>
  </div>
</form>

<div class="table-responsive">
  <table class="table table-hover align-middle">
    <thead>
      <tr>
        <th>Email</th>
        <th>Rôle</th>
        <th>Statut</th>
        <th>Dernière connexion</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($users === []): ?>
        <tr><td colspan="5" class="text-center text-muted py-3">Aucun utilisateur trouvé.</td></tr>
      <?php else: foreach ($users as $u): ?>
        <tr>
          <td><?= e($u['email']) ?></td>
          <td><span class="badge bg-light text-dark border"><?= e($u['role']) ?></span></td>
          <td>
            <span class="badge bg-<?= e($statutBadge[$u['statut']] ?? 'secondary') ?>"><?= e($u['statut']) ?></span>
            <?php if ((int)$u['est_bloque'] === 1): ?>
              <span class="badge bg-danger">bloqué</span>
            <?php endif; ?>
          </td>
          <td class="small text-muted"><?= e($u['derniere_connexion'] ?? 'Jamais') ?></td>
          <td>
            <div class="d-flex flex-wrap gap-1">
              <?php if ($u['statut'] !== 'actif'): ?>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="action" value="activer">
                  <button class="btn btn-outline-success btn-sm" type="submit">Activer</button>
                </form>
              <?php endif; ?>
              <?php if ($u['statut'] !== 'suspendu' && (int)$u['id'] !== (int)$admin['id']): ?>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="action" value="suspendre">
                  <button class="btn btn-outline-warning btn-sm" type="submit">Suspendre</button>
                </form>
              <?php endif; ?>
              <?php if ($u['statut'] !== 'rejete' && (int)$u['id'] !== (int)$admin['id']): ?>
                <form method="post" class="d-inline" data-confirm="Bannir ce compte ?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="action" value="bannir">
                  <button class="btn btn-outline-danger btn-sm" type="submit">Bannir</button>
                </form>
              <?php endif; ?>
              <form method="post" class="d-inline" data-confirm="Générer un lien de réinitialisation de mot de passe pour cet utilisateur ?">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="action" value="reset_mdp">
                <button class="btn btn-outline-info btn-sm" type="submit">Réinit. MDP</button>
              </form>
              <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                <form method="post" class="d-inline" data-confirm="Supprimer définitivement ce compte et ses données ?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="action" value="supprimer">
                  <button class="btn btn-danger btn-sm" type="submit">Supprimer</button>
                </form>
              <?php endif; ?>
              <?php if ((int)$u['est_bloque'] === 1): ?>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="action" value="debloquer">
                  <button class="btn btn-outline-warning btn-sm" type="submit">Débloquer</button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>
<?php afficherPagination($p); ?>
<?php
$scriptsPage = [asset('js/confirm.js')];
require __DIR__ . '/../../includes/footer.php';
?>
