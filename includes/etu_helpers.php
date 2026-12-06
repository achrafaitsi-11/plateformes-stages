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
function etuStatutBadge(string $statut): string
{
    [$libelle, $couleur] = ETU_STATUTS_CANDIDATURE[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($couleur) . '">' . e($libelle) . '</span>';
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
