<?php
/**
 * Mentions légales et contact (M5, cahier des charges §3.1 : « Pied de page : contact, mentions légales »).
 * Page publique, statique. Projet académique : site de démonstration exécuté en local, données fictives.
 */
require __DIR__ . '/../includes/bootstrap.php';

$pageTitle = 'Mentions légales';
require __DIR__ . '/../includes/header.php';
?>
<div class="accueil accueil-page accueil-legal">
  <div class="accueil-section-entete">
    <span class="accueil-badge">Informations légales</span>
    <h1 class="accueil-page-titre">Mentions <span class="accueil-degrade">légales</span></h1>
    <p>Informations sur l'éditeur de la plateforme NEXORA, son hébergement et le traitement des données.</p>
  </div>

  <section class="accueil-legal-bloc" aria-labelledby="legal-editeur">
    <h2 id="legal-editeur">Éditeur</h2>
    <p>NEXORA est une plateforme de gestion des offres de stages réalisée dans le cadre du Projet 10
       du module de Développement Web (CCN2), à l'École Nationale des Sciences Appliquées d'El Jadida
       (ENSA El Jadida, Université Chouaïb Doukkali), année universitaire 2026-2027.
       Il s'agit d'un projet pédagogique, sans activité commerciale.</p>
    <dl>
      <dt>Responsable de la publication</dt><dd>L'équipe du projet NEXORA</dd>
      <dt>Équipe du projet</dt><dd>Six étudiants de l'ENSA El Jadida (module Développement Web, CCN2) :
        <ul>
          <li>M1 : Achraf Ait Si</li>
          <li>M2 : Anas Al Kanouny</li>
          <li>M3 : Yassin Chtioui</li>
          <li>M4 : Ahmed Alfadl Belhaj</li>
          <li>M5 : Youssef Aziz</li>
          <li>M6 : Aymen Boulahya</li>
        </ul></dd>
      <dt>Adresse</dt><dd>ENSA El Jadida, Route d'Azemmour, El Haouzia, B.P. 5096, El Jadida 24002, Maroc</dd>
    </dl>
  </section>

  <section class="accueil-legal-bloc" id="contact" aria-labelledby="legal-contact">
    <h2 id="legal-contact">Contact</h2>
    <p>Pour toute question sur la plateforme, sur un compte ou sur vos données :</p>
    <dl>
      <dt>Email</dt><dd><a href="mailto:achrafaits777@gmail.com">achrafaits777@gmail.com</a>,
        <a href="mailto:ahmadalfadlbelhaj@gmail.com">ahmadalfadlbelhaj@gmail.com</a></dd>
    </dl>
  </section>

  <section class="accueil-legal-bloc" aria-labelledby="legal-hebergement">
    <h2 id="legal-hebergement">Hébergement</h2>
    <dl>
      <dt>Hébergeur</dt><dd>Aucun hébergement public : la plateforme est une démonstration exécutée en local (XAMPP : Apache, PHP, MySQL/MariaDB) sur les postes de l'équipe.</dd>
      <dt>Adresse de l'hébergeur</dt><dd>Sans objet (exécution en local).</dd>
    </dl>
  </section>

  <section class="accueil-legal-bloc" aria-labelledby="legal-donnees">
    <h2 id="legal-donnees">Données personnelles</h2>
    <p>Les données saisies (identité, coordonnées, CV, candidatures) servent uniquement à la gestion des stages :
       inscription, candidatures, suivi par les entreprises et l'équipe pédagogique.</p>
    <p>Les coordonnées d'un étudiant ne sont visibles par une entreprise que s'il a postulé à l'une de ses offres.
       Les pages publiques n'affichent aucune donnée d'étudiant.</p>
    <p>Vous pouvez demander l'accès, la rectification ou la suppression de vos données en écrivant au contact ci-dessus.</p>
    <dl>
      <dt>Cadre légal</dt><dd>Loi marocaine n° 09-08 relative à la protection des personnes physiques à l'égard du traitement des données à caractère personnel.</dd>
      <dt>Déclaration auprès de l'autorité de contrôle</dt><dd>Aucune déclaration auprès de la CNDP : projet académique de démonstration, qui ne traite que des données fictives.</dd>
      <dt>Durée de conservation</dt><dd>Les données de démonstration sont conservées le temps du projet et supprimées à sa clôture.</dd>
    </dl>
  </section>

  <section class="accueil-legal-bloc" aria-labelledby="legal-cookies">
    <h2 id="legal-cookies">Cookies</h2>
    <p>Le site utilise uniquement des cookies nécessaires à son fonctionnement : le cookie de session
       (pour rester connecté) et le cookie <code>etu_theme</code> (pour mémoriser le thème de couleur choisi).
       Aucun cookie publicitaire ni de mesure d'audience.</p>
  </section>

  <section class="accueil-legal-bloc" aria-labelledby="legal-propriete">
    <h2 id="legal-propriete">Propriété intellectuelle</h2>
    <p>Le nom et le logo NEXORA, ainsi que les textes et le code de la plateforme, appartiennent à leurs auteurs.
       Les offres de stage sont publiées sous la responsabilité des entreprises qui les déposent.</p>
  </section>

  <p><a class="accueil-lien" href="<?= e(BASE_URL) ?>/index.php"><span aria-hidden="true">←</span> Retour à l'accueil</a></p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
