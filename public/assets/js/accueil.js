/**
 * Pages publiques (M5) : textes de l'accueil (index.php). Script classique (pas un module).
 * Fichier externe : la CSP interdit le JavaScript écrit dans les pages.
 * Effets seulement : sans ce script, tout le contenu reste visible et les chiffres sont justes
 * (la vraie valeur est écrite dans le HTML, attribut data-accueil-count).
 *
 * Avec GSAP (gsap + ScrollTrigger + SplitText chargés avant ce fichier, voir $scriptsPage) :
 *  1. Sections .accueil-revele : apparition douce à l'entrée dans l'écran (une seule fois)
 *  2. Titres h2 des sections : lettres qui montent depuis un masque (SplitText), une seule fois ;
 *     SplitText garde le texte lisible par les lecteurs d'écran (aria-label sur le titre)
 *  3. Compteurs [data-accueil-count] : de 0 à la valeur à l'entrée de la section
 * Sans GSAP (CDN bloqué) : même rendu avec IntersectionObserver (plan B).
 * Rien n'est animé si l'utilisateur a demandé « réduire les animations ».
 * Le h1 n'est jamais masqué.
 */
(function () {
  'use strict';

  var reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var sections = document.querySelectorAll('.accueil-revele');
  var nombres = document.querySelectorAll('[data-accueil-count]');
  var titres = document.querySelectorAll('.accueil-section-entete h2, .accueil-final h2');

  function valeurDe(el) {
    var n = parseInt(el.getAttribute('data-accueil-count'), 10);
    return n > 0 ? n : 0;
  }
  function ecrire(el, n) {
    el.textContent = Math.round(n).toLocaleString('fr-FR');
  }

  var gsap = window.gsap;
  var ScrollTrigger = window.ScrollTrigger;
  var SplitText = window.SplitText;

  // ---------------------------------------------------------------------------
  // Avec GSAP : tout se passe dans gsap.matchMedia(), seulement sans « réduire les animations ».
  // Si l'utilisateur change ce réglage, matchMedia annule tout proprement (revert).
  // ---------------------------------------------------------------------------
  if (gsap && ScrollTrigger) {
    gsap.registerPlugin(ScrollTrigger);
    if (SplitText) {
      gsap.registerPlugin(SplitText);
    }
    var mm = gsap.matchMedia();
    mm.add('(prefers-reduced-motion: no-preference)', function (contexte) {
      // 1. Sections : fondu + léger déplacement, une seule fois.
      sections.forEach(function (s) {
        gsap.from(s, {
          autoAlpha: 0, y: 28, duration: 0.9, ease: 'power3.out',
          scrollTrigger: { trigger: s, start: 'top 88%', once: true }
        });
      });

      // 3. Compteurs : la vraie valeur reste affichée jusqu'à l'entrée de la section.
      nombres.forEach(function (el) {
        var fin = valeurDe(el);
        if (!fin) {
          return;
        }
        ScrollTrigger.create({
          trigger: el.closest('section') || el,
          start: 'top 85%',
          once: true,
          onEnter: function () {
            var o = { v: 0 };
            gsap.to(o, {
              v: fin, duration: 1.2 + Math.min(fin, 200) / 400, ease: 'power2.out',
              onUpdate: function () { ecrire(el, o.v); },
              onComplete: function () { ecrire(el, fin); }
            });
          }
        });
      });

      // 2. Titres : découpe en lettres après le chargement de la police (sinon la découpe serait fausse).
      if (SplitText) {
        // Méthode nommée du contexte : ce qu'elle crée plus tard (après les polices) reste annulable par matchMedia.
        contexte.add('decouper', function () {
          titres.forEach(function (h2) {
            var section = h2.closest('section') || h2;
            SplitText.create(h2, {
              type: 'words,chars',
              mask: 'chars',
              onSplit: function (self) {
                return gsap.from(self.chars, {
                  yPercent: 110, duration: 0.7, ease: 'power3.out', stagger: 0.018,
                  scrollTrigger: { trigger: section, start: 'top 82%', once: true }
                });
              }
            });
          });
        });
        if (document.fonts && document.fonts.status !== 'loaded') {
          document.fonts.ready.then(function () { contexte.decouper(); });
        } else {
          contexte.decouper();
        }
      }
    });
    return;
  }

  // ---------------------------------------------------------------------------
  // Plan B sans GSAP : IntersectionObserver (comportement d'origine).
  // ---------------------------------------------------------------------------
  if (reduit || !('IntersectionObserver' in window)) {
    return;   // contenu déjà visible, nombres déjà écrits dans le HTML
  }
  document.documentElement.classList.add('accueil-js');

  var observateurSections = new IntersectionObserver(function (entrees) {
    entrees.forEach(function (entree) {
      if (entree.isIntersecting) {
        entree.target.classList.add('accueil-visible');
        observateurSections.unobserve(entree.target);
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
  sections.forEach(function (s) { observateurSections.observe(s); });

  function compter(el) {
    var fin = valeurDe(el);
    if (!fin) {
      return;
    }
    var duree = 1100 + Math.min(fin, 200) * 4;
    var debut = null;
    function etape(maintenant) {
      if (debut === null) { debut = maintenant; }
      var t = Math.min((maintenant - debut) / duree, 1);
      ecrire(el, fin * (1 - Math.pow(1 - t, 3)));   // départ rapide, arrivée douce
      if (t < 1) {
        requestAnimationFrame(etape);
      } else {
        ecrire(el, fin);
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
  nombres.forEach(function (el) { observateurNombres.observe(el); });
})();
