<?php
declare(strict_types=1);

/** Échappe une valeur pour l'affichage HTML (à utiliser sur TOUTE sortie). */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

/** Message éphémère affiché au prochain chargement : flash('success', '...'). */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Retourne et vide les messages flash. */
function getFlashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function journaliser(string $action, ?string $detail = null): void
{
    $stmt = getPdo()->prepare('INSERT INTO journal_audit (user_id, action, detail, ip) VALUES (?, ?, ?, ?)');
    $stmt->execute([$_SESSION['user_id'] ?? null, $action, $detail, $_SERVER['REMOTE_ADDR'] ?? null]);
}

/**
 * Vrai si le compte est lié à un stage (comme étudiant ou comme entreprise).
 * Un tel compte ne peut pas être supprimé (historique des stages) : on le bannit à la place.
 */
function compteAStage(int $userId): bool
{
    $stmt = getPdo()->prepare(
        'SELECT 1 FROM stages s
           LEFT JOIN etudiants e   ON e.id = s.etudiant_id
           LEFT JOIN entreprises n ON n.id = s.entreprise_id
          WHERE e.user_id = ? OR n.user_id = ?
          LIMIT 1'
    );
    $stmt->execute([$userId, $userId]);
    return $stmt->fetchColumn() !== false;
}
