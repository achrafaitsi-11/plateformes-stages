<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$pdo = getPdo();

// Expiration automatique des offres échues (T61)
expirerOffresEchues($entrepriseId);

// Actions POST sur une offre (publier, clôturer, dupliquer, supprimer)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);
    $offreId = postEntier('offre_id');

    if ($offreId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM offres WHERE id = ?');
        $stmt->execute([$offreId]);
        $offre = exigerTrouve($stmt->fetch(), 'Offre introuvable.');
        autoriser((int)$offre['entreprise_id'] === $entrepriseId);

        if ($action === 'cloturer') {
            $pdo->prepare("UPDATE offres SET statut = 'cloturee' WHERE id = ? AND entreprise_id = ?")
                ->execute([$offreId, $entrepriseId]);
            journaliser('offre_cloturee', 'offre #' . $offreId);
            flash('success', 'Offre clôturée.');
        } elseif ($action === 'publier') {
            if ($entreprise['statut_validation'] !== 'validee') {
                flash('warning', 'Impossible de publier tant que votre entreprise n\'est pas validée.');
            } else {
                $pdo->prepare("UPDATE offres SET statut = 'publiee' WHERE id = ? AND entreprise_id = ?")
                    ->execute([$offreId, $entrepriseId]);
                journaliser('offre_publiee', 'offre #' . $offreId);
                flash('success', 'Offre publiée.');
            }
        } elseif ($action === 'dupliquer') {
            $pdo->beginTransaction();
            try {
                $nouveauTitre = mb_substr('Copie — ' . (string)$offre['titre'], 0, 200);
                $pdo->prepare(
                    "INSERT INTO offres (
                        entreprise_id, titre, categorie_id, type_stage, description, objectifs,
                        duree_semaines, date_debut, date_fin, date_limite, nb_postes,
                        mode, ville, adresse, remunere, montant,
                        avantages, filieres_visees, niveaux_vises, langues_exigees, documents_demandes, statut
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'brouillon')"
                )->execute([
                    $entrepriseId,
                    $nouveauTitre,
                    $offre['categorie_id'],
                    $offre['type_stage'],
                    $offre['description'],
                    $offre['objectifs'],
                    $offre['duree_semaines'],
                    $offre['date_debut'],
                    $offre['date_fin'],
                    $offre['date_limite'],
                    $offre['nb_postes'],
                    $offre['mode'],
                    $offre['ville'],
                    $offre['adresse'],
                    $offre['remunere'],
                    $offre['montant'],
                    $offre['avantages'],
                    $offre['filieres_visees'],
                    $offre['niveaux_vises'],
                    $offre['langues_exigees'],
                    $offre['documents_demandes'],
                ]);
                $copieId = (int)$pdo->lastInsertId();

                // Copier les compétences liées
                $pdo->prepare(
                    'INSERT INTO offre_competences (offre_id, competence_id, obligatoire)
                     SELECT ?, competence_id, obligatoire FROM offre_competences WHERE offre_id = ?'
                )->execute([$copieId, $offreId]);

                $pdo->commit();
                journaliser('offre_dupliquee', 'offre #' . $offreId . ' -> #' . $copieId);
                flash('success', 'Offre dupliquée en brouillon.');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $ex;
            }
        } elseif ($action === 'supprimer') {
            $pdo->prepare('DELETE FROM offres WHERE id = ? AND entreprise_id = ?')
                ->execute([$offreId, $entrepriseId]);
            journaliser('offre_supprimee', 'offre #' . $offreId);
            flash('success', 'Offre supprimée.');
        }
    }
    redirect('/entreprise/offres.php');
}

// Filtres GET
$q = trim((string)($_GET['q'] ?? ''));
$statut = (string)($_GET['statut'] ?? '');
$typeStage = (string)($_GET['type_stage'] ?? '');
$mode = (string)($_GET['mode'] ?? '');
$tri = (string)($_GET['tri'] ?? 'recentes');

$where = ['o.entreprise_id = ?'];
$params = [$entrepriseId];

if ($q !== '') {
    $where[] = '(o.titre LIKE ? OR o.ville LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($statut !== '' && array_key_exists($statut, STATUTS_OFFRE_META)) {
    $where[] = 'o.statut = ?';
    $params[] = $statut;
}
if ($typeStage !== '' && array_key_exists($typeStage, TYPES_STAGE)) {
    $where[] = 'o.type_stage = ?';
    $params[] = $typeStage;
}
if ($mode !== '' && array_key_exists($mode, MODES_STAGE)) {
    $where[] = 'o.mode = ?';
    $params[] = $mode;
}

$orderBy = match ($tri) {
    'anciennes'    => 'o.created_at ASC, o.id ASC',
    'candidatures' => 'nb_candidatures DESC, o.created_at DESC',
    'date_limite'  => 'o.date_limite IS NULL, o.date_limite ASC',
    default        => 'o.created_at DESC, o.id DESC',
};

$whereSql = implode(' AND ', $where);

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM offres o WHERE $whereSql");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$p = paginer($total, 10);

$sql = "SELECT o.*, c.nom AS categorie_nom,
               (SELECT COUNT(*) FROM candidatures ca WHERE ca.offre_id = o.id) AS nb_candidatures
        FROM offres o
        LEFT JOIN categories c ON c.id = o.categorie_id
        WHERE $whereSql
        ORDER BY $orderBy
        LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset'];
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$offres = $stmt->fetchAll();

$pageTitle = 'Mes offres de stage';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 mb-0">Mes offres de stage</h1>
    <small class="text-muted"><?= $total ?> offre(s) trouvée(s)</small>
  </div>
  <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/entreprise/offre_nouvelle.php">+ Publier une offre</a>
</div>

<form method="get" class="card border-0 shadow-sm mb-4">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small" for="q">Recherche</label>
      <input class="form-control form-control-sm" id="q" name="q" placeholder="Titre ou ville..." value="<?= e($q) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="statut">Statut</label>
      <select class="form-select form-select-sm" id="statut" name="statut">
        <option value="">Tous</option>
        <?php foreach (STATUTS_OFFRE_META as $code => [$lib, $_]): ?>
          <option value="<?= e($code) ?>"<?= $statut === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="type_stage">Type</label>
      <select class="form-select form-select-sm" id="type_stage" name="type_stage">
        <option value="">Tous</option>
        <?php foreach (TYPES_STAGE as $code => $lib): ?>
          <option value="<?= e($code) ?>"<?= $typeStage === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="mode">Mode</label>
      <select class="form-select form-select-sm" id="mode" name="mode">
        <option value="">Tous</option>
        <?php foreach (MODES_STAGE as $code => $lib): ?>
          <option value="<?= e($code) ?>"<?= $mode === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small" for="tri">Trier par</label>
      <select class="form-select form-select-sm" id="tri" name="tri">
        <option value="recentes"<?= $tri === 'recentes' ? ' selected' : '' ?>>Plus récentes</option>
        <option value="anciennes"<?= $tri === 'anciennes' ? ' selected' : '' ?>>Plus anciennes</option>
        <option value="candidatures"<?= $tri === 'candidatures' ? ' selected' : '' ?>>Nb candidatures</option>
        <option value="date_limite"<?= $tri === 'date_limite' ? ' selected' : '' ?>>Date limite</option>
      </select>
    </div>
    <div class="col-md-1 d-grid">
      <button class="btn btn-sm btn-primary" type="submit">Filtrer</button>
    </div>
  </div>
</form>

<?php if (!$offres): ?>
  <div class="alert alert-light border">
    Aucune offre ne correspond à vos critères.
    <a href="<?= e(BASE_URL) ?>/entreprise/offre_nouvelle.php">Créer une offre</a>
  </div>
<?php else: ?>
  <div class="card border-0 shadow-sm mb-3">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Offre</th>
            <th>Type / Mode</th>
            <th>Date limite</th>
            <th>Statut</th>
            <th class="text-center">Candidatures</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($offres as $o): ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= e($o['titre']) ?></div>
                <small class="text-muted">
                  <?= e($o['categorie_nom'] ?? 'Sans catégorie') ?>
                  <?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?>
                  <?= $o['duree_semaines'] ? ' · ' . (int)$o['duree_semaines'] . ' sem.' : '' ?>
                </small>
              </td>
              <td>
                <div class="small"><?= e(TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?></div>
                <small class="text-muted"><?= e(MODES_STAGE[$o['mode']] ?? $o['mode']) ?></small>
              </td>
              <td>
                <?= $o['date_limite'] ? e(date('d/m/Y', strtotime((string)$o['date_limite']))) : '<span class="text-muted">—</span>' ?>
              </td>
              <td><?= badgeStatutOffre((string)$o['statut']) ?></td>
              <td class="text-center">
                <a class="btn btn-sm btn-outline-primary" href="<?= e(BASE_URL) ?>/entreprise/candidatures.php?offre_id=<?= (int)$o['id'] ?>">
                  <?= (int)$o['nb_candidatures'] ?>
                </a>
              </td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/offre_nouvelle.php?id=<?= (int)$o['id'] ?>">Modifier</a>

                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="offre_id" value="<?= (int)$o['id'] ?>">
                  <button class="btn btn-sm btn-outline-info" type="submit" name="action" value="dupliquer">Dupliquer</button>
                </form>

                <?php if ($o['statut'] === 'brouillon' && $entreprise['statut_validation'] === 'validee'): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="offre_id" value="<?= (int)$o['id'] ?>">
                    <button class="btn btn-sm btn-outline-success" type="submit" name="action" value="publier">Publier</button>
                  </form>
                <?php elseif ($o['statut'] === 'publiee'): ?>
                  <form method="post" class="d-inline" data-confirm="Clôturer cette offre ? Les étudiants ne pourront plus y postuler.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="offre_id" value="<?= (int)$o['id'] ?>">
                    <button class="btn btn-sm btn-outline-warning" type="submit" name="action" value="cloturer">Clôturer</button>
                  </form>
                <?php endif; ?>

                <form method="post" class="d-inline" data-confirm="Supprimer définitivement cette offre et ses candidatures liées ?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="offre_id" value="<?= (int)$o['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="supprimer">Supprimer</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php afficherPagination($p); ?>
<?php endif; ?>

<script src="<?= e(BASE_URL) ?>/assets/js/entreprise.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
