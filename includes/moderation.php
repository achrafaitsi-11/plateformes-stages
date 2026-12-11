<?php
declare(strict_types=1);

/**
 * Modération des offres (M5), partagée par admin/offres_moderation.php et admin/signalements.php.
 * Statuts existants uniquement (pas de migration) : offres.statut 'publiee' <-> 'masquee'.
 * Chaque changement est protégé (UPDATE ... AND statut = ...) et vérifié avec rowCount() :
 * si deux admins agissent en même temps, un seul changement passe.
 */

/** Motifs proposés pour masquer une offre (cahier des charges §8.2 : offre non conforme). */
const MODERATION_MOTIFS = [
    'trompeuse'      => 'Offre trompeuse ou informations inexactes',
    'non_conforme'   => 'Offre non conforme (durée, rémunération ou sujet de stage)',
    'inapproprie'    => 'Propos discriminatoires ou inappropriés',
    'donnees'        => 'Demande abusive de données personnelles ou d\'argent',
    'doublon'        => 'Offre en double',
    'autre'          => 'Autre motif (à préciser)',
];

/**
 * Motif saisi dans le formulaire (liste « motif_type » + champ libre « motif_precision »).
 * @return array{0: ?string, 1: ?string} [motif lisible, message d'erreur]
 */
function moderationMotifSaisi(): array
{
    $cle = postTexte('motif_type', 30);
    $precision = postTexte('motif_precision', 500);
    if (!array_key_exists($cle, MODERATION_MOTIFS)) {
        return [null, 'Choisis un motif dans la liste.'];
    }
    if ($cle === 'autre' && $precision === '') {
        return [null, 'Précise le motif dans le champ libre.'];
    }
    $motif = $cle === 'autre' ? $precision : MODERATION_MOTIFS[$cle] . ($precision !== '' ? ' : ' . $precision : '');
    return [$motif, null];
}

/** Champs HTML du motif (liste + champ libre). $obligatoire : attribut required sur la liste. */
function moderationChampsMotif(bool $obligatoire = true): string
{
    $html = '<div class="mb-3"><label class="form-label" for="motif_type">Motif</label>'
          . '<select class="form-select" id="motif_type" name="motif_type"' . ($obligatoire ? ' required' : '') . '>'
          . '<option value="" selected disabled>Choisir un motif</option>';
    foreach (MODERATION_MOTIFS as $cle => $libelle) {
        $html .= '<option value="' . e($cle) . '">' . e($libelle) . '</option>';
    }
    return $html . '</select></div>'
         . '<div class="mb-3"><label class="form-label" for="motif_precision">Précisions (obligatoire pour « Autre motif »)</label>'
         . '<textarea class="form-control" id="motif_precision" name="motif_precision" rows="3" maxlength="500"></textarea>'
         . '<div class="form-text">Le motif est envoyé à l\'entreprise et enregistré dans le journal d\'audit.</div></div>';
}

/** Titre et compte utilisateur de l'entreprise d'une offre, ou null. */
function moderationOffre(PDO $pdo, int $offreId): ?array
{
    $q = $pdo->prepare('SELECT o.id, o.titre, o.statut, en.user_id AS entreprise_user_id
                        FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE o.id = ?');
    $q->execute([$offreId]);
    return $q->fetch() ?: null;
}

/** Masque une offre publiée. Retourne false si elle n'était plus publiée (rien n'est fait). */
function masquerOffre(PDO $pdo, int $offreId, string $motif): bool
{
    $offre = moderationOffre($pdo, $offreId);
    if ($offre === null) {
        return false;
    }
    $q = $pdo->prepare("UPDATE offres SET statut = 'masquee' WHERE id = ? AND statut = 'publiee'");
    $q->execute([$offreId]);
    if ($q->rowCount() !== 1) {
        return false;
    }
    notify((int)$offre['entreprise_user_id'], 'offre_masquee',
        'Votre offre « ' . $offre['titre'] . ' » a été masquée par l\'administration. Motif : ' . $motif,
        '/entreprise/offres.php');
    journaliser('offre_masquee', 'offre #' . $offreId . ' « ' . $offre['titre'] . ' » : ' . $motif);
    return true;
}

/** Republie une offre masquée. Retourne false si elle n'était plus masquée (rien n'est fait). */
function republierOffre(PDO $pdo, int $offreId): bool
{
    $offre = moderationOffre($pdo, $offreId);
    if ($offre === null) {
        return false;
    }
    $q = $pdo->prepare("UPDATE offres SET statut = 'publiee' WHERE id = ? AND statut = 'masquee'");
    $q->execute([$offreId]);
    if ($q->rowCount() !== 1) {
        return false;
    }
    notify((int)$offre['entreprise_user_id'], 'offre_republiee',
        'Votre offre « ' . $offre['titre'] . ' » est de nouveau publiée.', '/entreprise/offres.php');
    journaliser('offre_republiee', 'offre #' . $offreId . ' « ' . $offre['titre'] . ' »');
    return true;
}

/** « 1 offre », « 3 offres ». */
function moderationPluriel(int $n, string $mot): string
{
    return $n . ' ' . $mot . ($n > 1 ? 's' : '');
}
