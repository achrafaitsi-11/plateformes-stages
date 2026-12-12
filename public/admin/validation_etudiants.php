<?php
require __DIR__ . '/../../includes/bootstrap.php';

$admin = requireRole('admin');
$pdo = getPdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 20);

    if ($action === 'importer_csv') {
        if (empty($_FILES['csv_etudiants']['tmp_name']) || $_FILES['csv_etudiants']['error'] !== UPLOAD_ERR_OK) {
            flash('danger', 'Veuillez sélectionner un fichier CSV valide.');
            redirect('/admin/validation_etudiants.php');
        }
        $taille = (int)($_FILES['csv_etudiants']['size'] ?? 0);
        if ($taille <= 0 || $taille > 2 * 1024 * 1024) {
            flash('danger', 'Le fichier CSV doit faire moins de 2 Mo.');
            redirect('/admin/validation_etudiants.php');
        }
        $contenu = file_get_contents($_FILES['csv_etudiants']['tmp_name']);
        if ($contenu === false) {
            flash('danger', 'Impossible de lire le fichier CSV.');
            redirect('/admin/validation_etudiants.php');
        }
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu); // supprime BOM UTF-8 éventuel
        $lignes = preg_split('/\r\n|\r|\n/', trim($contenu));
        $sep = (substr_count($lignes[0] ?? '', ';') > substr_count($lignes[0] ?? '', ',')) ? ';' : ',';

        $importes = 0;
        $ignores = 0;
        $annee = date('n') >= 9 ? (date('Y') . '-' . (date('Y') + 1)) : ((date('Y') - 1) . '-' . date('Y'));
        $etabDefaut = $pdo->query('SELECT id FROM etablissements ORDER BY id LIMIT 1')->fetchColumn() ?: null;

        $stCheckEmail = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $stCheckCne = $pdo->prepare('SELECT 1 FROM etudiants WHERE cne = ?');
        $stInsUser = $pdo->prepare("INSERT INTO users (email, password_hash, role, statut, email_verifie_at) VALUES (?, ?, 'etudiant', 'actif', NOW())");
        $stInsEtu = $pdo->prepare(
            'INSERT INTO etudiants (user_id, nom, prenom, cne, telephone, etablissement_id, niveau, annee_universitaire)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($lignes as $idx => $ligne) {
            if (trim($ligne) === '') {
                continue;
            }
            $cols = str_getcsv($ligne, $sep);
            if (count($cols) < 4) {
                $ignores++;
                continue;
            }
            $nom = mb_substr(trim((string)$cols[0]), 0, 80);
            $prenom = mb_substr(trim((string)$cols[1]), 0, 80);
            $cne = strtoupper(mb_substr(trim((string)$cols[2]), 0, 20));
            $email = mb_strtolower(mb_substr(trim((string)$cols[3]), 0, 150));
            $tel = isset($cols[4]) ? mb_substr(trim((string)$cols[4]), 0, 20) : null;
            $niveau = isset($cols[5]) && trim((string)$cols[5]) !== '' ? mb_substr(trim((string)$cols[5]), 0, 30) : '2eme annee';

            if ($idx === 0 && (mb_strtolower($nom) === 'nom' || mb_strtolower($cne) === 'cne' || mb_strtolower($email) === 'email')) {
                continue;
            }
            if (!nomPropreValide($nom) || !nomPropreValide($prenom) || !cneValide($cne) || !emailValide($email)) {
                $ignores++;
                continue;
            }
            $stCheckEmail->execute([$email]);
            $stCheckCne->execute([$cne]);
            if ($stCheckEmail->fetchColumn() !== false || $stCheckCne->fetchColumn() !== false) {
                $ignores++;
                continue;
            }

            try {
                $pdo->beginTransaction();
                $stInsUser->execute([$email, password_hash('Demo1234!', PASSWORD_DEFAULT)]);
                $newUid = (int)$pdo->lastInsertId();
                $stInsEtu->execute([$newUid, $nom, $prenom, $cne, $tel !== '' ? $tel : null, $etabDefaut, $niveau, $annee]);
                $pdo->commit();
                $importes++;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $ignores++;
            }
        }
        journaliser('import_csv_etudiants', "importes=$importes,ignores=$ignores");
        flash($importes > 0 ? 'success' : 'warning', "Import CSV terminé : $importes étudiant(s) importé(s), $ignores ligne(s) ignorée(s). Mot de passe initial : Demo1234!");
        redirect('/admin/validation_etudiants.php?statut=actif');
    }

    $userId = postEntier('user_id');
    $motif = postTexte('motif', 300);

    if ($userId !== null && in_array($action, ['valider', 'rejeter'], true)) {
        $stmt = $pdo->prepare(
            "SELECT u.id, u.email, u.statut, e.nom, e.prenom
             FROM users u JOIN etudiants e ON e.user_id = u.id
             WHERE u.id = ? AND u.role = 'etudiant'"
        );
        $stmt->execute([$userId]);
        $etu = $stmt->fetch();

        if ($etu) {
            if ($action === 'valider') {
                $pdo->prepare("UPDATE users SET statut = 'actif', email_verifie_at = COALESCE(email_verifie_at, NOW()) WHERE id = ?")
                    ->execute([$userId]);
                notify($userId, 'compte_valide', 'Votre compte étudiant a été validé par l\'administration.', '/etudiant/index.php');
                envoyerMail($etu['email'], 'Compte étudiant validé', "Bonjour {$etu['prenom']},\n\nVotre compte étudiant est maintenant actif.");
                journaliser('etudiant_valide', 'user_id=' . $userId);
                flash('success', 'Compte de ' . $etu['prenom'] . ' ' . $etu['nom'] . ' validé.');
            } else {
                $pdo->prepare("UPDATE users SET statut = 'rejete' WHERE id = ?")->execute([$userId]);
                $msg = 'Votre inscription étudiant a été refusée.' . ($motif !== '' ? ' Motif : ' . $motif : '');
                notify($userId, 'compte_rejete', $msg, '/index.php');
                envoyerMail($etu['email'], 'Compte étudiant refusé', "Bonjour {$etu['prenom']},\n\n$msg");
                journaliser('etudiant_rejete', 'user_id=' . $userId . ($motif !== '' ? ',motif=' . $motif : ''));
                flash('warning', 'Compte de ' . $etu['prenom'] . ' ' . $etu['nom'] . ' rejeté.');
            }
        }
    }
    $retour = postTexte('retour', 200);
    redirect($retour !== '' && str_starts_with($retour, '/admin/') ? $retour : '/admin/validation_etudiants.php');
}

$statutFiltre = (string)($_GET['statut'] ?? 'en_attente');
if (!in_array($statutFiltre, ['en_attente', 'actif', 'rejete', 'non_verifie', 'tous'], true)) {
    $statutFiltre = 'en_attente';
}
$q = trim((string)($_GET['q'] ?? ''));

$where = ["u.role = 'etudiant'"];
$params = [];
if ($statutFiltre !== 'tous') {
    $where[] = 'u.statut = ?';
    $params[] = $statutFiltre;
}
if ($q !== '') {
    $where[] = '(e.nom LIKE ? OR e.prenom LIKE ? OR e.cne LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$sqlWhere = 'WHERE ' . implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id $sqlWhere");
$countStmt->execute($params);
$p = paginer((int)$countStmt->fetchColumn(), 15);

$stmt = $pdo->prepare(
    "SELECT e.*, u.email, u.statut, u.email_verifie_at, et.nom AS etablissement_nom, f.code AS filiere_code
     FROM etudiants e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN etablissements et ON et.id = e.etablissement_id
     LEFT JOIN filieres f ON f.id = e.filiere_id
     $sqlWhere
     ORDER BY e.created_at DESC
     LIMIT {$p['parPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$etudiants = $stmt->fetchAll();

$pageTitle = 'Validation des étudiants';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Validation des étudiants</h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/index.php">Retour au tableau de bord</a>
</div>

<div class="card mb-4">
  <div class="card-header fw-semibold">Importer des étudiants (CSV)</div>
  <div class="card-body">
    <form method="post" enctype="multipart/form-data" class="row g-2 align-items-end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="importer_csv">
      <div class="col-md-8">
        <label class="form-label small" for="csv_etudiants">
          Colonnes attendues : <code>nom,prenom,cne,email[,telephone,niveau]</code> (séparateur <code>,</code> ou <code>;</code>, UTF-8, max 2 Mo)
        </label>
        <input class="form-control form-control-sm" type="file" id="csv_etudiants" name="csv_etudiants" accept=".csv,text/csv" required>
      </div>
      <div class="col-md-4">
        <button class="btn btn-outline-primary btn-sm w-100" type="submit">Importer le CSV</button>
      </div>
    </form>
  </div>
</div>

<form class="row g-2 mb-4" method="get">
  <div class="col-md-3">
    <select class="form-select" name="statut">
      <option value="en_attente" <?= $statutFiltre === 'en_attente' ? 'selected' : '' ?>>En attente</option>
      <option value="actif" <?= $statutFiltre === 'actif' ? 'selected' : '' ?>>Actifs</option>
      <option value="non_verifie" <?= $statutFiltre === 'non_verifie' ? 'selected' : '' ?>>Email non vérifié</option>
      <option value="rejete" <?= $statutFiltre === 'rejete' ? 'selected' : '' ?>>Rejetés</option>
      <option value="tous" <?= $statutFiltre === 'tous' ? 'selected' : '' ?>>Tous</option>
    </select>
  </div>
  <div class="col-md-5">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, prénom, CNE ou email...">
  </div>
  <div class="col-md-2">
    <button class="btn btn-primary w-100" type="submit">Filtrer</button>
  </div>
</form>

<?php if ($etudiants === []): ?>
  <div class="alert alert-info">Aucun étudiant trouvé pour ce filtre.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Étudiant</th>
          <th>CNE</th>
          <th>Formation</th>
          <th>Justificatif</th>
          <th>Statut</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($etudiants as $eRow): ?>
          <tr>
            <td>
              <div class="fw-semibold"><?= e($eRow['prenom'] . ' ' . $eRow['nom']) ?></div>
              <div class="small text-muted"><?= e($eRow['email']) ?></div>
            </td>
            <td><code><?= e($eRow['cne']) ?></code></td>
            <td class="small">
              <?= e($eRow['etablissement_nom'] ?? '—') ?><br>
              <span class="text-muted"><?= e(($eRow['filiere_code'] ?? '') . ' · ' . ($eRow['niveau'] ?? '')) ?></span>
            </td>
            <td>
              <?php if (!empty($eRow['certificat_scolarite'])): ?>
                <a class="btn btn-outline-dark btn-sm" target="_blank" href="<?= e(BASE_URL) ?>/download.php?t=certificat&id=<?= (int)$eRow['id'] ?>">Certificat PDF</a>
              <?php else: ?>
                <span class="text-muted small">Aucun</span>
              <?php endif; ?>
            </td>
            <td><span class="badge bg-secondary"><?= e($eRow['statut']) ?></span></td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <?php if ($eRow['statut'] !== 'actif'): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$eRow['user_id'] ?>">
                    <input type="hidden" name="action" value="valider">
                    <input type="hidden" name="retour" value="<?= e('/admin/validation_etudiants.php?statut=' . urlencode($statutFiltre)) ?>">
                    <button class="btn btn-success btn-sm" type="submit">Valider</button>
                  </form>
                <?php endif; ?>
                <?php if ($eRow['statut'] !== 'rejete'): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$eRow['user_id'] ?>">
                    <input type="hidden" name="action" value="rejeter">
                    <input type="hidden" name="retour" value="<?= e('/admin/validation_etudiants.php?statut=' . urlencode($statutFiltre)) ?>">
                    <button class="btn btn-outline-danger btn-sm" type="submit">Rejeter</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php afficherPagination($p); ?>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
