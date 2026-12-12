<?php
declare(strict_types=1);

/**
 * Messagerie liée à une candidature (texte seul).
 * Seuls les DEUX participants (l'étudiant et l'entreprise de l'offre) y accèdent : tout autre
 * utilisateur reçoit 403, même admin ou pédago (confidentialité des échanges).
 */
const MESSAGE_MAX_CARACTERES = 2000;

/** Infos de la candidature + user_id des deux participants, ou null si elle n'existe pas. */
function candidatureConversation(int $candidatureId): ?array
{
    $stmt = getPdo()->prepare(
        'SELECT c.id, c.statut, o.titre AS offre_titre,
                e.user_id AS etudiant_user_id, e.prenom, e.nom,
                en.user_id AS entreprise_user_id, en.raison_sociale
         FROM candidatures c
         JOIN offres o ON o.id = c.offre_id
         JOIN etudiants e ON e.id = c.etudiant_id
         JOIN entreprises en ON en.id = o.entreprise_id
         WHERE c.id = ?'
    );
    $stmt->execute([$candidatureId]);
    return $stmt->fetch() ?: null;
}

/** Retourne l'id de l'autre participant, ou null si $userId n'est pas participant. */
function interlocuteur(array $conv, int $userId): ?int
{
    if ((int)$conv['etudiant_user_id'] === $userId) {
        return (int)$conv['entreprise_user_id'];
    }
    if ((int)$conv['entreprise_user_id'] === $userId) {
        return (int)$conv['etudiant_user_id'];
    }
    return null;
}

/** Envoie un message et notifie le destinataire. Retourne false si le contenu est invalide. */
function envoyerMessage(array $conv, int $expediteurId, string $contenu): bool
{
    $contenu = trim($contenu);
    $dest = interlocuteur($conv, $expediteurId);
    if ($dest === null || $contenu === '' || mb_strlen($contenu) > MESSAGE_MAX_CARACTERES) {
        return false;
    }
    getPdo()->prepare('INSERT INTO messages (expediteur_id, destinataire_id, candidature_id, contenu) VALUES (?, ?, ?, ?)')
        ->execute([$expediteurId, $dest, (int)$conv['id'], $contenu]);
    notify($dest, 'message', 'Nouveau message : ' . $conv['offre_titre'], '/conversation.php?c=' . (int)$conv['id']);
    return true;
}

function listerMessages(int $candidatureId): array
{
    $stmt = getPdo()->prepare('SELECT id, expediteur_id, contenu, created_at FROM messages WHERE candidature_id = ? ORDER BY id');
    $stmt->execute([$candidatureId]);
    return $stmt->fetchAll();
}

function marquerMessagesLus(int $candidatureId, int $userId): void
{
    getPdo()->prepare('UPDATE messages SET lu = 1 WHERE candidature_id = ? AND destinataire_id = ? AND lu = 0')
        ->execute([$candidatureId, $userId]);
}

function nombreMessagesNonLus(int $userId): int
{
    $stmt = getPdo()->prepare('SELECT COUNT(*) FROM messages WHERE destinataire_id = ? AND lu = 0');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/** Conversations de l'utilisateur (une par candidature), avec dernier message et non-lus. */
function listerConversations(int $userId): array
{
    $stmt = getPdo()->prepare(
        'SELECT c.id, o.titre AS offre_titre, e.prenom, e.nom, en.raison_sociale,
                (SELECT COUNT(*) FROM messages m WHERE m.candidature_id = c.id AND m.destinataire_id = :u1 AND m.lu = 0) AS non_lus,
                (SELECT MAX(m.created_at) FROM messages m WHERE m.candidature_id = c.id) AS dernier
         FROM candidatures c
         JOIN offres o ON o.id = c.offre_id
         JOIN etudiants e ON e.id = c.etudiant_id
         JOIN entreprises en ON en.id = o.entreprise_id
         WHERE e.user_id = :u2 OR en.user_id = :u3
         ORDER BY (dernier IS NULL), dernier DESC, c.id DESC'
    );
    $stmt->execute(['u1' => $userId, 'u2' => $userId, 'u3' => $userId]);
    return $stmt->fetchAll();
}

/* ---------------------------------------------------------------------------
 * Fils liés à un stage (cahier des charges 11.3) : étudiant ↔ resp. péda et entreprise ↔ resp. péda.
 * Un fil = un stage + deux personnes. Qui peut écrire à qui :
 *   - le resp. péda qui voit le stage (pedagoPeutVoirStage) → l'étudiant ou l'entreprise du stage ;
 *   - l'étudiant ou l'entreprise du stage → son encadrant pédagogique, ou un resp. péda qui lui a déjà écrit sur ce stage.
 * Personne d'autre, ni admin : 403.
 * ------------------------------------------------------------------------- */

/** Infos du stage et user_id des participants possibles, ou null si le stage n'existe pas. */
function stageConversation(int $stageId): ?array
{
    $stmt = getPdo()->prepare(
        'SELECT s.id, s.statut, s.sujet, o.titre AS offre_titre,
                e.user_id AS etudiant_user_id, e.prenom, e.nom,
                en.user_id AS entreprise_user_id, en.raison_sociale,
                rp.user_id AS pedago_user_id, rp.prenom AS ped_prenom, rp.nom AS ped_nom
         FROM stages s
         JOIN offres o ON o.id = s.offre_id
         JOIN etudiants e ON e.id = s.etudiant_id
         JOIN entreprises en ON en.id = s.entreprise_id
         LEFT JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
         WHERE s.id = ?'
    );
    $stmt->execute([$stageId]);
    return $stmt->fetch() ?: null;
}

/** Nom affichable d'un utilisateur selon son rôle (étudiant, entreprise ou resp. péda). */
function nomInterlocuteur(int $userId): string
{
    $stmt = getPdo()->prepare(
        "SELECT u.role,
                COALESCE(CONCAT(e.prenom, ' ', e.nom), en.raison_sociale, CONCAT(rp.prenom, ' ', rp.nom), u.email) AS nom
         FROM users u
         LEFT JOIN etudiants e ON e.user_id = u.id
         LEFT JOIN entreprises en ON en.user_id = u.id
         LEFT JOIN responsables_pedago rp ON rp.user_id = u.id
         WHERE u.id = ?"
    );
    $stmt->execute([$userId]);
    $r = $stmt->fetch();
    return $r ? (string)$r['nom'] : 'Utilisateur';
}

/**
 * Personnes à qui $user peut écrire sur ce stage : [user_id => libellé].
 * Vide si $user n'a rien à faire sur ce stage.
 */
function interlocuteursStage(array $st, array $user): array
{
    $uid = (int)$user['id'];
    $liste = [];
    if ($user['role'] === 'pedago') {
        $pedagoId = currentProfileId('responsables_pedago');
        if ($pedagoId !== null && pedagoPeutVoirStage($pedagoId, (int)$st['id'])) {
            $liste[(int)$st['etudiant_user_id']] = 'Étudiant : ' . $st['prenom'] . ' ' . $st['nom'];
            $liste[(int)$st['entreprise_user_id']] = 'Entreprise : ' . $st['raison_sociale'];
        }
        return $liste;
    }
    if ($uid !== (int)$st['etudiant_user_id'] && $uid !== (int)$st['entreprise_user_id']) {
        return [];
    }
    if ($st['pedago_user_id'] !== null) {
        $liste[(int)$st['pedago_user_id']] = 'Encadrant pédagogique : ' . $st['ped_prenom'] . ' ' . $st['ped_nom'];
    }
    // Un resp. péda qui m'a déjà écrit sur ce stage (par ex. avant un changement d'encadrant) : je peux lui répondre.
    $stmt = getPdo()->prepare(
        "SELECT DISTINCT m.expediteur_id FROM messages m JOIN users u ON u.id = m.expediteur_id
         WHERE m.stage_id = ? AND m.destinataire_id = ? AND u.role = 'pedago'"
    );
    $stmt->execute([(int)$st['id'], $uid]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $pid) {
        $liste[(int)$pid] ??= 'Resp. pédagogique : ' . nomInterlocuteur((int)$pid);
    }
    return $liste;
}

function envoyerMessageStage(array $st, int $expediteurId, int $destinataireId, string $contenu): bool
{
    $contenu = trim($contenu);
    if ($contenu === '' || mb_strlen($contenu) > MESSAGE_MAX_CARACTERES) {
        return false;
    }
    getPdo()->prepare('INSERT INTO messages (expediteur_id, destinataire_id, stage_id, contenu) VALUES (?, ?, ?, ?)')
        ->execute([$expediteurId, $destinataireId, (int)$st['id'], $contenu]);
    notify($destinataireId, 'message', 'Nouveau message (stage) : ' . $st['offre_titre'],
        '/conversation.php?s=' . (int)$st['id'] . '&avec=' . $expediteurId);
    return true;
}

function listerMessagesStage(int $stageId, int $a, int $b): array
{
    $stmt = getPdo()->prepare(
        'SELECT id, expediteur_id, contenu, created_at FROM messages
         WHERE stage_id = ? AND ((expediteur_id = ? AND destinataire_id = ?) OR (expediteur_id = ? AND destinataire_id = ?))
         ORDER BY id'
    );
    $stmt->execute([$stageId, $a, $b, $b, $a]);
    return $stmt->fetchAll();
}

function marquerMessagesStageLus(int $stageId, int $userId, int $autreId): void
{
    getPdo()->prepare('UPDATE messages SET lu = 1 WHERE stage_id = ? AND destinataire_id = ? AND expediteur_id = ? AND lu = 0')
        ->execute([$stageId, $userId, $autreId]);
}

/**
 * Fils de stage de l'utilisateur : ceux qui ont déjà des messages, plus (étudiant, entreprise)
 * le fil avec l'encadrant pédagogique de chacun de ses stages, même vide.
 * Chaque ligne : stage_id, avec (user_id), offre_titre, non_lus, dernier.
 */
function listerConversationsStage(int $userId): array
{
    $pdo = getPdo();
    $stmt = $pdo->prepare(
        'SELECT m.stage_id, IF(m.expediteur_id = :u1, m.destinataire_id, m.expediteur_id) AS avec,
                o.titre AS offre_titre,
                SUM(m.destinataire_id = :u2 AND m.lu = 0) AS non_lus, MAX(m.created_at) AS dernier
         FROM messages m
         JOIN stages s ON s.id = m.stage_id
         JOIN offres o ON o.id = s.offre_id
         WHERE m.stage_id IS NOT NULL AND (m.expediteur_id = :u3 OR m.destinataire_id = :u4)
         GROUP BY m.stage_id, avec, o.titre'
    );
    $stmt->execute(['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'u4' => $userId]);
    $fils = [];
    foreach ($stmt->fetchAll() as $r) {
        $fils[$r['stage_id'] . '-' . $r['avec']] = $r;
    }
    $enc = $pdo->prepare(
        "SELECT s.id AS stage_id, rp.user_id AS avec, o.titre AS offre_titre, 0 AS non_lus, NULL AS dernier
         FROM stages s
         JOIN offres o ON o.id = s.offre_id
         JOIN etudiants e ON e.id = s.etudiant_id
         JOIN entreprises en ON en.id = s.entreprise_id
         JOIN responsables_pedago rp ON rp.id = s.encadrant_pedago_id
         WHERE (e.user_id = ? OR en.user_id = ?) AND s.statut NOT IN ('refuse', 'annule')"
    );
    $enc->execute([$userId, $userId]);
    foreach ($enc->fetchAll() as $r) {
        $fils[$r['stage_id'] . '-' . $r['avec']] ??= $r;
    }
    $fils = array_values($fils);
    foreach ($fils as &$f) {
        $f['nom'] = nomInterlocuteur((int)$f['avec']);
    }
    unset($f);
    usort($fils, fn($a, $b) => [$b['dernier'] !== null, (string)$b['dernier']] <=> [$a['dernier'] !== null, (string)$a['dernier']]);
    return $fils;
}
