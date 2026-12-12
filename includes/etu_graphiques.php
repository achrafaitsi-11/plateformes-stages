<?php
/**
 * Graphiques du tableau de bord étudiant (M4), dessinés en SVG par PHP.
 * ---------------------------------------------------------------------------
 * Pourquoi en PHP et pas avec une bibliothèque JavaScript ?
 *  - la CSP du site interdit le JavaScript dans les pages ;
 *  - aucune dépendance à télécharger : le graphique est dans le HTML dès le chargement ;
 *  - chaque point a une info-bulle (<title>) lisible au survol, sans script.
 * Les couleurs viennent des classes CSS (assets/css/style.css) : etu-c-glacier, etu-c-rouge…
 * Toutes ces fonctions renvoient du HTML déjà échappé.
 */

/** Identifiant unique pour les dégradés SVG (plusieurs graphiques sur la même page). */
function etuSvgId(string $prefixe): string
{
    static $n = 0;
    $n++;
    return $prefixe . $n;
}

/**
 * Transforme une liste de points [x, y] en courbe lissée (chemin SVG « d »).
 * Méthode : Catmull-Rom convertie en courbes de Bézier ; les points de contrôle
 * sont bornés pour que la courbe ne passe jamais sous l'axe.
 */
function etuCheminLisse(array $pts, float $yMin, float $yMax): string
{
    $n = count($pts);
    if ($n === 0) {
        return '';
    }
    $d = sprintf('M%.1f,%.1f', $pts[0][0], $pts[0][1]);
    for ($i = 0; $i < $n - 1; $i++) {
        $p0 = $pts[max($i - 1, 0)];
        $p1 = $pts[$i];
        $p2 = $pts[$i + 1];
        $p3 = $pts[min($i + 2, $n - 1)];
        $c1x = $p1[0] + ($p2[0] - $p0[0]) / 6;
        $c1y = min(max($p1[1] + ($p2[1] - $p0[1]) / 6, $yMin), $yMax);
        $c2x = $p2[0] - ($p3[0] - $p1[0]) / 6;
        $c2y = min(max($p2[1] - ($p3[1] - $p1[1]) / 6, $yMin), $yMax);
        $d .= sprintf(' C%.1f,%.1f %.1f,%.1f %.1f,%.1f', $c1x, $c1y, $c2x, $c2y, $p2[0], $p2[1]);
    }
    return $d;
}

/**
 * Petite courbe de tendance (sparkline) pour les cartes d'indicateurs.
 * @param int[] $valeurs  ex. candidatures par semaine
 */
function etuSvgSparkline(array $valeurs, string $couleur = 'glacier'): string
{
    $valeurs = array_values(array_map('floatval', $valeurs));
    if (count($valeurs) < 2) {
        $valeurs = [0, 0];
    }
    $w = 120; $h = 40; $marge = 4;
    $max = max(max($valeurs), 1);
    $pas = ($w - 2 * $marge) / (count($valeurs) - 1);
    $pts = [];
    foreach ($valeurs as $i => $v) {
        $pts[] = [$marge + $i * $pas, $h - $marge - ($v / $max) * ($h - 2 * $marge)];
    }
    $ligne = etuCheminLisse($pts, $marge, $h - $marge);
    $id = etuSvgId('spark');
    $dernier = end($pts);
    return '<svg class="etu-spark etu-c-' . e($couleur) . '" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true">'
         . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0" stop-color="currentColor" stop-opacity=".35"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>'
         . '<path class="etu-spark-aire" d="' . $ligne . sprintf(' L%.1f,%d L%.1f,%d Z', $dernier[0], $h, $pts[0][0], $h) . '" fill="url(#' . $id . ')"/>'
         . '<path class="etu-trace" d="' . $ligne . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" pathLength="1"/>'
         . sprintf('<circle cx="%.1f" cy="%.1f" r="3" fill="currentColor"/>', $dernier[0], $dernier[1])
         . '</svg>';
}

/**
 * Graphique en aires (courbe remplie) avec grille, axe et info-bulles.
 * @param string[] $etiquettes  libellés de l'axe horizontal (ex. « 07/12 »)
 * @param int[]    $valeurs
 * @param string   $unite       mot affiché dans l'info-bulle (ex. « candidature(s) »)
 * @param string   $periode     unité de l'axe, pour les lecteurs d'écran (ex. « mois »)
 */
function etuSvgAires(array $etiquettes, array $valeurs, string $unite, string $periode = 'semaines'): string
{
    $w = 640; $h = 220;
    $g = 30; $d = 12; $haut = 14; $bas = 28;           // marges gauche, droite, haut, bas
    $valeurs = array_values(array_map('intval', $valeurs));
    $n = count($valeurs);
    if ($n < 2) {
        return '';
    }
    $max = max(max($valeurs), 1);
    $max = $max <= 4 ? 4 : (int)(ceil($max / 4) * 4);  // graduation « ronde » divisible par 4
    $pas = ($w - $g - $d) / ($n - 1);
    $hauteurUtile = $h - $haut - $bas;

    $pts = [];
    foreach ($valeurs as $i => $v) {
        $pts[] = [$g + $i * $pas, $haut + $hauteurUtile - ($v / $max) * $hauteurUtile];
    }
    $ligne = etuCheminLisse($pts, $haut, $haut + $hauteurUtile);
    $id = etuSvgId('aire');

    $svg = '<svg class="etu-aires" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Évolution sur ' . $n . ' ' . e($periode) . '">'
         . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0" stop-color="var(--glacier)" stop-opacity=".55"/><stop offset="1" stop-color="var(--glacier)" stop-opacity="0"/></linearGradient></defs>';

    // Grille horizontale : 4 lignes avec leur valeur
    for ($k = 0; $k <= 4; $k++) {
        $y = $haut + $hauteurUtile * $k / 4;
        $svg .= sprintf('<line class="etu-grille" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', $g, $y, $w - $d, $y)
              . sprintf('<text class="etu-axe" x="%d" y="%.1f" text-anchor="end">%d</text>', $g - 8, $y + 3, (int)round($max * (4 - $k) / 4));
    }
    // Aire puis courbe
    $dernier = end($pts);
    $svg .= '<path class="etu-aires-fond" d="' . $ligne . sprintf(' L%.1f,%.1f L%.1f,%.1f Z', $dernier[0], $haut + $hauteurUtile, $pts[0][0], $haut + $hauteurUtile) . '" fill="url(#' . $id . ')"/>'
          . '<path class="etu-trace etu-aires-ligne" d="' . $ligne . '" pathLength="1"/>';

    // Points + info-bulles, et une étiquette d'axe sur deux
    foreach ($pts as $i => [$x, $y]) {
        $svg .= sprintf('<g class="etu-point"><circle cx="%.1f" cy="%.1f" r="12" class="etu-point-zone"/><circle cx="%.1f" cy="%.1f" r="4"/>', $x, $y, $x, $y)
              . '<title>' . e($etiquettes[$i] ?? '') . ' : ' . $valeurs[$i] . ' ' . e($unite) . '</title></g>';
        if ($i % 2 === ($n - 1) % 2) {
            $svg .= sprintf('<text class="etu-axe" x="%.1f" y="%d" text-anchor="middle">%s</text>', $x, $h - 8, e($etiquettes[$i] ?? ''));
        }
    }
    return $svg . '</svg>';
}

/**
 * Jauge circulaire (anneau) avec le pourcentage au centre.
 */
function etuSvgAnneau(int $pourcent, string $legende = ''): string
{
    $pourcent = max(0, min(100, $pourcent));
    $r = 52;
    $c = 2 * M_PI * $r;
    $fin = $c * (1 - $pourcent / 100);
    $couleur = $pourcent >= 80 ? 'glacier-deep' : ($pourcent >= 50 ? 'glacier' : 'rouge');
    return '<svg class="etu-anneau etu-c-' . $couleur . '" viewBox="0 0 140 140" role="img" aria-label="' . $pourcent . ' %">'
         . '<circle class="etu-anneau-fond" cx="70" cy="70" r="' . $r . '"/>'
         . sprintf('<circle class="etu-anneau-valeur" cx="70" cy="70" r="%d" style="--c:%.2f;--fin:%.2f" stroke-dasharray="%.2f" stroke-dashoffset="%.2f" transform="rotate(-90 70 70)"/>', $r, $c, $fin, $c, $fin)
         . '<text x="70" y="' . ($legende === '' ? 78 : 72) . '" text-anchor="middle" class="etu-anneau-chiffre">' . $pourcent . '<tspan class="etu-anneau-pct">%</tspan></text>'
         . ($legende !== '' ? '<text x="70" y="92" text-anchor="middle" class="etu-anneau-legende">' . e($legende) . '</text>' : '')
         . '</svg>';
}

/**
 * Anneau découpé en parts (donut), total au centre.
 * @param array $parts  liste de [libellé, valeur, classe couleur] ; ex. ['Présentiel', 4, 'glacier-deep']
 */
function etuSvgDonut(array $parts, string $legendeCentre): string
{
    $total = array_sum(array_map(fn($p) => (int)$p[1], $parts));
    $r = 50;
    $c = 2 * M_PI * $r;
    $svg = '<svg class="etu-donut" viewBox="0 0 140 140" role="img" aria-label="' . e($legendeCentre) . '">'
         . '<circle class="etu-anneau-fond" cx="70" cy="70" r="' . $r . '"/>';
    $debut = 0.0;
    foreach ($parts as $i => [$libelle, $valeur, $couleur]) {
        $valeur = (int)$valeur;
        if ($total === 0 || $valeur === 0) {
            continue;
        }
        $long = $c * $valeur / $total;
        $svg .= sprintf(
            '<circle class="etu-donut-part etu-c-%s" cx="70" cy="70" r="%d" stroke-dasharray="%.2f %.2f" stroke-dashoffset="%.2f" transform="rotate(-90 70 70)" style="--i:%d">',
            e($couleur), $r, max($long - 2, 0.5), $c - max($long - 2, 0.5), -$debut, $i
        ) . '<title>' . e($libelle) . ' : ' . $valeur . ' (' . round(100 * $valeur / $total) . ' %)</title></circle>';
        $debut += $long;
    }
    return $svg . '<text x="70" y="74" text-anchor="middle" class="etu-anneau-chiffre">' . $total . '</text>'
         . '<text x="70" y="92" text-anchor="middle" class="etu-anneau-legende">' . e($legendeCentre) . '</text></svg>';
}

/**
 * Histogramme en HTML/CSS (et non en SVG) : il remplit exactement la carte, quelle que soit sa taille,
 * sans déformer les textes. Les barres les plus hautes et la dernière sont mises en valeur.
 * @param string[] $etiquettes  dates sous les barres (ex. « 07/12 »)
 * @param int[]    $valeurs
 */
function etuHtmlBarres(array $etiquettes, array $valeurs, string $unite, int $pas = 1): string
{
    $valeurs = array_values(array_map('intval', $valeurs));
    $n = count($valeurs);
    if ($n === 0) {
        return '';
    }
    $max = max(max($valeurs), 1);
    $max = $max <= 4 ? 4 : (int)(ceil($max / 4) * 4);   // graduation « ronde », divisible par 4
    $maxReel = max($valeurs);

    $html = '<div class="etu-histo" role="img" aria-label="Histogramme sur ' . $n . ' périodes">'
          . '<div class="etu-histo-axe">';
    for ($k = 0; $k <= 4; $k++) {
        $html .= '<span>' . (int)round($max * (4 - $k) / 4) . '</span>';
    }
    $html .= '</div><div class="etu-histo-barres">';
    foreach ($valeurs as $i => $v) {
        $classe = 'etu-barre' . ($v === $maxReel && $v > 0 ? ' etu-barre-max' : '') . ($i === $n - 1 ? ' etu-barre-dernier' : '');
        $html .= sprintf(
            '<div class="%s" style="--h:%.1f%%;--i:%d" title="%s : %d %s"><span class="etu-barre-valeur">%d</span></div>',
            $classe, 100 * $v / $max, $i, e($etiquettes[$i] ?? ''), $v, e($unite), $v
        );
    }
    $html .= '</div><div class="etu-histo-dates">';
    foreach ($etiquettes as $i => $lib) {
        // $pas : une date sur $pas est affichée (la dernière l'est toujours), pour ne pas surcharger l'axe
        $visible = (($n - 1 - $i) % $pas) === 0;
        $html .= '<span' . ($visible ? '' : ' class="vide"') . '>' . ($visible ? e($lib) : '') . '</span>';
    }
    return $html . '</div></div>';
}

/**
 * Classement en barres horizontales : lisible avec des libellés longs (ex. noms de domaines).
 * Utilise les styles .etu-competences existants.
 * @param string[] $etiquettes
 * @param int[]    $valeurs
 */
function etuHtmlClassement(array $etiquettes, array $valeurs, string $unite): string
{
    $valeurs = array_values(array_map('intval', $valeurs));
    $max = max($valeurs ?: [0]);
    $html = '<ul class="etu-competences">';
    foreach (array_values($etiquettes) as $i => $lib) {
        $v = $valeurs[$i] ?? 0;
        $html .= '<li class="etu-acquise"><span class="etu-competence-nom" title="' . e($lib) . '">' . e($lib) . '</span>'
               . sprintf('<span class="etu-competence-piste"><span style="--w: %d%%; --i: %d"></span></span>', $max > 0 ? (int)round(100 * $v / $max) : 0, $i)
               . '<span class="etu-competence-n">' . $v . ' ' . e($unite) . ($v > 1 ? 's' : '') . '</span></li>';
    }
    return $html . '</ul>';
}

/** Demi-jauge (arc de 180°) avec le pourcentage au centre : petite carte « taux de réponse ». */
function etuSvgJauge(int $pourcent): string
{
    $pourcent = max(0, min(100, $pourcent));
    $long = M_PI * 44;                                   // longueur du demi-cercle de rayon 44
    return '<svg class="etu-jauge" viewBox="0 0 100 58" role="img" aria-label="' . $pourcent . ' %">'
         . '<path class="etu-jauge-fond" d="M6 52 A44 44 0 0 1 94 52" pathLength="100"/>'
         . sprintf('<path class="etu-jauge-valeur" d="M6 52 A44 44 0 0 1 94 52" pathLength="100" stroke-dasharray="%d 100"/>', $pourcent)
         . '<text x="50" y="50" text-anchor="middle" class="etu-jauge-chiffre">' . $pourcent . '%</text></svg>';
}
