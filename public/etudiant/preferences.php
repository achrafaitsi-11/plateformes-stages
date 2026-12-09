<?php
/**
 * T65 (M4) : préférences de stage. Ces champs alimentent le score de matching (M5) :
 * domaine, type, mode, durée, rémunération minimale, villes acceptées et disponibilité.
 * Tous les champs sont facultatifs : vide = « indifférent ».
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

$s = $pdo->prepare('SELECT pref_domaine_id, pref_type, pref_mode, pref_duree_min, pref_duree_max,
                           pref_remuneration, pref_villes, disponibilite FROM etudiants WHERE id = ?');
$s->execute([$etudiantId]);
$etu = exigerTrouve($s->fetch(), 'Profil étudiant introuvable.');
$categories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();

$erreurs = [];
$form = [
    'pref_domaine_id'   => $etu['pref_domaine_id'],
    'pref_type'         => $etu['pref_type'],
    'pref_mode'         => $etu['pref_mode'],
    'pref_duree_min'    => $etu['pref_duree_min'],
    'pref_duree_max'    => $etu['pref_duree_max'],
    'pref_remuneration' => $etu['pref_remuneration'],
    'villes'            => implode(', ', json_decode((string)$etu['pref_villes'], true) ?: []),
    'disponibilite'     => $etu['disponibilite'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $domaine = postEntier('pref_domaine_id');
    $type = postTexte('pref_type', 20);
    $mode = postTexte('pref_mode', 20);
    $dureeMin = postEntier('pref_duree_min');
    $dureeMax = postEntier('pref_duree_max');
    $remun = postTexte('pref_remuneration', 10);
    $villesTxt = postTexte('villes', 300);
    $dispo = postTexte('disponibilite', 10);
    $form = [
        'pref_domaine_id' => $domaine, 'pref_type' => $type, 'pref_mode' => $mode, 'pref_duree_min' => $dureeMin,
        'pref_duree_max' => $dureeMax, 'pref_remuneration' => $remun, 'villes' => $villesTxt, 'disponibilite' => $dispo,
    ];

    if ($domaine !== null) {
        $q = $pdo->prepare('SELECT 1 FROM categories WHERE id = ?');
        $q->execute([$domaine]);
        if (!$q->fetchColumn()) {
            $erreurs[] = 'Domaine inconnu.';
        }
    }
    if ($type !== '' && !isset(ETU_TYPES_STAGE[$type])) {
        $erreurs[] = 'Type de stage invalide.';
    }
    if ($mode !== '' && !isset(ETU_MODES[$mode])) {
        $erreurs[] = 'Mode invalide.';
    }
    foreach (['Durée minimale' => $dureeMin, 'Durée maximale' => $dureeMax] as $lib => $v) {
        if ($v !== null && ($v < 1 || $v > 52)) {
            $erreurs[] = "$lib : entre 1 et 52 semaines.";
        }
    }
    if ($dureeMin !== null && $dureeMax !== null && $dureeMin > $dureeMax) {
        $erreurs[] = 'La durée minimale dépasse la durée maximale.';
    }
    if ($remun !== '' && (!is_numeric($remun) || (float)$remun < 0 || (float)$remun > 100000)) {
        $erreurs[] = 'Rémunération minimale invalide.';
    }
    if ($dispo !== '' && !dateValide($dispo)) {
        $erreurs[] = 'Date de disponibilité invalide.';
    }

    // Villes : texte « Casablanca, Rabat » -> tableau JSON (10 villes max, sans doublon)
    $villes = [];
    foreach (explode(',', $villesTxt) as $v) {
        $v = mb_substr(trim($v), 0, 80);
        if ($v !== '' && !in_array($v, $villes, true)) {
            $villes[] = $v;
        }
    }
    $villes = array_slice($villes, 0, 10);

    if (!$erreurs) {
        $pdo->prepare('UPDATE etudiants SET pref_domaine_id = ?, pref_type = ?, pref_mode = ?, pref_duree_min = ?,
                              pref_duree_max = ?, pref_remuneration = ?, pref_villes = ?, disponibilite = ? WHERE id = ?')
            ->execute([
                $domaine, $type ?: null, $mode ?: null, $dureeMin, $dureeMax,
                $remun === '' ? null : (float)$remun,
                $villes ? json_encode($villes, JSON_UNESCAPED_UNICODE) : null,
                $dispo ?: null, $etudiantId,
            ]);
        flash('success', 'Préférences enregistrées.');
        redirect('/etudiant/preferences.php');
    }
}

$v = fn(string $cle) => e((string)($form[$cle] ?? ''));
$pageTitle = 'Préférences de stage';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-3">Mon profil</h1>
<?php etuNavProfil('preferences'); ?>

<?php if ($erreurs): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($erreurs as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="card card-body">
  <?= csrf_field() ?>
  <p class="text-muted">Ces préférences servent à te proposer les offres les plus adaptées. Laisse un champ vide si tu es indifférent.</p>
  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <label class="form-label" for="pref_domaine_id">Domaine souhaité</label>
      <select class="form-select" id="pref_domaine_id" name="pref_domaine_id">
        <option value="">Indifférent</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= (int)$form['pref_domaine_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="pref_type">Type de stage</label>
      <select class="form-select" id="pref_type" name="pref_type">
        <option value="">Indifférent</option>
        <?php foreach (ETU_TYPES_STAGE as $cle => $lib): ?>
          <option value="<?= e($cle) ?>" <?= $form['pref_type'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="pref_mode">Mode</label>
      <select class="form-select" id="pref_mode" name="pref_mode">
        <option value="">Indifférent</option>
        <?php foreach (ETU_MODES as $cle => $lib): ?>
          <option value="<?= e($cle) ?>" <?= $form['pref_mode'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label" for="pref_duree_min">Durée minimale (semaines)</label>
      <input class="form-control" type="number" min="1" max="52" id="pref_duree_min" name="pref_duree_min" value="<?= $v('pref_duree_min') ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label" for="pref_duree_max">Durée maximale (semaines)</label>
      <input class="form-control" type="number" min="1" max="52" id="pref_duree_max" name="pref_duree_max" value="<?= $v('pref_duree_max') ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label" for="pref_remuneration">Rémunération minimale (MAD/mois)</label>
      <input class="form-control" type="number" min="0" step="100" id="pref_remuneration" name="pref_remuneration" value="<?= $v('pref_remuneration') ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label" for="disponibilite">Disponible à partir du</label>
      <input class="form-control" type="date" id="disponibilite" name="disponibilite" value="<?= $v('disponibilite') ?>">
    </div>
    <div class="col-12">
      <label class="form-label" for="villes">Villes acceptées</label>
      <input class="form-control" id="villes" name="villes" maxlength="300" placeholder="Casablanca, Rabat, El Jadida" value="<?= $v('villes') ?>">
      <div class="form-text">Sépare les villes par des virgules (10 maximum).</div>
    </div>
  </div>
  <div><button class="btn btn-primary" type="submit">Enregistrer</button></div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
