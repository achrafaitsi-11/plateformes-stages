<?php
declare(strict_types=1);

/**
 * Durcissement global (appelé par bootstrap.php, rien à faire dans les pages).
 *  - en-têtes de sécurité (CSP, anti-clickjacking, nosniff, referrer, permissions)
 *  - expiration de session après inactivité
 *
 * RÈGLES POUR L'ÉQUIPE (la CSP bloque le reste) :
 *  - pas de <script> inline ni d'attribut onclick="..." : mettre le JS dans public/assets/js/*.js
 *  - styles : de préférence dans assets/css/style.css (les style="..." sont tolérés)
 *  - scripts/styles externes : seulement https://cdn.jsdelivr.net (sinon l'ajouter ici)
 *  - images : du site ('self'), data: ; pas d'images d'autres sites
 */

const SESSION_INACTIVITE_DEFAUT_MINUTES = 30;

function envoyerEntetesSecurite(): void
{
    if (headers_sent()) {
        return;
    }
    $csp = "default-src 'self'; "
         . "script-src 'self' https://cdn.jsdelivr.net; "
         . "style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; "
         . "img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; "
         . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    header('Content-Security-Policy: ' . $csp);
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    if (!empty($_SERVER['HTTPS'])) {
        header('Strict-Transport-Security: max-age=15552000'); // 180 jours, HTTPS uniquement
    }
    if (!empty($_SESSION['user_id'])) {
        header('Cache-Control: no-store'); // pages connectées jamais gardées en cache (bouton Retour après logout)
    }
}

/** Vrai si la dernière activité remonte à plus de $maxMinutes minutes. */
function sessionExpiree(?int $derniereActivite, int $maintenant, int $maxMinutes): bool
{
    return $derniereActivite !== null && ($maintenant - $derniereActivite) > $maxMinutes * 60;
}

/** À appeler une fois par requête, session démarrée. Déconnecte après inactivité, sinon rafraîchit l'horodatage. */
function verifierInactiviteSession(): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }
    $max = defined('SESSION_INACTIVITE_MINUTES') ? (int)SESSION_INACTIVITE_MINUTES : SESSION_INACTIVITE_DEFAUT_MINUTES;
    $maintenant = time();
    if (sessionExpiree($_SESSION['derniere_activite'] ?? null, $maintenant, $max)) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'Session expirée après ' . $max . ' minutes d\'inactivité : reconnectez-vous.');
        return;
    }
    $_SESSION['derniere_activite'] = $maintenant;
}
