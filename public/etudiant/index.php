<?php
/**
 * Tableau de bord étudiant (cahier des charges §6.1) : l'essentiel tient sur un seul écran.
 *   - zone d'accueil avec pastilles flottantes (offres ouvertes, entretien, favoris…)
 *   - mix des candidatures (anneau) et histogramme d'activité (jours / semaines)
 *   - colonne de droite : vue d'ensemble (4 chiffres), récapitulatif de la semaine, messages récents
 *   - sous cet écran, en défilant : offres recommandées (matching, score ≥ 40 %)
 * Le détail (entonnoir, marché, compétences, échéances) est dans statistiques.php.
 * Page en lecture seule : aucune action POST ici.
 */
require __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/etu_helpers.php';
require_once __DIR__ . '/../../includes/etu_stats.php';
require_once __DIR__ . '/../../includes/etu_graphiques.php';
$user = requireRole('etudiant');
$pdo = getPdo();
$etudiantId = currentProfileId('etudiants');
autoriser($etudiantId !== null);

$s = $pdo->prepare('SELECT prenom, nom FROM etudiants WHERE id = ?');
$s->execute([$etudiantId]);
$etu = exigerTrouve($s->fetch(), 'Profil étudiant introuvable.');

$completude = etuCompletude($pdo, $etudiantId);

// Candidatures par statut
$q = $pdo->prepare('SELECT statut, COUNT(*) FROM candidatures WHERE etudiant_id = ? GROUP BY statut');
$q->execute([$etudiantId]);
$parStatut = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$totalCandidatures = array_sum(array_map('intval', $parStatut));

// Acceptations en attente de ma confirmation
$q = $pdo->prepare(
    "SELECT c.id, o.titre, en.raison_sociale FROM candidatures c
     JOIN offres o ON o.id = c.offre_id JOIN entreprises en ON en.id = o.entreprise_id
     WHERE c.etudiant_id = ? AND c.statut = 'acceptee' ORDER BY c.updated_at DESC"
);
$q->execute([$etudiantId]);
$aConfirmer = $q->fetchAll();

// Prochain entretien (le plus proche dans le futur)
$q = $pdo->prepare(
    "SELECT c.date_entretien, c.lieu_entretien, o.titre, en.raison_sociale FROM candidatures c
     JOIN offres o ON o.id = c.offre_id JOIN entreprises en ON en.id = o.entreprise_id
     WHERE c.etudiant_id = ? AND c.statut = 'entretien_planifie' AND c.date_entretien >= NOW()
     ORDER BY c.date_entretien ASC LIMIT 1"
);
$q->execute([$etudiantId]);
$entretien = $q->fetch() ?: null;

// Stage en cours (le plus récent, hors refusé / annulé)
$q = $pdo->prepare(
    "SELECT s.statut, s.date_debut, s.date_fin, o.titre, en.raison_sociale FROM stages s
     JOIN offres o ON o.id = s.offre_id JOIN entreprises en ON en.id = s.entreprise_id
     WHERE s.etudiant_id = ? AND s.statut NOT IN ('refuse', 'annule') ORDER BY s.created_at DESC LIMIT 1"
);
$q->execute([$etudiantId]);
$stage = $q->fetch() ?: null;

// ---- Statistiques et indicateurs (includes/etu_stats.php) ----
$activite    = etuStatActivite($pdo, $etudiantId);            // candidatures par semaine
$activiteJ   = etuStatActiviteJours($pdo, $etudiantId, 28);   // candidatures par jour (4 semaines)
$reponsesSem = etuStatReponsesSemaine($pdo, $etudiantId);
$messages    = etuStatMessagesRecents($pdo, (int)$user['id'], 4);
$entonnoir   = etuStatEntonnoir($pdo, $etudiantId);           // étapes atteintes + taux
$delai       = etuStatDelaiReponse($pdo, $etudiantId);        // jours avant 1re réponse
$marche      = etuStatMarche($pdo);                           // offres ouvertes
$compMarche  = etuStatCompetencesMarche($pdo, $etudiantId);   // compétences demandées
$pourMoi     = etuStatOffresPourMoi($pdo, $etudiantId, 4);    // 4 meilleures offres par score de matching
$recommandees = array_filter($pourMoi['offres'], fn($o) => $o['affinite'] >= ETU_SEUIL_RECOMMANDATION);
$echeances   = etuStatEcheances($pdo, $etudiantId);
$recente     = etuStatActiviteRecente($pdo, $etudiantId);

// Jours avant le prochain entretien (J-0 = aujourd'hui)
$joursEntretien = $entretien ? max(0, (int)ceil((strtotime((string)$entretien['date_entretien']) - time()) / 86400)) : null;

$nbNotifs = nombreNotificationsNonLues((int)$user['id']);

// Nombre de favoris (pastille flottante)
$q = $pdo->prepare('SELECT COUNT(*) FROM favoris WHERE etudiant_id = ?');
$q->execute([$etudiantId]);
$nbFavoris = (int)$q->fetchColumn();

// Mix des candidatures : trois familles pour l'anneau
$g = fn(array $cles) => array_sum(array_map(fn($k) => (int)($parStatut[$k] ?? 0), $cles));
$mix = [
    ['En attente', $g(['envoyee', 'en_cours_examen']),                                      'glacier'],
    ['Retenues',   $g(['preselectionnee', 'entretien_planifie', 'acceptee', 'confirmee']), 'accent'],
    ['Closes',     $g(['refusee', 'retiree']),                                              'sombre'],
];
$totalMix = array_sum(array_map(fn($p) => $p[1], $mix));
$nbEntretiens = (int)($parStatut['entretien_planifie'] ?? 0);

$pageTitle = 'Tableau de bord';
require __DIR__ . '/../../includes/header.php';

// Date du jour en français (sans dépendre de l'extension intl)
$jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$aujourdhui = $jours[(int)date('w')] . ' ' . (int)date('j') . ' ' . $mois[(int)date('n')] . ' ' . date('Y');

$libellesModes = ['presentiel' => 'Présentiel', 'hybride' => 'Hybride', 'distance' => 'À distance'];
?>

<div class="etu-dash">

  <!-- ===== Zone d'accueil : texte à gauche, petit bloc d'indicateurs à droite ===== -->
  <section class="etu-scene" aria-label="Accueil">
    <span class="etu-scene-mot" aria-hidden="true">NEXORA</span>
    <div class="etu-scene-texte">
      <p class="etu-surtitre">Espace étudiant · <?= e($aujourdhui) ?></p>
      <h1 class="etu-titre">Bonjour <span class="etu-accent"><?= e($etu['prenom']) ?></span></h1>
      <p class="etu-soustitre">Ta recherche de stage, en un coup d'œil.</p>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/offres.php">Explorer les offres</a>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/statistiques.php">Mes statistiques</a>
      </div>
    </div>

    <!-- Indicateurs rangés dans un petit bloc à droite : 4 tuiles chiffrées + bannière (candidature acceptée) -->
    <div class="etu-tuiles" aria-label="Indicateurs clés">
      <div class="etu-tuiles-grille">
        <a class="etu-tuile" href="<?= e(BASE_URL) ?>/offres.php">
          <strong><?= (int)$marche['total'] ?></strong><span>Offres ouvertes</span>
        </a>
        <a class="etu-tuile" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php">
          <?php if ($joursEntretien !== null): ?>
            <strong>J-<?= (int)$joursEntretien ?></strong><span>Entretien</span>
          <?php else: ?>
            <strong>–</strong><span>Aucun entretien prévu</span>
          <?php endif; ?>
        </a>
        <a class="etu-tuile" href="<?= e(BASE_URL) ?>/etudiant/favoris.php">
          <strong><?= (int)$nbFavoris ?></strong><span>Favoris</span>
        </a>
        <a class="etu-tuile" href="<?= e(BASE_URL) ?>/offres.php?tri=recent">
          <strong>+<?= (int)$marche['nouvelles'] ?></strong><span>Nouvelles cette semaine</span>
        </a>
      </div>
      <?php foreach (array_slice($aConfirmer, 0, 1) as $c): ?>
        <a class="etu-tuile-alerte" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=acceptee">
          <i></i><span><?= e($c['raison_sociale']) ?> a accepté ta candidature</span><b>Répondre</b>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===== Rangée du bas : mix des candidatures + histogramme d'activité ===== -->
  <div class="etu-bas">
    <section class="etu-panneau etu-mix etu-vient-bas" style="--i:0">
      <header class="etu-panneau-tete">
        <div><h2>Mes candidatures</h2><p>Répartition par état</p></div>
        <a class="etu-rond-mini" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php" title="Voir mes candidatures"><?= etuIcone('fleche') ?></a>
      </header>
      <div class="etu-mix-corps">
        <?= etuSvgDonut($mix, 'au total') ?>
        <ul class="etu-legende">
          <?php foreach ($mix as [$lib, $val, $cl]): ?>
            <li class="etu-leg-<?= e($cl) ?>">
              <i></i><span><?= e($lib) ?></span>
              <b><?= $totalMix ? (int)round(100 * $val / $totalMix) : 0 ?>%</b>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>

    <section class="etu-panneau etu-activite etu-vient-bas" style="--i:1">
      <!-- Sélecteur 1 à 4 semaines : boutons radio (sans JavaScript). Le cadre et le graphique glissent vers le choix. -->
      <?php foreach ([1, 2, 3, 4] as $nbSem): ?>
        <input class="etu-bascule" type="radio" name="etu-periode" id="etu-s<?= $nbSem ?>" <?= $nbSem === 2 ? 'checked' : '' ?>>
      <?php endforeach; ?>
      <header class="etu-panneau-tete">
        <div><h2>Activité</h2><p>Candidatures envoyées, jour par jour</p></div>
        <div class="etu-seg etu-seg-4" role="radiogroup" aria-label="Période affichée">
          <span class="etu-seg-pill" aria-hidden="true"></span>
          <?php foreach ([1, 2, 3, 4] as $nbSem): ?>
            <label for="etu-s<?= $nbSem ?>"><?= $nbSem ?> sem</label>
          <?php endforeach; ?>
        </div>
      </header>
      <div class="etu-glisse">
        <?php foreach ([1, 2, 3, 4] as $k => $nbSem):
            $nbJ = 7 * $nbSem; ?>
          <div class="etu-vue" style="--k:<?= $k ?>">
            <?= etuHtmlBarres(array_slice($activiteJ['etiquettes'], -$nbJ), array_slice($activiteJ['valeurs'], -$nbJ), 'candidature(s)', $nbJ > 14 ? 3 : ($nbJ > 7 ? 2 : 1)) ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>

  <!-- ===== Colonne de droite : les panneaux arrivent par la droite et flottent ===== -->
  <aside class="etu-droite" aria-label="Indicateurs">

    <section class="etu-panneau etu-vient-droite" style="--i:0">
      <header class="etu-panneau-tete">
        <div><h2>Vue d'ensemble</h2></div>
        <a class="etu-rond-mini" href="<?= e(BASE_URL) ?>/etudiant/statistiques.php" title="Toutes les statistiques"><?= etuIcone('fleche') ?></a>
      </header>
      <div class="etu-kpis">
        <div class="etu-kpi">
          <span class="etu-kpi-lib">Candidatures</span>
          <strong data-count="<?= (int)$totalCandidatures ?>"><?= (int)$totalCandidatures ?></strong>
          <em class="etu-chip"><?= $activite['semaine'] > 0 ? '+' . (int)$activite['semaine'] . ' cette sem.' : 'Aucune cette sem.' ?></em>
        </div>
        <div class="etu-kpi">
          <span class="etu-kpi-lib">Entretiens</span>
          <strong data-count="<?= (int)$nbEntretiens ?>"><?= (int)$nbEntretiens ?></strong>
          <em class="etu-chip"><?= $joursEntretien !== null ? 'Prochain J-' . (int)$joursEntretien : 'À planifier' ?></em>
        </div>
        <div class="etu-kpi">
          <span class="etu-kpi-lib">Offres ouvertes</span>
          <strong data-count="<?= (int)$marche['total'] ?>"><?= (int)$marche['total'] ?></strong>
          <em class="etu-chip">+<?= (int)$marche['nouvelles'] ?> nouvelles</em>
        </div>
        <div class="etu-kpi etu-kpi-jauge">
          <span class="etu-kpi-lib">Taux de réponse</span>
          <?= etuSvgJauge((int)$entonnoir['taux_reponse']) ?>
          <em class="etu-chip"><?= $delai !== null ? 'Réponse en ' . e(str_replace('.', ',', (string)$delai)) . ' j' : 'Pas encore de réponse' ?></em>
        </div>
      </div>
    </section>

    <section class="etu-panneau etu-vient-droite" style="--i:1">
      <header class="etu-panneau-tete">
        <div><h2>Récapitulatif de la semaine</h2>
          <p><?php if ($entretien): ?>Entretien · <?= e($entretien['raison_sociale']) ?>, <?= e(date('d/m à H\hi', strtotime((string)$entretien['date_entretien']))) ?><?php else: ?>Aucun entretien planifié<?php endif; ?></p>
        </div>
        <a class="etu-rond-mini" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php" title="Mes candidatures"><?= etuIcone('fleche') ?></a>
      </header>
      <?php
      // Trois lignes : valeur, objectif de la barre (10 segments), pourcentage affiché
      $recap = [
          ['Candidatures envoyées', (int)$activite['semaine'], 5,   (int)$activite['semaine'] . ' / 5'],
          ['Réponses reçues',       $reponsesSem,              5,   (string)$reponsesSem],
          ['Profil complété',       (int)$completude['pourcent'], 100, (int)$completude['pourcent'] . '%'],
      ];
      foreach ($recap as [$lib, $val, $obj, $aff]):
          $remplis = (int)round(10 * min($val, $obj) / $obj);
      ?>
        <div class="etu-recap">
          <div class="etu-recap-tete"><span><?= e($lib) ?></span><b><?= e($aff) ?></b></div>
          <div class="etu-segments" aria-hidden="true">
            <?php for ($k = 0; $k < 10; $k++): ?><i class="<?= $k < $remplis ? 'plein' : '' ?>" style="--k:<?= $k ?>"></i><?php endfor; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </section>

    <section class="etu-panneau etu-vient-droite etu-messages" style="--i:2">
      <header class="etu-panneau-tete">
        <div><h2>Messages récents</h2></div>
        <a class="etu-rond-mini" href="<?= e(BASE_URL) ?>/messages.php" title="Ouvrir la messagerie"><?= etuIcone('fleche') ?></a>
      </header>
      <?php if (!$messages): ?>
        <p class="etu-vide">Aucun message pour le moment. Les réponses des entreprises apparaîtront ici.</p>
      <?php endif; ?>
      <?php foreach ($messages as $m):
          $ini = mb_strtoupper(mb_substr($m['nom'], 0, 2)); ?>
        <a class="etu-message <?= $m['lu'] ? '' : 'non-lu' ?>" href="<?= e(BASE_URL) ?>/messages.php">
          <span class="etu-avatar-mini"><?= e($ini) ?></span>
          <span class="etu-message-corps">
            <strong><?= e($m['nom']) ?> <small><?= e(etuIlYa($m['quand'])) ?></small></strong>
            <span><?= e($m['texte']) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </section>
  </aside>
</div>

<!-- ===== Offres recommandées (matching M5) : sous le premier écran ===== -->
<section class="etu-panneau etu-reco" aria-labelledby="etu-reco-titre">
  <header class="etu-panneau-tete">
    <div>
      <h2 id="etu-reco-titre">Offres recommandées pour toi</h2>
      <p>Les meilleures offres d'après ton profil, à partir de <?= ETU_SEUIL_RECOMMANDATION ?> % de compatibilité</p>
    </div>
    <a class="etu-etiquette" href="<?= e(BASE_URL) ?>/etudiant/matching.php">Voir tout le matching</a>
  </header>
  <?php if (!$recommandees): ?>
    <p class="etu-reco-vide">
      Aucune offre n'atteint <?= ETU_SEUIL_RECOMMANDATION ?> % pour le moment. Complète
      <a href="<?= e(BASE_URL) ?>/etudiant/competences.php">tes compétences</a> et
      <a href="<?= e(BASE_URL) ?>/etudiant/preferences.php">tes préférences de stage</a>
      pour recevoir des recommandations.
    </p>
  <?php else: ?>
    <div class="etu-reco-grille">
      <?php foreach ($recommandees as $o): ?>
        <article class="etu-reco-carte">
          <div class="etu-reco-haut">
            <h3><?= e($o['titre']) ?></h3>
            <?= badgeScoreMatching((int)$o['affinite']) ?>
          </div>
          <p class="etu-reco-entreprise"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></p>
          <p class="etu-reco-competences">
            <?php if (!$o['communes'] && !$o['manquantes']): ?>
              Aucune compétence précise demandée.
            <?php else: ?>
              <b>Compétences en commun :</b> <?= e($o['communes'] ? implode(', ', $o['communes']) : 'aucune') ?>
              — <b>Manquantes :</b> <?= e($o['manquantes'] ? implode(', ', $o['manquantes']) : 'aucune') ?>
            <?php endif; ?>
          </p>
          <div class="etu-reco-boutons">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>">Voir l'offre</a>
            <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL) ?>/etudiant/postuler.php?offre=<?= (int)$o['id'] ?>">Postuler</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
