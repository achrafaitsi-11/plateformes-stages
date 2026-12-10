<?php
/**
 * T66 (M4) : offres favorites.
 *  - GET  : liste de mes favoris.
 *  - POST : ajouter / retirer un favori (formulaire etuBoutonFavori() des pages offres et détail),
 *           puis retour sur la page d'origine.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 10);
    $offreId = postEntier('offre_id') ?? 0;

    // Page de retour : uniquement un chemin interne du site (jamais une adresse externe).
    $retour = postTexte('retour', 250);
    if (!lienInterneValide($retour) || $retour === '') {
        $retour = '/etudiant/favoris.php';
    }

    if ($action === 'ajouter') {
        // On ne met en favori qu'une offre qui existe et qui est publiée.
        $q = $pdo->prepare("SELECT 1 FROM offres WHERE id = ? AND statut = 'publiee'");
        $q->execute([$offreId]);
        if ($q->fetchColumn()) {
            // INSERT IGNORE : si l'offre est déjà en favori, on ne fait rien (clé primaire étudiant + offre).
            $pdo->prepare('INSERT IGNORE INTO favoris (etudiant_id, offre_id) VALUES (?, ?)')->execute([$etudiantId, $offreId]);
            flash('success', 'Offre ajoutée aux favoris.');
        } else {
            flash('warning', 'Cette offre n\'est plus disponible.');
        }
    } elseif ($action === 'retirer') {
        // WHERE etudiant_id = moi : on ne peut retirer que ses propres favoris.
        $pdo->prepare('DELETE FROM favoris WHERE etudiant_id = ? AND offre_id = ?')->execute([$etudiantId, $offreId]);
        flash('success', 'Offre retirée des favoris.');
    } else {
        erreur(400, 'Action inconnue.');
    }
    redirect($retour);
}

$cnt = $pdo->prepare('SELECT COUNT(*) FROM favoris WHERE etudiant_id = ?');
$cnt->execute([$etudiantId]);
$p = paginer((int)$cnt->fetchColumn(), 10);

$q = $pdo->prepare(
    'SELECT o.id, o.titre, o.type_stage, o.mode, o.ville, o.duree_semaines, o.date_debut, o.date_limite, o.statut,
            o.remunere, o.montant, en.raison_sociale, f.created_at AS ajoute_le
     FROM favoris f
     JOIN offres o ON o.id = f.offre_id
     JOIN entreprises en ON en.id = o.entreprise_id
     WHERE f.etudiant_id = ?
     ORDER BY f.created_at DESC
     LIMIT ' . (int)$p['parPage'] . ' OFFSET ' . (int)$p['offset']
);
$q->execute([$etudiantId]);
$favoris = $q->fetchAll();

$pageTitle = 'Mes favoris';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-3">Mes offres favorites</h1>
<?php if (!$favoris): ?>
  <div class="alert alert-light border">
    Aucun favori pour l'instant. Clique sur « &#9734; Favori » dans la liste des <a href="<?= e(BASE_URL) ?>/offres.php">offres</a> pour en garder une de côté.
  </div>
<?php endif; ?>
<?php foreach ($favoris as $o): $ouverte = etuOffreOuverte($o); ?>
  <div class="card mb-3 etu-offre">
    <div class="card-body d-flex justify-content-between flex-wrap gap-2">
      <div>
        <h2 class="h5 mb-1"><a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>"><?= e($o['titre']) ?></a></h2>
        <div class="text-muted"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></div>
        <div class="small text-muted">
          <?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?> · <?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?>
          · <?= e(etuDuree($o['duree_semaines'] !== null ? (int)$o['duree_semaines'] : null)) ?>
          · candidature avant le <?= e(etuDate($o['date_limite'])) ?>
        </div>
        <?php if (!$ouverte): ?><span class="badge bg-danger mt-1">Candidatures fermées</span><?php endif; ?>
      </div>
      <div class="d-flex gap-2 align-items-start">
        <?= etuBoutonFavori((int)$o['id'], true) ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php afficherPagination($p); ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
