<?php
declare(strict_types=1);

/**
 * Matching étudiant ↔ offre (M5).
 *
 * Contrat : calculerScore(array $etudiant, array $offre): int (0 à 100)
 * Pondération du cahier des charges :
 *   40 compétences, 15 domaine, 10 niveau, 10 localisation, 10 mode,
 *   5 durée, 5 type, 5 rémunération (total 100).
 *
 * Règle des critères inconnus : un critère qu'on ne peut pas évaluer (préférence vide,
 * offre sans compétences…) est retiré du calcul, et le score est ramené sur 100 avec
 * les critères restants. Il n'y a donc jamais de division par zéro.
 *
 * $etudiant : une ligne de la table etudiants (+ filiere_code, filiere_nom si connus)
 *             + 'competences' => [competence_id => 'debutant'|'intermediaire'|'avance'] (facultatif)
 * $offre    : une ligne de la table offres
 *             + 'competences' => [competence_id => 1 (obligatoire) | 0 (souhaitée)] (facultatif)
 * Si 'competences' manque et que 'id' est présent, la liste est lue en base.
 */

const MATCHING_POIDS = [
    'competences'  => 40,
    'domaine'      => 15,
    'niveau'       => 10,
    'localisation' => 10,
    'mode'         => 10,
    'duree'        => 5,
    'type'         => 5,
    'remuneration' => 5,
];

const MATCHING_LIBELLES = [
    'competences'  => 'Compétences',
    'domaine'      => 'Domaine',
    'niveau'       => 'Niveau d\'études',
    'localisation' => 'Localisation',
    'mode'         => 'Mode de travail',
    'duree'        => 'Durée',
    'type'         => 'Type de stage',
    'remuneration' => 'Rémunération',
];

/** Part d'une compétence possédée selon le niveau déclaré. */
const MATCHING_NIVEAU_COMPETENCE = ['debutant' => 0.6, 'intermediaire' => 0.85, 'avance' => 1.0];

/**
 * Taux de couverture des compétences de l'offre par l'étudiant, entre 0 et 1.
 * Une compétence obligatoire compte double, une compétence possédée au niveau
 * débutant compte à 60 %, intermédiaire à 85 %, avancé à 100 %.
 *
 * @param array<int,int|bool>   $requises   [competence_id => obligatoire]
 * @param array<int,string|null> $possedees [competence_id => niveau]
 * @return float|null null si l'offre ne demande aucune compétence
 */
function tauxCompetences(array $requises, array $possedees): ?float
{
    if (!$requises) {
        return null;
    }
    $total = 0.0;
    $obtenu = 0.0;
    foreach ($requises as $id => $obligatoire) {
        $poids = (int)$obligatoire === 1 ? 2.0 : 1.0;
        $total += $poids;
        if (array_key_exists($id, $possedees)) {
            $obtenu += $poids * (MATCHING_NIVEAU_COMPETENCE[$possedees[$id] ?? ''] ?? 0.6);
        }
    }
    return $obtenu / $total;
}

/**
 * Détail du score, critère par critère : utile pour expliquer le score à l'écran.
 *
 * @return array{score:int, criteres:array<string,array{libelle:string,points:float,max:int,evalue:bool}>,
 *               manquantes:int[], obligatoires_manquantes:int[]}
 */
function detailScore(array $etudiant, array $offre): array
{
    $requises  = matchingCompetencesOffre($offre);
    $possedees = matchingCompetencesEtudiant($etudiant);

    // Chaque critère renvoie une fraction (0 à 1) ou null s'il n'est pas évaluable.
    $fractions = [];

    $fractions['competences'] = tauxCompetences($requises, $possedees);

    // Domaine : catégorie préférée, sinon filière de l'étudiant parmi les filières visées.
    $prefDomaine = $etudiant['pref_domaine_id'] ?? null;
    $filieresVisees = matchingListe($offre['filieres_visees'] ?? null);
    if ($prefDomaine !== null && $prefDomaine !== '' && ($offre['categorie_id'] ?? null) !== null) {
        $fractions['domaine'] = (int)$prefDomaine === (int)$offre['categorie_id'] ? 1.0 : 0.0;
    } elseif ($filieresVisees && (($etudiant['filiere_code'] ?? '') !== '' || ($etudiant['filiere_nom'] ?? '') !== '')) {
        $fractions['domaine'] = (matchingDans($etudiant['filiere_code'] ?? null, $filieresVisees)
            || matchingDans($etudiant['filiere_nom'] ?? null, $filieresVisees)) ? 1.0 : 0.0;
    } else {
        $fractions['domaine'] = null;
    }

    // Niveau : une offre sans niveau visé est ouverte à tous.
    $niveaux = matchingListe($offre['niveaux_vises'] ?? null);
    if (!$niveaux) {
        $fractions['niveau'] = 1.0;
    } elseif (($etudiant['niveau'] ?? '') !== '') {
        $fractions['niveau'] = matchingDans($etudiant['niveau'], $niveaux) ? 1.0 : 0.0;
    } else {
        $fractions['niveau'] = null;
    }

    // Localisation : le télétravail convient partout ; sinon villes souhaitées, puis ville de l'étudiant.
    $villeOffre = trim((string)($offre['ville'] ?? ''));
    $villes = matchingListe($etudiant['pref_villes'] ?? null);
    if (($offre['mode'] ?? '') === 'distance') {
        $fractions['localisation'] = 1.0;
    } elseif ($villeOffre === '') {
        $fractions['localisation'] = null;
    } elseif ($villes) {
        $fractions['localisation'] = matchingDans($villeOffre, $villes) ? 1.0 : 0.0;
    } elseif (trim((string)($etudiant['ville'] ?? '')) !== '') {
        $fractions['localisation'] = matchingDans($villeOffre, [$etudiant['ville']]) ? 1.0 : 0.0;
    } else {
        $fractions['localisation'] = null;
    }

    // Mode : l'hybride est un compromis acceptable (moitié des points).
    $prefMode = $etudiant['pref_mode'] ?? null;
    if ($prefMode === null || $prefMode === '' || ($offre['mode'] ?? '') === '') {
        $fractions['mode'] = null;
    } elseif ($prefMode === $offre['mode']) {
        $fractions['mode'] = 1.0;
    } else {
        $fractions['mode'] = ($prefMode === 'hybride' || $offre['mode'] === 'hybride') ? 0.5 : 0.0;
    }

    // Durée : dans la fourchette souhaitée.
    $duree = $offre['duree_semaines'] ?? null;
    $min = $etudiant['pref_duree_min'] ?? null;
    $max = $etudiant['pref_duree_max'] ?? null;
    if ($duree === null || $duree === '' || (($min === null || $min === '') && ($max === null || $max === ''))) {
        $fractions['duree'] = null;
    } else {
        $ok = ($min === null || $min === '' || (int)$duree >= (int)$min)
           && ($max === null || $max === '' || (int)$duree <= (int)$max);
        $fractions['duree'] = $ok ? 1.0 : 0.0;
    }

    // Type de stage.
    $prefType = $etudiant['pref_type'] ?? null;
    $fractions['type'] = ($prefType === null || $prefType === '')
        ? null
        : ($prefType === ($offre['type_stage'] ?? null) ? 1.0 : 0.0);

    // Rémunération : montant mensuel minimum souhaité (NULL ou 0 = indifférent).
    $prefRemu = (float)($etudiant['pref_remuneration'] ?? 0);
    if ($prefRemu <= 0) {
        $fractions['remuneration'] = null;
    } else {
        $fractions['remuneration'] = ((int)($offre['remunere'] ?? 0) === 1
            && (float)($offre['montant'] ?? 0) >= $prefRemu) ? 1.0 : 0.0;
    }

    $criteres = [];
    $points = 0.0;
    $maxEvalue = 0;
    foreach (MATCHING_POIDS as $cle => $poids) {
        $f = $fractions[$cle];
        $criteres[$cle] = [
            'libelle' => MATCHING_LIBELLES[$cle],
            'points'  => $f === null ? 0.0 : round($f * $poids, 1),
            'max'     => $poids,
            'evalue'  => $f !== null,
        ];
        if ($f !== null) {
            $points += $f * $poids;
            $maxEvalue += $poids;
        }
    }

    $manquantes = array_values(array_diff(array_keys($requises), array_keys($possedees)));
    $obligatoiresManquantes = array_values(array_filter($manquantes, fn($id) => (int)$requises[$id] === 1));

    return [
        'score'                   => $maxEvalue > 0 ? (int)round(100 * $points / $maxEvalue) : 0,
        'criteres'                => $criteres,
        'manquantes'              => $manquantes,
        'obligatoires_manquantes' => $obligatoiresManquantes,
    ];
}

/** Score de compatibilité entre 0 et 100. */
function calculerScore(array $etudiant, array $offre): int
{
    return detailScore($etudiant, $offre)['score'];
}

/* ------------------------------------------------------------------------
 * Accès aux données
 * --------------------------------------------------------------------- */

/** Étudiant prêt pour le matching (avec sa filière et ses compétences), ou null. */
function chargerEtudiantMatching(int $etudiantId): ?array
{
    $pdo = getPdo();
    $q = $pdo->prepare(
        'SELECT e.*, f.code AS filiere_code, f.nom AS filiere_nom
         FROM etudiants e LEFT JOIN filieres f ON f.id = e.filiere_id
         WHERE e.id = ?'
    );
    $q->execute([$etudiantId]);
    $etudiant = $q->fetch();
    if (!$etudiant) {
        return null;
    }
    $q = $pdo->prepare('SELECT competence_id, niveau FROM competences_etudiant WHERE etudiant_id = ?');
    $q->execute([$etudiantId]);
    $etudiant['competences'] = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    return $etudiant;
}

/** Offre prête pour le matching (avec ses compétences), ou null. */
function chargerOffreMatching(int $offreId): ?array
{
    $pdo = getPdo();
    $q = $pdo->prepare('SELECT * FROM offres WHERE id = ?');
    $q->execute([$offreId]);
    $offre = $q->fetch();
    if (!$offre) {
        return null;
    }
    $q = $pdo->prepare('SELECT competence_id, obligatoire FROM offre_competences WHERE offre_id = ?');
    $q->execute([$offreId]);
    $offre['competences'] = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    return $offre;
}

/**
 * Calcule et enregistre le score d'une candidature dans candidatures.score_matching.
 * À appeler juste après l'insertion d'une candidature (postuler.php).
 * @return int|null le score, ou null si la candidature est introuvable
 */
function majScoreCandidature(int $candidatureId): ?int
{
    $pdo = getPdo();
    $q = $pdo->prepare('SELECT etudiant_id, offre_id FROM candidatures WHERE id = ?');
    $q->execute([$candidatureId]);
    $c = $q->fetch();
    if (!$c) {
        return null;
    }
    $etudiant = chargerEtudiantMatching((int)$c['etudiant_id']);
    $offre = chargerOffreMatching((int)$c['offre_id']);
    if (!$etudiant || !$offre) {
        return null;
    }
    $score = calculerScore($etudiant, $offre);
    $pdo->prepare('UPDATE candidatures SET score_matching = ? WHERE id = ?')->execute([$score, $candidatureId]);
    return $score;
}

/**
 * Recalcule le score de toutes les candidatures (bouton admin, ou après un import de démo).
 * @return int nombre de candidatures mises à jour
 */
function recalculerTousLesScores(): int
{
    $ids = getPdo()->query('SELECT id FROM candidatures')->fetchAll(PDO::FETCH_COLUMN);
    $n = 0;
    foreach ($ids as $id) {
        if (majScoreCandidature((int)$id) !== null) {
            $n++;
        }
    }
    return $n;
}

/* ------------------------------------------------------------------------
 * Outils internes
 * --------------------------------------------------------------------- */

/** @return array<int,int> [competence_id => obligatoire] */
function matchingCompetencesOffre(array $offre): array
{
    if (array_key_exists('competences', $offre) && is_array($offre['competences'])) {
        return $offre['competences'];
    }
    if (!isset($offre['id'])) {
        return [];
    }
    $q = getPdo()->prepare('SELECT competence_id, obligatoire FROM offre_competences WHERE offre_id = ?');
    $q->execute([(int)$offre['id']]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** @return array<int,string> [competence_id => niveau] */
function matchingCompetencesEtudiant(array $etudiant): array
{
    if (array_key_exists('competences', $etudiant) && is_array($etudiant['competences'])) {
        return $etudiant['competences'];
    }
    if (!isset($etudiant['id'])) {
        return [];
    }
    $q = getPdo()->prepare('SELECT competence_id, niveau FROM competences_etudiant WHERE etudiant_id = ?');
    $q->execute([(int)$etudiant['id']]);
    return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Liste JSON (ou tableau) → tableau de chaînes non vides. */
function matchingListe(mixed $valeur): array
{
    if (is_string($valeur)) {
        $valeur = json_decode($valeur, true);
    }
    if (!is_array($valeur)) {
        return [];
    }
    return array_values(array_filter(array_map(fn($v) => trim((string)$v), $valeur), fn($v) => $v !== ''));
}

/** Comparaison sans tenir compte de la casse ni des espaces autour. */
function matchingDans(?string $valeur, array $liste): bool
{
    $v = mb_strtolower(trim((string)$valeur));
    if ($v === '') {
        return false;
    }
    foreach ($liste as $item) {
        if (mb_strtolower(trim((string)$item)) === $v) {
            return true;
        }
    }
    return false;
}