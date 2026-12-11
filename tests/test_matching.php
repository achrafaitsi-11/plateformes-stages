<?php
/**
 * Tests du calcul de score (M5), sans base de données.
 * Lancer : php tests/test_matching.php
 */
declare(strict_types=1);

require __DIR__ . '/../includes/matching.php';

$echecs = 0;
function verifier(string $nom, bool $ok, string $detail = ''): void
{
    global $echecs;
    echo ($ok ? '  OK   ' : '  ECHEC ') . $nom . ($ok || $detail === '' ? '' : " ($detail)") . "\n";
    if (!$ok) {
        $echecs++;
    }
}

$offre = [
    'categorie_id' => 3, 'type_stage' => 'fin_etudes', 'mode' => 'hybride', 'ville' => 'Casablanca',
    'duree_semaines' => 16, 'remunere' => 1, 'montant' => 3000,
    'niveaux_vises' => '["5eme annee"]', 'filieres_visees' => null,
    'competences' => [17 => 1, 18 => 1, 20 => 0],   // PHP, MySQL obligatoires ; JavaScript souhaitée
];
$parfait = [
    'pref_domaine_id' => 3, 'pref_type' => 'fin_etudes', 'pref_mode' => 'hybride',
    'pref_villes' => '["Casablanca","Rabat"]', 'pref_duree_min' => 12, 'pref_duree_max' => 24,
    'pref_remuneration' => 2000, 'niveau' => '5eme annee', 'ville' => 'El Jadida',
    'competences' => [17 => 'avance', 18 => 'avance', 20 => 'avance'],
];

echo "tauxCompetences\n";
verifier('offre sans compétence => null', tauxCompetences([], [1 => 'avance']) === null);
verifier('tout possédé au niveau avancé => 1', tauxCompetences([1 => 1, 2 => 0], [1 => 'avance', 2 => 'avance']) === 1.0);
verifier('rien possédé => 0', tauxCompetences([1 => 1], []) === 0.0);
verifier('obligatoire compte double', abs(tauxCompetences([1 => 1, 2 => 0], [1 => 'avance']) - 2 / 3) < 1e-9);

echo "calculerScore\n";
$s = calculerScore($parfait, $offre);
verifier('profil parfait => 100', $s === 100, "obtenu $s");

$vide = ['competences' => []];
$s = calculerScore($vide, $offre);
verifier('profil vide : entre 0 et 100', $s >= 0 && $s <= 100, "obtenu $s");

$s = calculerScore($parfait, ['competences' => []] + $offre);
verifier('offre sans compétence : pas de division par zéro', $s === 100, "obtenu $s");

$moyen = ['competences' => [17 => 'debutant']] + $parfait;
$s = calculerScore($moyen, $offre);
verifier('moins de compétences => score plus bas', $s < 100 && $s > 0, "obtenu $s");

$loin = ['pref_villes' => '["Oujda"]', 'pref_mode' => 'presentiel'] + $parfait;
$s = calculerScore($loin, $offre);
verifier('mauvaise ville et mode => score plus bas', $s < 100, "obtenu $s");

$s = calculerScore(['pref_villes' => '["Oujda"]', 'pref_mode' => 'distance'] + $parfait, ['mode' => 'distance'] + $offre);
verifier('offre à distance : la ville ne pénalise pas', $s === 100, "obtenu $s");

$d = detailScore($moyen, $offre);
verifier('detailScore liste les compétences manquantes', $d['manquantes'] === [18, 20], json_encode($d['manquantes']));
verifier('detailScore liste les obligatoires manquantes', $d['obligatoires_manquantes'] === [18], json_encode($d['obligatoires_manquantes']));
verifier('la somme des poids vaut 100', array_sum(MATCHING_POIDS) === 100);

echo $echecs === 0 ? "\nTous les tests passent.\n" : "\n$echecs test(s) en échec.\n";
exit($echecs === 0 ? 0 : 1);
