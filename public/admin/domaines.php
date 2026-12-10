<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

$typesAutorises = [
    'etudiant' => 'Liste blanche — Étudiants',
    'pedago' => 'Liste blanche — Responsables pédagogiques',
    'blacklist_entreprise' => 'Liste noire — Domaines gratuits refusés (Entreprises)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);

    if ($action === 'ajouter') {
        $domaine = ltrim(mb_strtolower(postTexte('domaine', 150)), '@');
        $type = postTexte('type', 30);

        if (!isset($typesAutorises[$type])) {
            flash('danger', 'Type de domaine invalide.');
        } elseif (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domaine)) {
            flash('danger', 'Format de domaine invalide (ex. etu.ucd.ac.ma).');
        } else {
            try {
                $pdo->prepare('INSERT INTO domaines_autorises (domaine, type) VALUES (?, ?)')
                    ->execute([$domaine, $type]);
                journaliser('domaine_ajoute', $type . ':' . $domaine);
                flash('success', 'Domaine « ' . $domaine . ' » ajouté.');
            } catch (PDOException $e) {
                flash('warning', 'Ce domaine existe déjà pour cette catégorie.');
            }
        }
    } elseif ($action === 'supprimer') {
        $id = postEntier('id');
        if ($id !== null) {
            $pdo->prepare('DELETE FROM domaines_autorises WHERE id = ?')->execute([$id]);
            journaliser('domaine_supprime', 'id=' . $id);
            flash('info', 'Domaine supprimé.');
        }
    }
    redirect('/admin/domaines.php');
}

$domaines = $pdo->query('SELECT * FROM domaines_autorises ORDER BY type, domaine')->fetchAll();

$pageTitle = 'Domaines email';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Gestion des domaines email</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<div class="card mb-4">
  <div class="card-header fw-semibold">Ajouter un domaine</div>
  <div class="card-body">
    <form method="post" class="row g-2 align-items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="ajouter">
      <div class="col-md-5">
        <label class="form-label" for="domaine">Domaine (sans @)</label>
        <input class="form-control" type="text" id="domaine" name="domaine" placeholder="etu.ucd.ac.ma" required>
      </div>
      <div class="col-md-5">
        <label class="form-label" for="type">Catégorie</label>
        <select class="form-select" id="type" name="type" required>
          <?php foreach ($typesAutorises as $k => $label): ?>
            <option value="<?= e($k) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <button class="btn btn-primary w-100" type="submit">Ajouter</button>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Domaine</th><th>Catégorie</th><th class="text-end">Action</th></tr></thead>
      <tbody>
        <?php if ($domaines === []): ?>
          <tr><td colspan="3" class="text-center text-muted py-3">Aucun domaine configuré en base.</td></tr>
        <?php else: foreach ($domaines as $d): ?>
          <tr>
            <td><code><?= e($d['domaine']) ?></code></td>
            <td class="small"><?= e($typesAutorises[$d['type']] ?? $d['type']) ?></td>
            <td class="text-end">
              <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="supprimer">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button class="btn btn-outline-danger btn-sm" type="submit">Supprimer</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
