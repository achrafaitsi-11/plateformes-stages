<?php
/**
 * Modération des offres (M5, cahier des charges §8.2 « Offres : modérer, masquer une offre non conforme »).
 * Sans JavaScript : formulaires HTML + PHP, confirmation par une page serveur, motif PRG.
 *   GET  statut, categorie, entreprise, signalees, page   filtres de la liste (gardés partout)
 *   ?voir=ID       détail de l'offre (tous statuts) + ses signalements
 *   ?masquer=ID    confirmation avec motif obligatoire (offre publiée seulement)
 *   ?republier=ID  confirmation (offre masquée seulement)
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
require_once __DIR__ . '/../../includes/moderation.php';

$admin = requireRole('admin');
$pdo = getPdo();

/** Filtres de la liste (GET, ou champs cachés après un POST), nettoyés. */
function modFiltres(array $s): array
{
    $statut = is_string($s['statut'] ?? null) && array_key_exists($s['statut'], STATUTS_OFFRE_META) ? $s['statut'] : '';
    $entier = function ($v): ?int {
        $n = filter_var($v, FILTER_VALIDATE_INT);
        return ($n !== false && $n > 0) ? $n : null;
    };
    return [
        'statut'     => $statut,
        'categorie'  => $entier($s['categorie'] ?? null),
        'entreprise' => $entier($s['entreprise'] ?? null),
        'signalees'  => ($s['signalees'] ?? '') === '1' ? '1' : '',
        'page'       => $entier($s['page'] ?? null) ?? 1,
    ];
}

/** URL de la liste avec les filtres non vides (+ paramètres en plus). */
function modUrl(array $f, array $extra = []): string
{
    $p = array_filter($extra + ['statut' => $f['statut'], 'categorie' => $f['categorie'], 'entreprise' => $f['entreprise'],
        'signalees' => $f['signalees'], 'page' => $f['page'] > 1 ? $f['page'] : null], fn($v) => $v !== '' && $v !== null);
    return '/admin/offres_moderation.php' . ($p ? '?' . http_build_query($p) : '');
}

/** Champs cachés qui gardent les filtres dans un formulaire POST. */
function modChampsFiltres(array $f): string
{
    $html = '';
    foreach (['statut', 'categorie', 'entreprise', 'signalees', 'page'] as $k) {
        $html .= '<input type="hidden" name="' . $k . '" value="' . e((string)($f[$k] ?? '')) . '">';
    }
    return $html;
}

/** Offre complète pour le détail et les confirmations, ou null. */
function modOffre(PDO $pdo, int $id): ?array
{
    $q = $pdo->prepare(
        "SELECT o.*, en.raison_sociale, cat.nom AS categorie,
                (SELECT COUNT(*) FROM signalements s WHERE s.cible_type = 'offre' AND s.cible_id = o.id AND s.statut = 'ouvert') AS nb_sig
         FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN categories cat ON cat.id = o.categorie_id WHERE o.id = ?"
    );
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// ======================================================================
// Actions (POST)
// ======================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $filtres = modFiltres($_POST);
    $action = postTexte('action', 20);
    $id = postEntier('id') ?? 0;

    if ($action === 'masquer') {
        [$motif, $erreur] = moderationMotifSaisi();
        if ($erreur !== null) {
            flash('danger', $erreur);
            redirect(modUrl($filtres, ['masquer' => $id]));
        }
        if (masquerOffre($pdo, $id, $motif)) {
            flash('success', 'Offre masquée. L\'entreprise a été prévenue avec le motif.');
        } else {
            flash('warning', 'Rien n\'a été fait : l\'offre n\'est plus publiée (déjà masquée ou modifiée entre-temps).');
        }
    } elseif ($action === 'republier') {
        if (republierOffre($pdo, $id)) {
            flash('success', 'Offre republiée. L\'entreprise a été prévenue.');
        } else {
            flash('warning', 'Rien n\'a été fait : l\'offre n\'est plus masquée.');
        }
    }
    redirect(modUrl($filtres));
}

// ======================================================================
// Affichage
// ======================================================================
$filtres = modFiltres($_GET);
$entierGet = fn(string $k) => (($n = filter_var($_GET[$k] ?? null, FILTER_VALIDATE_INT)) !== false && $n > 0) ? $n : null;
$idVoir = $entierGet('voir');
$idMasquer = $entierGet('masquer');
$idRepublier = $entierGet('republier');
$offreVue = null;
$mode = null;
if ($idMasquer || $idRepublier || $idVoir) {
    $mode = $idMasquer ? 'masquer' : ($idRepublier ? 'republier' : 'voir');
    $offreVue = exigerTrouve(modOffre($pdo, (int)($idMasquer ?: $idRepublier ?: $idVoir)), 'Offre introuvable.');
}

// Liste
$where = [];
$params = [];
if ($filtres['statut'] !== '') {
    $where[] = 'o.statut = ?';
    $params[] = $filtres['statut'];
}
if ($filtres['categorie'] !== null) {
    $where[] = 'o.categorie_id = ?';
    $params[] = $filtres['categorie'];
}
if ($filtres['entreprise'] !== null) {
    $where[] = 'o.entreprise_id = ?';
    $params[] = $filtres['entreprise'];
}
if ($filtres['signalees'] === '1') {
    $where[] = "EXISTS (SELECT 1 FROM signalements s WHERE s.cible_type = 'offre' AND s.cible_id = o.id AND s.statut = 'ouvert')";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM offres o $whereSql");
$cnt->execute($params);
$p = paginer((int)$cnt->fetchColumn(), 20);
$filtres['page'] = $p['page'];

$st = $pdo->prepare(
    "SELECT o.id, o.titre, o.statut, o.created_at, en.raison_sociale, cat.nom AS categorie,
            (SELECT COUNT(*) FROM signalements s WHERE s.cible_type = 'offre' AND s.cible_id = o.id AND s.statut = 'ouvert') AS nb_sig
     FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
     LEFT JOIN categories cat ON cat.id = o.categorie_id
     $whereSql
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT " . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']
);
$st->execute($params);
$offres = $st->fetchAll();

$optCategories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();
$optEntreprises = $pdo->query('SELECT DISTINCT en.id, en.raison_sociale FROM entreprises en JOIN offres o ON o.entreprise_id = en.id ORDER BY en.raison_sociale')->fetchAll();
$filtresActifs = $filtres['statut'] !== '' || $filtres['categorie'] || $filtres['entreprise'] || $filtres['signalees'];

// Signalements de l'offre affichée
$signalementsOffre = [];
if ($offreVue) {
    $q = $pdo->prepare("SELECT s.motif, s.statut, s.created_at FROM signalements s
                        WHERE s.cible_type = 'offre' AND s.cible_id = ? ORDER BY s.created_at DESC");
    $q->execute([$offreVue['id']]);
    $signalementsOffre = $q->fetchAll();
}
const MOD_STATUTS_SIGNALEMENT = ['ouvert' => ['Ouvert', 'warning text-dark'], 'traite' => ['Traité', 'success'], 'rejete' => ['Rejeté', 'secondary']];

$pageTitle = 'Modération des offres';
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1">Modération des offres</h1>
    <p class="text-muted mb-0">Masquer une offre non conforme (avec motif envoyé à l'entreprise) ou la republier.</p>
  </div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL) ?>/admin/signalements.php">Signalements</a>
</div>

<?php if ($offreVue): $o = $offreVue; ?>
  <div class="card mb-4<?= $mode === 'masquer' ? ' border-danger' : '' ?>">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span>
        <?= $mode === 'masquer' ? 'Masquer l\'offre' : ($mode === 'republier' ? 'Republier l\'offre' : 'Détail de l\'offre') ?>
        « <?= e($o['titre']) ?> »
      </span>
      <?= badgeStatutOffre((string)$o['statut']) ?>
    </div>
    <div class="card-body">
      <dl class="row mb-3">
        <dt class="col-sm-3">Entreprise</dt><dd class="col-sm-9"><?= e($o['raison_sociale']) ?></dd>
        <dt class="col-sm-3">Domaine</dt><dd class="col-sm-9"><?= e($o['categorie'] ?? '—') ?></dd>
        <dt class="col-sm-3">Type · mode</dt><dd class="col-sm-9"><?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?> · <?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></dd>
        <dt class="col-sm-3">Durée</dt><dd class="col-sm-9"><?= e(etuDuree($o['duree_semaines'] !== null ? (int)$o['duree_semaines'] : null)) ?></dd>
        <dt class="col-sm-3">Rémunération</dt><dd class="col-sm-9"><?= e(etuRemuneration($o)) ?></dd>
        <dt class="col-sm-3">Date limite</dt><dd class="col-sm-9"><?= e(etuDate($o['date_limite'])) ?></dd>
        <dt class="col-sm-3">Créée le</dt><dd class="col-sm-9"><?= e(etuDate($o['created_at'])) ?></dd>
        <dt class="col-sm-3">Signalements ouverts</dt><dd class="col-sm-9"><?= (int)$o['nb_sig'] ?></dd>
      </dl>
      <?php if ($mode === 'voir'): ?>
        <h2 class="h6">Description</h2>
        <p class="texte-prewrap"><?= e($o['description']) ?></p>
        <?php if ($signalementsOffre): ?>
          <h2 class="h6 mt-3">Signalements sur cette offre</h2>
          <ul class="list-unstyled">
            <?php foreach ($signalementsOffre as $s): [$lib, $cls] = MOD_STATUTS_SIGNALEMENT[$s['statut']] ?? [$s['statut'], 'secondary']; ?>
              <li class="mb-2"><span class="badge bg-<?= e($cls) ?>"><?= e($lib) ?></span>
                <span class="small text-muted"><?= e(etuDate($s['created_at'])) ?></span> · <?= e($s['motif']) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <?php if ($o['statut'] === 'publiee'): ?>
            <a class="btn btn-outline-danger" href="<?= e(BASE_URL . modUrl($filtres, ['masquer' => (int)$o['id']])) ?>">Masquer</a>
          <?php elseif ($o['statut'] === 'masquee'): ?>
            <a class="btn btn-primary" href="<?= e(BASE_URL . modUrl($filtres, ['republier' => (int)$o['id']])) ?>">Republier</a>
          <?php endif; ?>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . modUrl($filtres)) ?>">Retour à la liste</a>
        </div>
      <?php elseif ($mode === 'masquer'): ?>
        <?php if ($o['statut'] !== 'publiee'): ?>
          <div class="alert alert-warning">Seule une offre publiée peut être masquée.</div>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . modUrl($filtres)) ?>">Retour à la liste</a>
        <?php else: ?>
          <p>L'offre ne sera plus visible par les étudiants ni sur les pages publiques. L'entreprise reçoit une notification avec le motif.</p>
          <form method="post">
            <?= csrf_field() ?>
            <?= modChampsFiltres($filtres) ?>
            <input type="hidden" name="action" value="masquer">
            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <?= moderationChampsMotif() ?>
            <div class="d-flex flex-wrap gap-2">
              <button class="btn btn-danger" type="submit">Oui, masquer l'offre</button>
              <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . modUrl($filtres)) ?>">Annuler</a>
            </div>
          </form>
        <?php endif; ?>
      <?php else: ?>
        <?php if ($o['statut'] !== 'masquee'): ?>
          <div class="alert alert-warning">Seule une offre masquée peut être republiée.</div>
          <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . modUrl($filtres)) ?>">Retour à la liste</a>
        <?php else: ?>
          <p>L'offre redevient visible (si sa date limite n'est pas dépassée et que l'entreprise est validée). L'entreprise est prévenue.</p>
          <form method="post" class="d-flex flex-wrap gap-2">
            <?= csrf_field() ?>
            <?= modChampsFiltres($filtres) ?>
            <input type="hidden" name="action" value="republier">
            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <button class="btn btn-primary" type="submit">Oui, republier</button>
            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . modUrl($filtres)) ?>">Annuler</a>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<form method="get" class="card card-body mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label" for="statut">Statut</label>
      <select class="form-select" id="statut" name="statut">
        <option value="">Tous</option>
        <?php foreach (STATUTS_OFFRE_META as $cle => [$lib]): ?>
          <option value="<?= e($cle) ?>" <?= $filtres['statut'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label" for="categorie">Domaine</label>
      <select class="form-select" id="categorie" name="categorie">
        <option value="">Tous</option>
        <?php foreach ($optCategories as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= $filtres['categorie'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label" for="entreprise">Entreprise</label>
      <select class="form-select" id="entreprise" name="entreprise">
        <option value="">Toutes</option>
        <?php foreach ($optEntreprises as $en): ?>
          <option value="<?= (int)$en['id'] ?>" <?= $filtres['entreprise'] === (int)$en['id'] ? 'selected' : '' ?>><?= e($en['raison_sociale']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="signalees" name="signalees" value="1" <?= $filtres['signalees'] === '1' ? 'checked' : '' ?>>
        <label class="form-check-label" for="signalees">Seulement les offres signalées</label>
      </div>
      <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit">Filtrer</button>
        <?php if ($filtresActifs): ?><a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/offres_moderation.php">Réinitialiser</a><?php endif; ?>
      </div>
    </div>
  </div>
</form>

<div class="card">
  <div class="card-header fw-semibold">
    <?= e(moderationPluriel((int)$p['total'], 'offre')) ?>
    <?php if ($p['pages'] > 1): ?><span class="text-muted fw-normal"> · page <?= (int)$p['page'] ?> sur <?= (int)$p['pages'] ?></span><?php endif; ?>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Titre</th><th>Entreprise</th><th>Domaine</th><th>Statut</th><th class="text-end">Signalements</th><th>Date</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if ($offres === []): ?>
          <tr><td colspan="7" class="text-center text-muted py-3">Aucune offre ne correspond.</td></tr>
        <?php else: foreach ($offres as $o): ?>
          <tr>
            <td><a href="<?= e(BASE_URL . modUrl($filtres, ['voir' => (int)$o['id']])) ?>"><?= e($o['titre']) ?></a></td>
            <td class="small"><?= e($o['raison_sociale']) ?></td>
            <td class="small"><?= e($o['categorie'] ?? '—') ?></td>
            <td><?= badgeStatutOffre((string)$o['statut']) ?></td>
            <td class="text-end"><?php if ((int)$o['nb_sig'] > 0): ?><span class="badge bg-danger"><?= (int)$o['nb_sig'] ?></span><?php else: ?><span class="text-muted">0</span><?php endif; ?></td>
            <td class="small text-nowrap"><?= e(etuDate($o['created_at'])) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($o['statut'] === 'publiee'): ?>
                <a class="btn btn-outline-danger btn-sm" href="<?= e(BASE_URL . modUrl($filtres, ['masquer' => (int)$o['id']])) ?>">Masquer</a>
              <?php elseif ($o['statut'] === 'masquee'): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(BASE_URL . modUrl($filtres, ['republier' => (int)$o['id']])) ?>">Republier</a>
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
