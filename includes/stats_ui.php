<?php
declare(strict_types=1);

/**
 * Éléments communs des pages « Statistiques » (entreprise, pédagogique, admin) :
 * mêmes cartes que public/etudiant/statistiques.php (.etu-kpi, .etu-carte-titre).
 * À appeler après header.php (etuIcone y est défini).
 */
require_once __DIR__ . '/etu_graphiques.php';

/** Carte « chiffre clé » (HTML) ; $bas peut contenir du HTML déjà échappé. */
function statKpi(string $libelle, int|string $valeur, string $bas, string $icone = 'stats', string $suffixe = ''): string
{
    return '<div class="col-sm-6 col-xl-3"><section class="card h-100 card-body etu-kpi">'
         . '<div class="etu-kpi-haut"><span class="etu-kpi-libelle">' . e($libelle) . '</span><span class="etu-kpi-icone">' . etuIcone($icone) . '</span></div>'
         . '<div class="etu-kpi-valeur">' . e((string)$valeur) . ($suffixe !== '' ? '<small>' . e($suffixe) . '</small>' : '') . '</div>'
         . '<div class="etu-kpi-bas">' . $bas . '</div></section></div>';
}

/** Carte graphique : $corps est du HTML déjà prêt (ou $vide si pas de données). */
function statCarte(string $colonnes, string $titre, string $etiquette, string $corps, bool $vide = false, string $messageVide = 'Pas encore de données.'): string
{
    return '<div class="' . e($colonnes) . '"><section class="card h-100 card-body">'
         . '<div class="etu-carte-titre"><h2>' . e($titre) . '</h2>' . ($etiquette !== '' ? '<span class="etu-etiquette">' . e($etiquette) . '</span>' : '') . '</div>'
         . ($vide ? '<p class="text-muted mb-0">' . e($messageVide) . '</p>' : $corps)
         . '</section></div>';
}

/** En-tête de page (titre + sous-titre + zone d'actions HTML). */
function statEntete(string $titre, string $sous, string $actions = ''): string
{
    return '<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4"><div>'
         . '<h1 class="h3 mb-1">' . e($titre) . '</h1><p class="text-muted mb-0">' . e($sous) . '</p></div>' . $actions . '</div>';
}
