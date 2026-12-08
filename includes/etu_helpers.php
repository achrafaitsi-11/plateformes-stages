<?php
declare(strict_types=1);

/**
 * Helpers de l'espace étudiant (M4). À inclure avec :
 *   require_once __DIR__ . '/../../includes/etu_helpers.php';
 * (volontairement hors de bootstrap.php, qui appartient à M1).
 */

const ETU_TYPES_STAGE = [
    'observation' => "Stage d'observation",
    'technique'   => 'Stage technique',
    'fin_etudes'  => "Stage de fin d'études",
];

const ETU_MODES = [
    'presentiel' => 'Présentiel',
    'distance'   => 'À distance',
    'hybride'    => 'Hybride',
];

/** statut => [libellé, couleur Bootstrap] */
const ETU_STATUTS_CANDIDATURE = [
    'envoyee'            => ['Envoyée', 'secondary'],
    'en_cours_examen'    => ["En cours d'examen", 'info'],
    'preselectionnee'    => ['Présélectionnée', 'primary'],
    'entretien_planifie' => ['Entretien planifié', 'warning'],
    'acceptee'           => ['Acceptée', 'success'],
    'refusee'            => ['Refusée', 'danger'],
    'retiree'            => ['Retirée', 'dark'],
    'confirmee'          => ['Confirmée', 'success'],
];

/** Pastille colorée du statut d'une candidature (HTML déjà échappé). */
// Les anneaux SVG (profil complété) viennent d'etu_graphiques.php
require_once __DIR__ . '/etu_graphiques.php';

function etuStatutBadge(string $statut, ?int $nombre = null): string
{
    [$libelle, $couleur] = ETU_STATUTS_CANDIDATURE[$statut] ?? [$statut, 'secondary'];
    // Le nombre (facultatif) vit à l'intérieur de la pastille, séparé du libellé par un petit trait.
    $compteur = $nombre === null ? '' : '<span class="etu-badge-n">' . $nombre . '</span>';
    return '<span class="badge bg-' . e($couleur) . ($nombre === null ? '' : ' etu-badge-avec-n') . '">' . e($libelle) . $compteur . '</span>';
}

/** Date AAAA-MM-JJ (ou datetime) en JJ/MM/AAAA ; « - » si vide. */
function etuDate(?string $date): string
{
    if ($date === null || $date === '' || str_starts_with($date, '0000')) {
        return '-';
    }
    $t = strtotime($date);
    return $t === false ? '-' : date('d/m/Y', $t);
}

function etuDuree(?int $semaines): string
{
    if (!$semaines) {
        return 'Durée non précisée';
    }
    $mois = round($semaines / 4.345);
    return $semaines . ' semaine' . ($semaines > 1 ? 's' : '') . ($mois >= 2 ? " (environ $mois mois)" : '');
}

function etuRemuneration(array $offre): string
{
    if (empty($offre['remunere'])) {
        return 'Non rémunéré';
    }
    return $offre['montant'] !== null
        ? 'Rémunéré : ' . number_format((float)$offre['montant'], 0, ',', ' ') . ' MAD / mois'
        : 'Rémunéré';
}

/** Une offre accepte des candidatures si elle est publiée et sa date limite n'est pas passée. */
function etuOffreOuverte(array $offre): bool
{
    return $offre['statut'] === 'publiee'
        && ($offre['date_limite'] === null || $offre['date_limite'] >= date('Y-m-d'));
}

/** Liste de textes lue dans une colonne JSON (tableau de textes ou d'objets). Toujours un tableau. */
function etuListeJson(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $cle => $v) {
        if (is_array($v)) {
            $v = implode(' ', array_map('strval', array_filter($v, 'is_scalar')));
        } elseif (is_bool($v)) {
            if (!$v) {
                continue;
            }
            $v = (string)$cle;
        } elseif (!is_scalar($v)) {
            continue;
        } elseif (!is_int($cle)) {
            $v = $cle . ' : ' . $v;
        }
        $v = trim((string)$v);
        if ($v !== '') {
            $out[] = $v;
        }
    }
    return $out;
}

/** Liste de textes reçue en GET (ex. ?types[]=technique&types[]=observation), limitée aux valeurs autorisées. */
function etuGetListe(string $cle, array $autorises): array
{
    $v = $_GET[$cle] ?? [];
    if (!is_array($v)) {
        return [];
    }
    return array_values(array_intersect($autorises, array_map('strval', $v)));
}

/** Liste d'entiers positifs reçue en GET (ex. ?competences[]=3). */
function etuGetEntiers(string $cle, int $max = 20): array
{
    $v = $_GET[$cle] ?? [];
    if (!is_array($v)) {
        return [];
    }
    $out = [];
    foreach ($v as $x) {
        $n = filter_var($x, FILTER_VALIDATE_INT);
        if ($n !== false && $n > 0) {
            $out[$n] = $n;
        }
    }
    return array_slice(array_values($out), 0, $max);
}

/** Entier positif GET ou null. */
function etuGetEntier(string $cle): ?int
{
    $n = filter_input(INPUT_GET, $cle, FILTER_VALIDATE_INT);
    return ($n !== false && $n !== null && $n > 0) ? $n : null;
}

/** Texte GET nettoyé (trim, longueur max). */
function etuGetTexte(string $cle, int $max = 100): string
{
    $v = $_GET[$cle] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** Chemin de la page courante relatif à BASE_URL, pour revenir ici après une action (valide pour redirect()). */
function etuRetourCourant(): string
{
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    if (BASE_URL !== '' && str_starts_with($uri, BASE_URL)) {
        $uri = substr($uri, strlen(BASE_URL));
    }
    return lienInterneValide($uri) && $uri !== '' ? $uri : '/etudiant/index.php';
}

/** URL http(s) sûre pour un href, ou null. */
function etuUrlSure(?string $url): ?string
{
    if ($url === null || $url === '') {
        return null;
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
}

// ============================================================================
// Profil étudiant : onglets de navigation et calcul du % de complétude (T35, T65)
// ============================================================================

/** Onglets communs aux pages « profil » : identité, CV, compétences, parcours, préférences. */
function etuNavProfil(string $actif): void
{
    $onglets = [
        'profil'      => ['Identité et formation', '/etudiant/profil.php'],
        'cv'          => ['Mes CV', '/etudiant/cv.php'],
        'competences' => ['Compétences', '/etudiant/competences.php'],
        'parcours'    => ['Parcours', '/etudiant/parcours.php'],
        'preferences' => ['Préférences de stage', '/etudiant/preferences.php'],
    ];
    echo '<ul class="nav nav-tabs mb-4">';
    foreach ($onglets as $cle => [$libelle, $chemin]) {
        $classe = $cle === $actif ? ' active' : '';
        echo '<li class="nav-item"><a class="nav-link' . $classe . '" href="' . e(BASE_URL . $chemin) . '">' . e($libelle) . '</a></li>';
    }
    echo '</ul>';
}

/**
 * Pourcentage de complétude du profil (0 à 100) et liste de ce qui manque.
 * Chaque critère pèse un certain nombre de points (total = 100). Plus le profil est complet,
 * plus le futur score de matching (M5) sera pertinent.
 * Retourne ['pourcent' => int, 'manquants' => [[libellé, lien], ...]].
 */
function etuCompletude(PDO $pdo, int $etudiantId): array
{
    $s = $pdo->prepare('SELECT * FROM etudiants WHERE id = ?');
    $s->execute([$etudiantId]);
    $e = $s->fetch() ?: [];

    // Petit utilitaire : combien de lignes l'étudiant possède dans une table liée (noms de tables en liste fermée).
    $compter = function (string $table) use ($pdo, $etudiantId): int {
        if (!in_array($table, ['cv', 'competences_etudiant', 'experiences', 'projets', 'langues_etudiant'], true)) {
            return 0;
        }
        $q = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE etudiant_id = ?");
        $q->execute([$etudiantId]);
        return (int)$q->fetchColumn();
    };
    $rempli = fn(string $cle) => isset($e[$cle]) && trim((string)$e[$cle]) !== '';

    // [libellé, points, critère atteint ?, lien pour compléter]
    $criteres = [
        ['Coordonnées (téléphone, ville)',         15, $rempli('telephone') && $rempli('ville'),                              '/etudiant/profil.php'],
        ['Formation (établissement, filière, niveau)', 15, $rempli('etablissement_id') && $rempli('filiere_id') && $rempli('niveau'), '/etudiant/profil.php'],
        ['Présentation (« À propos de moi »)',     10, $rempli('bio'),                                                        '/etudiant/profil.php'],
        ['Au moins un lien (GitHub, LinkedIn…)',    5, $rempli('github') || $rempli('linkedin') || $rempli('portfolio'),      '/etudiant/profil.php'],
        ['Un CV déposé',                           20, $compter('cv') > 0,                                                    '/etudiant/cv.php'],
        ['Au moins 3 compétences',                 15, $compter('competences_etudiant') >= 3,                                 '/etudiant/competences.php'],
        ['Une expérience ou un projet',            10, $compter('experiences') + $compter('projets') > 0,                     '/etudiant/parcours.php'],
        ['Une langue',                              5, $compter('langues_etudiant') > 0,                                      '/etudiant/parcours.php'],
        ['Préférences de stage (domaine, type, mode)', 5, $rempli('pref_domaine_id') && $rempli('pref_type') && $rempli('pref_mode'), '/etudiant/preferences.php'],
    ];

    $points = 0;
    $manquants = [];
    foreach ($criteres as [$libelle, $poids, $atteint, $lien]) {
        if ($atteint) {
            $points += $poids;
        } else {
            $manquants[] = [$libelle, $lien];
        }
    }
    return ['pourcent' => $points, 'manquants' => $manquants];
}

/**
 * Bandeau « Profil complété » : un anneau (même style que le taux de réponse) + la liste de ce qui manque.
 * Remplace l'ancienne barre horizontale.
 */
function etuBandeauCompletude(array $completude): string
{
    $pct = (int)$completude['pourcent'];
    $html = '<div class="card card-body mb-4 etu-completude"><div class="etu-completude-corps">'
          . etuSvgAnneau($pct, 'complété')
          . '<div class="etu-completude-texte"><h2 class="h6 mb-1">Profil complété à ' . $pct . ' %</h2>';
    if ($completude['manquants']) {
        $html .= '<p class="small text-muted mb-2">À compléter pour être plus visible des entreprises :</p><ul class="etu-a-completer">';
        foreach ($completude['manquants'] as [$lib, $lien]) {
            $html .= '<li><a href="' . e(BASE_URL . $lien) . '">' . e($lib) . '</a></li>';
        }
        $html .= '</ul>';
    } else {
        $html .= '<p class="mb-0">Profil complet, bravo ! Les entreprises voient toutes tes informations.</p>';
    }
    return $html . '</div></div></div>';
}

/** Barre de progression Bootstrap pour un pourcentage. */
function etuBarreProgression(int $pourcent): string
{
    $couleur = $pourcent >= 80 ? 'success' : ($pourcent >= 50 ? 'warning' : 'danger');
    return '<div class="progress" role="progressbar" aria-valuenow="' . $pourcent . '" aria-valuemin="0" aria-valuemax="100">'
         . '<div class="progress-bar bg-' . $couleur . '" style="width: ' . $pourcent . '%">' . $pourcent . ' %</div></div>';
}

// ============================================================================
// Favoris (T66) et suivi de stage (T64)
// ============================================================================

/**
 * Petit formulaire « cœur » pour ajouter ou retirer une offre des favoris.
 * Il envoie un POST vers favoris.php, qui nous ramène ensuite sur la page d'où l'on vient (champ « retour »).
 * Pas de JavaScript : c'est un vrai formulaire (la CSP interdit le JS dans les pages).
 */
function etuBoutonFavori(int $offreId, bool $estFavori): string
{
    return '<form method="post" class="d-inline" action="' . e(BASE_URL) . '/etudiant/favoris.php">'
         . csrf_field()
         . '<input type="hidden" name="action" value="' . ($estFavori ? 'retirer' : 'ajouter') . '">'
         . '<input type="hidden" name="offre_id" value="' . $offreId . '">'
         . '<input type="hidden" name="retour" value="' . e(etuRetourCourant()) . '">'
         . '<button class="btn btn-sm ' . ($estFavori ? 'btn-warning' : 'btn-outline-warning') . '" type="submit" '
         . 'title="' . ($estFavori ? 'Retirer des favoris' : 'Ajouter aux favoris') . '">'
         . ($estFavori ? '&#9733; Favori' : '&#9734; Favori') . '</button></form>';
}

/** statut du stage => [libellé, couleur Bootstrap] */
const ETU_STATUTS_STAGE = [
    'a_valider'           => ['En attente de validation pédagogique', 'secondary'],
    'valide'              => ['Validé', 'info'],
    'en_cours'            => ['En cours', 'primary'],
    'rapport_depose'      => ['Rapport déposé', 'warning'],
    'rapport_en_revision' => ['Rapport en révision', 'warning'],
    'rapport_valide'      => ['Rapport validé', 'success'],
    'termine'             => ['Terminé', 'success'],
    'refuse'              => ['Refusé', 'danger'],
    'annule'              => ['Annulé', 'dark'],
];

function etuStageBadge(string $statut): string
{
    [$libelle, $couleur] = ETU_STATUTS_STAGE[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($couleur) . '">' . e($libelle) . '</span>';
}

/** Statuts de rapport (table rapports_stage) => [libellé, couleur]. */
const ETU_STATUTS_RAPPORT = [
    'depose'      => ['Déposé', 'secondary'],
    'en_revision' => ['En révision', 'warning'],
    'a_corriger'  => ['À corriger', 'danger'],
    'valide'      => ['Validé', 'success'],
];
