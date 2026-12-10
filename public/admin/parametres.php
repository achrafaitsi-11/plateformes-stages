<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $modeValidation = postTexte('mode_validation_etudiant', 20);
    $dureeMax = postEntier('duree_max_stage_semaines') ?? 26;
    $tailleCv = postEntier('taille_max_cv_mo') ?? 2;
    $modeEmail = postTexte('mode_email', 20);

    if (!in_array($modeValidation, ['souple', 'strict'], true)) {
        $modeValidation = 'souple';
    }
    if (!in_array($modeEmail, ['simulation', 'smtp'], true)) {
        $modeEmail = 'simulation';
    }
    $dureeMax = max(1, min(52, $dureeMax));
    $tailleCv = max(1, min(10, $tailleCv));

    $maj = [
        'mode_validation_etudiant' => $modeValidation,
        'duree_max_stage_semaines' => (string)$dureeMax,
        'taille_max_cv_mo' => (string)$tailleCv,
        'mode_email' => $modeEmail,
    ];

    $stmt = $pdo->prepare('INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)');
    foreach ($maj as $cle => $val) {
        $stmt->execute([$cle, $val]);
    }
    journaliser('parametres_modifies', 'mode_validation=' . $modeValidation);
    flash('success', 'Paramètres enregistrés.');
    redirect('/admin/parametres.php');
}

$rows = $pdo->query('SELECT cle, valeur FROM parametres')->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Paramètres de la plateforme';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Paramètres de la plateforme</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<div class="card">
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="mode_validation_etudiant">Mode de validation des étudiants</label>
          <select class="form-select" id="mode_validation_etudiant" name="mode_validation_etudiant">
            <option value="souple" <?= ($rows['mode_validation_etudiant'] ?? 'souple') === 'souple' ? 'selected' : '' ?>>
              Souple (activation automatique après vérification de l'email)
            </option>
            <option value="strict" <?= ($rows['mode_validation_etudiant'] ?? 'souple') === 'strict' ? 'selected' : '' ?>>
              Strict (validation manuelle requise par l'admin)
            </option>
          </select>
        </div>

        <div class="col-md-6">
          <label class="form-label" for="mode_email">Mode d'envoi d'emails</label>
          <select class="form-select" id="mode_email" name="mode_email">
            <option value="simulation" <?= ($rows['mode_email'] ?? 'simulation') === 'simulation' ? 'selected' : '' ?>>Simulation locale (storage/mails/)</option>
            <option value="smtp" <?= ($rows['mode_email'] ?? 'simulation') === 'smtp' ? 'selected' : '' ?>>SMTP</option>
          </select>
        </div>

        <div class="col-md-6">
          <label class="form-label" for="duree_max_stage_semaines">Durée maximale de stage (semaines)</label>
          <input class="form-control" type="number" id="duree_max_stage_semaines" name="duree_max_stage_semaines"
                 value="<?= e($rows['duree_max_stage_semaines'] ?? '26') ?>" min="1" max="52">
        </div>

        <div class="col-md-6">
          <label class="form-label" for="taille_max_cv_mo">Taille maximale d'un CV (Mo)</label>
          <input class="form-control" type="number" id="taille_max_cv_mo" name="taille_max_cv_mo"
                 value="<?= e($rows['taille_max_cv_mo'] ?? '2') ?>" min="1" max="10">
        </div>
      </div>

      <div class="mt-4">
        <button class="btn btn-primary" type="submit">Enregistrer les paramètres</button>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
