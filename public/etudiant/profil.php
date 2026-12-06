<?php
/**
 * T30 (M4) : profil étudiant, identité et formation.
 * Le CNE n'est pas modifiable ici (il identifie l'étudiant). Le CV est géré dans cv.php.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

const NIVEAUX_ETUDES = ['1ere annee', '2eme annee', '3eme annee', '4eme annee', '5eme annee'];

$stmt = $pdo->prepare('SELECT * FROM etudiants WHERE id = ?');
$stmt->execute([$etudiantId]);
$etu = exigerTrouve($stmt->fetch(), 'Profil étudiant introuvable.');

$etablissements = $pdo->query('SELECT id, nom FROM etablissements ORDER BY nom')->fetchAll();
$filieres = $pdo->query('SELECT id, etablissement_id, code, nom FROM filieres ORDER BY nom')->fetchAll();

/**
 * Valide un lien saisi (GitHub, LinkedIn, portfolio).
 * Règle : https obligatoire (http refusé) et un nom de domaine avec un point (ex. github.com).
 * Retourne '' si le champ est vide, le lien si valide, null si invalide.
 */
function urlOuVide(string $v): ?string
{
    if ($v === '') {
        return '';
    }
    $scheme = strtolower((string)parse_url($v, PHP_URL_SCHEME));
    $hote   = (string)parse_url($v, PHP_URL_HOST);
    if ($scheme !== 'https' || !str_contains($hote, '.') || filter_var($v, FILTER_VALIDATE_URL) === false) {
        return null;
    }
    return $v;
}

$erreurs = [];
$form = $etu; // valeurs affichées : celles de la base, ou celles saisies en cas d'erreur

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $form = array_merge($etu, [
        'nom'                 => postTexte('nom', 80),
        'prenom'              => postTexte('prenom', 80),
        'telephone'           => postTexte('telephone', 20),
        'ville'               => postTexte('ville', 80),
        'date_naissance'      => postTexte('date_naissance', 10),
        'etablissement_id'    => postEntier('etablissement_id'),
        'filiere_id'          => postEntier('filiere_id'),
        'niveau'              => postTexte('niveau', 30),
        'annee_universitaire' => postTexte('annee_universitaire', 9),
        'bio'                 => postTexte('bio', 1000),
        'github'              => postTexte('github', 255),
        'linkedin'            => postTexte('linkedin', 255),
        'portfolio'           => postTexte('portfolio', 255),
    ]);

    $nomValide = fn(string $s) => preg_match("/^[\p{L}][\p{L}\s'\-]*$/u", $s) === 1;
    if ($form['nom'] === '' || !$nomValide($form['nom'])) {
        $erreurs[] = 'Le nom est obligatoire (lettres uniquement).';
    }
    if ($form['prenom'] === '' || !$nomValide($form['prenom'])) {
        $erreurs[] = 'Le prénom est obligatoire (lettres uniquement).';
    }
    if ($form['telephone'] !== '' && !telephoneValide($form['telephone'])) {
        $erreurs[] = 'Téléphone invalide (ex. 0612345678 ou +212612345678).';
    }
    if ($form['date_naissance'] !== '' && (!dateValide($form['date_naissance']) || $form['date_naissance'] > date('Y-m-d'))) {
        $erreurs[] = 'Date de naissance invalide.';
    }

    // Établissement et filière : doivent exister, et la filière doit appartenir à l'établissement choisi.
    if ($form['etablissement_id'] !== null) {
        $q = $pdo->prepare('SELECT 1 FROM etablissements WHERE id = ?');
        $q->execute([$form['etablissement_id']]);
        if (!$q->fetchColumn()) {
            $erreurs[] = 'Établissement inconnu.';
        }
    }
    if ($form['filiere_id'] !== null) {
        $q = $pdo->prepare('SELECT etablissement_id FROM filieres WHERE id = ?');
        $q->execute([$form['filiere_id']]);
        $etabFiliere = $q->fetchColumn();
        if ($etabFiliere === false || (int)$etabFiliere !== (int)$form['etablissement_id']) {
            $erreurs[] = "La filière choisie n'appartient pas à cet établissement.";
        }
    }

    if ($form['niveau'] !== '' && !in_array($form['niveau'], NIVEAUX_ETUDES, true) && $form['niveau'] !== (string)$etu['niveau']) {
        $erreurs[] = "Niveau d'études invalide.";
    }
    if ($form['annee_universitaire'] !== '') {
        $ok = preg_match('/^(\d{4})-(\d{4})$/', $form['annee_universitaire'], $m) === 1 && (int)$m[2] === (int)$m[1] + 1;
        if (!$ok) {
            $erreurs[] = "Année universitaire invalide (format 2026-2027).";
        }
    }
    foreach (['github' => 'GitHub', 'linkedin' => 'LinkedIn', 'portfolio' => 'Portfolio'] as $cle => $libelle) {
        if (urlOuVide($form[$cle]) === null) {
            $erreurs[] = "Lien $libelle invalide (il doit commencer par https://).";
        }
    }

    if (!$erreurs) {
        $vide = fn($v) => ($v === '' || $v === null) ? null : $v;
        $upd = $pdo->prepare(
            'UPDATE etudiants SET nom = ?, prenom = ?, telephone = ?, ville = ?, date_naissance = ?,
                    etablissement_id = ?, filiere_id = ?, niveau = ?, annee_universitaire = ?,
                    bio = ?, github = ?, linkedin = ?, portfolio = ?
             WHERE id = ?'
        );
        $upd->execute([
            $form['nom'], $form['prenom'], $vide($form['telephone']), $vide($form['ville']), $vide($form['date_naissance']),
            $form['etablissement_id'], $form['filiere_id'], $vide($form['niveau']), $vide($form['annee_universitaire']),
            $vide($form['bio']), $vide($form['github']), $vide($form['linkedin']), $vide($form['portfolio']),
            $etudiantId,
        ]);
        flash('success', 'Profil enregistré.');
        redirect('/etudiant/profil.php');
    }
}

$pageTitle = 'Mon profil';
require __DIR__ . '/../../includes/header.php';
$val = fn(string $cle) => e((string)($form[$cle] ?? ''));
?>
<h1 class="h3 mb-3">Mon profil</h1>
<?php etuNavProfil('profil'); ?>
<?php $completude = etuCompletude($pdo, (int)$etudiantId); ?>
<div class="card card-body mb-4">
  <div class="fw-semibold mb-2">Profil complété à <?= (int)$completude['pourcent'] ?> %</div>
  <?= etuBarreProgression((int)$completude['pourcent']) ?>
  <?php if ($completude['manquants']): ?>
    <div class="small mt-2 text-muted">À compléter :
      <?php foreach ($completude['manquants'] as $i => [$lib, $lien]): ?>
        <?= $i > 0 ? ' · ' : '' ?><a href="<?= e(BASE_URL . $lien) ?>"><?= e($lib) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($erreurs): ?>
  <div class="alert alert-danger">
    <ul class="mb-0"><?php foreach ($erreurs as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" class="card card-body mb-4">
  <?= csrf_field() ?>
  <h2 class="h5">Identité</h2>
  <div class="row g-3 mb-3">
    <div class="col-md-6">
      <label class="form-label" for="prenom">Prénom *</label>
      <input class="form-control" id="prenom" name="prenom" maxlength="80" required value="<?= $val('prenom') ?>">
    </div>
    <div class="col-md-6">
      <label class="form-label" for="nom">Nom *</label>
      <input class="form-control" id="nom" name="nom" maxlength="80" required value="<?= $val('nom') ?>">
    </div>
    <div class="col-md-6">
      <label class="form-label" for="email">Email</label>
      <input class="form-control" id="email" value="<?= e($user['email']) ?>" disabled>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="cne">CNE / numéro d'étudiant</label>
      <input class="form-control" id="cne" value="<?= e($etu['cne']) ?>" disabled>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="telephone">Téléphone</label>
      <input class="form-control" id="telephone" name="telephone" maxlength="20" placeholder="0612345678" value="<?= $val('telephone') ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="ville">Ville</label>
      <input class="form-control" id="ville" name="ville" maxlength="80" value="<?= $val('ville') ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="date_naissance">Date de naissance</label>
      <input class="form-control" type="date" id="date_naissance" name="date_naissance" value="<?= $val('date_naissance') ?>">
    </div>
  </div>

  <h2 class="h5">Formation</h2>
  <div class="row g-3 mb-3">
    <div class="col-md-6">
      <label class="form-label" for="etablissement_id">Établissement</label>
      <select class="form-select" id="etablissement_id" name="etablissement_id">
        <option value="">-- Choisir --</option>
        <?php foreach ($etablissements as $et): ?>
          <option value="<?= (int)$et['id'] ?>" <?= (int)($form['etablissement_id'] ?? 0) === (int)$et['id'] ? 'selected' : '' ?>><?= e($et['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="filiere_id">Filière</label>
      <select class="form-select" id="filiere_id" name="filiere_id">
        <option value="">-- Choisir --</option>
        <?php foreach ($etablissements as $et): ?>
          <optgroup label="<?= e($et['nom']) ?>">
            <?php foreach ($filieres as $f): if ((int)$f['etablissement_id'] !== (int)$et['id']) { continue; } ?>
              <option value="<?= (int)$f['id'] ?>" <?= (int)($form['filiere_id'] ?? 0) === (int)$f['id'] ? 'selected' : '' ?>><?= e($f['code'] . ' : ' . $f['nom']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
      <div class="form-text">La filière doit appartenir à l'établissement choisi.</div>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="niveau">Niveau d'études</label>
      <select class="form-select" id="niveau" name="niveau">
        <option value="">-- Choisir --</option>
        <?php
        $niveaux = NIVEAUX_ETUDES;
        if (!empty($form['niveau']) && !in_array($form['niveau'], $niveaux, true)) {
            $niveaux[] = $form['niveau']; // conserve une ancienne valeur déjà en base
        }
        foreach ($niveaux as $n): ?>
          <option value="<?= e($n) ?>" <?= ($form['niveau'] ?? '') === $n ? 'selected' : '' ?>><?= e($n) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="annee_universitaire">Année universitaire</label>
      <input class="form-control" id="annee_universitaire" name="annee_universitaire" maxlength="9" placeholder="2026-2027" value="<?= $val('annee_universitaire') ?>">
    </div>
  </div>

  <h2 class="h5">Présentation et liens</h2>
  <div class="row g-3 mb-3">
    <div class="col-12">
      <label class="form-label" for="bio">À propos de moi</label>
      <textarea class="form-control" id="bio" name="bio" rows="4" maxlength="1000"><?= $val('bio') ?></textarea>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="github">GitHub</label>
      <input class="form-control" id="github" name="github" maxlength="255" placeholder="https://github.com/..." value="<?= $val('github') ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="linkedin">LinkedIn</label>
      <input class="form-control" id="linkedin" name="linkedin" maxlength="255" placeholder="https://www.linkedin.com/in/..." value="<?= $val('linkedin') ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="portfolio">Portfolio</label>
      <input class="form-control" id="portfolio" name="portfolio" maxlength="255" placeholder="https://..." value="<?= $val('portfolio') ?>">
    </div>
  </div>

  <div><button class="btn btn-primary" type="submit">Enregistrer</button></div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
