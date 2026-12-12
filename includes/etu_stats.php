<?php
/**
 * Statistiques et indicateurs du tableau de bord étudiant (M4).
 * ---------------------------------------------------------------------------
 * Chaque fonction fait une seule chose et renvoie un tableau simple, prêt à afficher.
 * Toutes les requêtes sont préparées et limitées à l'étudiant connecté
 * (paramètre $etudiantId, jamais lu dans l'URL).
 *
 * Indicateurs proposés :
 *  - activité : candidatures par semaine sur 12 semaines, envoyées ces 7 derniers jours ;
 *  - entonnoir : combien de candidatures ont atteint chaque étape (d'après l'historique) ;
 *  - taux de réponse, taux d'entretien, délai moyen de première réponse ;
 *  - marché : offres ouvertes, part rémunérée, gratification et durée moyennes, modes, villes ;
 *  - compétences les plus demandées et part que l'étudiant maîtrise déjà ;
 *  - affinité des offres avec le profil (score officiel calculerScore() de M5, voir etuAffinite) ;
 *  - échéances proches et activité récente.
 */

/** Condition SQL d'une offre « ouverte » (alias o = offres, en = entreprises). */
const ETU_SQL_OFFRE_OUVERTE = "o.statut = 'publiee' AND (o.date_limite IS NULL OR o.date_limite >= CURDATE()) AND en.statut_validation = 'validee'";

/**
 * Candidatures envoyées par semaine (12 dernières semaines, du lundi au dimanche).
 * @return array{etiquettes: string[], valeurs: int[], semaine: int}
 */
function etuStatActivite(PDO $pdo, int $etudiantId, int $nbSemaines = 12): array
{
    // Lundis des semaines affichées, du plus ancien au plus récent
    $lundiActuel = strtotime('monday this week');
    $lundis = [];
    for ($i = $nbSemaines - 1; $i >= 0; $i--) {
        $lundis[] = date('Y-m-d', strtotime("-$i week", $lundiActuel));
    }
    $q = $pdo->prepare(
        "SELECT DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY) AS lundi, COUNT(*) AS n
         FROM candidatures WHERE etudiant_id = ? AND created_at >= ? GROUP BY lundi"
    );
    $q->execute([$etudiantId, $lundis[0]]);
    $parLundi = $q->fetchAll(PDO::FETCH_KEY_PAIR);

    $q = $pdo->prepare('SELECT COUNT(*) FROM candidatures WHERE etudiant_id = ? AND created_at >= NOW() - INTERVAL 7 DAY');
    $q->execute([$etudiantId]);

    return [
        'etiquettes' => array_map(fn($l) => date('d/m', strtotime($l)), $lundis),
        'valeurs'    => array_map(fn($l) => (int)($parLundi[$l] ?? 0), $lundis),
        'semaine'    => (int)$q->fetchColumn(),
    ];
}

/**
 * Entonnoir : nombre de candidatures ayant ATTEINT chaque étape.
 * On regarde le statut actuel ET l'historique : une candidature présélectionnée puis
 * refusée compte bien dans « Présélection ou entretien ».
 * Les candidatures retirées par l'étudiant sont exclues des taux.
 */
function etuStatEntonnoir(PDO $pdo, int $etudiantId): array
{
    $q = $pdo->prepare('SELECT id, statut FROM candidatures WHERE etudiant_id = ?');
    $q->execute([$etudiantId]);
    $statuts = [];                                  // id => liste des statuts connus
    foreach ($q->fetchAll() as $c) {
        $statuts[(int)$c['id']] = [$c['statut']];
    }
    $q = $pdo->prepare(
        'SELECT h.candidature_id, h.nouveau_statut FROM historique_candidature h
         JOIN candidatures c ON c.id = h.candidature_id WHERE c.etudiant_id = ?'
    );
    $q->execute([$etudiantId]);
    foreach ($q->fetchAll() as $h) {
        $statuts[(int)$h['candidature_id']][] = $h['nouveau_statut'];
    }

    $etapes = [
        'envoyees'  => 0,   // toutes, sauf retirées avant toute réponse
        'examinees' => 0,   // l'entreprise a réagi (n'importe quel statut après « envoyée »)
        'retenues'  => 0,   // présélection, entretien, acceptée ou confirmée
        'acceptees' => 0,   // acceptée ou confirmée
    ];
    $reponse = ['en_cours_examen', 'preselectionnee', 'entretien_planifie', 'acceptee', 'refusee', 'confirmee'];
    $retenue = ['preselectionnee', 'entretien_planifie', 'acceptee', 'confirmee'];
    foreach ($statuts as $liste) {
        $aEuReponse = (bool)array_intersect($liste, $reponse);
        if (in_array('retiree', $liste, true) && !$aEuReponse) {
            continue;                                // retirée sans réponse : ne compte pas
        }
        $etapes['envoyees']++;
        $etapes['examinees'] += $aEuReponse ? 1 : 0;
        $etapes['retenues']  += array_intersect($liste, $retenue) ? 1 : 0;
        $etapes['acceptees'] += array_intersect($liste, ['acceptee', 'confirmee']) ? 1 : 0;
    }
    $base = max($etapes['envoyees'], 1);
    $etapes['taux_reponse']   = (int)round(100 * $etapes['examinees'] / $base);
    $etapes['taux_entretien'] = (int)round(100 * $etapes['retenues'] / $base);
    $etapes['taux_succes']    = (int)round(100 * $etapes['acceptees'] / $base);
    return $etapes;
}

/** Délai moyen (en jours) entre l'envoi et la première réaction de l'entreprise ; null si aucune. */
function etuStatDelaiReponse(PDO $pdo, int $etudiantId): ?float
{
    $q = $pdo->prepare(
        "SELECT AVG(GREATEST(TIMESTAMPDIFF(HOUR, c.created_at, h.premiere), 0))
         FROM candidatures c
         JOIN (SELECT candidature_id, MIN(date) AS premiere FROM historique_candidature
               WHERE nouveau_statut NOT IN ('envoyee', 'retiree') GROUP BY candidature_id) h
           ON h.candidature_id = c.id
         WHERE c.etudiant_id = ?"
    );
    $q->execute([$etudiantId]);
    $heures = $q->fetchColumn();
    return $heures === null || $heures === false ? null : round((float)$heures / 24, 1);
}

/** Le marché des stages : chiffres sur l'ensemble des offres ouvertes. */
function etuStatMarche(PDO $pdo): array
{
    $m = $pdo->query(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(o.created_at >= NOW() - INTERVAL 7 DAY), 0) AS nouvelles,
                COALESCE(SUM(o.remunere), 0) AS remunerees,
                AVG(CASE WHEN o.remunere = 1 AND o.montant > 0 THEN o.montant END) AS montant_moyen,
                AVG(o.duree_semaines) AS duree_moyenne,
                COALESCE(SUM(o.mode = 'presentiel'), 0) AS presentiel,
                COALESCE(SUM(o.mode = 'hybride'), 0) AS hybride,
                COALESCE(SUM(o.mode = 'distance'), 0) AS distance
         FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         WHERE " . ETU_SQL_OFFRE_OUVERTE
    )->fetch();
    $villes = $pdo->query(
        "SELECT o.ville, COUNT(*) AS n FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         WHERE " . ETU_SQL_OFFRE_OUVERTE . " AND o.ville IS NOT NULL AND o.ville <> ''
         GROUP BY o.ville ORDER BY n DESC, o.ville LIMIT 3"
    )->fetchAll();
    $total = (int)$m['total'];
    return [
        'total'         => $total,
        'nouvelles'     => (int)$m['nouvelles'],
        'pct_remunere'  => $total ? (int)round(100 * (int)$m['remunerees'] / $total) : 0,
        'montant_moyen' => $m['montant_moyen'] !== null ? (int)round((float)$m['montant_moyen']) : null,
        'duree_moyenne' => $m['duree_moyenne'] !== null ? (int)round((float)$m['duree_moyenne']) : null,
        'modes'         => [
            ['Présentiel', (int)$m['presentiel'], 'glacier-deep'],
            ['Hybride',    (int)$m['hybride'],    'glacier'],
            ['À distance', (int)$m['distance'],   'rouge'],
        ],
        'villes'        => $villes,
    ];
}

/**
 * Compétences les plus demandées dans les offres ouvertes, et si l'étudiant les possède.
 * Renvoie aussi le taux de couverture : part des compétences demandées que l'étudiant a déjà.
 */
function etuStatCompetencesMarche(PDO $pdo, int $etudiantId): array
{
    $q = $pdo->prepare(
        "SELECT c.nom, COUNT(DISTINCT oc.offre_id) AS n, MAX(ce.etudiant_id IS NOT NULL) AS possede
         FROM offre_competences oc
         JOIN offres o ON o.id = oc.offre_id JOIN entreprises en ON en.id = o.entreprise_id
         JOIN competences c ON c.id = oc.competence_id
         LEFT JOIN competences_etudiant ce ON ce.competence_id = c.id AND ce.etudiant_id = ?
         WHERE " . ETU_SQL_OFFRE_OUVERTE . "
         GROUP BY c.id, c.nom ORDER BY n DESC, c.nom LIMIT 6"
    );
    $q->execute([$etudiantId]);
    $top = $q->fetchAll();

    $q = $pdo->prepare(
        "SELECT COUNT(DISTINCT oc.competence_id) AS demandees, COUNT(DISTINCT ce.competence_id) AS possedees
         FROM offre_competences oc
         JOIN offres o ON o.id = oc.offre_id JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN competences_etudiant ce ON ce.competence_id = oc.competence_id AND ce.etudiant_id = ?
         WHERE " . ETU_SQL_OFFRE_OUVERTE
    );
    $q->execute([$etudiantId]);
    $cov = $q->fetch();
    $demandees = (int)$cov['demandees'];
    return [
        'top'        => $top,
        'max'        => $top ? max(array_map(fn($t) => (int)$t['n'], $top)) : 1,
        'couverture' => $demandees ? (int)round(100 * (int)$cov['possedees'] / $demandees) : 0,
        'demandees'  => $demandees,
    ];
}

/**
 * Affinité d'une offre avec le profil (0 à 100) : c'est le score officiel de matching
 * (calculerScore() de includes/matching.php), pour que le tableau de bord affiche
 * le même chiffre que celui enregistré sur les candidatures.
 * $prefs : idéalement l'étudiant chargé par chargerEtudiantMatching() (préférences,
 * filière, compétences). $offre : une ligne d'offres, avec 'competences' si déjà connues.
 */
function etuAffinite(array $offre, array $prefs): int
{
    return calculerScore($prefs, $offre);
}

/** Score minimum (%) pour recommander une offre à l'étudiant (cahier des charges §9.4). */
const ETU_SEUIL_RECOMMANDATION = 40;

/**
 * Offres ouvertes auxquelles l'étudiant n'a pas encore postulé, triées par affinité
 * (même périmètre et même ordre que etudiant/matching.php).
 * Chaque offre renvoyée a aussi 'communes' et 'manquantes' : noms des compétences demandées
 * que l'étudiant possède / ne possède pas.
 * @return array{offres: array, pour_moi: int}  pour_moi = nombre d'offres à 60 % ou plus
 */
function etuStatOffresPourMoi(PDO $pdo, int $etudiantId, int $limite = 4): array
{
    // Étudiant chargé une seule fois (préférences + filière + compétences).
    $etudiant = chargerEtudiantMatching($etudiantId) ?? ['competences' => []];

    $q = $pdo->prepare(
        "SELECT o.id, o.titre, o.ville, o.mode, o.type_stage, o.categorie_id, o.remunere, o.montant,
                o.duree_semaines, o.niveaux_vises, o.filieres_visees, en.raison_sociale,
                (SELECT COUNT(*) FROM offre_competences oc WHERE oc.offre_id = o.id) AS requis,
                (SELECT COUNT(*) FROM offre_competences oc
                   JOIN competences_etudiant ce ON ce.competence_id = oc.competence_id AND ce.etudiant_id = ?
                  WHERE oc.offre_id = o.id) AS commun
         FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN candidatures c ON c.offre_id = o.id AND c.etudiant_id = ?
         WHERE " . ETU_SQL_OFFRE_OUVERTE . " AND c.id IS NULL"
    );
    $q->execute([$etudiantId, $etudiantId]);
    $offres = $q->fetchAll();

    // Compétences de toutes ces offres en une seule requête (pas une requête par offre).
    $competences = [];
    $noms = [];   // [competence_id => nom]
    if ($offres) {
        $ids = array_map(fn($o) => (int)$o['id'], $offres);
        $q = $pdo->prepare(
            'SELECT oc.offre_id, oc.competence_id, oc.obligatoire, co.nom
             FROM offre_competences oc JOIN competences co ON co.id = oc.competence_id
             WHERE oc.offre_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             ORDER BY oc.obligatoire DESC, co.nom'
        );
        $q->execute($ids);
        foreach ($q->fetchAll() as $l) {
            $competences[(int)$l['offre_id']][(int)$l['competence_id']] = (int)$l['obligatoire'];
            $noms[(int)$l['competence_id']] = $l['nom'];
        }
    }

    foreach ($offres as &$o) {
        $o['competences'] = $competences[(int)$o['id']] ?? [];
        $o['affinite'] = etuAffinite($o, $etudiant);
    }
    unset($o);
    usort($offres, fn($a, $b) => $b['affinite'] <=> $a['affinite'] ?: (int)$b['id'] <=> (int)$a['id']);

    // Compétences en commun / manquantes : seulement pour les offres renvoyées.
    $meilleures = array_slice($offres, 0, $limite);
    foreach ($meilleures as &$o) {
        $manquantes = detailScore($etudiant, $o)['manquantes'];
        $communes = array_diff(array_keys($o['competences']), $manquantes);
        $enNoms = fn(array $ids) => array_values(array_map(fn($id) => $noms[$id], $ids));
        $o['communes'] = $enNoms($communes);
        $o['manquantes'] = $enNoms($manquantes);
    }
    unset($o);
    return [
        'offres'   => $meilleures,
        'pour_moi' => count(array_filter($offres, fn($o) => $o['affinite'] >= 60)),
    ];
}

/** Offres ouvertes dont la date limite tombe dans les 30 jours (favoris d'abord). */
function etuStatEcheances(PDO $pdo, int $etudiantId, int $limite = 4): array
{
    $q = $pdo->prepare(
        "SELECT o.id, o.titre, o.date_limite, DATEDIFF(o.date_limite, CURDATE()) AS jours,
                (f.offre_id IS NOT NULL) AS favori, (c.id IS NOT NULL) AS postule
         FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN favoris f ON f.offre_id = o.id AND f.etudiant_id = ?
         LEFT JOIN candidatures c ON c.offre_id = o.id AND c.etudiant_id = ?
         WHERE " . ETU_SQL_OFFRE_OUVERTE . " AND o.date_limite IS NOT NULL
           AND o.date_limite <= CURDATE() + INTERVAL 30 DAY
         ORDER BY favori DESC, postule ASC, o.date_limite ASC LIMIT " . (int)$limite
    );
    $q->execute([$etudiantId, $etudiantId]);
    return $q->fetchAll();
}

/** Six derniers événements : candidatures envoyées, changements de statut, favoris ajoutés. */
function etuStatActiviteRecente(PDO $pdo, int $etudiantId): array
{
    $q = $pdo->prepare(
        "(SELECT 'statut' AS genre, h.nouveau_statut AS info, h.date AS quand, o.titre
            FROM historique_candidature h
            JOIN candidatures c ON c.id = h.candidature_id JOIN offres o ON o.id = c.offre_id
           WHERE c.etudiant_id = ? AND h.ancien_statut IS NOT NULL)
         UNION ALL
         (SELECT 'envoi', 'envoyee', c.created_at, o.titre
            FROM candidatures c JOIN offres o ON o.id = c.offre_id WHERE c.etudiant_id = ?)
         UNION ALL
         (SELECT 'favori', '', f.created_at, o.titre
            FROM favoris f JOIN offres o ON o.id = f.offre_id WHERE f.etudiant_id = ?)
         ORDER BY quand DESC LIMIT 6"
    );
    $q->execute([$etudiantId, $etudiantId, $etudiantId]);
    return $q->fetchAll();
}

/** « il y a 3 jours », « il y a 2 h »… pour la frise d'activité. */
function etuIlYa(string $dateHeure): string
{
    $s = time() - strtotime($dateHeure);
    if ($s < 3600) {
        return 'il y a ' . max(1, intdiv($s, 60)) . ' min';
    }
    if ($s < 86400) {
        return 'il y a ' . intdiv($s, 3600) . ' h';
    }
    $j = intdiv($s, 86400);
    return $j === 1 ? 'hier' : ($j < 30 ? "il y a $j jours" : 'le ' . date('d/m/Y', strtotime($dateHeure)));
}


/**
 * Candidatures envoyées par jour (14 derniers jours, aujourd'hui compris).
 * @return array{etiquettes: string[], valeurs: int[]}
 */
function etuStatActiviteJours(PDO $pdo, int $etudiantId, int $nbJours = 14): array
{
    $jours = [];
    for ($i = $nbJours - 1; $i >= 0; $i--) {
        $jours[] = date('Y-m-d', strtotime("-$i day"));
    }
    $q = $pdo->prepare(
        'SELECT DATE(created_at) AS jour, COUNT(*) AS n FROM candidatures
         WHERE etudiant_id = ? AND created_at >= ? GROUP BY jour'
    );
    $q->execute([$etudiantId, $jours[0]]);
    $parJour = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        'etiquettes' => array_map(fn($j) => date('d/m', strtotime($j)), $jours),
        'valeurs'    => array_map(fn($j) => (int)($parJour[$j] ?? 0), $jours),
    ];
}

/** Réponses des entreprises reçues ces 7 derniers jours (changements de statut autres qu'envoi / retrait). */
function etuStatReponsesSemaine(PDO $pdo, int $etudiantId): int
{
    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM historique_candidature h JOIN candidatures c ON c.id = h.candidature_id
         WHERE c.etudiant_id = ? AND h.date >= NOW() - INTERVAL 7 DAY
           AND h.nouveau_statut NOT IN ('envoyee', 'retiree')"
    );
    $q->execute([$etudiantId]);
    return (int)$q->fetchColumn();
}

/**
 * Derniers messages reçus (expéditeur = entreprise de l'offre quand le message vient d'une candidature).
 * @return array<int, array{nom: string, texte: string, lu: bool, quand: string}>
 */
function etuStatMessagesRecents(PDO $pdo, int $userId, int $limite = 3): array
{
    $q = $pdo->prepare(
        "SELECT m.contenu, m.lu, m.created_at, en.raison_sociale
         FROM messages m
         LEFT JOIN candidatures c ON c.id = m.candidature_id
         LEFT JOIN offres o ON o.id = c.offre_id
         LEFT JOIN entreprises en ON en.id = o.entreprise_id
         WHERE m.destinataire_id = ? ORDER BY m.created_at DESC, m.id DESC LIMIT " . (int)$limite
    );
    $q->execute([$userId]);
    $res = [];
    foreach ($q->fetchAll() as $m) {
        $res[] = [
            'nom'   => (string)($m['raison_sociale'] ?: 'Équipe stages'),
            'texte' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string)$m['contenu'])), 0, 70, '…'),
            'lu'    => (bool)$m['lu'],
            'quand' => (string)$m['created_at'],
        ];
    }
    return $res;
}
