<?php
/**
 * Éléments communs des tableaux de bord entreprise, pédagogique et admin (homogénéité avec l'espace étudiant).
 * Ils réutilisent les composants de l'espace étudiant : grille .etu-dash, panneaux, anneau, histogramme, KPI.
 * À appeler APRÈS includes/header.php (etuIcone() est définie par la barre latérale).
 * Toutes les fonctions qui renvoient du HTML renvoient du HTML déjà échappé.
 */
require_once __DIR__ . '/etu_helpers.php';
require_once __DIR__ . '/etu_stats.php';

/** Date du jour en français (sans dépendre de l'extension intl). */
function dashDateFr(): string
{
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $jours[(int)date('w')] . ' ' . (int)date('j') . ' ' . $mois[(int)date('n')] . ' ' . date('Y');
}

/**
 * Nombre d'événements par jour sur les $nbJours derniers jours (aujourd'hui compris).
 * $sql : requête qui sélectionne « jour, n » (DATE(...) AS jour, COUNT(*)), se termine par « AND <colonne date> >= ? »
 * puis « GROUP BY jour » ; le dernier paramètre (date de début) est ajouté ici.
 * @return array{etiquettes: string[], valeurs: int[]}
 */
function dashActiviteJours(PDO $pdo, string $sql, array $params, int $nbJours = 28): array
{
    $jours = [];
    for ($i = $nbJours - 1; $i >= 0; $i--) {
        $jours[] = date('Y-m-d', strtotime("-$i day"));
    }
    $q = $pdo->prepare($sql);
    $q->execute(array_merge($params, [$jours[0]]));
    $parJour = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        'etiquettes' => array_map(fn($j) => date('d/m', strtotime($j)), $jours),
        'valeurs'    => array_map(fn($j) => (int)($parJour[$j] ?? 0), $jours),
    ];
}

/** Trois familles de candidatures pour l'anneau, comme sur le tableau de bord étudiant. */
function dashMixCandidatures(array $parStatut): array
{
    $g = fn(array $cles) => array_sum(array_map(fn($k) => (int)($parStatut[$k] ?? 0), $cles));
    return [
        ['En attente', $g(['envoyee', 'en_cours_examen']),                                      'glacier'],
        ['Retenues',   $g(['preselectionnee', 'entretien_planifie', 'acceptee', 'confirmee']), 'accent'],
        ['Closes',     $g(['refusee', 'retiree']),                                              'sombre'],
    ];
}

/** Panneau « anneau + légende » (même rendu que « Mes candidatures » de l'étudiant). */
function dashPanneauMix(string $titre, string $sous, string $lien, array $mix, string $libTotal, int $ordre = 0): string
{
    $total = array_sum(array_map(fn($p) => (int)$p[1], $mix));
    $h = '<section class="etu-panneau etu-mix etu-vient-bas" style="--i:' . $ordre . '">'
       . '<header class="etu-panneau-tete"><div><h2>' . e($titre) . '</h2><p>' . e($sous) . '</p></div>'
       . '<a class="etu-rond-mini" href="' . e($lien) . '" title="' . e($titre) . '">' . etuIcone('fleche') . '</a></header>'
       . '<div class="etu-mix-corps">' . etuSvgDonut($mix, $libTotal) . '<ul class="etu-legende">';
    foreach ($mix as [$lib, $val, $cl]) {
        $h .= '<li class="etu-leg-' . e($cl) . '"><i></i><span>' . e($lib) . '</span><b>'
            . ($total ? (int)round(100 * (int)$val / $total) : 0) . '%</b></li>';
    }
    return $h . '</ul></div></section>';
}

/** Panneau « histogramme d'activité » avec le sélecteur 1 à 4 semaines (boutons radio, sans JavaScript). */
function dashPanneauActivite(string $titre, string $sous, array $activiteJ, string $unite, int $ordre = 1): string
{
    $h = '<section class="etu-panneau etu-activite etu-vient-bas" style="--i:' . $ordre . '">';
    foreach ([1, 2, 3, 4] as $n) {
        $h .= '<input class="etu-bascule" type="radio" name="etu-periode" id="etu-s' . $n . '"' . ($n === 2 ? ' checked' : '') . '>';
    }
    $h .= '<header class="etu-panneau-tete"><div><h2>' . e($titre) . '</h2><p>' . e($sous) . '</p></div>'
        . '<div class="etu-seg etu-seg-4" role="radiogroup" aria-label="Période affichée"><span class="etu-seg-pill" aria-hidden="true"></span>';
    foreach ([1, 2, 3, 4] as $n) {
        $h .= '<label for="etu-s' . $n . '">' . $n . ' sem</label>';
    }
    $h .= '</div></header><div class="etu-glisse">';
    foreach ([1, 2, 3, 4] as $k => $n) {
        $nbJ = 7 * $n;
        $h .= '<div class="etu-vue" style="--k:' . $k . '">'
            . etuHtmlBarres(array_slice($activiteJ['etiquettes'], -$nbJ), array_slice($activiteJ['valeurs'], -$nbJ), $unite, $nbJ > 14 ? 3 : ($nbJ > 7 ? 2 : 1))
            . '</div>';
    }
    return $h . '</div></section>';
}

/** Une tuile KPI du panneau « Vue d'ensemble » : libellé, grand chiffre, petite pastille. */
function dashKpi(string $libelle, int $valeur, string $pastille): string
{
    return '<div class="etu-kpi"><span class="etu-kpi-lib">' . e($libelle) . '</span>'
         . '<strong data-count="' . $valeur . '">' . $valeur . '</strong>'
         . '<em class="etu-chip">' . e($pastille) . '</em></div>';
}

/** KPI avec demi-jauge (pourcentage). */
function dashKpiJauge(string $libelle, int $pourcent, string $pastille): string
{
    return '<div class="etu-kpi etu-kpi-jauge"><span class="etu-kpi-lib">' . e($libelle) . '</span>'
         . etuSvgJauge($pourcent) . '<em class="etu-chip">' . e($pastille) . '</em></div>';
}

/** Ouverture d'un panneau de la colonne de droite (titre, sous-titre, bouton rond vers $lien). */
function dashPanneauDroiteDebut(string $titre, string $sous, string $lien, int $ordre, string $classeSup = ''): string
{
    return '<section class="etu-panneau etu-vient-droite ' . e($classeSup) . '" style="--i:' . $ordre . '">'
         . '<header class="etu-panneau-tete"><div><h2>' . e($titre) . '</h2>' . ($sous !== '' ? '<p>' . e($sous) . '</p>' : '') . '</div>'
         . '<a class="etu-rond-mini" href="' . e($lien) . '" title="' . e($titre) . '">' . etuIcone('fleche') . '</a></header>';
}

/** Ligne « avatar + nom + détail » (même rendu que les messages récents de l'étudiant). */
function dashLigne(string $href, string $nom, string $quand, string $detail): string
{
    $ini = mb_strtoupper(mb_substr(trim($nom), 0, 2));
    return '<a class="etu-message" href="' . e($href) . '"><span class="etu-avatar-mini">' . e($ini) . '</span>'
         . '<span class="etu-message-corps"><strong>' . e($nom) . ($quand !== '' ? ' <small>' . e($quand) . '</small>' : '') . '</strong>'
         . '<span>' . $detail . '</span></span></a>';
}

/** Panneau « histogramme simple » (barres par catégorie, sans sélecteur de période). */
function dashPanneauBarres(string $titre, string $sous, string $lien, array $etiquettes, array $valeurs, string $unite, int $ordre = 1): string
{
    $corps = array_sum(array_map('intval', $valeurs)) > 0
        ? etuHtmlBarres($etiquettes, $valeurs, $unite)
        : '<p class="etu-vide">Aucune donnée pour le moment.</p>';
    return '<section class="etu-panneau etu-activite etu-vient-bas" style="--i:' . $ordre . '">'
         . '<header class="etu-panneau-tete"><div><h2>' . e($titre) . '</h2><p>' . e($sous) . '</p></div>'
         . '<a class="etu-rond-mini" href="' . e($lien) . '" title="' . e($titre) . '">' . etuIcone('fleche') . '</a></header>'
         . '<div class="etu-glisse"><div class="etu-vue" style="--k:1">' . $corps . '</div></div></section>';
}

/** Ligne « icône + titre + détail + pastille » : raccourci vers une page (même rendu que dashLigne). */
function dashLienIcone(string $href, string $icone, string $titre, string $detail, int $badge = 0): string
{
    return '<a class="etu-message' . ($badge > 0 ? ' non-lu' : '') . '" href="' . e($href) . '"><span class="etu-avatar-mini">' . etuIcone($icone) . '</span>'
         . '<span class="etu-message-corps"><strong>' . e($titre) . ($badge > 0 ? ' <small>' . $badge . '</small>' : '') . '</strong>'
         . '<span>' . e($detail) . '</span></span></a>';
}
