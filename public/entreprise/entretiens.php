<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$pdo = getPdo();

// Replanification d'un entretien (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $candId = postEntier('candidature_id');
    $dateEnt = postTexte('date_entretien', 30);
    $lieuEnt = postTexte('lieu_entretien', 255);

    if ($candId !== null) {
        $stmt = $pdo->prepare(
            'SELECT c.id, o.entreprise_id, o.titre, e.user_id AS etudiant_user_id
             FROM candidatures c
             JOIN offres o ON o.id = c.offre_id
             JOIN etudiants e ON e.id = c.etudiant_id
             WHERE c.id = ?'
        );
        $stmt->execute([$candId]);
        $row = exigerTrouve($stmt->fetch(), 'Entretien introuvable.');
        autoriser((int)$row['entreprise_id'] === $entrepriseId);

        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $dateEnt);
        if ($dt === false || $lieuEnt === '') {
            flash('danger', 'Date/heure ou lieu invalide.');
        } else {
            $dateSql = $dt->format('Y-m-d H:i:s');
            $pdo->prepare('UPDATE candidatures SET date_entretien = ?, lieu_entretien = ? WHERE id = ?')
                ->execute([$dateSql, $lieuEnt, $candId]);
            notify(
                (int)$row['etudiant_user_id'],
                'candidature_statut',
                'Entretien reprogrammé par ' . $entreprise['raison_sociale'] . ' pour « ' . $row['titre'] . ' » le ' . $dt->format('d/m/Y à H:i') . '.',
                '/etudiant/candidatures.php'
            );
            journaliser('entretien_replanifie', 'candidature #' . $candId . ' le ' . $dateSql);
            flash('success', 'Entretien mis à jour et candidat notifié.');
        }
    }
    redirect('/entreprise/entretiens.php');
}

$periode = (string)($_GET['periode'] ?? 'a_venir');
$offreId = filter_input(INPUT_GET, 'offre_id', FILTER_VALIDATE_INT) ?: null;

$stmtOffres = $pdo->prepare('SELECT id, titre FROM offres WHERE entreprise_id = ? ORDER BY created_at DESC');
$stmtOffres->execute([$entrepriseId]);
$mesOffres = $stmtOffres->fetchAll();

$where = ['o.entreprise_id = ?', 'c.date_entretien IS NOT NULL'];
$params = [$entrepriseId];

if ($periode === 'a_venir') {
    $where[] = 'c.date_entretien >= NOW()';
} elseif ($periode === 'passes') {
    $where[] = 'c.date_entretien < NOW()';
}
if ($offreId !== null) {
    $where[] = 'c.offre_id = ?';
    $params[] = $offreId;
}

$order = $periode === 'passes' ? 'c.date_entretien DESC' : 'c.date_entretien ASC';
$stmt = $pdo->prepare(
    'SELECT c.id, c.statut, c.date_entretien, c.lieu_entretien,
            o.titre AS offre_titre,
            e.nom, e.prenom, e.telephone, u.email AS etu_email
     FROM candidatures c
     JOIN offres o ON o.id = c.offre_id
     JOIN etudiants e ON e.id = c.etudiant_id
     JOIN users u ON u.id = e.user_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY ' . $order
);
$stmt->execute($params);
$entretiens = $stmt->fetchAll();

$pageTitle = 'Entretiens planifiés';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Entretiens</h1>
    <small class="text-muted"><?= count($entretiens) ?> entretien(s)</small>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php">Voir toutes les candidatures</a>
</div>

<form method="get" class="card border-0 shadow-sm mb-4">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small" for="periode">Période</label>
      <select class="form-select form-select-sm" id="periode" name="periode">
        <option value="a_venir"<?= $periode === 'a_venir' ? ' selected' : '' ?>>À venir</option>
        <option value="passes"<?= $periode === 'passes' ? ' selected' : '' ?>>Passés</option>
        <option value="tous"<?= $periode === 'tous' ? ' selected' : '' ?>>Tous</option>
      </select>
    </div>
    <div class="col-md-5">
      <label class="form-label small" for="offre_id">Offre</label>
      <select class="form-select form-select-sm" id="offre_id" name="offre_id">
        <option value="">Toutes mes offres</option>
        <?php foreach ($mesOffres as $mo): ?>
          <option value="<?= (int)$mo['id'] ?>"<?= $offreId === (int)$mo['id'] ? ' selected' : '' ?>><?= e($mo['titre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-grid">
      <button class="btn btn-sm btn-primary" type="submit">Filtrer</button>
    </div>
  </div>
</form>

<?php if (!$entretiens): ?>
  <div class="alert alert-light border">Aucun entretien trouvé pour cette période.</div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($entretiens as $ent):
      $dtVal = date('Y-m-d\TH:i', strtotime((string)$ent['date_entretien']));
    ?>
      <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <div>
                <h2 class="h6 mb-0"><?= e($ent['prenom'] . ' ' . $ent['nom']) ?></h2>
                <small class="text-muted"><?= e($ent['offre_titre']) ?></small>
              </div>
              <?= badgeStatutCandidature((string)$ent['statut']) ?>
            </div>
            <div class="small mb-2">
              <strong>Date :</strong> <?= e(date('d/m/Y à H:i', strtotime((string)$ent['date_entretien']))) ?><br>
              <strong>Lieu / lien :</strong> <?= e($ent['lieu_entretien'] ?: 'Non précisé') ?><br>
              <strong>Contact :</strong> <?= e($ent['etu_email']) ?><?= $ent['telephone'] ? ' · ' . e($ent['telephone']) : '' ?>
            </div>

            <?php if ($ent['statut'] === 'entretien_planifie'): ?>
              <details class="mt-2">
                <summary class="small text-primary">Reprogrammer cet entretien</summary>
                <form method="post" class="mt-2 row g-2">
                  <?= csrf_field() ?>
                  <input type="hidden" name="candidature_id" value="<?= (int)$ent['id'] ?>">
                  <div class="col-12">
                    <input class="form-control form-control-sm" type="datetime-local" name="date_entretien" value="<?= e($dtVal) ?>" required>
                  </div>
                  <div class="col-12">
                    <input class="form-control form-control-sm" type="text" name="lieu_entretien" maxlength="255" value="<?= e($ent['lieu_entretien'] ?? '') ?>" required>
                  </div>
                  <div class="col-12">
                    <button class="btn btn-sm btn-warning w-100" type="submit">Enregistrer la nouvelle date</button>
                  </div>
                </form>
              </details>
            <?php endif; ?>
          </div>
          <div class="card-footer bg-white d-flex justify-content-between">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/conversation.php?c=<?= (int)$ent['id'] ?>">Message</a>
            <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/entreprise/candidat_profil.php?id=<?= (int)$ent['id'] ?>">Ouvrir le dossier</a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
