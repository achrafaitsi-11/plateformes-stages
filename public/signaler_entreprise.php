<?php
/**
 * Signaler une entreprise (M5, cahier des charges §4.2 et §7 : « Étudiants et resp. péda peuvent
 * signaler une entreprise suspecte »). Le signalement arrive dans admin/signalements.php.
 * Sans JavaScript : formulaire HTML + PHP, motif PRG.
 *   GET  ?entreprise=ID[&offre=ID]   formulaire (l'offre sert seulement au lien de retour)
 *   POST motif obligatoire ; un seul signalement OUVERT par auteur et par entreprise.
 */
require __DIR__ . '/../includes/bootstrap.php';

$user = requireRole(['etudiant', 'pedago']);
$pdo = getPdo();

const SIGNALEMENT_MOTIF_MIN = 10;
const SIGNALEMENT_MOTIF_MAX = 1000;

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$entier = function ($v): ?int {
    $n = filter_var($v, FILTER_VALIDATE_INT);
    return ($n !== false && $n > 0) ? $n : null;
};
$entrepriseId = $entier($source['entreprise'] ?? null);
$offreId = $entier($source['offre'] ?? null);

$q = $pdo->prepare('SELECT id, raison_sociale FROM entreprises WHERE id = ?');
$q->execute([$entrepriseId ?? 0]);
$entreprise = exigerTrouve($q->fetch(), 'Entreprise introuvable.');

/** Page où revenir : le détail de l'offre d'origine (selon le rôle), sinon l'accueil de l'espace. */
function signalementRetour(array $user, ?int $offreId): string
{
    if ($offreId !== null) {
        return $user['role'] === 'etudiant' ? '/etudiant/offre_detail.php?id=' . $offreId : '/offres_publiques.php?id=' . $offreId;
    }
    return dashboardPath($user['role']);
}
$retour = signalementRetour($user, $offreId);

/** Ce compte a-t-il déjà un signalement ouvert sur cette entreprise ? */
function signalementOuvertExiste(PDO $pdo, int $auteurId, int $entrepriseId): bool
{
    $q = $pdo->prepare("SELECT 1 FROM signalements WHERE auteur_id = ? AND cible_type = 'entreprise' AND cible_id = ? AND statut = 'ouvert'");
    $q->execute([$auteurId, $entrepriseId]);
    return (bool)$q->fetchColumn();
}

$motif = '';
$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $motif = postTexte('motif', SIGNALEMENT_MOTIF_MAX + 1);
    if (mb_strlen($motif) < SIGNALEMENT_MOTIF_MIN) {
        $erreur = 'Explique le problème en quelques mots (' . SIGNALEMENT_MOTIF_MIN . ' caractères minimum).';
    } elseif (mb_strlen($motif) > SIGNALEMENT_MOTIF_MAX) {
        $erreur = 'Le motif ne doit pas dépasser ' . SIGNALEMENT_MOTIF_MAX . ' caractères.';
    } else {
        // Verrou sur la ligne de l'entreprise : deux envois simultanés (double clic) ne créent qu'un signalement.
        $pdo->beginTransaction();
        $pdo->prepare('SELECT id FROM entreprises WHERE id = ? FOR UPDATE')->execute([(int)$entreprise['id']]);
        if (signalementOuvertExiste($pdo, (int)$user['id'], (int)$entreprise['id'])) {
            $pdo->rollBack();
            flash('info', 'Tu as déjà un signalement en cours sur « ' . $entreprise['raison_sociale'] . ' ». L\'administration va l\'examiner.');
            redirect($retour);
        }
        $pdo->prepare("INSERT INTO signalements (auteur_id, cible_type, cible_id, motif) VALUES (?, 'entreprise', ?, ?)")
            ->execute([(int)$user['id'], (int)$entreprise['id'], $motif]);
        $idSignalement = (int)$pdo->lastInsertId();
        journaliser('signalement_cree', 'signalement #' . $idSignalement . ' : entreprise #' . (int)$entreprise['id']
            . ' « ' . $entreprise['raison_sociale'] . ' »');
        $pdo->commit();
        flash('success', 'Merci, ton signalement sur « ' . $entreprise['raison_sociale'] . ' » a été transmis à l\'administration.');
        redirect($retour);
    }
}

$dejaSignale = signalementOuvertExiste($pdo, (int)$user['id'], (int)$entreprise['id']);

$pageTitle = 'Signaler une entreprise';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="h3 mb-3">Signaler une entreprise</h1>
    <div class="card card-body">
      <p class="mb-3">Entreprise : <strong><?= e($entreprise['raison_sociale']) ?></strong></p>
      <?php if ($dejaSignale): ?>
        <div class="alert alert-info mb-3">Tu as déjà un signalement en cours sur cette entreprise. L'administration va l'examiner et tu recevras une notification.</div>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . $retour) ?>">Retour</a>
      <?php else: ?>
        <p class="text-muted small">Utilise ce formulaire pour une entreprise suspecte : offre trompeuse, demande d'argent ou de documents abusifs,
          comportement inapproprié… Ton signalement est lu uniquement par l'administration.</p>
        <?php if ($erreur): ?><div class="alert alert-danger"><?= e($erreur) ?></div><?php endif; ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="entreprise" value="<?= (int)$entreprise['id'] ?>">
          <?php if ($offreId !== null): ?><input type="hidden" name="offre" value="<?= (int)$offreId ?>"><?php endif; ?>
          <div class="mb-3">
            <label class="form-label" for="motif">Motif du signalement (obligatoire)</label>
            <textarea class="form-control" id="motif" name="motif" rows="5" required
                      minlength="<?= SIGNALEMENT_MOTIF_MIN ?>" maxlength="<?= SIGNALEMENT_MOTIF_MAX ?>"><?= e($motif) ?></textarea>
            <div class="form-text">Entre <?= SIGNALEMENT_MOTIF_MIN ?> et <?= SIGNALEMENT_MOTIF_MAX ?> caractères. Décris les faits (dates, messages reçus…).</div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-danger" type="submit">Envoyer le signalement</button>
            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL . $retour) ?>">Annuler</a>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
