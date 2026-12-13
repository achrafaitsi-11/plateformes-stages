<?php
declare(strict_types=1);

/**
 * Helpers partagés pour toute l'équipe (M1). Utilisez-les plutôt que de réécrire la même chose.
 *
 *   erreur(404, 'Offre introuvable.')        page d'erreur propre (403, 404, ...) puis exit
 *   exigerTrouve($offre)                      404 si la ligne SQL n'existe pas
 *   autoriser($offre['entreprise_id'] === currentProfileId('entreprises'))   403 si faux (anti-IDOR)
 *   paginer($total, 10) + afficherPagination($p)   pagination avec ?page=N
 *   postTexte('titre', 200), postEntier('id'), dateValide('2027-02-15'), emailValide($x)
 *   menuPourRole($role)                       liens du menu (seules les pages existantes s'affichent)
 *   asset('css/style.css')                    URL d'un fichier de public/assets/ avec ?v= (cache navigateur)
 */

/**
 * URL d'un fichier de public/assets/, suivie de ?v=<date de modification>.
 * Quand le fichier change, l'URL change : le navigateur ne garde plus une vieille version en cache.
 * À afficher avec e() : <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
 */
function asset(string $chemin): string
{
    $f = dirname(__DIR__) . '/public/assets/' . $chemin;
    return BASE_URL . '/assets/' . $chemin . '?v=' . (is_file($f) ? filemtime($f) : '1');
}

const MESSAGES_ERREUR = [
    403 => 'Accès interdit',
    404 => 'Page introuvable',
    500 => 'Erreur interne',
];

/** Affiche une page d'erreur dans le gabarit du site, avec le bon code HTTP, puis stoppe. */
function erreur(int $code, ?string $message = null): never
{
    http_response_code($code);
    $titre = MESSAGES_ERREUR[$code] ?? 'Erreur';
    $message ??= $titre . '.';
    $pageTitle = $titre;
    require __DIR__ . '/header.php';
    echo '<div class="text-center py-5"><h1 class="display-5">' . (int)$code . '</h1>'
       . '<p class="lead">' . e($message) . '</p>'
       . '<a class="btn btn-primary" href="' . e(BASE_URL) . '/index.php">Retour à l\'accueil</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/** 404 si $ligne est vide (résultat de fetch() qui n'a rien trouvé). Retourne la ligne sinon. */
function exigerTrouve(mixed $ligne, string $message = 'Élément introuvable.'): array
{
    if (!is_array($ligne) || $ligne === []) {
        erreur(404, $message);
    }
    return $ligne;
}

/**
 * Contrôle de propriété : à appeler APRÈS avoir chargé la ressource par son id.
 * Ex. autoriser($cand['etudiant_id'] === currentProfileId('etudiants'));
 * Ne jamais faire confiance à un id reçu en GET/POST sans ce contrôle.
 */
function autoriser(bool $condition): void
{
    if (!$condition) {
        erreur(403);
    }
}

/** Calcule la pagination à partir de ?page=N. Retourne page, parPage, pages, offset, total. */
function paginer(int $total, int $parPage = 10): array
{
    $parPage = max(1, $parPage);
    $pages = max(1, (int)ceil($total / $parPage));
    $page = filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT) ?: 1;
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'parPage' => $parPage, 'pages' => $pages, 'offset' => ($page - 1) * $parPage, 'total' => $total];
}

/**
 * Barre de pagination Bootstrap. Conserve les autres paramètres GET (filtres, recherche).
 * Dans la requête SQL : LIMIT :limite OFFSET :offset avec $p['parPage'] et $p['offset'] (entiers).
 * $compacte = true : « ‹ Précédent 1 … 4 5 6 … 28 Suivant › » (première, dernière, page courante et ses
 * voisines). Par défaut (false) : toutes les pages, comme avant.
 */
function afficherPagination(array $p, bool $compacte = false): void
{
    if ($p['pages'] <= 1) {
        return;
    }
    $lien = function (int $n) {
        $q = $_GET;
        $q['page'] = $n;
        return e(strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?' . http_build_query($q));
    };
    if ($compacte) {
        $page = (int)$p['page'];
        $pages = (int)$p['pages'];
        // Pages à montrer : 1, la dernière, la courante et une voisine de chaque côté.
        $numeros = array_unique([1, $pages, $page - 1, $page, $page + 1]);
        $numeros = array_filter($numeros, fn($n) => $n >= 1 && $n <= $pages);
        sort($numeros);
        echo '<nav aria-label="Pagination"><ul class="pagination pagination-compacte flex-wrap">';
        echo $page > 1
            ? '<li class="page-item"><a class="page-link" href="' . $lien($page - 1) . '" rel="prev"><span aria-hidden="true">‹</span> Précédent</a></li>'
            : '<li class="page-item disabled"><span class="page-link"><span aria-hidden="true">‹</span> Précédent</span></li>';
        $precedent = 0;
        foreach ($numeros as $n) {
            if ($n - $precedent === 2) {
                // Un seul numéro manquant : on l'affiche plutôt qu'une ellipse.
                echo '<li class="page-item"><a class="page-link" href="' . $lien($n - 1) . '">' . ($n - 1) . '</a></li>';
            } elseif ($n - $precedent > 2) {
                echo '<li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>';
            }
            echo $n === $page
                ? '<li class="page-item active" aria-current="page"><span class="page-link">' . $n . '</span></li>'
                : '<li class="page-item"><a class="page-link" href="' . $lien($n) . '">' . $n . '</a></li>';
            $precedent = $n;
        }
        echo $page < $pages
            ? '<li class="page-item"><a class="page-link" href="' . $lien($page + 1) . '" rel="next">Suivant <span aria-hidden="true">›</span></a></li>'
            : '<li class="page-item disabled"><span class="page-link">Suivant <span aria-hidden="true">›</span></span></li>';
        echo '</ul></nav>';
        return;
    }
    echo '<nav><ul class="pagination">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $actif = $i === $p['page'] ? ' active' : '';
        echo '<li class="page-item' . $actif . '"><a class="page-link" href="' . $lien($i) . '">' . $i . '</a></li>';
    }
    echo '</ul></nav>';
}

/** Texte POST nettoyé (trim, longueur max). Retourne '' si absent. L'échappement se fait à l'AFFICHAGE avec e(). */
function postTexte(string $cle, int $max = 255): string
{
    $v = $_POST[$cle] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** Entier POST ou null s'il est absent / invalide. */
function postEntier(string $cle): ?int
{
    $v = filter_var($_POST[$cle] ?? null, FILTER_VALIDATE_INT);
    return $v === false ? null : $v;
}

function emailValide(string $email): bool
{
    return mb_strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Date au format AAAA-MM-JJ réellement existante (refuse 2027-02-30). */
function dateValide(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/** Numéro marocain simple : 0612345678, +212612345678, espaces/points tolérés. */
function telephoneValide(string $tel): bool
{
    return preg_match('/^(?:\+212|0)[5-7]\d{8}$/', preg_replace('/[\s.\-]/', '', $tel)) === 1;
}

/** Liens du menu selon le rôle. Une entrée n'apparaît que si sa page existe (les modules s'ajoutent seuls). */
function menuPourRole(string $role): array
{
    $tous = [
        'etudiant' => [
            ['Tableau de bord', '/etudiant/index.php'],
            ['Statistiques', '/etudiant/statistiques.php'],
            ['Offres', '/offres.php'],
            ['Matching', '/etudiant/matching.php'],
            ['Mes candidatures', '/etudiant/candidatures.php'],
            ['Favoris', '/etudiant/favoris.php'],
            ['Mon stage', '/etudiant/mon_stage.php'],
            ['Mon profil', '/etudiant/profil.php'],
            ['Mon CV', '/etudiant/cv.php'],
        ],
        'entreprise' => [
            ['Tableau de bord', '/entreprise/index.php'],
            ['Statistiques', '/entreprise/statistiques.php'],
            ['Mes offres', '/entreprise/offres.php'],
            ['Candidatures reçues', '/entreprise/candidatures.php'],
            ['Entretiens', '/entreprise/entretiens.php'],
            ['Stagiaires', '/entreprise/stagiaires.php'],
            ['Mon profil', '/entreprise/profil.php'],
        ],
        'pedago' => [
            ['Tableau de bord', '/pedago/index.php'],
            ['Statistiques', '/pedago/statistiques.php'],
            ['Suivi des stages', '/pedago/stages.php'],
            ['Étudiants', '/pedago/etudiants.php'],
            ['Rapports', '/pedago/rapports.php'],
            ['Messages', '/messages.php'],
        ],
        'admin' => [
            ['Tableau de bord', '/admin/index.php'],
            ['Statistiques', '/admin/statistiques.php'],
            ['Entreprises', '/admin/validation_entreprises.php'],
            ['Étudiants', '/admin/validation_etudiants.php'],
            ['Utilisateurs', '/admin/utilisateurs.php'],
            ['Modération', '/admin/offres_moderation.php'],
            ['Signalements', '/admin/signalements.php'],
            ['Pédagos', '/admin/pedagos.php'],
            ['Catégories', '/admin/categories.php'],
            ['Compétences', '/admin/competences.php'],
            ['Domaines', '/admin/domaines.php'],
            ['Paramètres', '/admin/parametres.php'],
            ['Audit', '/admin/journal_audit.php'],
        ],
    ];
    $base = dirname(__DIR__) . '/public';
    return array_values(array_filter($tous[$role] ?? [], fn($m) => is_file($base . $m[1])));
}
