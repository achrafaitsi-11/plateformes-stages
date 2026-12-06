<?php
/**
 * T65 (M4) : parcours de l'étudiant = expériences, projets, certifications et langues.
 * Chaque section a la même logique : un formulaire d'ajout, une liste, un bouton Supprimer.
 * Sécurité : chaque suppression filtre sur etudiant_id (impossible de toucher la ligne d'un autre).
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const ETU_MAX_LIGNES = 20;   // limite par section (évite d'inonder la base)
const ETU_NIVEAUX_LANGUE = ['Débutant', 'Intermédiaire', 'Avancé', 'Courant', 'Langue maternelle'];

/** Date facultative AAAA-MM-JJ : '' -> null, valide -> la date, invalide -> false. */
function etuDateOuNull(string $v): string|null|false
{
    return $v === '' ? null : (dateValide($v) ? $v : false);
}

/** Nombre de lignes déjà enregistrées dans une table de la liste fermée. */
function etuCompterLignes(PDO $pdo, string $table, int $etudiantId): int
{
    if (!in_array($table, ['experiences', 'projets', 'certifications', 'langues_etudiant'], true)) {
        return ETU_MAX_LIGNES;
    }
    $q = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE etudiant_id = ?");
    $q->execute([$etudiantId]);
    return (int)$q->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = postTexte('action', 30);
    $id = postEntier('id') ?? 0;
    $erreur = null;

    switch ($action) {
        case 'exp_ajouter':
            $poste = postTexte('poste', 150);
            $debut = etuDateOuNull(postTexte('date_debut', 10));
            $fin = etuDateOuNull(postTexte('date_fin', 10));
            if ($poste === '') {
                $erreur = 'Le poste est obligatoire.';
            } elseif ($debut === false || $fin === false) {
                $erreur = 'Date invalide.';
            } elseif ($debut !== null && $fin !== null && $fin < $debut) {
                $erreur = 'La date de fin doit être après la date de début.';
            } elseif (etuCompterLignes($pdo, 'experiences', $etudiantId) >= ETU_MAX_LIGNES) {
                $erreur = 'Limite atteinte pour les expériences.';
            } else {
                $pdo->prepare('INSERT INTO experiences (etudiant_id, poste, entreprise, date_debut, date_fin, description) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$etudiantId, $poste, postTexte('entreprise', 150) ?: null, $debut, $fin, postTexte('description', 2000) ?: null]);
            }
            break;

        case 'exp_supprimer':
            $pdo->prepare('DELETE FROM experiences WHERE id = ? AND etudiant_id = ?')->execute([$id, $etudiantId]);
            break;

        case 'proj_ajouter':
            $titre = postTexte('titre', 150);
            $lien = postTexte('lien', 255);
            if ($titre === '') {
                $erreur = 'Le titre du projet est obligatoire.';
            } elseif ($lien !== '' && etuUrlSure($lien) === null) {
                $erreur = 'Lien invalide (il doit commencer par https://).';
            } elseif (etuCompterLignes($pdo, 'projets', $etudiantId) >= ETU_MAX_LIGNES) {
                $erreur = 'Limite atteinte pour les projets.';
            } else {
                $pdo->prepare('INSERT INTO projets (etudiant_id, titre, description, technologies, lien) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$etudiantId, $titre, postTexte('description', 2000) ?: null, postTexte('technologies', 255) ?: null, $lien ?: null]);
            }
            break;

        case 'proj_supprimer':
            $pdo->prepare('DELETE FROM projets WHERE id = ? AND etudiant_id = ?')->execute([$id, $etudiantId]);
            break;

        case 'cert_ajouter':
            $intitule = postTexte('intitule', 150);
            $date = etuDateOuNull(postTexte('date_obtention', 10));
            if ($intitule === '') {
                $erreur = "L'intitulé de la certification est obligatoire.";
            } elseif ($date === false) {
                $erreur = "Date d'obtention invalide.";
            } elseif (etuCompterLignes($pdo, 'certifications', $etudiantId) >= ETU_MAX_LIGNES) {
                $erreur = 'Limite atteinte pour les certifications.';
            } else {
                $pdo->prepare('INSERT INTO certifications (etudiant_id, intitule, organisme, date_obtention) VALUES (?, ?, ?, ?)')
                    ->execute([$etudiantId, $intitule, postTexte('organisme', 150) ?: null, $date]);
            }
            break;

        case 'cert_supprimer':
            $pdo->prepare('DELETE FROM certifications WHERE id = ? AND etudiant_id = ?')->execute([$id, $etudiantId]);
            break;

        case 'langue_ajouter':
            $langue = postTexte('langue', 50);
            $niveau = postTexte('niveau', 30);
            if ($langue === '' || !in_array($niveau, ETU_NIVEAUX_LANGUE, true)) {
                $erreur = 'Langue et niveau obligatoires.';
            } elseif (etuCompterLignes($pdo, 'langues_etudiant', $etudiantId) >= ETU_MAX_LIGNES) {
                $erreur = 'Limite atteinte pour les langues.';
            } else {
                // Clé primaire (etudiant_id, langue) : réajouter la même langue met à jour son niveau.
                $pdo->prepare('INSERT INTO langues_etudiant (etudiant_id, langue, niveau) VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE niveau = VALUES(niveau)')
                    ->execute([$etudiantId, $langue, $niveau]);
            }
            break;

        case 'langue_supprimer':
            $pdo->prepare('DELETE FROM langues_etudiant WHERE etudiant_id = ? AND langue = ?')
                ->execute([$etudiantId, postTexte('langue', 50)]);
            break;

        default:
            erreur(400, 'Action inconnue.');
    }

    flash($erreur ? 'danger' : 'success', $erreur ?? 'Enregistré.');
    redirect('/etudiant/parcours.php');
}

// ---- Lecture des 4 listes ----
$liste = function (string $sql) use ($pdo, $etudiantId): array {
    $q = $pdo->prepare($sql);
    $q->execute([$etudiantId]);
    return $q->fetchAll();
};
$experiences    = $liste('SELECT * FROM experiences WHERE etudiant_id = ? ORDER BY date_debut DESC, id DESC');
$projets        = $liste('SELECT * FROM projets WHERE etudiant_id = ? ORDER BY id DESC');
$certifications = $liste('SELECT * FROM certifications WHERE etudiant_id = ? ORDER BY date_obtention DESC, id DESC');
$langues        = $liste('SELECT * FROM langues_etudiant WHERE etudiant_id = ? ORDER BY langue');

/** Petit formulaire « Supprimer » réutilisé dans les 4 sections. */
function etuFormSupprimer(string $action, string $champ, string $valeur): string
{
    return '<form method="post" class="d-inline" data-confirm="Supprimer cet élément ?">' . csrf_field()
         . '<input type="hidden" name="action" value="' . e($action) . '">'
         . '<input type="hidden" name="' . e($champ) . '" value="' . e($valeur) . '">'
         . '<button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button></form>';
}

$pageTitle = 'Mon parcours';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-3">Mon profil</h1>
<?php etuNavProfil('parcours'); ?>

<!-- ===================== Expériences ===================== -->
<section class="card mb-4">
  <div class="card-header">Expériences (<?= count($experiences) ?>/<?= ETU_MAX_LIGNES ?>)</div>
  <ul class="list-group list-group-flush">
    <?php foreach ($experiences as $x): ?>
      <li class="list-group-item d-flex justify-content-between gap-3">
        <div>
          <strong><?= e($x['poste']) ?></strong><?= $x['entreprise'] ? ' · ' . e($x['entreprise']) : '' ?>
          <div class="small text-muted"><?= e(etuDate($x['date_debut'])) ?> → <?= $x['date_fin'] ? e(etuDate($x['date_fin'])) : 'en cours' ?></div>
          <?php if ($x['description']): ?><div class="texte-prewrap small"><?= e($x['description']) ?></div><?php endif; ?>
        </div>
        <div><?= etuFormSupprimer('exp_supprimer', 'id', (string)$x['id']) ?></div>
      </li>
    <?php endforeach; ?>
    <?php if (!$experiences): ?><li class="list-group-item text-muted">Aucune expérience (stage, job, projet associatif…).</li><?php endif; ?>
  </ul>
  <form method="post" class="card-body border-top row g-2">
    <?= csrf_field() ?><input type="hidden" name="action" value="exp_ajouter">
    <div class="col-md-4"><input class="form-control" name="poste" maxlength="150" placeholder="Poste *" required></div>
    <div class="col-md-4"><input class="form-control" name="entreprise" maxlength="150" placeholder="Entreprise ou organisme"></div>
    <div class="col-md-2"><input class="form-control" type="date" name="date_debut" title="Début"></div>
    <div class="col-md-2"><input class="form-control" type="date" name="date_fin" title="Fin (vide = en cours)"></div>
    <div class="col-12"><textarea class="form-control" name="description" rows="2" maxlength="2000" placeholder="Missions réalisées"></textarea></div>
    <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Ajouter l'expérience</button></div>
  </form>
</section>

<!-- ===================== Projets ===================== -->
<section class="card mb-4">
  <div class="card-header">Projets (<?= count($projets) ?>/<?= ETU_MAX_LIGNES ?>)</div>
  <ul class="list-group list-group-flush">
    <?php foreach ($projets as $p): $lien = etuUrlSure($p['lien']); ?>
      <li class="list-group-item d-flex justify-content-between gap-3">
        <div>
          <strong><?= e($p['titre']) ?></strong>
          <?php if ($p['technologies']): ?><span class="badge bg-light text-dark border ms-1"><?= e($p['technologies']) ?></span><?php endif; ?>
          <?php if ($p['description']): ?><div class="texte-prewrap small"><?= e($p['description']) ?></div><?php endif; ?>
          <?php if ($lien): ?><a class="small" href="<?= e($lien) ?>" target="_blank" rel="noopener noreferrer">Voir le projet</a><?php endif; ?>
        </div>
        <div><?= etuFormSupprimer('proj_supprimer', 'id', (string)$p['id']) ?></div>
      </li>
    <?php endforeach; ?>
    <?php if (!$projets): ?><li class="list-group-item text-muted">Aucun projet (cours, personnel, hackathon…).</li><?php endif; ?>
  </ul>
  <form method="post" class="card-body border-top row g-2">
    <?= csrf_field() ?><input type="hidden" name="action" value="proj_ajouter">
    <div class="col-md-5"><input class="form-control" name="titre" maxlength="150" placeholder="Titre du projet *" required></div>
    <div class="col-md-3"><input class="form-control" name="technologies" maxlength="255" placeholder="Technologies (PHP, MySQL…)"></div>
    <div class="col-md-4"><input class="form-control" name="lien" maxlength="255" placeholder="Lien https://… (facultatif)"></div>
    <div class="col-12"><textarea class="form-control" name="description" rows="2" maxlength="2000" placeholder="Description"></textarea></div>
    <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Ajouter le projet</button></div>
  </form>
</section>

<!-- ===================== Certifications ===================== -->
<section class="card mb-4">
  <div class="card-header">Certifications (<?= count($certifications) ?>/<?= ETU_MAX_LIGNES ?>)</div>
  <ul class="list-group list-group-flush">
    <?php foreach ($certifications as $c): ?>
      <li class="list-group-item d-flex justify-content-between gap-3">
        <div><strong><?= e($c['intitule']) ?></strong><?= $c['organisme'] ? ' · ' . e($c['organisme']) : '' ?>
          <span class="small text-muted"> (<?= e(etuDate($c['date_obtention'])) ?>)</span></div>
        <div><?= etuFormSupprimer('cert_supprimer', 'id', (string)$c['id']) ?></div>
      </li>
    <?php endforeach; ?>
    <?php if (!$certifications): ?><li class="list-group-item text-muted">Aucune certification.</li><?php endif; ?>
  </ul>
  <form method="post" class="card-body border-top row g-2">
    <?= csrf_field() ?><input type="hidden" name="action" value="cert_ajouter">
    <div class="col-md-5"><input class="form-control" name="intitule" maxlength="150" placeholder="Intitulé *" required></div>
    <div class="col-md-4"><input class="form-control" name="organisme" maxlength="150" placeholder="Organisme (Cisco, Coursera…)"></div>
    <div class="col-md-3"><input class="form-control" type="date" name="date_obtention" title="Date d'obtention"></div>
    <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Ajouter la certification</button></div>
  </form>
</section>

<!-- ===================== Langues ===================== -->
<section class="card mb-4">
  <div class="card-header">Langues (<?= count($langues) ?>/<?= ETU_MAX_LIGNES ?>)</div>
  <ul class="list-group list-group-flush">
    <?php foreach ($langues as $l): ?>
      <li class="list-group-item d-flex justify-content-between gap-3">
        <div><strong><?= e($l['langue']) ?></strong> · <?= e($l['niveau']) ?></div>
        <div><?= etuFormSupprimer('langue_supprimer', 'langue', $l['langue']) ?></div>
      </li>
    <?php endforeach; ?>
    <?php if (!$langues): ?><li class="list-group-item text-muted">Aucune langue renseignée.</li><?php endif; ?>
  </ul>
  <form method="post" class="card-body border-top row g-2">
    <?= csrf_field() ?><input type="hidden" name="action" value="langue_ajouter">
    <div class="col-md-5"><input class="form-control" name="langue" maxlength="50" placeholder="Langue * (Français, Anglais…)" required></div>
    <div class="col-md-4">
      <select class="form-select" name="niveau" required>
        <?php foreach (ETU_NIVEAUX_LANGUE as $n): ?><option value="<?= e($n) ?>"><?= e($n) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit">Ajouter</button></div>
  </form>
</section>
<script src="<?= e(BASE_URL) ?>/assets/js/confirm.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
