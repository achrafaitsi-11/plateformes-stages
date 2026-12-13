<?php
/**
 * Accueil public NEXORA (M5) : vitrine de la plateforme.
 * Page publique (pas de requireRole). Toutes les données viennent de la base :
 * seules les offres ouvertes (publiées, date limite non dépassée, entreprise validée)
 * sont montrées, sans aucune coordonnée ni donnée d'étudiant.
 * JS : assets/js/accueil.js (textes, compteurs) et assets/js/accueil-3d.js (décor 3D, module ES),
 * chargés par $scriptsPage (footer.php). Styles : sections 32 et 33 de style.css.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/etu_helpers.php';
require_once __DIR__ . '/../includes/etu_stats.php';   // ETU_SQL_OFFRE_OUVERTE
$pdo = getPdo();
$user = currentUser();
$cond = ETU_SQL_OFFRE_OUVERTE;

// ---- Chiffres clés (calculés en base) ----
$chiffres = [
    ['Offres ouvertes', (int)$pdo->query("SELECT COUNT(*) FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE $cond")->fetchColumn()],
    ['Entreprises validées', (int)$pdo->query("SELECT COUNT(*) FROM entreprises WHERE statut_validation = 'validee'")->fetchColumn()],
    ['Étudiants inscrits', (int)$pdo->query('SELECT COUNT(*) FROM etudiants')->fetchColumn()],
    ['Domaines', (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn()],
];

// ---- Domaines qui ont au moins une offre ouverte ----
$domaines = $pdo->query(
    "SELECT cat.id, cat.nom, COUNT(*) AS n
     FROM offres o JOIN entreprises en ON en.id = o.entreprise_id JOIN categories cat ON cat.id = o.categorie_id
     WHERE $cond GROUP BY cat.id, cat.nom ORDER BY n DESC, cat.nom"
)->fetchAll();

// ---- 6 dernières offres ouvertes ----
$dernieres = $pdo->query(
    "SELECT o.id, o.titre, o.ville, o.duree_semaines, o.type_stage, o.mode, o.date_limite, en.raison_sociale, cat.nom AS categorie
     FROM offres o JOIN entreprises en ON en.id = o.entreprise_id LEFT JOIN categories cat ON cat.id = o.categorie_id
     WHERE $cond ORDER BY o.created_at DESC, o.id DESC LIMIT 6"
)->fetchAll();

// ---- Aperçu du matching : offre la plus récente, score calculé pour un profil exemple ----
// Profil exemple : possède toutes les compétences de l'offre (niveau intermédiaire) et a des
// préférences qui correspondent. Le score est vraiment calculé par detailScore() (includes/matching.php).
// On prend l'offre ouverte la plus récente qui demande des compétences (sinon la plus récente).
$apercu = null;
$idApercu = $pdo->query(
    "SELECT o.id FROM offres o JOIN entreprises en ON en.id = o.entreprise_id
     WHERE $cond AND EXISTS (SELECT 1 FROM offre_competences oc WHERE oc.offre_id = o.id)
     ORDER BY o.created_at DESC, o.id DESC LIMIT 1"
)->fetchColumn() ?: ($dernieres[0]['id'] ?? null);
if ($idApercu) {
    $offreM = chargerOffreMatching((int)$idApercu);
    $st = $pdo->prepare('SELECT o.titre, o.ville, en.raison_sociale FROM offres o JOIN entreprises en ON en.id = o.entreprise_id WHERE o.id = ?');
    $st->execute([(int)$idApercu]);
    $infosApercu = $st->fetch();
    if ($offreM && $infosApercu) {
        $niveaux = matchingListe($offreM['niveaux_vises'] ?? null);
        $profilExemple = [
            'competences'     => array_fill_keys(array_keys($offreM['competences']), 'intermediaire'),
            'pref_domaine_id' => $offreM['categorie_id'],
            'niveau'          => $niveaux[0] ?? null,
            'pref_villes'     => $offreM['ville'] ? json_encode([$offreM['ville']]) : null,
            'pref_mode'       => $offreM['mode'],
            'pref_type'       => $offreM['type_stage'],
        ];
        $d = detailScore($profilExemple, $offreM);
        $barres = [];
        foreach (['competences', 'domaine', 'localisation'] as $cle) {
            $c = $d['criteres'][$cle];
            $barres[] = [$c['libelle'], $c['evalue'] ? (int)round(100 * $c['points'] / $c['max']) : null];
        }
        $apercu = ['offre' => $infosApercu, 'score' => $d['score'], 'barres' => $barres];
    }
}
// Anneau du score : cercle de rayon 52 → circonférence 2πr.
$circonference = 2 * M_PI * 52;

// Bouton « tableau de bord » : seulement si le rôle a vraiment une page d'accueil (pas le repli /index.php).
$dashboard = $user ? dashboardPath($user['role']) : null;
if ($dashboard === '/index.php') {
    $dashboard = null;
}

$pageTitle = 'Accueil';
$classeBody = 'nx-accueil';
// Scripts de la page (footer.php) : GSAP + ScrollTrigger + SplitText (CDN autorisé par la CSP),
// puis les textes (classique) et la scène 3D (module ES, Three chargé par import dynamique).
$scriptsPage = [
    ['src' => 'https://cdn.jsdelivr.net/npm/gsap@3.15.1/dist/gsap.min.js', 'module' => false],
    ['src' => 'https://cdn.jsdelivr.net/npm/gsap@3.15.1/dist/ScrollTrigger.min.js', 'module' => false],
    ['src' => 'https://cdn.jsdelivr.net/npm/gsap@3.15.1/dist/SplitText.min.js', 'module' => false],
    ['src' => asset('js/accueil.js'), 'module' => false],
    ['src' => asset('js/accueil-3d.js'), 'module' => true],
];
require __DIR__ . '/../includes/header.php';
?>
<!-- Décor 3D (accueil-3d.js) : derrière le contenu, ignoré par les lecteurs d'écran et la souris -->
<canvas class="accueil-3d" aria-hidden="true"></canvas>
<button type="button" class="accueil-pause" aria-pressed="false" aria-label="Mettre en pause l'animation" title="Mettre en pause l'animation" hidden>
  <svg class="accueil-pause-icone" viewBox="0 0 24 24" aria-hidden="true"><path class="accueil-icone-pause" d="M9 5v14M15 5v14"/><path class="accueil-icone-lecture" d="M8 5.5v13l11-6.5z"/></svg>
</button>
<div class="accueil">

  <!-- ===================== Hero ===================== -->
  <section class="accueil-hero" aria-labelledby="accueil-titre" data-dim="0.35">
    <div class="accueil-hero-texte">
      <p class="accueil-marque">
        <span class="accueil-slogan">Your next opportunity starts here.</span>
      </p>
      <span class="accueil-badge">Plateforme de stages · ENSA El Jadida</span>
      <h1 id="accueil-titre" class="accueil-titre">Trouve le stage<br>qui te <span class="accueil-degrade">correspond</span></h1>
      <p class="accueil-intro">Les entreprises publient leurs offres, le matching les classe selon ton profil, et tu suis chaque candidature jusqu'à la convention de stage.</p>
      <div class="accueil-actions">
        <?php if ($dashboard): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(BASE_URL . $dashboard) ?>">Aller à mon tableau de bord</a>
        <?php elseif (!$user): ?>
          <a class="btn btn-outline-secondary btn-lg accueil-bouton-large" href="<?= e(BASE_URL) ?>/login.php">Se connecter</a>
          <a class="btn btn-primary btn-lg accueil-bouton-large" href="<?= e(BASE_URL) ?>/register.php">S'inscrire</a>
        <?php endif; ?>
      </div>
      <a class="accueil-lien" href="<?= e(BASE_URL) ?>/offres_publiques.php">Voir les offres <span aria-hidden="true">→</span></a>
    </div>

    <div class="accueil-hero-visuel">
      <div class="accueil-halo" aria-hidden="true"></div>
      <?php if ($apercu): ?>
        <article class="accueil-apercu" aria-label="Aperçu du matching sur une offre récente">
          <div class="accueil-apercu-haut">
            <span class="accueil-apercu-etiquette">Aperçu du matching</span>
            <span class="accueil-exemple">Exemple</span>
          </div>
          <h2 class="accueil-apercu-titre"><?= e($apercu['offre']['titre']) ?></h2>
          <p class="accueil-apercu-entreprise"><?= e($apercu['offre']['raison_sociale']) ?><?= $apercu['offre']['ville'] ? ' · ' . e($apercu['offre']['ville']) : '' ?></p>
          <div class="accueil-apercu-corps">
            <div class="accueil-anneau" role="img" aria-label="Score de compatibilité : <?= (int)$apercu['score'] ?> %">
              <svg viewBox="0 0 120 120" aria-hidden="true">
                <defs>
                  <linearGradient id="accueil-anneau-degrade" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" class="accueil-stop-1"/>
                    <stop offset="1" class="accueil-stop-2"/>
                  </linearGradient>
                </defs>
                <circle class="accueil-anneau-fond" cx="60" cy="60" r="52"/>
                <circle class="accueil-anneau-valeur" cx="60" cy="60" r="52"
                        stroke-dasharray="<?= round($circonference, 2) ?>"
                        stroke-dashoffset="<?= round($circonference * (1 - $apercu['score'] / 100), 2) ?>"
                        style="--accueil-c: <?= round($circonference, 2) ?>; --accueil-offset: <?= round($circonference * (1 - $apercu['score'] / 100), 2) ?>"/>
              </svg>
              <span class="accueil-anneau-texte"><strong><?= (int)$apercu['score'] ?></strong><small>%</small></span>
            </div>
            <ul class="accueil-criteres">
              <?php foreach ($apercu['barres'] as $i => [$libelle, $pct]): ?>
                <li>
                  <span class="accueil-critere-nom"><?= e($libelle) ?></span>
                  <span class="accueil-critere-valeur"><?= $pct === null ? 'non évalué' : (int)$pct . ' %' ?></span>
                  <span class="accueil-piste"><span style="--w: <?= (int)($pct ?? 0) ?>%; --i: <?= (int)$i ?>"></span></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <p class="accueil-apercu-note">Score calculé par le moteur de matching pour un profil type qui maîtrise les compétences demandées.</p>
        </article>
      <?php else: ?>
        <article class="accueil-apercu">
          <span class="accueil-apercu-etiquette">Aperçu du matching</span>
          <h2 class="accueil-apercu-titre">Les offres arrivent bientôt</h2>
          <p class="accueil-apercu-entreprise">Dès qu'une entreprise publie une offre, le matching calcule ta compatibilité.</p>
        </article>
      <?php endif; ?>
    </div>
  </section>

  <!-- ===================== Scène 3D : logo (accueil-3d.js) ===================== -->
  <section class="accueil-scene" data-scene="logo" data-cote="centre" aria-labelledby="scene-logo">
    <div class="accueil-scene-legende">
      <h2 id="scene-logo">NEXORA</h2>
      <p>Your next opportunity starts here.</p>
    </div>
  </section>

  <!-- ===================== Qui êtes-vous ? (visiteurs) ===================== -->
  <?php if (!$user): ?>
  <section class="accueil-section accueil-revele" aria-labelledby="accueil-profils" data-dim="0.2">
    <div class="accueil-section-entete">
      <h2 id="accueil-profils">Qui êtes-vous ?</h2>
      <p>Choisis ton profil : chaque compte a son propre formulaire d'inscription.</p>
    </div>
    <ul class="accueil-profils">
      <li class="accueil-profil">
        <span class="accueil-profil-icone"><?= etuIcone('stage') ?></span>
        <h3>Je suis étudiant</h3>
        <p>Complète ton profil, découvre les offres qui te correspondent et suis tes candidatures jusqu'au stage.</p>
        <a class="accueil-lien" href="<?= e(BASE_URL) ?>/inscription_etudiant.php">Inscription étudiant <span aria-hidden="true">→</span></a>
      </li>
      <li class="accueil-profil">
        <span class="accueil-profil-icone">
          <svg class="etu-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"/><path d="M16 9h2a2 2 0 0 1 2 2v10"/><path d="M2 21h20"/><path d="M8 7h4M8 11h4M8 15h4"/></svg>
        </span>
        <h3>Je suis une entreprise</h3>
        <p>Publie tes offres de stage, reçois des candidatures classées par score et suis tes stagiaires.</p>
        <a class="accueil-lien" href="<?= e(BASE_URL) ?>/inscription_entreprise.php">Inscription entreprise <span aria-hidden="true">→</span></a>
      </li>
      <li class="accueil-profil">
        <span class="accueil-profil-icone">
          <svg class="etu-icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="12" rx="2"/><path d="M7 21l5-6 5 6"/><path d="M7 8h6M7 11h4"/></svg>
        </span>
        <h3>Je suis responsable pédagogique</h3>
        <p>Encadre et valide les stages et les rapports des étudiants de ton établissement.</p>
        <a class="accueil-lien" href="<?= e(BASE_URL) ?>/inscription_pedago.php">Inscription responsable pédagogique <span aria-hidden="true">→</span></a>
      </li>
    </ul>
  </section>
  <?php endif; ?>

  <!-- ===================== Chiffres clés ===================== -->
  <section class="accueil-chiffres accueil-revele" aria-label="Chiffres clés" data-dim="0.2">
    <?php foreach ($chiffres as [$libelle, $valeur]): ?>
      <div class="accueil-chiffre">
        <span class="accueil-nombre" data-accueil-count="<?= (int)$valeur ?>"><?= (int)$valeur ?></span>
        <span class="accueil-chiffre-libelle"><?= e($libelle) ?></span>
      </div>
    <?php endforeach; ?>
  </section>

  <!-- ===================== Scène 3D : parcours ===================== -->
  <section class="accueil-scene" data-scene="parcours" data-cote="gauche" aria-labelledby="scene-parcours">
    <div class="accueil-scene-legende">
      <h2 id="scene-parcours">Ton parcours</h2>
      <ol class="accueil-scene-etapes">
        <li>Profil</li>
        <li>Matching</li>
        <li>Stage</li>
      </ol>
    </div>
  </section>

  <!-- ===================== Domaines ===================== -->
  <?php if ($domaines): ?>
  <section class="accueil-section accueil-revele" aria-labelledby="accueil-domaines" data-dim="0.2">
    <div class="accueil-section-entete">
      <h2 id="accueil-domaines">Explore par domaine</h2>
      <p>Les domaines qui recrutent en ce moment.</p>
    </div>
    <ul class="accueil-chips">
      <?php foreach ($domaines as $dom): ?>
        <li>
          <a class="accueil-chip" href="<?= e(BASE_URL) ?>/offres_publiques.php?categorie=<?= (int)$dom['id'] ?>">
            <?= e($dom['nom']) ?> <span class="accueil-chip-n"><?= (int)$dom['n'] ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <!-- ===================== Scène 3D : matching ===================== -->
  <section class="accueil-scene" data-scene="matching" data-cote="droite" aria-labelledby="scene-matching">
    <div class="accueil-scene-legende">
      <h2 id="scene-matching">Un score de compatibilité</h2>
      <p>93 % : on te montre pourquoi une offre te correspond.</p>
    </div>
  </section>

  <!-- ===================== Dernières offres ===================== -->
  <section class="accueil-section accueil-revele" aria-labelledby="accueil-offres" data-dim="0.2">
    <div class="accueil-section-entete accueil-section-entete-ligne">
      <div>
        <h2 id="accueil-offres">Dernières offres</h2>
        <p>Publiées récemment par des entreprises validées.</p>
      </div>
      <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/offres_publiques.php">Toutes les offres</a>
    </div>
    <?php if (!$dernieres): ?>
      <p class="text-muted">Aucune offre ouverte pour le moment.</p>
    <?php else: ?>
      <div class="accueil-grille">
        <?php foreach ($dernieres as $o): ?>
          <a class="accueil-offre" href="<?= e(BASE_URL) ?>/offres_publiques.php?id=<?= (int)$o['id'] ?>">
            <span class="accueil-offre-logo" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$o['raison_sociale'], 0, 1))) ?></span>
            <strong class="accueil-offre-titre"><?= e($o['titre']) ?></strong>
            <span class="accueil-offre-entreprise"><?= e($o['raison_sociale']) ?><?= $o['ville'] ? ' · ' . e($o['ville']) : '' ?></span>
            <span class="accueil-offre-duree"><?= e(etuDuree($o['duree_semaines'] !== null ? (int)$o['duree_semaines'] : null)) ?></span>
            <span class="accueil-offre-tags">
              <span class="accueil-tag"><?= e(ETU_TYPES_STAGE[$o['type_stage']] ?? $o['type_stage']) ?></span>
              <span class="accueil-tag"><?= e(ETU_MODES[$o['mode']] ?? $o['mode']) ?></span>
              <?php if ($o['categorie']): ?><span class="accueil-tag"><?= e($o['categorie']) ?></span><?php endif; ?>
            </span>
            <span class="accueil-offre-limite"><?= $o['date_limite'] ? 'Candidature avant le ' . e(etuDate($o['date_limite'])) : 'Sans date limite' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- ===================== Scène 3D : Maroc ===================== -->
  <section class="accueil-scene" data-scene="maroc" data-cote="gauche" aria-labelledby="scene-maroc">
    <div class="accueil-scene-legende">
      <h2 id="scene-maroc">Des stages partout au Maroc</h2>
      <ul class="accueil-scene-villes">
        <li>Tanger</li><li>Tétouan</li><li>Rabat</li><li>Casablanca</li><li>El Jadida</li>
        <li>Meknès</li><li>Fès</li><li>Marrakech</li><li>Agadir</li>
      </ul>
    </div>
  </section>

  <!-- ===================== Comment ça marche ===================== -->
  <section class="accueil-section accueil-revele" aria-labelledby="accueil-etapes" data-dim="0.2">
    <div class="accueil-section-entete">
      <h2 id="accueil-etapes">Comment ça marche</h2>
      <p>Trois étapes, de l'inscription à la candidature.</p>
    </div>
    <ol class="accueil-etapes">
      <li class="accueil-etape">
        <span class="accueil-etape-icone"><?= etuIcone('profil') ?></span>
        <span class="accueil-etape-num">1</span>
        <h3>Crée ton profil</h3>
        <p>Filière, niveau, compétences et préférences de stage : ville, mode, durée.</p>
      </li>
      <li class="accueil-etape">
        <span class="accueil-etape-icone"><?= etuIcone('cible') ?></span>
        <span class="accueil-etape-num">2</span>
        <h3>Le matching te propose les offres qui te correspondent</h3>
        <p>Chaque offre reçoit un score, avec le détail critère par critère et les compétences qui te manquent.</p>
      </li>
      <li class="accueil-etape">
        <span class="accueil-etape-icone"><?= etuIcone('candidatures') ?></span>
        <span class="accueil-etape-num">3</span>
        <h3>Postule et suis ta candidature</h3>
        <p>Lettre, CV, entretiens et réponse de l'entreprise : tout est suivi au même endroit.</p>
      </li>
    </ol>
    <p class="accueil-entreprises">
      <span class="accueil-entreprises-icone"><?= etuIcone('offres') ?></span>
      <span><strong>Pour les entreprises :</strong> publiez vos offres, recevez des candidats classés par score de compatibilité et suivez vos stagiaires.</span>
    </p>
  </section>

  <!-- ===================== Appel à l'action ===================== -->
  <section class="accueil-final accueil-revele" aria-labelledby="accueil-final-titre" data-dim="0.2">
    <h2 id="accueil-final-titre">Prêt à trouver ton stage ?</h2>
    <p>Inscris-toi, complète ton profil et découvre les offres qui te correspondent.</p>
    <div class="accueil-actions accueil-actions-centre">
      <?php if ($dashboard): ?>
        <a class="btn btn-primary btn-lg" href="<?= e(BASE_URL . $dashboard) ?>">Aller à mon tableau de bord</a>
      <?php elseif (!$user): ?>
        <a class="btn btn-primary btn-lg" href="<?= e(BASE_URL) ?>/inscription_etudiant.php">Je suis étudiant</a>
        <a class="btn btn-outline-secondary btn-lg" href="<?= e(BASE_URL) ?>/inscription_entreprise.php">Je suis une entreprise</a>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
