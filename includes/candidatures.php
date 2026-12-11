<?php
declare(strict_types=1);

/**
 * Transitions autorisées pour les statuts de candidature.
 */
const TRANSITIONS_CANDIDATURE = [
    'envoyee'            => ['en_cours_examen', 'preselectionnee', 'entretien_planifie', 'acceptee', 'refusee', 'retiree'],
    'en_cours_examen'    => ['preselectionnee', 'entretien_planifie', 'acceptee', 'refusee', 'retiree'],
    'preselectionnee'    => ['entretien_planifie', 'acceptee', 'refusee', 'retiree'],
    'entretien_planifie' => ['acceptee', 'refusee', 'retiree'],
    'acceptee'           => ['confirmee', 'retiree', 'refusee'],
    'refusee'            => [],
    'retiree'            => [],
    'confirmee'          => [],
];

const STATUTS_CANDIDATURE_META = [
    'envoyee'            => ['Envoyée',            'secondary'],
    'en_cours_examen'    => ['En cours d\'examen', 'info'],
    'preselectionnee'    => ['Présélectionnée',    'primary'],
    'entretien_planifie' => ['Entretien planifié', 'warning text-dark'],
    'acceptee'           => ['Acceptée',           'success'],
    'refusee'            => ['Refusée',            'danger'],
    'retiree'            => ['Retirée',            'dark'],
    'confirmee'          => ['Confirmée',          'success'],
];

const STATUTS_OFFRE_META = [
    'brouillon' => ['Brouillon', 'secondary'],
    'publiee'   => ['Publiée',   'success'],
    'cloturee'  => ['Clôturée',  'dark'],
    'expiree'   => ['Expirée',   'warning text-dark'],
    'masquee'   => ['Masquée',   'danger'],
];

const TYPES_STAGE = [
    'observation' => 'Stage d\'observation',
    'technique'   => 'Stage technique',
    'fin_etudes'  => 'Projet de fin d\'études (PFE)',
];

const MODES_STAGE = [
    'presentiel' => 'Présentiel',
    'distance'   => 'À distance',
    'hybride'    => 'Hybride',
];

/**
 * Contrat M3 : changerStatutCandidature($id, $statut, $userId)
 * Point UNIQUE pour changer un statut : vérifie la transition, écrit historique_candidature,
 * notifie l'étudiant (ou l'entreprise / resp. péda), et appelle creerStage() quand la candidature passe à 'confirmee'.
 *
 * @param array{motif_refus?: ?string, date_entretien?: ?string, lieu_entretien?: ?string} $options
 */
function changerStatutCandidature(int $candidatureId, string $statut, int $userId, array $options = []): void
{
    if (!array_key_exists($statut, TRANSITIONS_CANDIDATURE)) {
        throw new InvalidArgumentException('Statut de candidature invalide.');
    }

    $pdo = getPdo();
    $stmt = $pdo->prepare(
        'SELECT c.id, c.statut, c.offre_id, c.etudiant_id,
                o.titre AS offre_titre, o.entreprise_id,
                e.user_id AS etudiant_user_id, e.nom AS etudiant_nom, e.prenom AS etudiant_prenom, e.encadrant_pedago_id,
                ent.user_id AS entreprise_user_id, ent.raison_sociale
         FROM candidatures c
         JOIN offres o ON o.id = c.offre_id
         JOIN etudiants e ON e.id = c.etudiant_id
         JOIN entreprises ent ON ent.id = o.entreprise_id
         WHERE c.id = ?'
    );
    $stmt->execute([$candidatureId]);
    $cand = $stmt->fetch();

    if (!$cand) {
        throw new RuntimeException('Candidature introuvable.');
    }

    $ancien = (string)$cand['statut'];
    $autorisees = TRANSITIONS_CANDIDATURE[$ancien] ?? [];
    if (!in_array($statut, $autorisees, true)) {
        throw new RuntimeException('Transition de statut non autorisée (' . $ancien . ' → ' . $statut . ').');
    }

    $dejaEnTransaction = $pdo->inTransaction();
    if (!$dejaEnTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $sets = ['statut = ?'];
        $params = [$statut];

        if ($statut === 'refusee' && array_key_exists('motif_refus', $options)) {
            $sets[] = 'motif_refus = ?';
            $params[] = $options['motif_refus'];
        }
        if ($statut === 'entretien_planifie') {
            if (array_key_exists('date_entretien', $options)) {
                $sets[] = 'date_entretien = ?';
                $params[] = $options['date_entretien'];
            }
            if (array_key_exists('lieu_entretien', $options)) {
                $sets[] = 'lieu_entretien = ?';
                $params[] = $options['lieu_entretien'];
            }
        }

        $params[] = $candidatureId;
        $pdo->prepare('UPDATE candidatures SET ' . implode(', ', $sets) . ' WHERE id = ?')
            ->execute($params);

        $pdo->prepare(
            'INSERT INTO historique_candidature (candidature_id, ancien_statut, nouveau_statut, par_user_id)
             VALUES (?, ?, ?, ?)'
        )->execute([$candidatureId, $ancien, $statut, $userId]);

        // Notifications selon le nouveau statut
        $titre = (string)$cand['offre_titre'];
        $entrepriseNom = (string)$cand['raison_sociale'];
        $etudiantNom = trim((string)$cand['etudiant_prenom'] . ' ' . (string)$cand['etudiant_nom']);
        $etudiantUserId = (int)$cand['etudiant_user_id'];
        $entrepriseUserId = (int)$cand['entreprise_user_id'];

        $libelle = STATUTS_CANDIDATURE_META[$statut][0] ?? $statut;

        if ($statut === 'retiree') {
            notify(
                $entrepriseUserId,
                'candidature_statut',
                $etudiantNom . ' a retiré sa candidature pour « ' . $titre . ' ».',
                '/entreprise/candidatures.php?offre_id=' . (int)$cand['offre_id']
            );
        } elseif ($statut === 'confirmee') {
            notify(
                $entrepriseUserId,
                'stage',
                $etudiantNom . ' a confirmé le stage pour « ' . $titre . ' ».',
                '/entreprise/stagiaires.php'
            );
            // Le responsable pédagogique est prévenu par creerStage() (lien direct vers le stage).
            // On ne le notifie ici que si la création du stage n'a pas eu lieu (voir plus bas).
        } else {
            $msg = 'Votre candidature pour « ' . $titre . ' » (' . $entrepriseNom . ') est passée au statut : ' . $libelle . '.';
            if ($statut === 'entretien_planifie' && !empty($options['date_entretien'])) {
                $msg = 'Entretien planifié par ' . $entrepriseNom . ' pour « ' . $titre . ' » le ' . $options['date_entretien'] . '.';
            }
            notify($etudiantUserId, 'candidature_statut', $msg, '/etudiant/candidatures.php');

            if ($statut === 'acceptee') {
                $pedagoUserId = trouverUserIdPedago($cand['encadrant_pedago_id'] !== null ? (int)$cand['encadrant_pedago_id'] : null);
                if ($pedagoUserId !== null) {
                    notify(
                        $pedagoUserId,
                        'candidature_statut',
                        $etudiantNom . ' a été accepté(e) par ' . $entrepriseNom . ' pour « ' . $titre . ' ».',
                        '/pedago/stages.php'
                    );
                }
            }
        }

        if (!$dejaEnTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if (!$dejaEnTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Création du stage quand l'étudiant confirme (contrat M6)
    if ($statut === 'confirmee') {
        try {
            creerStage($candidatureId);
        } catch (LogicException) {
            // Stub M6 pas encore livré : on laisse la confirmation réussie sans planter,
            // et on prévient quand même le responsable pédagogique.
            $pedagoUserId = trouverUserIdPedago($cand['encadrant_pedago_id'] !== null ? (int)$cand['encadrant_pedago_id'] : null);
            if ($pedagoUserId !== null) {
                notify(
                    $pedagoUserId,
                    'stage',
                    'Stage confirmé à valider : ' . trim((string)$cand['etudiant_prenom'] . ' ' . (string)$cand['etudiant_nom'])
                        . ' chez ' . (string)$cand['raison_sociale'] . '.',
                    '/pedago/stages.php'
                );
            }
        }
    }
}

/** Retourne le user_id du responsable pédagogique si assigné. */
function trouverUserIdPedago(?int $pedagoId): ?int
{
    if ($pedagoId === null) {
        return null;
    }
    $stmt = getPdo()->prepare('SELECT user_id FROM responsables_pedago WHERE id = ?');
    $stmt->execute([$pedagoId]);
    $uid = $stmt->fetchColumn();
    return $uid === false ? null : (int)$uid;
}

/**
 * Passe automatiquement en 'expiree' les offres publiées dont la date limite est dépassée (T61).
 * Si $entrepriseId est fourni, limite la mise à jour à cette entreprise.
 */
function expirerOffresEchues(?int $entrepriseId = null): int
{
    $pdo = getPdo();
    if ($entrepriseId !== null) {
        $stmt = $pdo->prepare(
            "UPDATE offres SET statut = 'expiree'
             WHERE entreprise_id = ? AND statut = 'publiee' AND date_limite IS NOT NULL AND date_limite < CURDATE()"
        );
        $stmt->execute([$entrepriseId]);
    } else {
        $stmt = $pdo->prepare(
            "UPDATE offres SET statut = 'expiree'
             WHERE statut = 'publiee' AND date_limite IS NOT NULL AND date_limite < CURDATE()"
        );
        $stmt->execute();
    }
    return $stmt->rowCount();
}

/** Badge HTML sécurisé pour un statut de candidature. */
function badgeStatutCandidature(string $statut): string
{
    [$libelle, $classe] = STATUTS_CANDIDATURE_META[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($classe) . '">' . e($libelle) . '</span>';
}

/** Badge HTML sécurisé pour un statut d'offre. */
function badgeStatutOffre(string $statut): string
{
    [$libelle, $classe] = STATUTS_OFFRE_META[$statut] ?? [$statut, 'secondary'];
    return '<span class="badge bg-' . e($classe) . '">' . e($libelle) . '</span>';
}

/** Badge HTML coloré pour un score de matching (0..100). */
function badgeScoreMatching(?int $score): string
{
    if ($score === null) {
        return '<span class="badge bg-light text-muted border">—</span>';
    }
    $classe = $score >= 75 ? 'success' : ($score >= 50 ? 'warning text-dark' : 'danger');
    return '<span class="badge bg-' . $classe . '">' . (int)$score . ' %</span>';
}

/** Charge le profil entreprise connecté (403 si absent). */
function exigerEntrepriseConnectee(): array
{
    $user = requireRole('entreprise');
    $stmt = getPdo()->prepare('SELECT * FROM entreprises WHERE user_id = ?');
    $stmt->execute([(int)$user['id']]);
    $ent = $stmt->fetch();
    if (!$ent) {
        erreur(403, 'Profil entreprise introuvable.');
    }
    return $ent;
}
