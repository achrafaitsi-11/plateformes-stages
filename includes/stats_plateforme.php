<?php
declare(strict_types=1);

/**
 * Statistiques de la plateforme (M5), partagées par admin/index.php et admin/statistiques.php :
 * une seule requête par indicateur, donc les mêmes chiffres sur les deux pages.
 */

/**
 * Étudiants placés : candidature acceptée (ou confirmée), ou stage non refusé / non annulé.
 * @return array{places:int, total:int, taux:int}  taux en % (0 s'il n'y a aucun étudiant)
 */
function statPlacement(PDO $pdo): array
{
    $total = (int)$pdo->query('SELECT COUNT(*) FROM etudiants')->fetchColumn();
    $places = (int)$pdo->query(
        "SELECT COUNT(*) FROM etudiants e
         WHERE EXISTS (SELECT 1 FROM candidatures c WHERE c.etudiant_id = e.id AND c.statut IN ('acceptee', 'confirmee'))
            OR EXISTS (SELECT 1 FROM stages s WHERE s.etudiant_id = e.id AND s.statut NOT IN ('refuse', 'annule'))"
    )->fetchColumn();
    return ['places' => $places, 'total' => $total, 'taux' => $total > 0 ? (int)round(100 * $places / $total) : 0];
}

/**
 * Offres publiées par domaine, du plus grand au plus petit.
 * @return array<int, array{libelle:string, n:int|string}>
 */
function statOffresParDomaine(PDO $pdo): array
{
    return $pdo->query(
        "SELECT COALESCE(cat.nom, 'Sans domaine') AS libelle, COUNT(*) AS n
         FROM offres o LEFT JOIN categories cat ON cat.id = o.categorie_id
         WHERE o.statut = 'publiee'
         GROUP BY libelle ORDER BY n DESC, libelle"
    )->fetchAll();
}

/**
 * Candidatures par mois sur les 12 derniers mois (mois vides à 0).
 * @return array{etiquettes:string[], valeurs:int[]}
 */
function statCandidaturesParMois(PDO $pdo): array
{
    $debut = date('Y-m-01', strtotime('first day of -11 months'));
    $q = $pdo->prepare(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS mois, COUNT(*) AS n
         FROM candidatures WHERE created_at >= ? GROUP BY mois"
    );
    $q->execute([$debut]);
    $nbParMois = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    $nomsMois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $etiquettes = [];
    $valeurs = [];
    for ($i = 0; $i < 12; $i++) {
        $t = strtotime($debut . " +$i months");
        $etiquettes[] = $nomsMois[(int)date('n', $t)] . ' ' . date('y', $t);
        $valeurs[] = (int)($nbParMois[date('Y-m', $t)] ?? 0);
    }
    return ['etiquettes' => $etiquettes, 'valeurs' => $valeurs];
}
