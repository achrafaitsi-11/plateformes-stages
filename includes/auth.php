<?php
declare(strict_types=1);

/**
 * Contrat M1 : requireRole('etudiant') ou requireRole(['pedago','admin']).
 * Redirige vers la connexion si non connecté, 403 si le rôle ne correspond pas.
 * Retourne la ligne users de l'utilisateur connecté.
 */
function requireRole(string|array $roles): array
{
    $roles = (array)$roles;
    $user = currentUser();
    if ($user === null) {
        flash('warning', 'Veuillez vous connecter.');
        redirect('/login.php');
    }
    if (!in_array($user['role'], $roles, true) || $user['statut'] === 'suspendu') {
        erreur(403);
    }
    return $user;
}

function currentUser(): ?array
{
    // Cache valable pour un user_id donné : se recharge après login() ou logout().
    static $cacheId = null;
    static $user = null;
    $id = $_SESSION['user_id'] ?? null;
    if ($id !== $cacheId) {
        $cacheId = $id;
        $user = null;
        if ($id !== null) {
            $stmt = getPdo()->prepare('SELECT id, email, role, statut FROM users WHERE id = ?');
            $stmt->execute([$id]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

/** id de la ligne etudiants / entreprises / responsables_pedago du compte connecté (anti-IDOR). */
function currentProfileId(string $table): ?int
{
    if (!in_array($table, ['etudiants', 'entreprises', 'responsables_pedago'], true) || empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = getPdo()->prepare("SELECT id FROM $table WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}

/** Hachage des mots de passe : Argon2id (cahier des charges, sécurité) si PHP le propose, sinon bcrypt. */
function hacherMotDePasse(string $motDePasse): string
{
    return password_hash($motDePasse, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

const LOGIN_MAX_ECHECS = 5;
const LOGIN_BLOCAGE_MINUTES = 15;

/**
 * Tente une connexion. Retourne null si OK, sinon un message d'erreur affichable.
 * Message volontairement identique pour « email inconnu » et « mauvais mot de passe »
 * (pas d'énumération des comptes), avec un hachage factice pour garder un temps de réponse proche.
 */
/**
 * $roleAttendu : rôle de l'onglet utilisé sur login.php ('etudiant', 'entreprise', 'pedago').
 * Un compte d'un autre rôle est refusé (cahier des charges 3.3, règle 2), sauf l'administrateur.
 * Le refus n'intervient qu'après un mot de passe correct : il ne révèle rien sur les comptes.
 */
function login(string $email, string $password, ?string $roleAttendu = null): ?string
{
    $pdo = getPdo();
    $stmt = $pdo->prepare('SELECT id, password_hash, role, statut, tentatives_echec, (bloque_jusqua IS NOT NULL AND bloque_jusqua > NOW()) AS bloque FROM users WHERE email = ?');
    $stmt->execute([mb_strtolower(trim($email))]);
    $u = $stmt->fetch();

    $generique = 'Email ou mot de passe incorrect.';
    if (!$u) {
        password_verify($password, '$2y$10$usesomesillystringforsaleuZLMeXgy0ehTRXF9o9rvDmK4h2JGe');
        return $generique;
    }
    if ((int)$u['bloque'] === 1) {
        return 'Compte temporairement bloqué après trop d\'échecs. Réessayez dans quelques minutes.';
    }
    if (!password_verify($password, $u['password_hash'])) {
        $n = (int)$u['tentatives_echec'] + 1;
        if ($n >= LOGIN_MAX_ECHECS) {
            $pdo->prepare('UPDATE users SET tentatives_echec = 0, bloque_jusqua = DATE_ADD(NOW(), INTERVAL ' . LOGIN_BLOCAGE_MINUTES . ' MINUTE) WHERE id = ?')
                ->execute([$u['id']]);
            journaliser('login_bloque', 'user_id=' . $u['id']);
        } else {
            $pdo->prepare('UPDATE users SET tentatives_echec = ? WHERE id = ?')->execute([$n, $u['id']]);
        }
        return $generique;
    }
    if ($u['statut'] === 'non_verifie') {
        return 'Veuillez d\'abord vérifier votre adresse email.';
    }
    if (in_array($u['statut'], ['rejete', 'suspendu'], true)) {
        return 'Ce compte n\'est pas autorisé à se connecter. Contactez l\'administration.';
    }

    if ($roleAttendu !== null && $u['role'] !== 'admin' && $u['role'] !== $roleAttendu) {
        $libelles = ['etudiant' => 'Étudiant', 'entreprise' => 'Entreprise', 'pedago' => 'Resp. pédagogique'];
        return 'Ce compte n\'est pas un compte « ' . ($libelles[$roleAttendu] ?? $roleAttendu)
            . ' ». Utilisez l\'onglet « ' . ($libelles[$u['role']] ?? $u['role']) . ' ».';
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    $pdo->prepare('UPDATE users SET tentatives_echec = 0, bloque_jusqua = NULL, derniere_connexion = NOW() WHERE id = ?')
        ->execute([$u['id']]);
    // Anciens hachages (bcrypt des comptes de démo) : convertis en Argon2id à la connexion.
    if (defined('PASSWORD_ARGON2ID') && password_needs_rehash($u['password_hash'], PASSWORD_ARGON2ID)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([hacherMotDePasse($password), $u['id']]);
    }
    journaliser('login_ok');
    return null;
}

function logout(): void
{
    journaliser('logout');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Page d'accueil de chaque rôle ; repli sur l'accueil tant que la page du rôle n'existe pas. */
function dashboardPath(string $role): string
{
    $map = [
        'etudiant'   => '/etudiant/index.php',
        'entreprise' => '/entreprise/index.php',
        'pedago'     => '/pedago/index.php',
        'admin'      => '/admin/index.php',
    ];
    $path = $map[$role] ?? '/index.php';
    return is_file(dirname(__DIR__) . '/public' . $path) ? $path : '/index.php';
}

/**
 * Règles de mot de passe, partagées (inscription M2, réinitialisation M1).
 * Retourne null si le mot de passe est accepté, sinon un message affichable.
 */
function validerMotDePasse(string $mdp): ?string
{
    if (mb_strlen($mdp) < 8) {
        return 'Le mot de passe doit contenir au moins 8 caractères.';
    }
    if (mb_strlen($mdp) > 72) {
        return 'Le mot de passe ne doit pas dépasser 72 caractères.';
    }
    if (!preg_match('/[A-Za-z]/', $mdp) || !preg_match('/\d/', $mdp)) {
        return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
    }
    return null;
}

/** Crée un jeton de réinitialisation (valable 30 min, usage unique) et retourne le jeton en clair. */
function creerJetonReset(int $userId): string
{
    $pdo = getPdo();
    // Un seul jeton valide à la fois par utilisateur.
    $pdo->prepare('UPDATE password_resets SET utilise = 1 WHERE user_id = ? AND utilise = 0')->execute([$userId]);
    $jeton = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expire_le) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')
        ->execute([$userId, hash('sha256', $jeton)]);
    return $jeton;
}

/** Retourne l'id de l'utilisateur si le jeton est valide (existe, non utilisé, non expiré), sinon null. */
function userIdPourJetonReset(string $jeton): ?int
{
    if (!preg_match('/^[0-9a-f]{64}$/', $jeton)) {
        return null;
    }
    $stmt = getPdo()->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND utilise = 0 AND expire_le > NOW()');
    $stmt->execute([hash('sha256', $jeton)]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}

/** Retourne la valeur d'un paramètre applicatif (table `parametres`), ou $defaut s'il est absent. */
function parametreValeur(string $cle, string $defaut = ''): string
{
    $stmt = getPdo()->prepare('SELECT valeur FROM parametres WHERE cle = ?');
    $stmt->execute([$cle]);
    $val = $stmt->fetchColumn();
    return $val === false ? $defaut : (string)$val;
}

/** Extrait le domaine en minuscules d'une adresse email. */
function domaineEmail(string $email): string
{
    $arobase = strrchr(mb_strtolower(trim($email)), '@');
    return $arobase === false ? '' : substr($arobase, 1);
}

/** Vérifie si un email appartient à la liste blanche en base pour 'etudiant' ou 'pedago'. */
function domaineAutorise(string $email, string $type): bool
{
    if (!in_array($type, ['etudiant', 'pedago'], true)) {
        return false;
    }
    $domaine = domaineEmail($email);
    if ($domaine === '') {
        return false;
    }
    $pdo = getPdo();
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM domaines_autorises WHERE type = ?');
    $countStmt->execute([$type]);
    if ((int)$countStmt->fetchColumn() > 0) {
        $stmt = $pdo->prepare('SELECT 1 FROM domaines_autorises WHERE domaine = ? AND type = ?');
        $stmt->execute([$domaine, $type]);
        return (bool)$stmt->fetchColumn();
    }
    // Repli tant que les référentiels (domaines_autorises) ne sont pas encore importés en base.
    $defauts = $type === 'etudiant' ? ['etu.ucd.ac.ma', 'ucd.ac.ma'] : ['ucd.ac.ma'];
    return in_array($domaine, $defauts, true);
}

/** Vérifie si l'email d'une entreprise utilise un fournisseur gratuit interdit. */
function domaineBlacklisteEntreprise(string $email): bool
{
    $domaine = domaineEmail($email);
    if ($domaine === '') {
        return true;
    }
    $stmt = getPdo()->prepare("SELECT 1 FROM domaines_autorises WHERE domaine = ? AND type = 'blacklist_entreprise'");
    $stmt->execute([$domaine]);
    if ($stmt->fetchColumn() !== false) {
        return true;
    }
    $gratuits = [
        'gmail.com', 'yahoo.com', 'yahoo.fr', 'hotmail.com', 'hotmail.fr',
        'outlook.com', 'outlook.fr', 'live.com', 'live.fr', 'msn.com',
        'icloud.com', 'me.com', 'proton.me', 'protonmail.com', 'gmx.com',
        'aol.com', 'yandex.com', 'mail.com',
    ];
    return in_array($domaine, $gratuits, true);
}

/** Vérifie que le domaine de l'email professionnel correspond au domaine du site web. */
function domaineCorrespondSite(string $email, string $siteWeb): bool
{
    $domaineEmail = domaineEmail($email);
    $host = parse_url(trim($siteWeb), PHP_URL_HOST);
    if ($domaineEmail === '' || !is_string($host) || $host === '') {
        return false;
    }
    $host = mb_strtolower(preg_replace('/^www\./i', '', $host));
    $domaineEmail = preg_replace('/^www\./i', '', $domaineEmail);
    return $domaineEmail === $host || str_ends_with($domaineEmail, '.' . $host);
}

function emailExiste(string $email): bool
{
    $stmt = getPdo()->prepare('SELECT 1 FROM users WHERE email = ?');
    $stmt->execute([mb_strtolower(trim($email))]);
    return (bool)$stmt->fetchColumn();
}

function nomPropreValide(string $valeur): bool
{
    return $valeur !== '' && preg_match('/^[\p{L}\s\'-]{2,80}$/u', $valeur) === 1;
}

function cneValide(string $cne): bool
{
    return preg_match('/^[A-Za-z0-9]{6,20}$/', $cne) === 1;
}

function iceValide(string $ice): bool
{
    return preg_match('/^\d{15}$/', $ice) === 1;
}

function creerTokenVerification(): string
{
    return bin2hex(random_bytes(32));
}

function envoyerEmailVerification(string $email, string $token): void
{
    $lien = appUrl('/verifier_email.php?token=' . $token);
    envoyerMail(
        $email,
        'Vérification de votre adresse email',
        "Bonjour,\n\nMerci pour votre inscription sur la Plateforme de gestion des offres de stages.\n"
        . "Veuillez confirmer votre adresse email en ouvrant le lien suivant :\n$lien\n\n"
        . "Si vous n'êtes pas à l'origine de cette inscription, ignorez ce message.",
        $lien
    );
}

/**
 * Valide un jeton de vérification d'email et met à jour le statut du compte.
 * Retourne ['ok' => bool, 'message' => string, 'role' => ?string, 'statut' => ?string].
 */
function verifierEmailParToken(string $token): array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return ['ok' => false, 'message' => 'Lien de vérification invalide.', 'role' => null, 'statut' => null];
    }

    $pdo = getPdo();
    $stmt = $pdo->prepare("SELECT id, role, statut FROM users WHERE token_verification = ?");
    $stmt->execute([$token]);
    $u = $stmt->fetch();

    if (!$u || $u['statut'] !== 'non_verifie') {
        return ['ok' => false, 'message' => 'Ce lien de vérification est invalide ou a déjà été utilisé.', 'role' => null, 'statut' => null];
    }

    $nouveauStatut = 'en_attente';
    if ($u['role'] === 'etudiant' && parametreValeur('mode_validation_etudiant', 'souple') === 'souple') {
        $nouveauStatut = 'actif';
    }

    $pdo->prepare('UPDATE users SET statut = ?, email_verifie_at = NOW(), token_verification = NULL WHERE id = ?')
        ->execute([$nouveauStatut, $u['id']]);

    journaliser('email_verifie', 'user_id=' . $u['id'] . ',role=' . $u['role'] . ',statut=' . $nouveauStatut);

    if ($nouveauStatut === 'actif') {
        notify((int)$u['id'], 'compte_valide', 'Votre adresse email est vérifiée. Votre compte est maintenant actif.', '/login.php');
        $msg = 'Votre adresse email a été vérifiée. Votre compte est actif : vous pouvez maintenant vous connecter.';
    } else {
        $msg = 'Votre adresse email a été vérifiée. Votre compte est désormais en attente de validation par un administrateur.';
    }

    return ['ok' => true, 'message' => $msg, 'role' => $u['role'], 'statut' => $nouveauStatut];
}
