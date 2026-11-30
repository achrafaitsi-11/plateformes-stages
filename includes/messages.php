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
