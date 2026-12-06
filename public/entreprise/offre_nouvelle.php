<?php
declare(strict_types=1);
require __DIR__ . '/../../includes/bootstrap.php';

$entreprise = exigerEntrepriseConnectee();
$entrepriseId = (int)$entreprise['id'];
$estValidee = $entreprise['statut_validation'] === 'validee';
$pdo = getPdo();

// Mode édition si ?id=X
$editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$offre = null;
$compSelectionnees = []; // [competence_id => obligatoire(0|1)]

if ($editId !== null) {
    $stmt = $pdo->prepare('SELECT * FROM offres WHERE id = ?');
    $stmt->execute([$editId]);
    $offre = exigerTrouve($stmt->fetch(), 'Offre introuvable.');
    autoriser((int)$offre['entreprise_id'] === $entrepriseId);

    $sc = $pdo->prepare('SELECT competence_id, obligatoire FROM offre_competences WHERE offre_id = ?');
    $sc->execute([$editId]);
    foreach ($sc->fetchAll() as $row) {
        $compSelectionnees[(int)$row['competence_id']] = (int)$row['obligatoire'];
    }
}

// Référentiels
$categories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
$competences = $pdo->query('SELECT id, nom, categorie FROM competences ORDER BY categorie, nom')->fetchAll();

// Durée max depuis parametres
$dureeMax = (int)($pdo->query("SELECT valeur FROM parametres WHERE cle = 'duree_max_stage_semaines'")->fetchColumn() ?: 26);

$avantagesDispos = ['Transport', 'Repas', 'Hébergement', 'Possibilité d\'embauche'];
$niveauxDispos = ['1ere annee', '2eme annee', '3eme annee', 'Master', 'Licence'];
$documentsDispos = ['CV', 'Lettre de motivation', 'Relevé de notes', 'Portfolio'];
$languesDispos = ['Français', 'Anglais', 'Arabe', 'Espagnol', 'Allemand'];

$decoderJson = static function (?string $json): array {
    if (!$json) {
        return [];
    }
    $d = json_decode($json, true);
    return is_array($d) ? $d : [];
};

$valeurs = [
    'titre'              => $offre['titre'] ?? '',
    'categorie_id'       => $offre['categorie_id'] ?? '',
    'type_stage'         => $offre['type_stage'] ?? 'fin_etudes',
    'description'        => $offre['description'] ?? '',
    'objectifs'          => $offre['objectifs'] ?? '',
    'duree_semaines'     => $offre['duree_semaines'] ?? '',
    'date_debut'         => $offre['date_debut'] ?? '',
    'date_fin'           => $offre['date_fin'] ?? '',
    'date_limite'        => $offre['date_limite'] ?? '',
    'nb_postes'          => $offre['nb_postes'] ?? 1,
    'mode'               => $offre['mode'] ?? 'presentiel',
    'ville'              => $offre['ville'] ?? ($entreprise['ville'] ?? ''),
    'adresse'            => $offre['adresse'] ?? ($entreprise['adresse'] ?? ''),
    'remunere'           => (int)($offre['remunere'] ?? 0),
    'montant'            => $offre['montant'] ?? '',
    'avantages'          => $decoderJson($offre['avantages'] ?? null),
    'filieres_visees'    => $decoderJson($offre['filieres_visees'] ?? null),
    'niveaux_vises'      => $decoderJson($offre['niveaux_vises'] ?? null),
    'langues_exigees'    => $decoderJson($offre['langues_exigees'] ?? null),
    'documents_demandes' => $offre ? $decoderJson($offre['documents_demandes'] ?? null) : ['CV', 'Lettre de motivation'],
];

$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = postTexte('action', 20);
    $statutCible = $action === 'publier' ? 'publiee' : 'brouillon';

    if ($statutCible === 'publiee' && !$estValidee) {
        $erreurs[] = 'Votre entreprise doit être validée par un administrateur avant de publier une offre. Vous pouvez l\'enregistrer en brouillon.';
    }

    $titre = postTexte('titre', 200);
    $categorieId = postEntier('categorie_id');
    $typeStage = postTexte('type_stage', 20);
    $description = postTexte('description', 10000);
    $objectifs = postTexte('objectifs', 5000);

    $dureeSemaines = postEntier('duree_semaines');
    $dateDebut = postTexte('date_debut', 10);
    $dateFin = postTexte('date_fin', 10);
    $dateLimite = postTexte('date_limite', 10);
    $nbPostes = postEntier('nb_postes') ?? 1;

    $mode = postTexte('mode', 20);
    $ville = postTexte('ville', 80);
    $adresse = postTexte('adresse', 255);
    $remunere = isset($_POST['remunere']) ? 1 : 0;
    $montantBrut = str_replace(',', '.', postTexte('montant', 20));
    $montant = ($remunere === 1 && $montantBrut !== '') ? filter_var($montantBrut, FILTER_VALIDATE_FLOAT) : null;

    $filtrerListe = static function (string $cle, array $autorises): array {
        $raw = $_POST[$cle] ?? [];
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_intersect($autorises, array_map('strval', $raw)));
    };

    $codesFilieres = array_map(static fn(array $f): string => (string)$f['code'], $filieres);
    $avantages = $filtrerListe('avantages', $avantagesDispos);
    $filieresVisees = $filtrerListe('filieres_visees', $codesFilieres);
    $niveauxVises = $filtrerListe('niveaux_vises', $niveauxDispos);
    $languesExigees = $filtrerListe('langues_exigees', $languesDispos);
    $documentsDemandes = $filtrerListe('documents_demandes', $documentsDispos);

    // Compétences sélectionnées : comp_niveau[id] = '' | 'obligatoire' | 'souhaitee'
    $compPost = $_POST['comp_niveau'] ?? [];
    $compSelectionnees = [];
    if (is_array($compPost)) {
        $idsValides = array_flip(array_map(static fn(array $c): int => (int)$c['id'], $competences));
        foreach ($compPost as $cid => $niv) {
            $cidInt = filter_var($cid, FILTER_VALIDATE_INT);
            if ($cidInt !== false && isset($idsValides[$cidInt]) && in_array($niv, ['obligatoire', 'souhaitee'], true)) {
                $compSelectionnees[$cidInt] = $niv === 'obligatoire' ? 1 : 0;
            }
        }
    }

    // Validations
    if ($titre === '') {
        $erreurs[] = 'Le titre du stage est obligatoire.';
    }
    if (!array_key_exists($typeStage, TYPES_STAGE)) {
        $erreurs[] = 'Type de stage invalide.';
    }
    if ($description === '') {
        $erreurs[] = 'La description des missions est obligatoire.';
    }
    if (!array_key_exists($mode, MODES_STAGE)) {
        $erreurs[] = 'Mode de stage invalide.';
    }
    if ($dureeSemaines !== null && ($dureeSemaines < 1 || $dureeSemaines > $dureeMax)) {
        $erreurs[] = 'La durée doit être comprise entre 1 et ' . $dureeMax . ' semaines.';
    }
    if ($nbPostes < 1 || $nbPostes > 100) {
        $erreurs[] = 'Le nombre de postes doit être compris entre 1 et 100.';
    }
    if ($dateDebut !== '' && !dateValide($dateDebut)) {
        $erreurs[] = 'Date de début invalide.';
    }
    if ($dateFin !== '' && !dateValide($dateFin)) {
        $erreurs[] = 'Date de fin invalide.';
    }
    if ($dateLimite !== '' && !dateValide($dateLimite)) {
        $erreurs[] = 'Date limite de candidature invalide.';
    }
    if ($dateDebut !== '' && $dateFin !== '' && $dateFin < $dateDebut) {
        $erreurs[] = 'La date de fin doit être postérieure à la date de début.';
    }
    if ($remunere === 1 && $montantBrut !== '' && ($montant === false || $montant < 0)) {
        $erreurs[] = 'Le montant de rémunération est invalide.';
    }
    if ($statutCible === 'publiee' && $dateLimite !== '' && $dateLimite < date('Y-m-d')) {
        $erreurs[] = 'La date limite de candidature ne peut pas être dans le passé pour publier l\'offre.';
    }

    if (!$erreurs) {
        $pdo->beginTransaction();
        try {
            $params = [
                $titre,
                $categorieId ?: null,
                $typeStage,
                $description,
                $objectifs ?: null,
                $dureeSemaines ?: null,
                $dateDebut ?: null,
                $dateFin ?: null,
                $dateLimite ?: null,
                $nbPostes,
                $mode,
                $ville ?: null,
                $adresse ?: null,
                $remunere,
                $montant !== false ? $montant : null,
                json_encode($avantages, JSON_UNESCAPED_UNICODE),
                json_encode($filieresVisees, JSON_UNESCAPED_UNICODE),
                json_encode($niveauxVises, JSON_UNESCAPED_UNICODE),
                json_encode($languesExigees, JSON_UNESCAPED_UNICODE),
                json_encode($documentsDemandes, JSON_UNESCAPED_UNICODE),
                $statutCible,
            ];

            if ($editId !== null) {
                $params[] = $editId;
                $params[] = $entrepriseId;
                $pdo->prepare(
                    'UPDATE offres
                     SET titre = ?, categorie_id = ?, type_stage = ?, description = ?, objectifs = ?,
                         duree_semaines = ?, date_debut = ?, date_fin = ?, date_limite = ?, nb_postes = ?,
                         mode = ?, ville = ?, adresse = ?, remunere = ?, montant = ?,
                         avantages = ?, filieres_visees = ?, niveaux_vises = ?, langues_exigees = ?,
                         documents_demandes = ?, statut = ?
                     WHERE id = ? AND entreprise_id = ?'
                )->execute($params);
                $offreId = $editId;
            } else {
                array_unshift($params, $entrepriseId);
                $pdo->prepare(
                    'INSERT INTO offres (
                        entreprise_id, titre, categorie_id, type_stage, description, objectifs,
                        duree_semaines, date_debut, date_fin, date_limite, nb_postes,
                        mode, ville, adresse, remunere, montant,
                        avantages, filieres_visees, niveaux_vises, langues_exigees, documents_demandes, statut
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute($params);
                $offreId = (int)$pdo->lastInsertId();
            }

            // Synchroniser offre_competences
            $pdo->prepare('DELETE FROM offre_competences WHERE offre_id = ?')->execute([$offreId]);
            if ($compSelectionnees) {
                $insComp = $pdo->prepare('INSERT INTO offre_competences (offre_id, competence_id, obligatoire) VALUES (?, ?, ?)');
                foreach ($compSelectionnees as $cid => $oblig) {
                    $insComp->execute([$offreId, $cid, $oblig]);
                }
            }

            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }

        journaliser($editId ? 'offre_modifiee' : 'offre_creee', 'offre #' . $offreId . ' (' . $statutCible . ')');
        flash('success', $statutCible === 'publiee' ? 'Offre publiée avec succès.' : 'Brouillon enregistré.');
        redirect('/entreprise/offres.php');
    }

    $valeurs = [
        'titre'              => $titre,
        'categorie_id'       => $categorieId ?? '',
        'type_stage'         => $typeStage,
        'description'        => $description,
        'objectifs'          => $objectifs,
        'duree_semaines'     => $dureeSemaines ?? '',
        'date_debut'         => $dateDebut,
        'date_fin'           => $dateFin,
        'date_limite'        => $dateLimite,
        'nb_postes'          => $nbPostes,
        'mode'               => $mode,
        'ville'              => $ville,
        'adresse'            => $adresse,
        'remunere'           => $remunere,
        'montant'            => $montantBrut,
        'avantages'          => $avantages,
        'filieres_visees'    => $filieresVisees,
        'niveaux_vises'      => $niveauxVises,
        'langues_exigees'    => $languesExigees,
        'documents_demandes' => $documentsDemandes,
    ];
}

$pageTitle = $editId ? 'Modifier l\'offre' : 'Publier une offre';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0"><?= e($pageTitle) ?></h1>
  <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/entreprise/offres.php">Retour à mes offres</a>
</div>

<?php if (!$estValidee): ?>
  <div class="alert alert-warning">
    Votre compte entreprise n'est pas encore validé : vous pouvez enregistrer cette offre en <strong>brouillon</strong>, la publication sera activée après validation.
  </div>
<?php endif; ?>

<?php if ($erreurs): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($erreurs as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" class="d-flex flex-column gap-4">
  <?= csrf_field() ?>

  <!-- Section 1 : Informations générales -->
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">1. Informations générales</h2></div>
    <div class="card-body row g-3">
      <div class="col-md-12">
        <label class="form-label" for="titre">Titre du stage *</label>
        <input class="form-control" id="titre" name="titre" required maxlength="200" placeholder="Ex. Stage PFE : Développeur Web PHP/MySQL" value="<?= e((string)$valeurs['titre']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="categorie_id">Domaine / catégorie</label>
        <select class="form-select" id="categorie_id" name="categorie_id">
          <option value="">-- Choisir un domaine --</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>"<?= (string)$valeurs['categorie_id'] === (string)$cat['id'] ? ' selected' : '' ?>><?= e($cat['nom']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="type_stage">Type de stage *</label>
        <select class="form-select" id="type_stage" name="type_stage" required>
          <?php foreach (TYPES_STAGE as $code => $lib): ?>
            <option value="<?= e($code) ?>"<?= $valeurs['type_stage'] === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label" for="description">Description des missions *</label>
        <textarea class="form-control" id="description" name="description" rows="4" required maxlength="10000"><?= e((string)$valeurs['description']) ?></textarea>
      </div>
      <div class="col-12">
        <label class="form-label" for="objectifs">Objectifs pédagogiques</label>
        <textarea class="form-control" id="objectifs" name="objectifs" rows="3" maxlength="5000"><?= e((string)$valeurs['objectifs']) ?></textarea>
      </div>
    </div>
  </div>

  <!-- Section 2 : Durée et dates -->
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">2. Durée et dates</h2></div>
    <div class="card-body row g-3">
      <div class="col-md-3">
        <label class="form-label" for="duree_semaines">Durée (semaines)</label>
        <input class="form-control" id="duree_semaines" name="duree_semaines" type="number" min="1" max="<?= $dureeMax ?>" value="<?= e((string)$valeurs['duree_semaines']) ?>">
        <div class="form-text">Maximum : <?= $dureeMax ?> semaines</div>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="date_debut">Date de début</label>
        <input class="form-control" id="date_debut" name="date_debut" type="date" value="<?= e((string)$valeurs['date_debut']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="date_fin">Date de fin</label>
        <input class="form-control" id="date_fin" name="date_fin" type="date" value="<?= e((string)$valeurs['date_fin']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="date_limite">Date limite de candidature</label>
        <input class="form-control" id="date_limite" name="date_limite" type="date" value="<?= e((string)$valeurs['date_limite']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="nb_postes">Nombre de postes *</label>
        <input class="form-control" id="nb_postes" name="nb_postes" type="number" min="1" max="100" required value="<?= (int)$valeurs['nb_postes'] ?>">
      </div>
    </div>
  </div>

  <!-- Section 3 : Conditions -->
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">3. Conditions</h2></div>
    <div class="card-body row g-3">
      <div class="col-md-4">
        <label class="form-label" for="mode">Mode *</label>
        <select class="form-select" id="mode" name="mode" required>
          <?php foreach (MODES_STAGE as $code => $lib): ?>
            <option value="<?= e($code) ?>"<?= $valeurs['mode'] === $code ? ' selected' : '' ?>><?= e($lib) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="ville">Ville</label>
        <input class="form-control" id="ville" name="ville" maxlength="80" value="<?= e((string)$valeurs['ville']) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="adresse">Adresse</label>
        <input class="form-control" id="adresse" name="adresse" maxlength="255" value="<?= e((string)$valeurs['adresse']) ?>">
      </div>
      <div class="col-md-4 d-flex align-items-center">
        <div class="form-check mt-3">
          <input class="form-check-input" id="remunere" name="remunere" type="checkbox" value="1"<?= $valeurs['remunere'] ? ' checked' : '' ?>>
          <label class="form-check-label" for="remunere">Stage rémunéré</label>
        </div>
      </div>
      <div class="col-md-4" id="montant-wrap">
        <label class="form-label" for="montant">Montant mensuel (MAD, optionnel)</label>
        <input class="form-control" id="montant" name="montant" type="number" step="0.01" min="0" value="<?= e((string)$valeurs['montant']) ?>">
      </div>
      <div class="col-12">
        <label class="form-label d-block">Avantages</label>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($avantagesDispos as $i => $av): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="av_<?= $i ?>" name="avantages[]" value="<?= e($av) ?>"<?= in_array($av, $valeurs['avantages'], true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="av_<?= $i ?>"><?= e($av) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Section 4 : Profil recherché -->
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white"><h2 class="h5 mb-0">4. Profil recherché</h2></div>
    <div class="card-body row g-3">
      <div class="col-md-6">
        <label class="form-label d-block">Filière(s) visée(s)</label>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($filieres as $f): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="fil_<?= (int)$f['id'] ?>" name="filieres_visees[]" value="<?= e($f['code']) ?>"<?= in_array($f['code'], $valeurs['filieres_visees'], true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="fil_<?= (int)$f['id'] ?>"><?= e($f['code'] . ' — ' . $f['nom']) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="col-md-6">
        <label class="form-label d-block">Niveau(x) d'études requis</label>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($niveauxDispos as $i => $niv): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="niv_<?= $i ?>" name="niveaux_vises[]" value="<?= e($niv) ?>"<?= in_array($niv, $valeurs['niveaux_vises'], true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="niv_<?= $i ?>"><?= e($niv) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="col-md-6">
        <label class="form-label d-block">Langues exigées</label>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($languesDispos as $i => $lg): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="lg_<?= $i ?>" name="langues_exigees[]" value="<?= e($lg) ?>"<?= in_array($lg, $valeurs['langues_exigees'], true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="lg_<?= $i ?>"><?= e($lg) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="col-md-6">
        <label class="form-label d-block">Documents demandés</label>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($documentsDispos as $i => $doc): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="doc_<?= $i ?>" name="documents_demandes[]" value="<?= e($doc) ?>"<?= in_array($doc, $valeurs['documents_demandes'], true) ? ' checked' : '' ?>>
              <label class="form-check-label" for="doc_<?= $i ?>"><?= e($doc) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="col-12">
        <label class="form-label">Compétences techniques requises</label>
        <?php if (!$competences): ?>
          <div class="alert alert-light border small mb-0">
            Le référentiel des compétences n'est pas encore alimenté (en attente de <code>seed_referentiels.sql</code> de M5). Dès qu'il sera importé, les compétences apparaîtront ici automatiquement.
          </div>
        <?php else: ?>
          <div class="row g-2">
            <?php foreach ($competences as $c):
              $cid = (int)$c['id'];
              $etat = array_key_exists($cid, $compSelectionnees) ? ($compSelectionnees[$cid] === 1 ? 'obligatoire' : 'souhaitee') : '';
            ?>
              <div class="col-sm-6 col-md-4">
                <div class="input-group input-group-sm">
                  <span class="input-group-text flex-grow-1 text-truncate" title="<?= e($c['nom']) ?>"><?= e($c['nom']) ?></span>
                  <select class="form-select" name="comp_niveau[<?= $cid ?>]">
                    <option value="">—</option>
                    <option value="obligatoire"<?= $etat === 'obligatoire' ? ' selected' : '' ?>>Obligatoire</option>
                    <option value="souhaitee"<?= $etat === 'souhaitee' ? ' selected' : '' ?>>Souhaitée</option>
                  </select>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Aperçu dynamique (Section 5) -->
  <div id="zone-apercu-offre" class="card border-primary d-none">
    <div class="card-header bg-primary text-white">Aperçu de l'offre</div>
    <div class="card-body">
      <h3 class="h5 mb-1" id="apercu-titre"></h3>
      <p class="text-muted small mb-3" id="apercu-meta"></p>
      <h6>Missions</h6>
      <p class="texte-prewrap" id="apercu-description"></p>
      <h6>Objectifs pédagogiques</h6>
      <p class="texte-prewrap mb-0" id="apercu-objectifs"></p>
    </div>
  </div>

  <!-- Section 5 : Actions -->
  <div class="card border-0 shadow-sm">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
      <button class="btn btn-outline-info" type="button" id="btn-apercu-offre">Aperçu</button>
      <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary" type="submit" name="action" value="brouillon">Enregistrer en brouillon</button>
        <button class="btn btn-primary" type="submit" name="action" value="publier"<?= !$estValidee ? ' disabled' : '' ?>>Publier l'offre</button>
      </div>
    </div>
  </div>
</form>

<script src="<?= e(BASE_URL) ?>/assets/js/entreprise.js"></script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
