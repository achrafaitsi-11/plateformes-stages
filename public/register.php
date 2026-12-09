<?php
require __DIR__ . '/../includes/bootstrap.php';

if (currentUser() !== null) {
    redirect(dashboardPath(currentUser()['role']));
}

$pageTitle = 'Inscription';
require __DIR__ . '/../includes/header.php';
?>
<div class="text-center mb-4">
  <h1 class="h3">Créer un compte</h1>
  <p class="text-muted">Choisissez votre profil pour accéder au formulaire d'inscription dédié.</p>
</div>

<div class="row g-4 justify-content-center">
  <div class="col-md-4">
    <div class="card h-100 shadow-sm">
      <div class="card-body d-flex flex-column">
        <h2 class="h5 card-title">Étudiant</h2>
        <p class="card-text text-muted small flex-grow-1">
          Recherchez des offres de stage, complétez votre profil et votre CV, postulez et suivez votre stage.
          Requiert une adresse email universitaire et un certificat de scolarité (PDF).
        </p>
        <a class="btn btn-primary w-100" href="<?= e(BASE_URL) ?>/inscription_etudiant.php">S'inscrire comme étudiant</a>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card h-100 shadow-sm">
      <div class="card-body d-flex flex-column">
        <h2 class="h5 card-title">Entreprise</h2>
        <p class="card-text text-muted small flex-grow-1">
          Publiez vos offres de stage, gérez les candidatures reçues et suivez vos stagiaires.
          Requiert un email professionnel, un ICE/RC et un justificatif (PDF), validés par l'administration.
        </p>
        <a class="btn btn-primary w-100" href="<?= e(BASE_URL) ?>/inscription_entreprise.php">S'inscrire comme entreprise</a>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card h-100 shadow-sm">
      <div class="card-body d-flex flex-column">
        <h2 class="h5 card-title">Responsable pédagogique</h2>
        <p class="card-text text-muted small flex-grow-1">
          Encadrez et validez les stages et rapports des étudiants de votre établissement.
          Requiert une adresse institutionnelle et un code d'invitation fourni par l'administration.
        </p>
        <a class="btn btn-primary w-100" href="<?= e(BASE_URL) ?>/inscription_pedago.php">S'inscrire comme responsable</a>
      </div>
    </div>
  </div>
</div>

<p class="text-center mt-4 small">
  Vous avez déjà un compte ? <a href="<?= e(BASE_URL) ?>/login.php">Se connecter</a> ·
  <a href="<?= e(BASE_URL) ?>/verifier_email.php">Renvoyer l'email de vérification</a>
</p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
