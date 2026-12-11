/**
 * Pages publiques (M5) : accueil (index.php).
 * Fichier externe : la CSP interdit le JavaScript écrit dans les pages.
 * Effets seulement : sans ce script, tout le contenu reste visible et les chiffres sont justes.
 *  1. Apparition douce des sections au défilement (.accueil-revele)
 *  2. Compteurs : les nombres [data-valeur] défilent de 0 à leur valeur quand ils deviennent visibles
 * Rien n'est animé si l'utilisateur a demandé « réduire les animations ».
 */
(function () {
  'use strict';

  var reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduit || !('IntersectionObserver' in window)) {
    return;   // contenu déjà visible, nombres déjà écrits dans le HTML
  }

  // Signale au CSS que les sections peuvent être masquées puis dévoilées.
  document.documentElement.classList.add('accueil-js');

  // ---- 1. Apparition des sections ----
  var sections = document.querySelectorAll('.accueil-revele');
  var observateurSections = new IntersectionObserver(function (entrees) {
    entrees.forEach(function (entree) {
      if (entree.isIntersecting) {
        entree.target.classList.add('accueil-visible');
        observateurSections.unobserve(entree.target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
  sections.forEach(function (s) { observateurSections.observe(s); });

  // ---- 2. Compteurs ----
  function compter(el) {
    var fin = parseInt(el.getAttribute('data-valeur'), 10);
    if (!(fin > 0)) {
      return;
    }
    var duree = 1100 + Math.min(fin, 200) * 4;
    var debut = null;
    function etape(maintenant) {
      if (debut === null) { debut = maintenant; }
      var t = Math.min((maintenant - debut) / duree, 1);
      var adouci = 1 - Math.pow(1 - t, 3);   // départ rapide, arrivée douce
      el.textContent = Math.round(fin * adouci).toLocaleString('fr-FR');
      if (t < 1) {
        requestAnimationFrame(etape);
      } else {
        el.textContent = fin.toLocaleString('fr-FR');
      }
    }
    el.textContent = '0';
    requestAnimationFrame(etape);
  }

  var observateurNombres = new IntersectionObserver(function (entrees) {
    entrees.forEach(function (entree) {
      if (entree.isIntersecting) {
        compter(entree.target);
        observateurNombres.unobserve(entree.target);
      }
    });
  }, { threshold: 0.5 });
  document.querySelectorAll('.accueil-nombre[data-valeur]').forEach(function (el) {
    observateurNombres.observe(el);
  });
})();
