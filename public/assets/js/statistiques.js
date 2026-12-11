/**
 * Graphiques de public/admin/statistiques.php (Chart.js 4, chargé depuis cdn.jsdelivr.net).
 * Chaque <canvas class="js-stat-graphique"> porte ses données en attributs data-* :
 *   data-type     : bar | bar-h | line | doughnut
 *   data-libelles : JSON des étiquettes
 *   data-valeurs  : JSON des valeurs
 *   data-unite    : texte ajouté dans l'infobulle
 * Couleurs choisies pour rester lisibles sur le thème sombre.
 */
(function () {
  'use strict';

  if (typeof Chart === 'undefined') {
    console.error('statistiques.js : Chart.js n\'est pas chargé (CDN bloqué ou hors ligne ?).');
    return;
  }

  // Palette claire et saturée : bon contraste sur fond sombre.
  var PALETTE = ['#60a5fa', '#34d399', '#fbbf24', '#f87171', '#a78bfa', '#22d3ee', '#fb923c', '#f472b6', '#a3e635', '#94a3b8'];
  var TEXTE = '#e5e7eb';
  var GRILLE = 'rgba(229, 231, 235, 0.12)';

  Chart.defaults.color = TEXTE;
  Chart.defaults.borderColor = GRILLE;
  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;

  function lireJson(el, attr) {
    try {
      var v = JSON.parse(el.getAttribute(attr) || '[]');
      return Array.isArray(v) ? v : [];
    } catch (e) {
      console.error('statistiques.js : JSON invalide dans ' + attr + ' de #' + el.id, e);
      return [];
    }
  }

  function couleurs(n) {
    var c = [];
    for (var i = 0; i < n; i++) { c.push(PALETTE[i % PALETTE.length]); }
    return c;
  }

  document.querySelectorAll('canvas.js-stat-graphique').forEach(function (canvas) {
    var type = canvas.getAttribute('data-type') || 'bar';
    var libelles = lireJson(canvas, 'data-libelles');
    var valeurs = lireJson(canvas, 'data-valeurs');
    var unite = canvas.getAttribute('data-unite') || '';

    var jeu = { label: unite, data: valeurs };
    var options = {
      responsive: true,
      aspectRatio: 2,
      plugins: {
        legend: { display: type === 'doughnut', position: 'right', labels: { color: TEXTE } },
        tooltip: {
          callbacks: {
            label: function (ctx) { return ' ' + ctx.formattedValue + ' ' + unite; }
          }
        }
      }
    };

    if (type === 'doughnut') {
      jeu.backgroundColor = couleurs(valeurs.length);
      jeu.borderColor = '#1f2937';
      jeu.borderWidth = 2;
    } else if (type === 'line') {
      jeu.borderColor = PALETTE[0];
      jeu.backgroundColor = 'rgba(96, 165, 250, 0.25)';
      jeu.pointBackgroundColor = PALETTE[0];
      jeu.fill = true;
      jeu.tension = 0.3;
    } else {
      // Scores : rouge / jaune / vert / gris pour coller aux badges de matching.
      jeu.backgroundColor = canvas.id === 'graphique-3'
        ? ['#f87171', '#fbbf24', '#34d399', '#94a3b8']
        : couleurs(valeurs.length);
      jeu.borderRadius = 4;
    }

    if (type !== 'doughnut') {
      var axeValeurs = { beginAtZero: true, ticks: { precision: 0, color: TEXTE }, grid: { color: GRILLE } };
      var axeLibelles = { ticks: { color: TEXTE }, grid: { display: false } };
      options.scales = type === 'bar-h' ? { x: axeValeurs, y: axeLibelles } : { x: axeLibelles, y: axeValeurs };
      if (type === 'bar-h') { options.indexAxis = 'y'; }
    }

    new Chart(canvas, {
      type: type === 'bar-h' ? 'bar' : type,
      data: { labels: libelles, datasets: [jeu] },
      options: options
    });
  });
})();
