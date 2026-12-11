<?php
/**
 * Signalements (M5, cahier des charges §8.2 « Signalements : traiter et sanctionner »).
 * Table existante signalements (statut 'ouvert' / 'traite' / 'rejete'), pas de migration.
 * Sans JavaScript : formulaires HTML + PHP, confirmation par une page serveur, motif PRG.
 *   GET  statut (ouvert par défaut, ou « tous »), type, page   filtres de la liste
 *   ?traiter=ID   confirmation ; si la cible est une offre publiée : option « masquer aussi l'offre » (avec motif)
 *   ?rejeter=ID   confirmation
 * cible_id : offres.id, entreprises.id ou users.id selon cible_type.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
require_once __DIR__ . '/../../includes/moderation.php';

$admin = requireRole('admin');
$pdo = getPdo();

const SIG_STATUTS = ['ouvert' => ['Ouvert', 'warning text-dark'], 'traite' => ['Traité', 'success'], 'rejete' => ['Rejeté', 'secondary']];
const SIG_TYPES = ['offre' => 'Offre', 'entreprise' => 'Entreprise', 'utilisateur' => 'Utilisateur'];
const SIG_ROLES = ['etudiant' => 'Étudiant', 'entreprise' => 'Entreprise', 'pedago' => 'Resp. pédagogique', 'admin' => 'Administrateur'];

/** Filtres de la liste (GET, ou champs cachés après un POST). Statut « ouvert » par défaut. */
function sigFiltres(array $s): array
{
    $statut = $s['statut'] ?? 'ouvert';
    $statut = is_string($statut) && ($statut === 'tous' || array_key_exists($statut, SIG_STATUTS)) ? $statut : 'ouvert';
    $type = is_string($s['type'] ?? null) && array_key_exists($s['type'], SIG_TYPES) ? $s['type'] : '';
    $page = filter_var($s['page'] ?? null, FILTER_VALIDATE_INT);
    return ['statut' => $statut, 'type' => $type, 'page' => ($page !== false && $page > 0) ? $page : 1];
}

function sigUrl(array $f, array $extra = []): string
{
    $p = array_filter($extra + ['statut' => $f['statut'] !== 'ouvert' ? $f['statut'] : '', 'type' => $f['type'],
        'page' => $f['page'] > 1 ? $f['page'] : null], fn($v) => $v !== '' && $v !== null);
    return '/admin/signalements.php' . ($p ? '?' . http_build_query($p) : '');
}

function sigChampsFiltres(array $f): string
{
    return '<input type="hidden" name="statut" value="' . e($f['statut']) . '">'
         . '<input type="hidden" name="type" value="' . e($f['type']) . '">'
         . '<input type="hidden" name="page" value="' . (int)$f['page'] . '">';
}

/** Requête commune : signalement + auteur (nom, rôle) + libellé de la cible. */
const SIG_SELECT = "SELECT s.id, s.auteur_id, s.cible_type, s.cible_id, s.motif, s.statut, s.created_at,
        u.role AS auteur_role,
        COALESCE(CONCAT(et.prenom, ' ', et.nom), CONCAT(rp.prenom, ' ', rp.nom), en.raison_sociale, u.email) AS auteur_nom,
        CASE s.cible_type
          WHEN 'offre' THEN (SELECT o.titre FROM offres o WHERE o.id = s.cible_id)
          WHEN 'entreprise' THEN (SELECT x.raison_sociale FROM entreprises x WHERE x.id = s.cible_id)
          ELSE (SELECT CONCAT(v.email, ' (', v.role, ')') FROM users v WHERE v.id = s.cible_id)
        END AS cible_libelle,
        CASE WHEN s.cible_type = 'offre' THEN (SELECT o.statut FROM offres o WHERE o.id = s.cible_id) END AS offre_statut
     FROM signalements s
     JOIN users u ON u.id = s.auteur_id
     LEFT JOIN etudiants et ON et.user_id = u.id
     LEFT JOIN responsables_pedago rp ON rp.user_id = u.id
     LEFT JOIN entreprises en ON en.user_id = u.id";

function sigCharger(PDO $pdo, int $id): ?array
{
    $q = $pdo->prepare(SIG_SELECT . ' WHERE s.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/** « l'offre « X » », « l'entreprise X », … (pour les notifications). */
function sigCibleTexte(array $s): string
{
    $lib = (string)($s['cible_libelle'] ?? ('#' . $s['cible_id']));
    return match ($s['cible_type']) {
        'offre' => 'l\'offre « ' . $lib . ' »',
        'entreprise' => 'l\'entreprise « ' . $lib . ' »',
        default => 'un utilisateur',
    };
}

// ======================================================================
// Actions (POST)
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $filtres = sigFiltres($_POST);
    $action = postTexte('action', 20);
    $id = postEntier('id') ?? 0;
    $sig = sigCharger($pdo, $id);
    $commentaire = postTexte('commentaire', 500);

    if ($sig === null) {
        flash('danger', 'Signalement introuvable.');
        redirect(sigUrl($filtres));
    }

    if ($action === 'traiter') {
        $masquer = postTexte('masquer_offre', 1) === '1' && $sig['cible_type'] === 'offre';
        $motif = null;
        if ($masquer) {
            [$motif, $erreur] = moderationMotifSaisi();
            if ($erreur !== null) {
                flash('danger', $erreur);
                redirect(sigUrl($filtres, ['traiter' => $id]));
            }
        }
        $pdo->beginTransaction();
        $q = $pdo->prepare("UPDATE signalements SET statut = 'traite' WHERE id = ? AND statut = 'ouvert'");
        $q->execute([$id]);
        if ($q->rowCount() !== 1) {
            $pdo->rollBack();
            flash('warning', 'Rien n\'a été fait : ce signalement n\'est plus ouvert.');
            redirect(sigUrl($filtres));
        }
        $offreMasquee = $masquer ? masquerOffre($pdo, (int)$sig['cible_id'], (string)$motif) : false;
        notify((int)$sig['auteur_id'], 'signalement_traite',
            'Votre signalement concernant ' . sigCibleTexte($sig) . ' a été traité par l\'administration.'
            . ($commentaire !== '' ? ' ' . $commentaire : ''));
        journaliser('signalement_traite', 'signalement #' . $id . ' (' . $sig['cible_type'] . ' #' . $sig['cible_id'] . ')'
            . ($offreMasquee ? ', offre masquée' : '') . ($commentaire !== '' ? ' : ' . $commentaire : ''));
        $pdo->commit();
        $message = 'Signalement traité. L\'auteur a été prévenu.';
        if ($masquer) {
            $message .= $offreMasquee ? ' L\'offre a été masquée et l\'entreprise prévenue.' : ' L\'offre n\'était plus publiée : elle n\'a pas été modifiée.';
        }
        flash('success', $message);
    } elseif ($action === 'rejeter') {
        $pdo->beginTransaction();
        $q = $pdo->prepare("UPDATE signalements SET statut = 'rejete' WHERE id = ? AND statut = 'ouvert'");
        $q->execute([$id]);
        if ($q->rowCount() !== 1) {
            $pdo->rollBack();
            flash('warning', 'Rien n\'a été fait : ce signalement n\'est plus ouvert.');
            redirect(sigUrl($filtres));
        }
        notify((int)$sig['auteur_id'], 'signalement_rejete',
            'Votre signalement concernant ' . sigCibleTexte($sig) . ' a été examiné et n\'a pas été retenu.'
            . ($commentaire !== '' ? ' ' . $commentaire : ''));
        journaliser('signalement_rejete', 'signalement #' . $id . ' (' . $sig['cible_type'] . ' #' . $sig['cible_id'] . ')'
            . ($commentaire !== '' ? ' : ' . $commentaire : ''));
        $pdo->commit();
        flash('success', 'Signalement rejeté. L\'auteur a été prévenu.');
    }
    redirect(sigUrl($filtres));
}

// ======================================================================
// Affichage
// ======================================================================
$filtres = sigFiltres($_GET);
$entierGet = fn(string $k) => (($n = filter_var($_GET[$k] ?? null, FILTER_VALIDATE_INT)) !== false && $n > 0) ? $n : null;
$idTraiter = $entierGet('traiter');
$idRejeter = $entierGet('rejeter');
$sigVu = ($idTraiter || $idRejeter) ? exigerTrouve(sigCharger($pdo, (int)($idTraiter ?: $idRejeter)), 'Signalement introuvable.') : null;
$mode = $idTraiter ? 'traiter' : 'rejeter';

$where = [];
$params = [];
if ($filtres['statut'] !== 'tous') {
    $where[] = 's.statut = ?';
    $params[] = $filtres['statut'];
}
if ($filtres['type'] !== '') {
    $where[] = 's.cible_type = ?';
    $params[] = $filtres['type'];
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$cnt = $pdo->prepare('SELECT COUNT(*) FROM signalements s' . $whereSql);
$cnt->execute($params);
$p = paginer((int)$cnt->fetchColumn(), 20);
$filtres['page'] = $p['page'];

$st = $pdo->prepare(SIG_SELECT . $whereSql . ' ORDER BY s.created_at DESC, s.id DESC LIMIT ' . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']);
$st->execute($params);
$signalements = $st->fetchAll();

/** Cible lisible, avec lien vers la modération si c'est une offre. */
function sigCibleHtml(array $s): string
{
    $lib = $s['cible_libelle'] !== null ? e($s['cible_libelle']) : '<span class="text-muted">supprimé(e) (#' . (int)$s['cible_id'] . ')</span>';
    if ($s['cible_type'] === 'offre' && $s['cible_libelle'] !== null) {
        $lib = '<a href="' . e(BASE_URL . '/admin/offres_moderation.php?voir=' . (int)$s['cible_id']) . '">' . $lib . '</a>'
             . ' ' . badgeStatutOffre((string)$s['offre_statut']);
    }
    return '<span class="badge bg-light">' . e(SIG_TYPES[$s['cible_type']] ?? $s['cible_type']) . '</span> ' . $lib;
}

$pageTitle = 'Signalements';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1">Signalements</h1>
    <p class="text-muted mb-0">Traiter ou rejeter les signalements envoyés par les utilisateurs. L'auteur est prévenu dans les deux cas.</p>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/offres_moderation.php">Modération des offres</a>
</div>

<?php if ($sigVu): $s = $sigVu; [$libStatut, $clsStatut] = SIG_STATUTS[$s['statut']] ?? [$s['statut'], 'secondary']; ?>
  <div class="card mb-4<?= $mode === 'rejeter' ? '' : ' border-warning' ?>">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><?= $mode === 'traiter' ? 'Traiter' : 'Rejeter' ?> le signalement #<?= (int)$s['id'] ?></span>
      <span class="badge bg-<?= e($clsStatut) ?>"><?= e($libStatut) ?></span>
    </div>
    <div class="card-body">
      <dl class="row mb-3">
        <dt class="col-sm-3">Date</dt><dd class="col-sm-9"><?= e(etuDate($s['created_at'])) ?></dd>
        <dt class="col-sm-3">Auteur</dt><dd class="col-sm-9"><?= e($s['auteur_nom']) ?> · <?= e(SIG_ROLES[$s['auteur_role']] ?? $s['auteur_role']) ?></dd>
        <dt class="col-sm-3">Cible</dt><dd class="col-sm-9"><?= sigCibleHtml($s) ?></dd>
        <dt class="col-sm-3">Motif</dt><dd class="col-sm-9 texte-prewrap"><?= e($s['motif']) ?></dd>
      </dl>
      <?php if ($s['statut'] !== 'ouvert'): ?>
        <div class="alert alert-warning">Ce signalement n'est plus ouvert : il a déjà été <?= e(mb_strtolower($libStatut)) ?>.</div>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . sigUrl($filtres)) ?>">Retour à la liste</a>
      <?php else: ?>
        <form method="post">
          <?= csrf_field() ?>
          <?= sigChampsFiltres($filtres) ?>
          <input type="hidden" name="action" value="<?= e($mode) ?>">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <?php if ($mode === 'traiter' && $s['cible_type'] === 'offre' && $s['offre_statut'] === 'publiee'): ?>
            <fieldset class="border rounded p-3 mb-3">
              <legend class="fs-6 float-none w-auto px-2 mb-0">Offre concernée (publiée)</legend>
              <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="masquer_offre" name="masquer_offre" value="1">
                <label class="form-check-label" for="masquer_offre">Masquer aussi l'offre (le motif ci-dessous est alors obligatoire et envoyé à l'entreprise)</label>
              </div>
              <?= moderationChampsMotif(false) ?>
            </fieldset>
          <?php endif; ?>
          <div class="mb-3">
            <label class="form-label" for="commentaire">Message à l'auteur du signalement (facultatif)</label>
            <textarea class="form-control" id="commentaire" name="commentaire" rows="2" maxlength="500"></textarea>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <?php if ($mode === 'traiter'): ?>
              <button class="btn btn-primary" type="submit">Oui, marquer comme traité</button>
            <?php else: ?>
              <button class="btn btn-danger" type="submit">Oui, rejeter</button>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . sigUrl($filtres)) ?>">Annuler</a>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<form method="get" class="card card-body mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-md-4">
      <label class="form-label" for="statut">Statut</label>
      <select class="form-select" id="statut" name="statut">
        <?php foreach (SIG_STATUTS as $cle => [$lib]): ?>
          <option value="<?= e($cle) ?>" <?= $filtres['statut'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
        <option value="tous" <?= $filtres['statut'] === 'tous' ? 'selected' : '' ?>>Tous</option>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="type">Type de cible</label>
      <select class="form-select" id="type" name="type">
        <option value="">Tous</option>
        <?php foreach (SIG_TYPES as $cle => $lib): ?>
          <option value="<?= e($cle) ?>" <?= $filtres['type'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4 d-flex gap-2">
      <button class="btn btn-primary" type="submit">Filtrer</button>
      <?php if ($filtres['statut'] !== 'ouvert' || $filtres['type'] !== ''): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/signalements.php">Réinitialiser</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="card">
  <div class="card-header fw-semibold">
    <?= e(moderationPluriel((int)$p['total'], 'signalement')) ?>
    <?php if ($p['pages'] > 1): ?><span class="text-muted fw-normal"> · page <?= (int)$p['page'] ?> sur <?= (int)$p['pages'] ?></span><?php endif; ?>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Date</th><th>Auteur</th><th>Cible</th><th>Motif</th><th>Statut</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($signalements === []): ?>
          <tr><td colspan="6" class="text-center text-muted py-3">Aucun signalement<?= $filtres['statut'] === 'ouvert' ? ' ouvert' : '' ?>.</td></tr>
        <?php else: foreach ($signalements as $s): [$lib, $cls] = SIG_STATUTS[$s['statut']] ?? [$s['statut'], 'secondary']; ?>
          <tr>
            <td class="small text-nowrap"><?= e(etuDate($s['created_at'])) ?></td>
            <td class="small"><?= e($s['auteur_nom']) ?><br><span class="text-muted"><?= e(SIG_ROLES[$s['auteur_role']] ?? $s['auteur_role']) ?></span></td>
            <td class="small"><?= sigCibleHtml($s) ?></td>
            <td class="small"><?= e(mb_strimwidth((string)$s['motif'], 0, 140, '…')) ?></td>
            <td><span class="badge bg-<?= e($cls) ?>"><?= e($lib) ?></span></td>
            <td class="text-end text-nowrap">
              <?php if ($s['statut'] === 'ouvert'): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL . sigUrl($filtres, ['traiter' => (int)$s['id']])) ?>">Traiter</a>
                <a class="btn btn-outline-danger btn-sm" href="<?= e(BASE_URL . sigUrl($filtres, ['rejeter' => (int)$s['id']])) ?>">Rejeter</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<div class="mt-3"><?php afficherPagination($p); ?></div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
