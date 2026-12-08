<?php
/**
 * Statistiques détaillées de l'étudiant (cahier des charges §6.1, indicateurs demandés par l'encadrant).
 * Le tableau de bord (index.php) tient sur un écran ; cette page garde le détail :
 * Vue d'ensemble et indicateurs : activité, entonnoir des candidatures, taux de réponse,
 * compétences demandées par le marché, offres par affinité, échéances, activité récente.
 * Aussi : acceptations à confirmer, prochain entretien et stage en cours.
 * Page en lecture seule : aucune action POST ici, les actions se font dans les pages dédiées.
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
$entonnoir   = etuStatEntonnoir($pdo, $etudiantId);           // étapes atteintes + taux
$delai       = etuStatDelaiReponse($pdo, $etudiantId);        // jours avant 1re réponse
$marche      = etuStatMarche($pdo);                           // offres ouvertes
$compMarche  = etuStatCompetencesMarche($pdo, $etudiantId);   // compétences demandées
$pourMoi     = etuStatOffresPourMoi($pdo, $etudiantId);       // offres triées par affinité
$echeances   = etuStatEcheances($pdo, $etudiantId);
$recente     = etuStatActiviteRecente($pdo, $etudiantId);

// Jours avant le prochain entretien (J-0 = aujourd'hui)
$joursEntretien = $entretien ? max(0, (int)ceil((strtotime((string)$entretien['date_entretien']) - time()) / 86400)) : null;

$nbNotifs = nombreNotificationsNonLues((int)$user['id']);

// Calendrier du mois (navigation ?mois=AAAA-MM) : on y marque aujourd'hui, l'entretien et les échéances d'offres
$moisDemande = (string)($_GET['mois'] ?? '');
$premier = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $moisDemande) ? strtotime($moisDemande . '-01') : strtotime(date('Y-m-01'));
$marques = [];   // 'AAAA-MM-JJ' => [type, texte]
foreach ($echeances as $ec) {
    $marques[date('Y-m-d', strtotime('+' . (int)$ec['jours'] . ' day'))] = ['echeance', 'Date limite : ' . $ec['titre']];
}
if ($entretien) {
    $marques[date('Y-m-d', strtotime((string)$entretien['date_entretien']))] = ['entretien', 'Entretien : ' . $entretien['raison_sociale']];
}

$pageTitle = 'Statistiques';
require __DIR__ . '/../../includes/header.php';

// Date du jour en français (sans dépendre de l'extension intl)
$jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$aujourdhui = $jours[(int)date('w')] . ' ' . (int)date('j') . ' ' . $mois[(int)date('n')] . ' ' . date('Y');

$libellesModes = ['presentiel' => 'Présentiel', 'hybride' => 'Hybride', 'distance' => 'À distance'];
?>

<?php foreach ($aConfirmer as $c): ?>
  <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Bonne nouvelle :</strong> <?= e($c['raison_sociale']) ?> a accepté ta candidature « <?= e($c['titre']) ?> ». Confirme ou décline la proposition.</span>
    <a class="btn btn-sm btn-success" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=acceptee">Répondre</a>
  </div>
<?php endforeach; ?>

<!-- ============ Ligne 1 : bandeau d'accueil + activité | calendrier ============ -->
<div class="row g-4 mb-4">
  <div class="col-xxl-8">
    <section class="etu-hero h-100">
      <div class="row g-4 align-items-center">
        <div class="col-lg-5">
          <h1 class="etu-titre">Mes <span class="etu-accent">statistiques</span></h1>
          <p class="etu-soustitre">Le détail de ta recherche de stage : entonnoir, marché, compétences, échéances.</p>
          <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/offres.php">Explorer les offres</a>
            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php">Mes candidatures</a>
          </div>
        </div>
        <div class="col-lg-7">
          <div class="etu-carte-titre">
            <h2>Mon activité</h2>
            <span class="etu-etiquette">12 dernières semaines</span>
          </div>
          <?= etuSvgAires($activite['etiquettes'], $activite['valeurs'], 'candidature(s) envoyée(s)') ?>
          <p class="etu-note mb-0"><strong><?= (int)$activite['semaine'] ?></strong> candidature<?= $activite['semaine'] > 1 ? 's' : '' ?> envoyée<?= $activite['semaine'] > 1 ? 's' : '' ?> ces 7 derniers jours.</p>
        </div>
      </div>
    </section>
  </div>

  <div class="col-xxl-4">
    <section class="card h-100 card-body etu-calendrier">
      <?php
      $moisNoms = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
      $precedent = date('Y-m', strtotime('-1 month', $premier));
      $suivant   = date('Y-m', strtotime('+1 month', $premier));
      $decalage  = ((int)date('N', $premier)) - 1;            // lundi = 0
      $nbJours   = (int)date('t', $premier);
      $aujourd   = date('Y-m-d');
      ?>
      <div class="etu-cal-tete">
        <a class="etu-rond-mini" href="?mois=<?= e($precedent) ?>" title="Mois précédent" aria-label="Mois précédent">&lsaquo;</a>
        <div class="etu-cal-titre"><strong><?= e($moisNoms[(int)date('n', $premier)]) ?></strong> <span><?= e(date('Y', $premier)) ?></span></div>
        <a class="etu-rond-mini" href="?mois=<?= e($suivant) ?>" title="Mois suivant" aria-label="Mois suivant">&rsaquo;</a>
      </div>
      <div class="etu-cal-grille" role="grid">
        <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $j): ?><span class="etu-cal-jour"><?= $j ?></span><?php endforeach; ?>
        <?php for ($k = 0; $k < $decalage; $k++): ?><span></span><?php endfor; ?>
        <?php for ($d = 1; $d <= $nbJours; $d++):
          $date = date('Y-m-', $premier) . sprintf('%02d', $d);
          $m = $marques[$date] ?? null;
          $classes = 'etu-cal-case' . ($date === $aujourd ? ' aujourdhui' : '') . ($m ? ' marque-' . $m[0] : '') . (((int)date('N', strtotime($date))) >= 6 ? ' weekend' : ''); ?>
          <span class="<?= $classes ?>"<?= $m ? ' title="' . e($m[1]) . '"' : '' ?>><?= $d ?></span>
        <?php endfor; ?>
      </div>
      <div class="etu-cal-legende">
        <span><i class="aujourdhui"></i>Aujourd'hui</span>
        <span><i class="marque-entretien"></i>Entretien</span>
        <span><i class="marque-echeance"></i>Date limite</span>
      </div>
    </section>
  </div>
</div>

<!-- ============ Ligne 2 : quatre indicateurs clés ============ -->
<div class="row g-4 mb-4">
  <div class="col-sm-6 col-xl-3">
    <section class="card h-100 card-body etu-kpi">
      <div class="etu-kpi-haut"><span class="etu-kpi-libelle">Candidatures</span><?= etuSvgSparkline(array_slice($activite['valeurs'], -8), 'glacier-deep') ?></div>
      <div class="etu-kpi-valeur" data-count="<?= (int)$totalCandidatures ?>"><?= (int)$totalCandidatures ?></div>
      <div class="etu-kpi-bas"><span class="etu-delta<?= $activite['semaine'] ? ' etu-delta-plus' : '' ?>">+<?= (int)$activite['semaine'] ?></span> cette semaine</div>
    </section>
  </div>
  <div class="col-sm-6 col-xl-3">
    <section class="card h-100 card-body etu-kpi">
      <div class="etu-kpi-haut"><span class="etu-kpi-libelle">Taux de réponse</span><span class="etu-kpi-icone"><?= etuIcone('messages') ?></span></div>
      <div class="etu-kpi-valeur"><span data-count="<?= (int)$entonnoir['taux_reponse'] ?>"><?= (int)$entonnoir['taux_reponse'] ?></span><small>%</small></div>
      <div class="etu-mini-barre"><span style="width: <?= (int)$entonnoir['taux_reponse'] ?>%"></span></div>
      <div class="etu-kpi-bas"><?= $delai !== null ? 'Première réponse en ' . e(str_replace('.', ',', (string)$delai)) . ' j en moyenne' : 'Pas encore de réponse' ?></div>
    </section>
  </div>
  <div class="col-sm-6 col-xl-3">
    <section class="card h-100 card-body etu-kpi">
      <div class="etu-kpi-haut"><span class="etu-kpi-libelle">Présélections &amp; entretiens</span><span class="etu-kpi-icone"><?= etuIcone('stage') ?></span></div>
      <div class="etu-kpi-valeur" data-count="<?= (int)$entonnoir['retenues'] ?>"><?= (int)$entonnoir['retenues'] ?></div>
      <div class="etu-kpi-bas">
        <?php if ($joursEntretien !== null): ?>
          <span class="etu-delta etu-delta-rouge">J-<?= (int)$joursEntretien ?></span> prochain entretien
        <?php else: ?>
          <?= (int)$entonnoir['taux_entretien'] ?> % de mes candidatures retenues
        <?php endif; ?>
      </div>
    </section>
  </div>
  <div class="col-sm-6 col-xl-3">
    <section class="card h-100 card-body etu-kpi">
      <div class="etu-kpi-haut"><span class="etu-kpi-libelle">Offres pour moi</span><span class="etu-kpi-icone"><?= etuIcone('offres') ?></span></div>
      <div class="etu-kpi-valeur" data-count="<?= (int)$pourMoi['pour_moi'] ?>"><?= (int)$pourMoi['pour_moi'] ?></div>
      <div class="etu-kpi-bas">affinité ≥ 60 % · sur <?= (int)$marche['total'] ?> ouverte<?= $marche['total'] > 1 ? 's' : '' ?><?php if ($marche['nouvelles']): ?> · <span class="etu-delta etu-delta-plus">+<?= (int)$marche['nouvelles'] ?></span> nouvelles<?php endif; ?></div>
    </section>
  </div>
</div>

<!-- ============ Ligne 3 : entonnoir | compétences demandées ============ -->
<div class="row g-4 mb-4">
  <div class="col-xl-7">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre">
        <h2>Parcours de mes candidatures</h2>
        <span class="etu-etiquette">Taux de succès : <?= (int)$entonnoir['taux_succes'] ?> %</span>
      </div>
      <?php
      // Chaque étape : libellé, nombre, couleur. La largeur est relative aux candidatures envoyées.
      $etapes = [
          ['Envoyées', $entonnoir['envoyees'], 'glacier-soft'],
          ["Examinées par l'entreprise", $entonnoir['examinees'], 'glacier'],
          ['Présélection ou entretien', $entonnoir['retenues'], 'glacier-deep'],
          ['Acceptées', $entonnoir['acceptees'], 'rouge'],
      ];
      $base = max((int)$entonnoir['envoyees'], 1);
      ?>
      <?php if ($entonnoir['envoyees'] === 0): ?>
        <p class="text-muted mb-0">Ton entonnoir se remplira dès ta première candidature.</p>
      <?php else: ?>
        <div class="etu-entonnoir">
          <?php foreach ($etapes as $i => [$libelle, $n, $couleur]): $pct = (int)round(100 * $n / $base); ?>
            <div class="etu-etape">
              <div class="etu-etape-texte"><span><?= e($libelle) ?></span><strong><?= (int)$n ?> <small><?= $pct ?> %</small></strong></div>
              <div class="etu-etape-piste"><span class="etu-c-<?= e($couleur) ?>" style="--w: <?= max($pct, 2) ?>%; --i: <?= $i ?>"></span></div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="etu-statuts mt-3">
          <?php foreach ($parStatut as $statut => $n): ?>
            <a class="text-decoration-none" href="<?= e(BASE_URL) ?>/etudiant/candidatures.php?statut=<?= e((string)$statut) ?>"><?= etuStatutBadge((string)$statut, (int)$n) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-xl-5">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre">
        <h2>Compétences demandées</h2>
        <span class="etu-etiquette">Je couvre <?= (int)$compMarche['couverture'] ?> %</span>
      </div>
      <?php if (!$compMarche['top']): ?>
        <p class="text-muted mb-0">Aucune compétence n'est encore associée aux offres ouvertes.</p>
      <?php else: ?>
        <ul class="etu-competences">
          <?php foreach ($compMarche['top'] as $i => $c): $w = (int)round(100 * (int)$c['n'] / max((int)$compMarche['max'], 1)); ?>
            <li class="<?= $c['possede'] ? 'etu-acquise' : 'etu-manquante' ?>">
              <span class="etu-competence-nom"><?= e($c['nom']) ?></span>
              <span class="etu-competence-piste"><span style="--w: <?= $w ?>%; --i: <?= $i ?>"></span></span>
              <span class="etu-competence-n"><?= (int)$c['n'] ?> offre<?= $c['n'] > 1 ? 's' : '' ?></span>
              <span class="etu-competence-etat"><?= $c['possede'] ? 'Acquise' : 'À acquérir' ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <a class="small" href="<?= e(BASE_URL) ?>/etudiant/competences.php">Mettre à jour mes compétences</a>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- ============ Ligne 4 : offres qui me correspondent | marché ============ -->
<div class="row g-4 mb-4">
  <div class="col-xl-7">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre">
        <h2>Offres qui me correspondent</h2>
        <a class="etu-etiquette" href="<?= e(BASE_URL) ?>/offres.php">Toutes les offres</a>
      </div>
      <?php if (!$pourMoi['offres']): ?>
        <p class="text-muted mb-0">Aucune nouvelle offre ouverte pour le moment : tu as déjà postulé partout !</p>
      <?php else: ?>
        <div class="etu-offres-liste">
          <?php foreach ($pourMoi['offres'] as $o): ?>
            <a class="etu-offre-ligne" href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>">
              <span class="etu-offre-logo" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$o['raison_sociale'], 0, 1))) ?></span>
              <span class="etu-offre-infos">
                <strong><?= e($o['titre']) ?></strong>
                <small><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?> · <?= e($libellesModes[$o['mode']] ?? $o['mode']) ?><?= (int)$o['requis'] ? ' · ' . (int)$o['commun'] . '/' . (int)$o['requis'] . ' compétences' : '' ?></small>
              </span>
              <span class="etu-affinite" title="Affinité avec mon profil"><?= etuSvgAnneau((int)$o['affinite']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
        <p class="etu-note mt-2 mb-0">Affinité calculée d'après tes compétences et tes préférences de stage.</p>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-xl-5">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre">
        <h2>Le marché en chiffres</h2>
        <span class="etu-etiquette"><?= (int)$marche['total'] ?> offre<?= $marche['total'] > 1 ? 's' : '' ?> ouverte<?= $marche['total'] > 1 ? 's' : '' ?></span>
      </div>
      <div class="d-flex align-items-center gap-4 flex-wrap">
        <?= etuSvgDonut($marche['modes'], 'offres') ?>
        <ul class="etu-legende">
          <?php foreach ($marche['modes'] as [$libelle, $n, $couleur]): ?>
            <li><span class="etu-puce etu-c-<?= e($couleur) ?>"></span><?= e($libelle) ?> <strong><?= (int)$n ?></strong></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="etu-chiffres mt-3">
        <div><strong><?= (int)$marche['pct_remunere'] ?> %</strong><span>rémunérées</span></div>
        <div><strong><?= $marche['montant_moyen'] !== null ? number_format($marche['montant_moyen'], 0, ',', ' ') . ' DH' : '—' ?></strong><span>gratification moy.</span></div>
        <div><strong><?= $marche['duree_moyenne'] !== null ? (int)$marche['duree_moyenne'] . ' sem.' : '—' ?></strong><span>durée moyenne</span></div>
      </div>
      <?php if ($marche['villes']): ?>
        <p class="etu-note mt-3 mb-0">Villes qui recrutent le plus :
          <?php foreach ($marche['villes'] as $i => $v): ?><?= $i ? ', ' : ' ' ?><strong><?= e($v['ville']) ?></strong> (<?= (int)$v['n'] ?>)<?php endforeach; ?>
        </p>
      <?php endif; ?>
    </section>
  </div>
</div>

<!-- ============ Ligne 5 : échéances | activité récente | stage ============ -->
<div class="row g-4">
  <div class="col-md-6 col-xxl-3">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre">
        <h2>Force de mon profil</h2>
        <a class="etu-etiquette" href="<?= e(BASE_URL) ?>/etudiant/profil.php">Modifier</a>
      </div>
      <div class="d-flex align-items-center gap-4 flex-wrap">
        <?= etuSvgAnneau((int)$completude['pourcent'], 'complété') ?>
        <div class="flex-grow-1">
          <?php if ($completude['manquants']): ?>
            <p class="small text-muted mb-2">Pour être plus visible des entreprises :</p>
            <ul class="etu-a-faire">
              <?php foreach (array_slice($completude['manquants'], 0, 3) as [$libelle, $lien]): ?>
                <li><a href="<?= e(BASE_URL . $lien) ?>"><?= e($libelle) ?></a></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="mb-0">Profil complet, bravo ! Les entreprises voient toutes tes informations.</p>
          <?php endif; ?>
        </div>
      </div>
    </section>
  </div>

  <!-- Calendrier du mois -->
  <div class="col-md-6 col-xxl-3">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre"><h2>Échéances à venir</h2><span class="etu-etiquette">30 jours</span></div>
      <?php if (!$echeances): ?>
        <p class="text-muted mb-0">Aucune date limite dans les 30 prochains jours.</p>
      <?php else: ?>
        <ul class="etu-echeances">
          <?php foreach ($echeances as $o): $j = (int)$o['jours']; ?>
            <li>
              <span class="etu-compte<?= $j <= 7 ? ' etu-urgent' : '' ?>">J-<?= $j ?></span>
              <a href="<?= e(BASE_URL) ?>/etudiant/offre_detail.php?id=<?= (int)$o['id'] ?>"><?= e($o['titre']) ?></a>
              <small class="text-muted"><?= $o['favori'] ? '♥ favori' : '' ?><?= $o['postule'] ? ($o['favori'] ? ' · ' : '') . 'déjà postulé' : '' ?></small>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-md-6 col-xxl-3">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre"><h2>Activité récente</h2></div>
      <?php if (!$recente): ?>
        <p class="text-muted mb-0">Rien pour l'instant : commence par explorer les offres.</p>
      <?php else: ?>
        <ol class="etu-frise">
          <?php foreach ($recente as $ev): ?>
            <li class="etu-frise-<?= e($ev['genre']) ?>">
              <span>
                <?php if ($ev['genre'] === 'favori'): ?>Ajoutée aux favoris
                <?php elseif ($ev['genre'] === 'envoi'): ?>Candidature envoyée
                <?php else: ?>Statut : <?= etuStatutBadge((string)$ev['info']) ?><?php endif; ?>
              </span>
              <strong><?= e($ev['titre']) ?></strong>
              <small><?= e(etuIlYa((string)$ev['quand'])) ?></small>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>
  </div>

  <div class="col-md-6 col-xxl-3">
    <section class="card h-100 card-body">
      <div class="etu-carte-titre"><h2>Mon stage</h2></div>
      <?php if ($stage): ?>
        <div class="mb-1"><strong><?= e($stage['titre']) ?></strong></div>
        <div class="mb-2"><?= etuStageBadge((string)$stage['statut']) ?></div>
        <div class="small text-muted mb-2"><?= e($stage['raison_sociale']) ?> · du <?= e(etuDate($stage['date_debut'])) ?> au <?= e(etuDate($stage['date_fin'])) ?></div>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/etudiant/mon_stage.php">Ouvrir mon suivi</a>
      <?php else: ?>
        <p class="text-muted mb-0">Pas encore de stage. Il apparaît ici dès que tu confirmes une candidature acceptée.</p>
      <?php endif; ?>
      <?php if ($nbNotifs > 0): ?>
        <a class="etu-rappel mt-3" href="<?= e(BASE_URL) ?>/notifications.php"><?= etuIcone('notifications') ?> <?= (int)$nbNotifs ?> notification<?= $nbNotifs > 1 ? 's' : '' ?> non lue<?= $nbNotifs > 1 ? 's' : '' ?></a>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
