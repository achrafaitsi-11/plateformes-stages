<?php
declare(strict_types=1);

/**
 * Module M6 : gestion des stages, transitions de statut, journal d'activités et rapports.
 * Les constantes sont préfixées STAGES_ / RAPPORTS_ pour éviter tout conflit avec les vues.
 */
const STAGES_STATUTS_META = [
    'a_valider'           => ['À valider',           'warning text-dark'],
    'valide'              => ['Validé',              'info'],
    'en_cours'            => ['En cours',            'primary'],
    'rapport_depose'      => ['Rapport déposé',      'secondary'],
    'rapport_en_revision' => ['Rapport en révision', 'info'],
    'rapport_valide'      => ['Rapport validé',      'success'],
    'termine'             => ['Terminé',             'success'],
    'refuse'              => ['Refusé',              'danger'],
    'annule'              => ['Annulé',              'dark'],
];

const STAGES_TRANSITIONS = [
    'a_valider'           => ['valide', 'en_cours', 'refuse', 'annule'],
    'valide'              => ['en_cours', 'rapport_depose', 'annule'],
    'en_cours'            => ['rapport_depose', 'termine', 'annule'],
    'rapport_depose'      => ['rapport_en_revision', 'rapport_valide', 'termine'],
    'rapport_en_revision' => ['rapport_depose', 'rapport_valide', 'termine'],
    'rapport_valide'      => ['termine'],
    'termine'             => [],
    'refuse'              => [],
    'annule'              => [],
];

const RAPPORTS_STATUTS_META = [
    'depose'      => ['Déposé',      'secondary'],
    'en_revision' => ['En révision', 'info'],
    'a_corriger'  => ['À corriger',  'warning text-dark'],
    'valide'      => ['Validé',      'success'],
];

/** Retourne un badge Bootstrap pour un statut de stage. */
function badgeStatutStage(string $statut): string
{
    [$libelle, $classe] = STAGES_STATUTS_META[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($classe) . '">' . e($libelle) . '</span>';
}

/** Retourne un badge Bootstrap pour un statut de rapport. */
function badgeStatutRapport(string $statut): string
{
    [$libelle, $classe] = RAPPORTS_STATUTS_META[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($classe) . '">' . e($libelle) . '</span>';
}

/**
 * Contrat M6 : creerStage($candidatureId) : crée la ligne stages à partir d'une candidature confirmée.
 * Retourne l'id du stage créé (ou existant si déjà créé).
 */
function creerStage(int $candidatureId): int
{
    $pdo = getPdo();

    // Idempotence : si le stage existe déjà pour cette candidature, on renvoie son id.
    $existant = $pdo->prepare('SELECT id FROM stages WHERE candidature_id = ?');
    $existant->execute([$candidatureId]);
    $stageExistantId = $existant->fetchColumn();
    if ($stageExistantId !== false) {
        return (int)$stageExistantId;
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.statut, c.etudiant_id, c.offre_id,
                o.entreprise_id, o.titre AS offre_titre, o.date_debut, o.date_fin, o.duree_semaines,
                e.nom AS etu_nom, e.prenom AS etu_prenom, e.user_id AS etu_user_id, e.encadrant_pedago_id,
                en.raison_sociale,
                rp.user_id AS ped_user_id
         FROM candidatures c
         JOIN offres o ON o.id = c.offre_id
         JOIN etudiants e ON e.id = c.etudiant_id
         JOIN entreprises en ON en.id = o.entreprise_id
         LEFT JOIN responsables_pedago rp ON rp.id = e.encadrant_pedago_id
         WHERE c.id = ?'
    );
    $stmt->execute([$candidatureId]);
    $cand = $stmt->fetch();

    if (!$cand) {
        throw new InvalidArgumentException('Candidature introuvable.');
    }
    if ($cand['statut'] !== 'confirmee') {
        throw new RuntimeException('Un stage ne peut être créé que pour une candidature confirmée.');
    }

    $dateDebut = $cand['date_debut'] ?: null;
    $dateFin = $cand['date_fin'] ?: null;
    if ($dateDebut !== null && $dateFin === null && !empty($cand['duree_semaines'])) {
        $dateFin = date('Y-m-d', strtotime($dateDebut . ' +' . (int)$cand['duree_semaines'] . ' weeks'));
    }

    $ins = $pdo->prepare(
        "INSERT INTO stages
            (candidature_id, etudiant_id, entreprise_id, offre_id, encadrant_pedago_id, sujet, date_debut, date_fin, statut)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'a_valider')"
    );
    $ins->execute([
        $candidatureId,
        (int)$cand['etudiant_id'],
        (int)$cand['entreprise_id'],
        (int)$cand['offre_id'],
        $cand['encadrant_pedago_id'] !== null ? (int)$cand['encadrant_pedago_id'] : null,
        mb_substr((string)$cand['offre_titre'], 0, 255),
        $dateDebut,
        $dateFin,
    ]);
    $stageId = (int)$pdo->lastInsertId();

    journaliser('stage_cree', 'stage #' . $stageId . ' (candidature #' . $candidatureId . ')');

    $etuNom = trim($cand['etu_prenom'] . ' ' . $cand['etu_nom']);
    $msg = 'Nouveau stage à valider : ' . $etuNom . ' chez ' . $cand['raison_sociale'] . ' (« ' . $cand['offre_titre'] . ' »).';
    if (!empty($cand['ped_user_id'])) {
        notify((int)$cand['ped_user_id'], 'stage', $msg, '/pedago/valider_stage.php?id=' . $stageId);
    } else {
        // Sinon on notifie les responsables pédagogiques actifs.
        $pedagos = $pdo->query("SELECT id FROM users WHERE role = 'pedago' AND statut = 'actif'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($pedagos as $pedUserId) {
            notify((int)$pedUserId, 'stage', $msg, '/pedago/valider_stage.php?id=' . $stageId);
        }
    }

    return $stageId;
}

/**
 * Transition contrôlée du statut d'un stage avec journalisation et notification.
 */
function transitionStatutStage(int $stageId, string $nouveauStatut, ?string $commentaire = null): void
{
    if (!array_key_exists($nouveauStatut, STAGES_TRANSITIONS)) {
        throw new InvalidArgumentException('Statut de stage invalide.');
    }

    $pdo = getPdo();
    $stmt = $pdo->prepare(
        'SELECT s.id, s.statut, s.sujet,
                e.user_id AS etu_user_id,
                en.user_id AS ent_user_id,
                o.titre AS offre_titre
         FROM stages s
         JOIN etudiants e ON e.id = s.etudiant_id
         JOIN entreprises en ON en.id = s.entreprise_id
         JOIN offres o ON o.id = s.offre_id
         WHERE s.id = ?'
    );
    $stmt->execute([$stageId]);
    $stage = $stmt->fetch();

    if (!$stage) {
        throw new InvalidArgumentException('Stage introuvable.');
    }

    $actuel = (string)$stage['statut'];
    if ($actuel === $nouveauStatut) {
        return;
    }

    $autorises = STAGES_TRANSITIONS[$actuel] ?? [];
    if (!in_array($nouveauStatut, $autorises, true)) {
        throw new RuntimeException('Transition de stage non autorisée (' . $actuel . ' -> ' . $nouveauStatut . ').');
    }

    $pdo->prepare('UPDATE stages SET statut = ? WHERE id = ?')->execute([$nouveauStatut, $stageId]);
    journaliser('stage_statut', 'stage #' . $stageId . ' : ' . $actuel . ' -> ' . $nouveauStatut . ($commentaire ? ' | ' . $commentaire : ''));

    $libelle = STAGES_STATUTS_META[$nouveauStatut][0] ?? $nouveauStatut;
    $titre = (string)($stage['sujet'] ?: $stage['offre_titre']);
    notify(
        (int)$stage['etu_user_id'],
        'stage_statut',
        'Statut de votre stage « ' . $titre . ' » mis à jour : ' . $libelle . '.',
        '/etudiant/mon_stage.php'
    );
    notify(
        (int)$stage['ent_user_id'],
        'stage_statut',
        'Statut du stage « ' . $titre . ' » mis à jour : ' . $libelle . '.',
        '/entreprise/stagiaires.php'
    );
}
