/**
 * Graphiques de public/admin/statistiques.php (Chart.js 4, chargé depuis cdn.jsdelivr.net).
 * Chaque <canvas class="js-stat-graphique"> porte ses données en attributs data-* :
 *   data-type     : bar | bar-h | line | doughnut
 *   data-libelles : JSON des étiquettes
 *   data-valeurs  : JSON des valeurs
 *   data-unite    : unité au singulier (« offre », « candidature ») : le pluriel est ajouté ici
 *   data-codes    : (facultatif) JSON des codes (statut, tranche de score) pour les couleurs sémantiques
 * Les couleurs suivent le thème actif (variables CSS --glacier, --accent, --polar, --ink).
 * Animations coupées si l'utilisateur a demandé « réduire les animations ».
 */
(function () {
  'use strict';

  if (typeof Chart === 'undefined') {
    console.error('statistiques.js : Chart.js n\'est pas chargé (CDN bloqué ou hors ligne ?).');
    return;
  }

  // ---------- Couleurs du thème ----------
  var css = getComputedStyle(document.body);
  function varCss(nom, defaut) {
    var v = css.getPropertyValue(nom).trim();
    return v !== '' ? v : defaut;
  }
  var TEXTE = varCss('--ink', '#e5e7eb');
  var DISCRET = varCss('--muted', '#94a3b8');
  var FOND = varCss('--polar', '#1f2937');
  var BLEU = varCss('--glacier', '#60a5fa');
  var BLEU_VIF = varCss('--accent', '#93c5fd');
  var GRILLE = 'rgba(229, 231, 235, 0.10)';

  // Couleurs sémantiques (lisibles sur fond sombre), choisies d'après data-codes.
  var COULEURS_CODES = {
    // statuts de candidature
    envoyee: '#60a5fa',            // bleu
    en_cours_examen: '#93c5fd',    // bleu clair
    preselectionnee: '#facc15',    // jaune
    entretien_planifie: '#fb923c', // orange
    acceptee: '#34d399',           // vert
    confirmee: '#10b981',          // vert plus soutenu
    refusee: '#f87171',            // rouge
    retiree: '#94a3b8',            // gris
    // tranches de score : mêmes couleurs que les badges de matching
    score_faible: '#f87171',
    score_moyen: '#fb923c',
    score_fort: '#34d399',
    score_sans: '#94a3b8'
  };
  function couleursCodes(codes) {
    return codes.map(function (c) { return COULEURS_CODES[c] || '#94a3b8'; });
  }

  var animer = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  Chart.defaults.color = TEXTE;
  Chart.defaults.borderColor = GRILLE;
  Chart.defaults.font.family = css.fontFamily;
  if (!animer) {
    Chart.defaults.animation = false;
    Chart.defaults.transitions.active.animation.duration = 0;   // survol sans transition
  }

  // ---------- Outils ----------
  function lireJson(el, attr) {
    try {
      var v = JSON.parse(el.getAttribute(attr) || '[]');
      return Array.isArray(v) ? v : [];
    } catch (e) {
      console.error('statistiques.js : JSON invalide dans ' + attr + ' de #' + el.id, e);
      return [];
    }
  }

  function avecUnite(n, unite) {
    return n.toLocaleString('fr-FR') + ' ' + unite + (n > 1 ? 's' : '');
  }

  function somme(valeurs) {
    return valeurs.reduce(function (a, b) { return a + (Number(b) || 0); }, 0);
  }

  // « Data et IA : 23 offres (9 %) »
  function texteInfobulle(unite, total) {
    return function (ctx) {
      var v = Number(ctx.raw) || 0;
      var pct = total > 0 ? Math.round(100 * v / total) : 0;
      return ' ' + ctx.label + ' : ' + avecUnite(v, unite) + ' (' + pct + ' %)';
    };
  }

  function infobulle(unite, total) {
    return {
      backgroundColor: FOND,
      borderColor: 'rgba(229, 231, 235, 0.18)',
      borderWidth: 1,
      cornerRadius: 10,
      padding: 10,
      titleColor: TEXTE,
      bodyColor: TEXTE,
      boxPadding: 4,
      caretSize: 6,
      callbacks: {
        title: function () { return ''; },
        label: texteInfobulle(unite, total)
      }
    };
  }

  // Dégradé vertical sous la courbe (recalculé quand la zone du graphique change).
  function degrade(couleur) {
    return function (ctx) {
      var zone = ctx.chart.chartArea;
      if (!zone) { return null; }
      var g = ctx.chart.ctx.createLinearGradient(0, zone.top, 0, zone.bottom);
      g.addColorStop(0, couleurAvecAlpha(couleur, 0.45));
      g.addColorStop(1, couleurAvecAlpha(couleur, 0.02));
      return g;
    };
  }

  // Palette progressive bleu → violet → vert (une couleur par barre, sans hasard).
  var ETAPES_PALETTE = [[96, 165, 250], [167, 139, 250], [52, 211, 153]];
  function melange(a, b, t) {
    return [0, 1, 2].map(function (k) { return Math.round(a[k] + (b[k] - a[k]) * t); });
  }
  function paletteProgressive(n, eclaircir) {
    var couleurs = [];
    for (var i = 0; i < n; i++) {
      var t = n > 1 ? i / (n - 1) : 0;
      var c = t <= 0.5 ? melange(ETAPES_PALETTE[0], ETAPES_PALETTE[1], t / 0.5)
                       : melange(ETAPES_PALETTE[1], ETAPES_PALETTE[2], (t - 0.5) / 0.5);
      if (eclaircir) { c = melange(c, [255, 255, 255], 0.35); }
      couleurs.push('rgb(' + c.join(', ') + ')');
    }
    return couleurs;
  }

  // Légende du doughnut avec le pourcentage de chaque part : « 50-74 (62 %) ».
  function legendeAvecPourcentage(chart) {
    var items = Chart.overrides.doughnut.plugins.legend.labels.generateLabels(chart);
    var valeurs = chart.data.datasets[0].data;
    var total = somme(valeurs);
    items.forEach(function (item) {
      var v = Number(valeurs[item.index]) || 0;
      item.text += ' (' + (total > 0 ? Math.round(100 * v / total) : 0) + ' %)';
    });
    return items;
  }

  // Accepte #rgb / #rrggbb, sinon renvoie la couleur telle quelle.
  function couleurAvecAlpha(couleur, alpha) {
    var m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(couleur);
    if (!m) { return couleur; }
    var h = m[1].length === 3 ? m[1].replace(/./g, '$&$&') : m[1];
    return 'rgba(' + parseInt(h.slice(0, 2), 16) + ', ' + parseInt(h.slice(2, 4), 16) + ', '
         + parseInt(h.slice(4, 6), 16) + ', ' + alpha + ')';
  }

  // ---------- Plugin : texte au centre du doughnut ----------
  // Affiche le total, ou le libellé et la valeur de la part survolée.
  var pluginTexteCentre = {
    id: 'texteCentre',
    afterDraw: function (chart, args, opts) {
      if (!opts || !opts.unite) { return; }
      var arc = chart.getDatasetMeta(0).data[0];
      if (!arc) { return; }
      var x = arc.x, y = arc.y, rayon = arc.innerRadius;
      var actifs = chart.getActiveElements();
      var valeurs = chart.data.datasets[0].data;
      var haut, bas;
      if (actifs.length) {
        var i = actifs[0].index;
        haut = Number(valeurs[i]).toLocaleString('fr-FR');
        bas = String(chart.data.labels[i]);
      } else {
        // Total des parts visibles (on peut en masquer en cliquant dans la légende).
        var total = 0;
        valeurs.forEach(function (v, j) { if (chart.getDataVisibility(j)) { total += Number(v) || 0; } });
        haut = total.toLocaleString('fr-FR');
        bas = opts.unite + (total > 1 ? 's' : '');
      }
      var c = chart.ctx;
      c.save();
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.fillStyle = TEXTE;
      c.font = '700 ' + Math.round(rayon * 0.42) + 'px ' + Chart.defaults.font.family;
      c.fillText(haut, x, y - rayon * 0.12);
      c.fillStyle = DISCRET;
      c.font = Math.max(10, Math.round(rayon * 0.16)) + 'px ' + Chart.defaults.font.family;
      c.fillText(bas, x, y + rayon * 0.26, rayon * 1.7);
      c.restore();
    }
  };

  // ---------- Animation « de gauche à droite » pour la courbe ----------
  // Chaque point apparaît après le précédent (exemple « progressive line » de Chart.js).
  function animationProgressive(nbPoints) {
    var duree = 1200;
    var pas = duree / Math.max(nbPoints, 1);
    function yPrecedent(ctx) {
      if (ctx.index === 0) { return ctx.chart.scales.y.getPixelForValue(0); }
      return ctx.chart.getDatasetMeta(ctx.datasetIndex).data[ctx.index - 1].getProps(['y'], true).y;
    }
    return {
      x: {
        type: 'number', easing: 'linear', duration: pas, from: NaN,
        delay: function (ctx) {
          if (ctx.type !== 'data' || ctx.xStarted) { return 0; }
          ctx.xStarted = true;
          return ctx.index * pas;
        }
      },
      y: {
        type: 'number', easing: 'linear', duration: pas, from: yPrecedent,
        delay: function (ctx) {
          if (ctx.type !== 'data' || ctx.yStarted) { return 0; }
          ctx.yStarted = true;
          return ctx.index * pas;
        }
      }
    };
  }

  // ---------- Construction de chaque graphique ----------
  document.querySelectorAll('canvas.js-stat-graphique').forEach(function (canvas) {
    var type = canvas.getAttribute('data-type') || 'bar';
    var libelles = lireJson(canvas, 'data-libelles');
    var valeurs = lireJson(canvas, 'data-valeurs');
    var codes = lireJson(canvas, 'data-codes');
    var unite = canvas.getAttribute('data-unite') || '';
    var total = somme(valeurs);

    var jeu = { label: unite, data: valeurs };
    var survol = null;   // index de l'élément survolé (barres : libellé de l'axe en blanc et gras)
    var options = {
      responsive: true,
      aspectRatio: 2,
      plugins: {
        legend: { display: false },
        tooltip: infobulle(unite, total)
      },
      // Curseur « main » sur un élément ; pour les barres, mise en valeur du libellé survolé.
      onHover: function (evt, actifs, chart) {
        chart.canvas.style.cursor = actifs.length ? 'pointer' : 'default';
        if (type !== 'bar-h') { return; }
        var index = actifs.length ? actifs[0].index : null;
        if (index !== survol) {
          survol = index;
          chart.update('none');   // redessine les libellés sans relancer l'animation
        }
      }
    };
    var plugins = [];

    if (type === 'doughnut') {
      jeu.backgroundColor = couleursCodes(codes);
      jeu.borderColor = FOND;
      jeu.borderWidth = 2;
      jeu.hoverBorderWidth = 4;
      jeu.hoverBorderColor = FOND;
      jeu.hoverOffset = 14;
      options.cutout = '62%';
      options.layout = { padding: 16 };   // place pour la part qui sort du cercle
      options.plugins.legend = {
        display: true,
        position: 'right',
        labels: { color: TEXTE, usePointStyle: true, padding: 12, generateLabels: legendeAvecPourcentage }
      };
      options.plugins.texteCentre = { unite: unite };
      options.animation = animer ? { animateRotate: true, animateScale: true, duration: 1000, easing: 'easeOutQuart' } : false;
      plugins.push(pluginTexteCentre);
    } else if (type === 'line') {
      jeu.borderColor = BLEU_VIF;
      jeu.backgroundColor = degrade(BLEU_VIF);
      jeu.fill = true;
      jeu.tension = 0.35;
      jeu.borderWidth = 2.5;
      jeu.pointRadius = 3;
      jeu.pointHoverRadius = 7;
      jeu.pointBackgroundColor = BLEU_VIF;
      jeu.pointBorderColor = FOND;
      jeu.pointHoverBorderWidth = 2;
      options.interaction = { mode: 'index', intersect: false };
      options.animation = animer ? animationProgressive(valeurs.length) : false;
    } else {
      // Barres : une couleur par barre (palette bleu → violet → vert), plus claire au survol.
      jeu.backgroundColor = codes.length ? couleursCodes(codes) : paletteProgressive(valeurs.length, false);
      jeu.hoverBackgroundColor = codes.length ? couleursCodes(codes) : paletteProgressive(valeurs.length, true);
      jeu.borderWidth = 0;
      jeu.hoverBorderWidth = 2;
      jeu.hoverBorderColor = '#ffffff';
      jeu.borderRadius = 6;
      jeu.borderSkipped = false;
      jeu.maxBarThickness = 38;
      // Le survol se déclenche sur toute la ligne de la barre.
      options.interaction = { mode: 'index', intersect: false, axis: type === 'bar-h' ? 'y' : 'x' };
      if (type === 'bar-h') {
        // Hauteur proportionnelle au nombre de barres (~28 px chacune) : tous les libellés tiennent.
        options.maintainAspectRatio = false;
        var conteneur = canvas.parentNode;
        conteneur.style.position = 'relative';
        conteneur.style.height = (valeurs.length * 28 + 40) + 'px';
      }
      // Les barres poussent depuis 0, l'une après l'autre.
      options.animation = animer ? {
        duration: 900,
        easing: 'easeOutQuart',
        delay: function (ctx) { return ctx.type === 'data' && ctx.mode === 'default' ? ctx.dataIndex * 45 : 0; }
      } : false;
    }

    if (type !== 'doughnut') {
      var axeValeurs = { beginAtZero: true, ticks: { precision: 0, color: TEXTE }, grid: { color: GRILLE } };
      var axeLibelles = { ticks: { color: TEXTE }, grid: { display: false } };
      if (type === 'bar-h') {
        axeLibelles.ticks = {
          autoSkip: false,   // afficher tous les domaines, pas un sur deux
          color: function (ctx) { return ctx.index === survol ? '#ffffff' : TEXTE; },
          font: function (ctx) { return { weight: ctx.index === survol ? '700' : '400' }; }
        };
      }
      options.scales = type === 'bar-h' ? { x: axeValeurs, y: axeLibelles } : { x: axeLibelles, y: axeValeurs };
      if (type === 'bar-h') { options.indexAxis = 'y'; }
    }

    new Chart(canvas, {
      type: type === 'bar-h' ? 'bar' : type,
      data: { labels: libelles, datasets: [jeu] },
      options: options,
      plugins: plugins
    });
  });
})();
