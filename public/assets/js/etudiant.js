/**
 * Animations de l'espace étudiant (thème « Glace », M4).
 * ---------------------------------------------------------------------------
 * Chargé uniquement pour le rôle étudiant (includes/footer.php).
 * Fichier externe : la CSP du site interdit le JavaScript écrit dans les pages.
 * Ce script n'ajoute que des effets visuels : si on le désactive, le site
 * fonctionne exactement pareil.
 *
 * Effets :
 *  1. Lien actif de la barre latérale en rouge
 *  2. Apparition progressive des blocs au défilement
 *  3. Halo qui suit le curseur à l'intérieur des cartes
 *  4. Boutons « aimantés » et onde au clic
 *  5. Barres de progression qui se remplissent
 *  6. Chiffres qui défilent jusqu'à leur valeur (data-count)
 *  7. Cercle qui suit le curseur
 *  8. Fondu de sortie entre les pages (si le navigateur n'a pas View Transitions)
 */
(function () {
  'use strict';

  var corps = document.body;
  if (!corps || !corps.classList.contains('theme-etu')) {
    return;
  }

  // L'utilisateur a demandé moins d'animations dans son système : on n'anime rien.
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // Souris (et non écran tactile) : nécessaire pour les effets qui suivent le curseur.
  var souris = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  // ---------------------------------------------------------------------------
  // 1. Lien actif du menu : on compare le chemin de chaque lien à la page ouverte.
  //    Les sous-pages sont rattachées à leur entrée de menu.
  // ---------------------------------------------------------------------------
  var rattachements = {
    'competences.php': 'profil.php',
    'parcours.php': 'profil.php',
    'preferences.php': 'profil.php',
    'offre_detail.php': 'offres.php',
    'postuler.php': 'offres.php',
    'mes_candidatures.php': 'candidatures.php',
    'conversation.php': 'messages.php'
  };
  var pageCourante = location.pathname.split('/').pop() || 'index.php';
  var pageMenu = rattachements[pageCourante] || pageCourante;

  document.querySelectorAll('.etu-sidebar a.etu-lien').forEach(function (lien) {
    var fichier = new URL(lien.href, location.href).pathname.split('/').pop();
    if (fichier === pageMenu) {
      lien.classList.add('active');
      lien.setAttribute('aria-current', 'page');
    }
  });

  if (reduit) {
    return; // tout ce qui suit est de l'animation
  }

  // On signale au CSS que le JavaScript tourne (sinon les blocs restent visibles sans fondu).
  document.documentElement.classList.add('etu-js');

  // ---------------------------------------------------------------------------
  // 2. Apparition progressive : chaque bloc du contenu glisse et se dévoile
  //    quand il entre à l'écran, avec un petit décalage entre voisins (--i).
  //    Page d'accueil (body.nx-accueil) : accueil.js gère ses propres apparitions, on saute ce bloc.
  // ---------------------------------------------------------------------------
  var pageAccueil = corps.classList.contains('nx-accueil');
  var blocs = pageAccueil ? [] : document.querySelectorAll(
    'main > h1, main > .nav-tabs, main .card, main > form, main .etu-hero, main > .row > [class*="col"] > :not(.card), main .list-group'
  );
  var observateur = new IntersectionObserver(function (entrees) {
    entrees.forEach(function (entree) {
      if (!entree.isIntersecting) {
        return;
      }
      var el = entree.target;
      el.classList.add('etu-visible');
      observateur.unobserve(el);
      // Une fois apparu, on enlève les classes : les transitions de survol normales reprennent.
      el.addEventListener('transitionend', function fin(ev) {
        if (ev.propertyName === 'transform') {
          el.classList.remove('etu-revele', 'etu-visible');
          el.style.removeProperty('--i');
          el.removeEventListener('transitionend', fin);
        }
      });
    });
  }, { threshold: 0.08, rootMargin: '0px 0px -40px 0px' });

  blocs.forEach(function (el, index) {
    // Un bloc déjà dans un bloc animé n'a pas besoin de sa propre animation.
    if (el.parentElement && el.parentElement.closest('.etu-revele')) {
      return;
    }
    // Un bloc plus haut que l'écran (long formulaire) n'atteindrait jamais 8 % de visibilité
    // sur un petit écran : il resterait invisible. On ne l'anime pas.
    if (el.offsetHeight > window.innerHeight * 0.8) {
      return;
    }
    el.classList.add('etu-revele');
    el.style.setProperty('--i', String(Math.min(index, 8)));
    observateur.observe(el);
  });

  // ---------------------------------------------------------------------------
  // 3. Halo dans les cartes : on transmet la position de la souris au CSS
  //    (variables --mx et --my utilisées par le dégradé de .card).
  // ---------------------------------------------------------------------------
  if (souris) {
    document.addEventListener('pointermove', function (ev) {
      var carte = ev.target.closest && ev.target.closest('.card');
      if (!carte) {
        return;
      }
      var r = carte.getBoundingClientRect();
      carte.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
      carte.style.setProperty('--my', (ev.clientY - r.top) + 'px');
    }, { passive: true });
  }

  // ---------------------------------------------------------------------------
  // 4a. Boutons aimantés : le bouton principal se décale légèrement vers le curseur.
  // ---------------------------------------------------------------------------
  if (souris) {
    document.querySelectorAll('main .btn-primary, main .btn-success').forEach(function (btn) {
      btn.addEventListener('pointermove', function (ev) {
        var r = btn.getBoundingClientRect();
        var dx = (ev.clientX - (r.left + r.width / 2)) / r.width;
        var dy = (ev.clientY - (r.top + r.height / 2)) / r.height;
        btn.style.setProperty('--tx', (dx * 8).toFixed(1) + 'px');
        btn.style.setProperty('--ty', (dy * 6).toFixed(1) + 'px');
      });
      btn.addEventListener('pointerleave', function () {
        btn.style.removeProperty('--tx');
        btn.style.removeProperty('--ty');
      });
    });
  }

  // 4b. Onde au clic : un cercle part du point cliqué et s'efface.
  document.addEventListener('pointerdown', function (ev) {
    var btn = ev.target.closest && ev.target.closest('.theme-etu main .btn');
    if (!btn) {
      return;
    }
    var r = btn.getBoundingClientRect();
    var taille = Math.max(r.width, r.height);
    var onde = document.createElement('span');
    onde.className = 'etu-onde';
    onde.style.width = onde.style.height = taille + 'px';
    onde.style.left = (ev.clientX - r.left - taille / 2) + 'px';
    onde.style.top = (ev.clientY - r.top - taille / 2) + 'px';
    btn.appendChild(onde);
    onde.addEventListener('animationend', function () { onde.remove(); });
  });

  // ---------------------------------------------------------------------------
  // 5. Barres de progression : elles partent de 0 puis se remplissent jusqu'à leur valeur.
  // ---------------------------------------------------------------------------
  document.querySelectorAll('main .progress-bar').forEach(function (barre) {
    var cible = barre.style.width;
    if (!cible) {
      return;
    }
    barre.style.width = '0';
    requestAnimationFrame(function () {
      setTimeout(function () { barre.style.width = cible; }, 250);
    });
  });

  // ---------------------------------------------------------------------------
  // 6. Compteurs : un élément avec data-count="12" défile de 0 à 12.
  //    Page d'accueil : sauté (ses compteurs utilisent data-accueil-count, gérés par accueil.js).
  // ---------------------------------------------------------------------------
  (pageAccueil ? [] : document.querySelectorAll('[data-count]')).forEach(function (el) {
    var fin = parseInt(el.getAttribute('data-count'), 10);
    if (!fin || fin < 1) {
      return;
    }
    var debut = performance.now();
    var duree = 900 + Math.min(fin, 50) * 12;
    el.textContent = '0';
    (function etape(maintenant) {
      var t = Math.min((maintenant - debut) / duree, 1);
      var adouci = 1 - Math.pow(1 - t, 3); // départ rapide, arrivée douce
      el.textContent = String(Math.round(fin * adouci));
      if (t < 1) {
        requestAnimationFrame(etape);
      }
    })(debut);
  });

  // ---------------------------------------------------------------------------
  // 7. Cercle qui suit le curseur, avec un léger retard (interpolation),
  //    et qui grossit au-dessus d'un élément cliquable.
  // ---------------------------------------------------------------------------
  if (souris) {
    var cercle = document.createElement('div');
    cercle.className = 'etu-curseur';
    cercle.setAttribute('aria-hidden', 'true');
    corps.appendChild(cercle);

    var sx = 0, sy = 0, cx = 0, cy = 0, enCours = false;
    var cliquables = 'a, button, .btn, input, select, textarea, label, .nav-link, .page-link, [role="button"]';

    function suivre() {
      cx += (sx - cx) * 0.2;
      cy += (sy - cy) * 0.2;
      cercle.style.transform = 'translate3d(' + cx + 'px,' + cy + 'px,0)';
      if (Math.abs(sx - cx) > 0.1 || Math.abs(sy - cy) > 0.1) {
        requestAnimationFrame(suivre);
      } else {
        enCours = false;
      }
    }
    document.addEventListener('pointermove', function (ev) {
      sx = ev.clientX;
      sy = ev.clientY;
      cercle.classList.add('etu-actif');
      cercle.classList.toggle('etu-survol', !!(ev.target.closest && ev.target.closest(cliquables)));
      if (!enCours) {
        enCours = true;
        requestAnimationFrame(suivre);
      }
    }, { passive: true });
    document.addEventListener('pointerleave', function () { cercle.classList.remove('etu-actif'); });
    document.documentElement.addEventListener('mouseleave', function () { cercle.classList.remove('etu-actif'); });
  }

  // ---------------------------------------------------------------------------
  // 8. Fondu de sortie entre pages, seulement si le navigateur ne gère pas
  //    les View Transitions (qui s'en chargent déjà dans style.css).
  // ---------------------------------------------------------------------------
  if (!window.CSSViewTransitionRule) {
    document.addEventListener('click', function (ev) {
      var lien = ev.target.closest && ev.target.closest('a[href]');
      if (!lien || ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) {
        return;
      }
      var url = new URL(lien.href, location.href);
      var interne = url.origin === location.origin && !lien.target && !lien.hasAttribute('download');
      var fichier = url.pathname.indexOf('download.php') !== -1;
      var ancre = url.pathname === location.pathname && url.hash;
      if (!interne || fichier || ancre) {
        return;
      }
      ev.preventDefault();
      corps.classList.add('etu-sortie');
      setTimeout(function () { location.href = lien.href; }, 180);
    });
    // Retour arrière : la page revient du cache, on enlève le fondu.
    window.addEventListener('pageshow', function () { corps.classList.remove('etu-sortie'); });
  }

  // ---------------------------------------------------------------------------
  // 9. Onglets glissants : un cadre (pastille) suit l'onglet choisi, comme un interrupteur iPhone.
  //    Au clic, le cadre glisse vers l'onglet, puis la page se charge ; sur la nouvelle page il est déjà en place.
  // ---------------------------------------------------------------------------
  var sansAnim = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function placerPastille(nav, pastille, lien) {
    // Position réelle du lien dans la barre (offsetLeft n'est pas fiable : son parent est l'élément de liste)
    var rn = nav.getBoundingClientRect(), rl = lien.getBoundingClientRect();
    pastille.style.width = rl.width + 'px';
    pastille.style.transform = 'translateX(' + (rl.left - rn.left - nav.clientLeft + nav.scrollLeft) + 'px)';
  }

  document.querySelectorAll('main .nav-tabs, main .nav-pills').forEach(function (nav) {
    // Tout ce qui suit la barre d'onglets (dans le même bloc) est regroupé : c'est ce contenu qui glisse.
    var contenu = null;
    if (nav.parentElement && nav.nextElementSibling) {
      contenu = document.createElement('div');
      contenu.className = 'etu-onglet-contenu';
      while (nav.nextElementSibling) { contenu.appendChild(nav.nextElementSibling); }
      nav.parentElement.appendChild(contenu);
      // Arrivée sur la page : si on vient d'un clic sur un onglet, le contenu entre du côté du nouvel onglet.
      var memo = null;
      try { memo = JSON.parse(sessionStorage.getItem('etuSensOnglet') || 'null'); sessionStorage.removeItem('etuSensOnglet'); } catch (e) { memo = null; }
      if (memo && Date.now() - memo.t < 4000) { window.etuArriveeOnglet = true; }
      if (memo && Date.now() - memo.t < 4000 && !sansAnim) {
        document.documentElement.classList.add('etu-glisse-page');
        contenu.classList.add(memo.sens > 0 ? 'etu-onglet-entre-d' : 'etu-onglet-entre-g');
        setTimeout(function () { document.documentElement.classList.remove('etu-glisse-page'); }, 700);
      }
    }
    var actif = nav.querySelector('.nav-link.active');
    if (!actif) { return; }
    var pastille = document.createElement('span');
    pastille.className = 'etu-seg-pill';
    pastille.setAttribute('aria-hidden', 'true');
    nav.insertBefore(pastille, nav.firstChild);

    // Placement initial sans animation, puis animations activées
    nav.classList.add('sans-anim');
    placerPastille(nav, pastille, actif);
    requestAnimationFrame(function () { requestAnimationFrame(function () { nav.classList.remove('sans-anim'); }); });
    if (document.fonts && document.fonts.ready) {   // la police change la largeur des onglets : on recale
      document.fonts.ready.then(function () { nav.classList.add('sans-anim'); placerPastille(nav, pastille, actif); requestAnimationFrame(function () { nav.classList.remove('sans-anim'); }); });
    }
    window.addEventListener('resize', function () {
      var a = nav.querySelector('.nav-link.active');
      if (a) { nav.classList.add('sans-anim'); placerPastille(nav, pastille, a); requestAnimationFrame(function () { nav.classList.remove('sans-anim'); }); }
    });

    nav.addEventListener('click', function (ev) {
      var lien = ev.target.closest && ev.target.closest('a.nav-link');
      if (!lien || lien.classList.contains('active') || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || lien.target) {
        return;
      }
      if (sansAnim) { return; }                     // mouvement réduit : navigation immédiate
      ev.preventDefault();
      // Sens du glissement : +1 si l'onglet choisi est à droite de l'onglet actuel, -1 s'il est à gauche.
      var liens = Array.prototype.slice.call(nav.querySelectorAll('.nav-link'));
      var sens = liens.indexOf(lien) > liens.indexOf(nav.querySelector('.nav-link.active')) ? 1 : -1;
      nav.querySelectorAll('.nav-link').forEach(function (a) { a.classList.toggle('active', a === lien); });
      placerPastille(nav, pastille, lien);
      // Le contenu actuel sort du côté opposé au sens du déplacement (vers la gauche si on va à droite)…
      document.documentElement.classList.add('etu-glisse-page');
      if (contenu) { contenu.classList.add(sens > 0 ? 'etu-onglet-sort-g' : 'etu-onglet-sort-d'); }
      // … et la page suivante le fera entrer depuis le côté du nouvel onglet.
      try { sessionStorage.setItem('etuSensOnglet', JSON.stringify({ sens: sens, t: Date.now() })); } catch (e) { /* stockage indisponible : pas de glissement à l'arrivée */ }
      setTimeout(function () { location.href = lien.href; }, 320);
    });
  });

  // ---------------------------------------------------------------------------
  // 10. Messagerie : défilement en bas, zone de saisie qui s'agrandit, Entrée pour envoyer, compteur
  // ---------------------------------------------------------------------------
  var fil = document.getElementById('etu-fil');
  if (fil) { fil.scrollTop = fil.scrollHeight; }
  var saisie = document.getElementById('etu-saisie');
  if (saisie) {
    var formMsg = document.getElementById('etu-form-msg');
    var compteur = document.getElementById('etu-compteur');
    var max = compteur ? parseInt(compteur.getAttribute('data-max'), 10) : 0;
    var ajuster = function () {
      saisie.style.height = 'auto';
      saisie.style.height = Math.min(saisie.scrollHeight, 160) + 'px';
      if (compteur && max) {
        var n = saisie.value.length;
        compteur.textContent = n + ' / ' + max;
        compteur.classList.toggle('visible', n > max * 0.8);
      }
    };
    saisie.addEventListener('input', ajuster);
    saisie.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) {
        ev.preventDefault();
        if (saisie.value.trim() !== '' && formMsg.requestSubmit) { formMsg.requestSubmit(); }
      }
    });
    ajuster();
    saisie.focus();
  }

  // ---------------------------------------------------------------------------
  // 11. Zone de dépôt de fichier : affiche le nom choisi, met en valeur le glisser-déposer
  // ---------------------------------------------------------------------------
  document.querySelectorAll('.etu-depot').forEach(function (zone) {
    var champ = zone.querySelector('input[type="file"]');
    var texte = zone.querySelector('small');
    if (!champ || !texte) { return; }
    ['dragenter', 'dragover'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.add('survol'); }); });
    ['dragleave', 'drop'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.remove('survol'); }); });
    champ.addEventListener('change', function () {
      var f = champ.files && champ.files[0];
      if (f) {
        texte.textContent = f.name + ' · ' + (f.size / 1048576).toFixed(2).replace('.', ',') + ' Mo';
        zone.classList.add('rempli');
      } else {
        texte.textContent = texte.getAttribute('data-vide');
        zone.classList.remove('rempli');
      }
    });
  });
  // ---------------------------------------------------------------------------
  // 12. Sélecteur de thème : l'icône palette ouvre la liste ; un clic applique le thème tout de suite
  //     et le mémorise dans le cookie « etu_theme » (relu par PHP à la page suivante : aucun clignotement).
  // ---------------------------------------------------------------------------
  var boutonThemes = document.getElementById('etu-themes-bouton');
  var panneauThemes = document.getElementById('etu-themes-liste');
  if (boutonThemes && panneauThemes) {
    panneauThemes.querySelectorAll('li').forEach(function (li, i) { li.style.setProperty('--i', i); });
    var minuterie = null;
    var fermerThemes = function () {
      panneauThemes.classList.remove('ouvert');
      boutonThemes.setAttribute('aria-expanded', 'false');
      clearTimeout(minuterie);
      minuterie = setTimeout(function () { panneauThemes.hidden = true; }, 260);
    };
    var ouvrirThemes = function () {
      clearTimeout(minuterie);
      panneauThemes.hidden = false;
      boutonThemes.setAttribute('aria-expanded', 'true');
      requestAnimationFrame(function () { requestAnimationFrame(function () { panneauThemes.classList.add('ouvert'); }); });
      var actif = panneauThemes.querySelector('.actif');
      if (actif && actif.scrollIntoView) { actif.scrollIntoView({ block: 'nearest' }); }
    };
    boutonThemes.addEventListener('click', function (ev) {
      ev.stopPropagation();
      if (panneauThemes.hidden) { ouvrirThemes(); } else { fermerThemes(); }
    });
    document.addEventListener('click', function (ev) {
      if (!panneauThemes.hidden && !panneauThemes.contains(ev.target)) { fermerThemes(); }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !panneauThemes.hidden) { fermerThemes(); boutonThemes.focus(); }
    });
    panneauThemes.addEventListener('click', function (ev) {
      var opt = ev.target.closest && ev.target.closest('.etu-theme-opt');
      if (!opt) { return; }
      var id = opt.getAttribute('data-theme-id');
      var appliquer = function () {
        corps.setAttribute('data-etu-theme', id);
        panneauThemes.querySelectorAll('.etu-theme-opt').forEach(function (o) {
          var oui = o === opt;
          o.classList.toggle('actif', oui);
          o.setAttribute('aria-checked', oui ? 'true' : 'false');
        });
      };
      try { document.cookie = 'etu_theme=' + encodeURIComponent(id) + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) { /* cookies bloqués : le thème reste appliqué jusqu'au rechargement */ }
      if (document.startViewTransition && !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        document.startViewTransition(appliquer);
      } else {
        appliquer();
      }
    });
  }

})();

// Quand on change d'onglet, le glissement du contenu remplace le fondu général de la page.
window.addEventListener('pagereveal', function (ev) {
  if (window.etuArriveeOnglet && ev.viewTransition) { ev.viewTransition.skipTransition(); }
});
