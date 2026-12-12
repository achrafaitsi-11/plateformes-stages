/**
 * Accueil (M5) : scènes 3D v2. Module ES (type="module", voir $scriptsPage dans index.php).
 * ---------------------------------------------------------------------------
 * Un seul nuage de points (THREE.Points, ShaderMaterial) joue 4 scènes, chacune dans une section vide
 * réservée (<section class="accueil-scene" data-scene="..." data-cote="gauche|droite|centre">) :
 *   logo      le N et la flèche du symbole NEXORA (intro au chargement : nuage -> logo) ;
 *   parcours  un escalier de 3 blocs, un nœud lumineux par marche : Profil -> Matching -> Stage ;
 *   matching  un anneau de score qui se remplit jusqu'à 93 %, avec « 93% » écrit en particules ;
 *   maroc     la carte du Maroc entier (un seul contour, sans ligne intérieure) et 9 balises de villes.
 * Entre les scènes, les sections de contenu atténuent la 3D (data-dim) et la poussent sur le côté.
 *
 * Une seule fonction change la forme : goTo(scène). Elle fige les positions affichées, charge la cible et lance
 * une transition EN TEMPS (1,6 s ; 0,4 s en pause) qui va toujours jusqu'au bout, même si on arrête de défiler.
 * Le défilement reste natif : ScrollTrigger (onEnter / onEnterBack, sans scrub ni pin) ne fait que déclencher.
 * Morph, allumage (aDelay / uSceneT), atténuation (uDim) et répulsion du curseur sont calculés dans le shader :
 * rien n'est recalculé sur le CPU à chaque image, et la boucle n'alloue rien.
 *
 * CSP : aucun eval, aucun worker, aucun WASM, aucun addon Three, aucun fichier chargé : formes écrites en dur,
 * shaders en chaînes, « 93% » dessiné avec une police système sur un canvas hors écran.
 * Three est chargé par import dynamique depuis cdn.jsdelivr.net, avec un plan B local (assets/vendor/three/, 0.186.0).
 * Plan B global : sans WebGL 2, si l'import échoue, ou avec « réduire les animations » : pas de scène,
 * classe html.accueil-sans-3d ; les scènes CSS restent repliées (pas de trou), la page garde ses halos.
 * Les scènes ne prennent leur hauteur que si html.accueil-3d-actif est posé (ici, quand la 3D peut démarrer).
 *
 * Pour les tests, l'état est lisible sur le canvas : data-etat, data-points, data-source, data-scene, data-morph.
 */

const URL_THREE_CDN = 'https://cdn.jsdelivr.net/npm/three@0.186.0/build/three.module.js';
const URL_THREE_LOCAL = '../vendor/three/three.module.js';

// ---- Logo NEXORA (viewBox "4 -6 60 64", traits de 8 unités) ----
const CHEMIN_N = 'M16 52 L16 14 L44 46';
const CHEMIN_FLECHE = 'M44 50 V15 M33 26 L44 15 L55 26';
const LOGO_CENTRE_X = 35.5;
const LOGO_CENTRE_Y = 33;
const LOGO_ECHELLE = 0.085;
const LOGO_DEMI_EPAISSEUR = 4;
const LOGO_COUCHES_Z = [-0.25, -0.083, 0.083, 0.25];

// ---- Carte du Maroc ----
const MODE_CARTE = 'territoire';   // 'territoire' (contour + remplissage) ou 'cote' (côtes seules, sans frontière terrestre)
// Approximation ±0.2°. Pour plus de précision : simplifier ne_50m_admin_0_countries_mar (Natural Earth, domaine public) dans mapshaper.
const MA = [[-5.92,35.79],[-5.35,35.88],[-5.30,35.60],[-4.80,35.25],[-3.93,35.25],[-3.20,35.25],[-2.93,35.17],
  [-2.20,35.09],[-1.75,35.10],[-1.80,34.50],[-1.70,33.70],[-1.50,32.70],[-1.20,32.10],[-2.20,32.05],
  [-2.90,31.85],[-3.70,31.70],[-3.65,30.90],[-4.60,30.50],[-5.60,29.80],[-6.50,29.55],[-7.60,29.40],
  [-8.67,28.70],[-8.67,27.67],[-8.67,26.00],[-12.00,26.00],[-12.00,23.45],[-13.10,22.80],[-13.00,21.33],
  [-16.95,21.33],[-17.05,20.77],[-16.75,22.00],[-16.30,22.70],[-15.93,23.70],[-15.40,24.40],[-14.80,25.30],
  [-14.50,26.13],[-13.80,26.70],[-13.20,27.15],[-12.92,27.94],[-11.70,28.20],[-11.10,28.48],[-10.17,29.38],
  [-9.70,29.90],[-9.60,30.42],[-9.89,30.63],[-9.77,31.51],[-9.24,32.30],[-8.50,33.25],[-7.62,33.60],
  [-6.84,34.02],[-6.68,34.26],[-6.15,35.19],[-6.03,35.47]];
const VILLES = [
  ['Tanger', -5.83, 35.76], ['Tétouan', -5.37, 35.57], ['Rabat', -6.84, 34.02], ['Casablanca', -7.59, 33.57],
  ['El Jadida', -8.51, 33.25], ['Meknès', -5.55, 33.89], ['Fès', -5.00, 34.03], ['Marrakech', -7.99, 31.63],
  ['Agadir', -9.60, 30.43],
];
const CARTE_ECHELLE = 0.3;
const CARTE_LAT_CENTRE = 32.5;                     // la vue se concentre sur le nord (les 9 villes)
const CARTE_COS = Math.cos(28.5 * Math.PI / 180);

// ---- Vues par scène : recul caméra, inclinaison, amplitude d'oscillation (rad) ----
const VUES = {
  logo:     { camZ: 7.5, rotX: 0,    rotY: 0,    osc: 0.3 },
  parcours: { camZ: 7.8, rotX: 0.44, rotY: -0.5, osc: 0.2 },
  matching: { camZ: 7.2, rotX: 0,    rotY: 0,    osc: 0.25 },
  maroc:    { camZ: 9.6, rotX: -0.6, rotY: 0,    osc: 0.12 },
};
const DEMI_LARGEUR_FORME = 2.4;    // demi-largeur maximale d'une forme (unités monde) : sert à reculer la caméra en portrait
const DUREE_MORPH = 1.6, DUREE_ALLUMAGE = 1.2, DUREE_PAUSE = 0.4, DUREE_INTRO = 1.8, DUREE_VUE = 1.2;
const DECALAGE_SCENE = 0.5, DECALAGE_CONTENU = 0.62;   // part de la demi-largeur visible

const canvas = document.querySelector('canvas.accueil-3d');
const bouton = document.querySelector('.accueil-pause');
const racine = document.documentElement;

function sans3d(raison) {
  racine.classList.add('accueil-sans-3d');
  racine.classList.remove('accueil-3d-actif');
  if (canvas) {
    canvas.dataset.etat = 'sans-3d:' + raison;
  }
  if (bouton) {
    bouton.hidden = true;
  }
  if (window.ScrollTrigger) {
    window.ScrollTrigger.refresh();   // les scènes se replient : on recalcule les positions
  }
}

function webgl2Disponible() {
  try {
    const essai = document.createElement('canvas');
    const gl = essai.getContext('webgl2');
    if (!gl) {
      return false;
    }
    const ext = gl.getExtension('WEBGL_lose_context');
    if (ext) {
      ext.loseContext();
    }
    return true;
  } catch (e) {
    return false;
  }
}

async function chargerThree() {
  try {
    const THREE = await import(URL_THREE_CDN);
    canvas.dataset.source = 'cdn';
    return THREE;
  } catch (e) {
    const THREE = await import(URL_THREE_LOCAL);   // plan B : copie locale
    canvas.dataset.source = 'local';
    return THREE;
  }
}

// ---------------------------------------------------------------------------
// Outils (utilisés seulement à l'initialisation)
// ---------------------------------------------------------------------------

/** Générateur pseudo-aléatoire déterministe (mêmes formes à chaque chargement). */
function aleatoire(graine) {
  let s = graine >>> 0;
  return function () {
    s = (s * 1664525 + 1013904223) >>> 0;
    return s / 4294967296;
  };
}

/** Budgets en nombre de points : Math.round sur chaque part, le reste va à la dernière. */
function budgets(n, parts) {
  const res = [];
  let reste = n;
  for (let i = 0; i < parts.length; i++) {
    const k = i === parts.length - 1 ? reste : Math.min(reste, Math.round(n * parts[i]));
    res.push(k);
    reste -= k;
  }
  return res;
}

/** Scène vide de n points : positions, taille, éclat, retard d'allumage, opacité ; n = points déjà ajoutés. */
function sceneVide(n) {
  return { pos: new Float32Array(n * 3), size: new Float32Array(n).fill(1), glow: new Float32Array(n),
           delay: new Float32Array(n), alpha: new Float32Array(n).fill(1), n: 0, max: n };
}
function ajouter(s, x, y, z, size, glow, delay, alpha) {
  if (s.n >= s.max) {
    return;   // sécurité : jamais plus de N points
  }
  const i = s.n++;
  s.pos[i * 3] = x; s.pos[i * 3 + 1] = y; s.pos[i * 3 + 2] = z;
  s.size[i] = size; s.glow[i] = glow; s.delay[i] = delay; s.alpha[i] = alpha;
}

/** Prend k points parmi des candidats [x, y] : mélange + k premiers ; s'il en manque, recyclage avec jitter. */
function pickK(candidats, k, rnd) {
  const res = [];
  if (!candidats.length) {
    return res;
  }
  const c = candidats.slice();
  if (c.length >= k) {
    for (let i = 0; i < k; i++) {
      const j = i + Math.floor(rnd() * (c.length - i));
      const t = c[i]; c[i] = c[j]; c[j] = t;
      res.push(c[i]);
    }
    return res;
  }
  for (let i = 0; i < k; i++) {
    const p = c[i % c.length];
    res.push([p[0] + (rnd() - 0.5) * 0.02, p[1] + (rnd() - 0.5) * 0.02]);
  }
  return res;
}

/** Complète une scène jusqu'à son maximum (chaque constructeur rend EXACTEMENT N points). */
function completer(s, rnd) {
  while (s.n < s.max) {
    const j = s.n > 0 ? Math.floor(rnd() * s.n) : 0;
    ajouter(s, s.pos[j * 3] + (rnd() - 0.5) * 0.02, s.pos[j * 3 + 1] + (rnd() - 0.5) * 0.02, s.pos[j * 3 + 2],
      s.n > 0 ? s.size[j] : 1, s.n > 0 ? s.glow[j] : 0, s.n > 0 ? s.delay[j] : 0, s.n > 0 ? s.alpha[j] : 1);
  }
  return s;
}

/** Trie les points par angle autour du centre : d'une scène à l'autre, les trajets restent courts. */
function trierParAngle(s) {
  const n = s.max;
  const idx = new Array(n);
  const angle = new Float32Array(n);
  for (let i = 0; i < n; i++) {
    idx[i] = i;
    angle[i] = Math.atan2(s.pos[i * 3 + 1], s.pos[i * 3]);
  }
  idx.sort(function (a, b) { return angle[a] - angle[b]; });
  const t = sceneVide(n);
  for (let k = 0; k < n; k++) {
    const i = idx[k];
    ajouter(t, s.pos[i * 3], s.pos[i * 3 + 1], s.pos[i * 3 + 2], s.size[i], s.glow[i], s.delay[i], s.alpha[i]);
  }
  return t;
}

/** Mini-parseur de chemin SVG (commandes M, L, V, H absolues) -> segments [x1, y1, x2, y2, longueur]. */
function segmentsDuChemin(d) {
  const jetons = d.match(/[MLVH]|-?\d*\.?\d+/g) || [];
  const segments = [];
  let x = 0, y = 0, commande = 'M', i = 0;
  const nombre = function () { return parseFloat(jetons[i++]); };
  while (i < jetons.length) {
    if (/[MLVH]/.test(jetons[i])) {
      commande = jetons[i++];
    }
    let nx = x, ny = y;
    if (commande === 'M' || commande === 'L') { nx = nombre(); ny = nombre(); }
    else if (commande === 'V') { ny = nombre(); }
    else if (commande === 'H') { nx = nombre(); }
    if (commande !== 'M') {
      segments.push([x, y, nx, ny, Math.hypot(nx - x, ny - y)]);
    } else {
      commande = 'L';   // des coordonnées après M valent des L (règle SVG)
    }
    x = nx; y = ny;
  }
  return segments;
}
function longueurTotale(segments) {
  return segments.reduce(function (a, s) { return a + s[4]; }, 0);
}
/** Point à la distance t le long des segments -> [x, y, dx, dy] (dx, dy : direction unitaire). */
function pointSurSegments(segments, t) {
  let s = segments[segments.length - 1];
  for (const seg of segments) {
    if (t <= seg[4]) { s = seg; break; }
    t -= seg[4];
  }
  const u = s[4] > 0 ? Math.min(Math.max(t / s[4], 0), 1) : 0;
  const l = s[4] || 1;
  return [s[0] + (s[2] - s[0]) * u, s[1] + (s[3] - s[1]) * u, (s[2] - s[0]) / l, (s[3] - s[1]) / l];
}

function fibonacciSphere(i, n, r) {
  const y = 1 - ((i + 0.5) / n) * 2;
  const rayon = Math.sqrt(Math.max(0, 1 - y * y));
  const theta = Math.PI * (3 - Math.sqrt(5)) * i;
  return [Math.cos(theta) * rayon * r, y * r, Math.sin(theta) * rayon * r];
}

// ---------------------------------------------------------------------------
// Les 4 scènes : chacune rend EXACTEMENT N points
// ---------------------------------------------------------------------------

function sceneLogo(N) {
  const s = sceneVide(N);
  const rnd = aleatoire(7);
  const segN = segmentsDuChemin(CHEMIN_N), segF = segmentsDuChemin(CHEMIN_FLECHE);
  const lN = longueurTotale(segN), lF = longueurTotale(segF);
  const partN = lN / (lN + lF);                      // ~55 % N, ~45 % flèche (proportionnel aux longueurs)
  const [nN, nF] = budgets(N, [partN, 1 - partN]);
  [[segN, nN, 0, partN], [segF, nF, partN, 1]].forEach(function (part) {
    const segs = part[0], n = part[1], total = longueurTotale(segs);
    for (let k = 0; k < n; k++) {
      const t = ((k + 0.5) / n) * total;
      const p = pointSurSegments(segs, t);
      const decalage = (rnd() * 2 - 1) * LOGO_DEMI_EPAISSEUR;
      const xs = p[0] - p[3] * decalage, ys = p[1] + p[2] * decalage;   // perpendiculaire au segment
      const ordre = part[2] + (t / total) * (part[3] - part[2]);
      const pointe = Math.hypot(xs - 44, ys - 15) < 6;                  // la pointe de la flèche s'allume
      ajouter(s, (xs - LOGO_CENTRE_X) * LOGO_ECHELLE, -(ys - LOGO_CENTRE_Y) * LOGO_ECHELLE,
        LOGO_COUCHES_Z[Math.floor(rnd() * LOGO_COUCHES_Z.length)] + (rnd() - 0.5) * 0.06,
        pointe ? 2 : 1, pointe ? 1 : 0, ordre * 0.8, 1);
    }
  });
  return trierParAngle(completer(s, rnd));
}

function sceneParcours(N) {
  const s = sceneVide(N);
  const rnd = aleatoire(21);
  const W = 1.1, BASE = -1;
  const blocs = [[-1.3, 0.6], [0, 1.2], [1.3, 1.8]];               // [x, hauteur]
  const retardX = function (x) { return 0.05 + (x + 1.85) / 3.7 * 0.6; };
  // 75 % surfaces (dont ~30 % sur les arêtes), 20 % nœuds, 5 % pointillés
  const [nFaces, nAretes, nNoeuds, nPointilles] = budgets(N, [0.525, 0.225, 0.2, 0.05]);
  // Faces : bloc et face choisis selon l'aire
  const faces = [];
  blocs.forEach(function (b, ib) {
    const h = b[1];
    faces.push([ib, 'haut', W * W], [ib, 'bas', W * W], [ib, 'avant', W * h], [ib, 'arriere', W * h],
      [ib, 'gauche', W * h], [ib, 'droite', W * h]);
  });
  const aireTotale = faces.reduce(function (a, f) { return a + f[2]; }, 0);
  for (let k = 0; k < nFaces; k++) {
    let r = rnd() * aireTotale, f = faces[faces.length - 1];
    for (const fc of faces) { if (r <= fc[2]) { f = fc; break; } r -= fc[2]; }
    const b = blocs[f[0]], h = b[1], u = rnd() - 0.5, v = rnd();
    let x = b[0], y = BASE, z = 0;
    if (f[1] === 'haut' || f[1] === 'bas') { x += u * W; z = (v - 0.5) * W; y = f[1] === 'haut' ? BASE + h : BASE; }
    else if (f[1] === 'avant' || f[1] === 'arriere') { x += u * W; y = BASE + v * h; z = f[1] === 'avant' ? W / 2 : -W / 2; }
    else { x += f[1] === 'gauche' ? -W / 2 : W / 2; y = BASE + v * h; z = u * W; }
    ajouter(s, x, y, z, 0.8, 0, retardX(x), 1);
  }
  // Arêtes : les 12 arêtes de chaque bloc, selon leur longueur
  const aretes = [];
  blocs.forEach(function (b) {
    const x0 = b[0] - W / 2, x1 = b[0] + W / 2, y0 = BASE, y1 = BASE + b[1], z0 = -W / 2, z1 = W / 2;
    const c = [[x0, y0, z0], [x1, y0, z0], [x1, y1, z0], [x0, y1, z0], [x0, y0, z1], [x1, y0, z1], [x1, y1, z1], [x0, y1, z1]];
    [[0, 1], [1, 2], [2, 3], [3, 0], [4, 5], [5, 6], [6, 7], [7, 4], [0, 4], [1, 5], [2, 6], [3, 7]].forEach(function (a) {
      const p = c[a[0]], q = c[a[1]];
      aretes.push([p, q, Math.hypot(q[0] - p[0], q[1] - p[1], q[2] - p[2])]);
    });
  });
  const longueurAretes = aretes.reduce(function (a, e) { return a + e[2]; }, 0);
  for (let k = 0; k < nAretes; k++) {
    let r = rnd() * longueurAretes, e = aretes[aretes.length - 1];
    for (const ar of aretes) { if (r <= ar[2]) { e = ar; break; } r -= ar[2]; }
    const t = rnd();
    const x = e[0][0] + (e[1][0] - e[0][0]) * t;
    ajouter(s, x, e[0][1] + (e[1][1] - e[0][1]) * t, e[0][2] + (e[1][2] - e[0][2]) * t, 1.2, 0, retardX(x), 1);
  }
  // Nœuds lumineux au-dessus de chaque marche : Profil (0,2), Matching (0,5), Stage (0,8)
  const noeuds = blocs.map(function (b) { return [b[0], BASE + b[1] + 0.35, 0]; });
  const parNoeud = budgets(nNoeuds, [1 / 3, 1 / 3, 1 / 3]);
  noeuds.forEach(function (c, i) {
    for (let k = 0; k < parNoeud[i]; k++) {
      const p = fibonacciSphere(k, parNoeud[i], 0.18);
      ajouter(s, c[0] + p[0], c[1] + p[1], c[2] + p[2], 3, 1, [0.2, 0.5, 0.8][i], 1);
    }
  });
  // Pointillés entre les nœuds (un tiret sur deux)
  const parLien = budgets(nPointilles, [0.5, 0.5]);
  [[0, 1], [1, 2]].forEach(function (l, il) {
    const a = noeuds[l[0]], b = noeuds[l[1]];
    for (let k = 0; k < parLien[il]; k++) {
      const t = (Math.floor(rnd() * 6) * 2 + rnd()) / 12;
      ajouter(s, a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, 0, 0.8, 0, il === 0 ? 0.35 : 0.65, 0.8);
    }
  });
  return trierParAngle(completer(s, rnd));
}

/** Pixels du texte dessiné avec une police système (aucun téléchargement), en coordonnées monde [x, y]. */
function pixelsTexte(texte) {
  const c = document.createElement('canvas');
  c.width = 512; c.height = 256;
  const ctx = c.getContext('2d');
  if (!ctx) {
    return [];
  }
  ctx.fillStyle = '#fff';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.font = '800 200px system-ui, Arial, sans-serif';
  ctx.fillText(texte, 256, 128);
  let donnees;
  try {
    donnees = ctx.getImageData(0, 0, 512, 256).data;
  } catch (e) {
    return [];
  }
  const pts = [];
  for (let y = 0; y < 256; y += 2) {
    for (let x = 0; x < 512; x += 2) {
      if (donnees[(y * 512 + x) * 4 + 3] > 128) {
        pts.push([(x - 256) / 512 * 2.5, -(y - 128) / 512 * 2.5]);
      }
    }
  }
  return pts;
}

function sceneMatching(N) {
  const s = sceneVide(N);
  const rnd = aleatoire(33);
  const R = 1.6, r = 0.12, SCORE = 0.93;
  const [nAnneau, nTexte, nEtincelles] = budgets(N, [0.55, 0.4, 0.05]);
  // Anneau (tore) : départ à 12 h, sens horaire ; rempli et lumineux jusqu'à 93 %, pâle au-delà
  for (let k = 0; k < nAnneau; k++) {
    const frac = (k + 0.5) / nAnneau;
    const a = Math.PI / 2 - frac * Math.PI * 2;
    const phi = rnd() * Math.PI * 2;
    const rr = R + r * Math.cos(phi);
    const rempli = frac <= SCORE;
    ajouter(s, rr * Math.cos(a), rr * Math.sin(a), r * Math.sin(phi),
      rempli ? 1.4 : 0.6, rempli ? 1 : 0, rempli ? frac * 0.8 : 0, rempli ? 1 : 0.4);
  }
  // Texte « 93% » au centre
  const pixels = pixelsTexte('93%');
  if (!pixels.length) {   // sécurité : sans canvas 2D, le texte devient un disque
    for (let k = 0; k < 200; k++) {
      const a = rnd() * Math.PI * 2, d = Math.sqrt(rnd()) * 0.9;
      pixels.push([Math.cos(a) * d, Math.sin(a) * d]);
    }
  }
  pickK(pixels, nTexte, rnd).forEach(function (p) {
    ajouter(s, p[0], p[1], (rnd() - 0.5) * 0.1, 1.1, 1, 0.82 + rnd() * 0.1, 1);
  });
  // Étincelles autour de l'anneau
  for (let k = 0; k < nEtincelles; k++) {
    const a = rnd() * Math.PI * 2, d = 1.85 + rnd() * 0.6;
    ajouter(s, Math.cos(a) * d, Math.sin(a) * d, (rnd() - 0.5) * 0.5, 0.7, 1, rnd(), 0.8);
  }
  return trierParAngle(completer(s, rnd));
}

/** Projection (lon, lat) -> (x, y) monde, centrée sur le nord. */
function projeter(lon, lat) {
  return [(lon + 9) * CARTE_COS * CARTE_ECHELLE, (lat - CARTE_LAT_CENTRE) * CARTE_ECHELLE];
}
/** Opacité selon la latitude : le sud reste visible mais plus pâle (jamais coupé). */
function alphaLatitude(lat) {
  if (lat >= 27) { return 1; }
  if (lat <= 21) { return 0.35; }
  return 0.35 + (lat - 21) / 6 * 0.65;
}
/** Point dans le polygone (ray casting), en (lon, lat). */
function dansPolygone(lon, lat, poly) {
  let dedans = false;
  for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    const xi = poly[i][0], yi = poly[i][1], xj = poly[j][0], yj = poly[j][1];
    if ((yi > lat) !== (yj > lat) && lon < (xj - xi) * (lat - yi) / (yj - yi) + xi) {
      dedans = !dedans;
    }
  }
  return dedans;
}

function sceneMaroc(N, mobile) {
  const s = sceneVide(N);
  const rnd = aleatoire(57);
  const retardLat = function (lat) { return 0.1 + (35.9 - lat) / 15 * 0.5; };
  // contour 30 %, remplissage 40 %, balises 22 %, arcs 8 % (sur mobile, les arcs vont au remplissage)
  let [nContour, nRemplissage, nBalises, nArcs] = budgets(N, mobile ? [0.3, 0.48, 0.22, 0] : [0.3, 0.4, 0.22, 0.08]);
  // Segments du contour : le contour fermé complet (un seul, aucune ligne intérieure), ou les côtes seules
  const paires = [];
  if (MODE_CARTE === 'cote') {
    for (let i = 0; i < 8; i++) { paires.push([i, i + 1]); }                               // Méditerranée
    for (let i = 28; i < MA.length; i++) { paires.push([i, (i + 1) % MA.length]); }        // Atlantique, jusqu'au cap Spartel
    nBalises += nRemplissage;   // pas de remplissage : ces points vont aux balises
    nRemplissage = 0;
  } else {
    for (let i = 0; i < MA.length; i++) { paires.push([i, (i + 1) % MA.length]); }
  }
  const segs = paires.map(function (ij) {
    const a = MA[ij[0]], b = MA[ij[1]];
    const pa = projeter(a[0], a[1]), pb = projeter(b[0], b[1]);
    return [pa[0], pa[1], pb[0], pb[1], Math.hypot(pb[0] - pa[0], pb[1] - pa[1]), a[1], b[1]];
  });
  const total = longueurTotale(segs);
  for (let k = 0; k < nContour; k++) {
    let rest = ((k + 0.5) / nContour) * total, sg = segs[segs.length - 1];
    for (const g of segs) { if (rest <= g[4]) { sg = g; break; } rest -= g[4]; }
    const u = sg[4] > 0 ? Math.min(Math.max(rest / sg[4], 0), 1) : 0;
    const lat = sg[5] + (sg[6] - sg[5]) * u;
    ajouter(s, sg[0] + (sg[2] - sg[0]) * u + (rnd() - 0.5) * 0.02, sg[1] + (sg[3] - sg[1]) * u + (rnd() - 0.5) * 0.02, 0,
      1, 0, retardLat(lat), alphaLatitude(lat));
  }
  // Remplissage : tirage dans le rectangle englobant + test « dans le polygone » ; léger relief le long de l'Atlas
  const ax = -9.5, ay = 30.7, bx = -4, by = 33.5, l2 = (bx - ax) * (bx - ax) + (by - ay) * (by - ay);
  let k = 0, essais = 0;
  while (k < nRemplissage && essais < nRemplissage * 40) {
    essais++;
    const lon = -17.1 + rnd() * 15.95, lat = 20.7 + rnd() * 15.25;
    if (!dansPolygone(lon, lat, MA)) {
      continue;
    }
    const t = Math.min(Math.max(((lon - ax) * (bx - ax) + (lat - ay) * (by - ay)) / l2, 0), 1);
    const d = Math.hypot(lon - (ax + (bx - ax) * t), lat - (ay + (by - ay) * t)) / 0.7;
    const p = projeter(lon, lat);
    ajouter(s, p[0], p[1], 0.14 * Math.exp(-d * d) + (rnd() - 0.5) * 0.06, 0.6, 0, retardLat(lat), alphaLatitude(lat) * 0.85);
    k++;
  }
  // Balises des 9 villes : faisceau (40 %), anneau au sol (40 %), tête (20 %) ; allumage du nord au sud
  const parVille = budgets(nBalises, VILLES.map(function () { return 1 / VILLES.length; }));
  VILLES.forEach(function (v, iv) {
    const p = projeter(v[1], v[2]);
    const grand = v[0] === 'El Jadida' ? 1.4 : 1;   // El Jadida mise en avant
    const retard = 0.25 + (35.8 - v[2]) / (35.8 - 30.4) * 0.55;
    const [nF, nA, nT] = budgets(parVille[iv], [0.4, 0.4, 0.2]);
    for (let j = 0; j < nF; j++) {
      const u = rnd();
      ajouter(s, p[0] + (rnd() - 0.5) * 0.015, p[1] + (rnd() - 0.5) * 0.015, 0.5 * grand * u * u, 2.5 * grand, 1, retard, 1);
    }
    for (let j = 0; j < nA; j++) {
      const a = (j / Math.max(nA, 1)) * Math.PI * 2;
      ajouter(s, p[0] + Math.cos(a) * 0.08 * grand, p[1] + Math.sin(a) * 0.08 * grand, 0, 2.8 * grand, 1, retard, 1);
    }
    for (let j = 0; j < nT; j++) {
      const q = fibonacciSphere(j, nT, 0.05 * grand);
      ajouter(s, p[0] + q[0], p[1] + q[1], 0.5 * grand + q[2], 3.5 * grand, 1, retard + 0.05, 1);
    }
  });
  // Arcs (ordinateur) : d'El Jadida vers chaque autre ville, levés en z (Bézier quadratique)
  if (nArcs > 0) {
    const ej = VILLES.find(function (v) { return v[0] === 'El Jadida'; });
    const autres = VILLES.filter(function (v) { return v !== ej; });
    const pa = projeter(ej[1], ej[2]);
    const parArc = budgets(nArcs, autres.map(function () { return 1 / autres.length; }));
    autres.forEach(function (v, ia) {
      const pb = projeter(v[1], v[2]);
      const h = 0.25 + Math.hypot(pb[0] - pa[0], pb[1] - pa[1]) * 0.35;
      for (let j = 0; j < parArc[ia]; j++) {
        const t = rnd();
        ajouter(s, pa[0] + (pb[0] - pa[0]) * t, pa[1] + (pb[1] - pa[1]) * t, 2 * (1 - t) * t * h, 0.8, 0, 0.85 + t * 0.1, 0.9);
      }
    });
  }
  return trierParAngle(completer(s, rnd));
}

// ---------------------------------------------------------------------------
// Shaders (chaînes dans le fichier : aucun chargement)
// ---------------------------------------------------------------------------
const SHADER_SOMMETS = `
attribute vec3 aFrom;
attribute vec3 aTo;
attribute vec3 aDisp;
attribute vec3 aColor;
attribute float aSize;
attribute float aGlow;
attribute float aDelay;
attribute float aAlpha;
attribute float aRand;
uniform float uProgress;
uniform float uSceneT;
uniform float uDim;
uniform float uTime;
uniform float uSize;
uniform float uScale;
uniform float uStrength;
uniform float uPulse;
uniform vec3 uMouse;
uniform vec3 uAccent;
varying vec3 vColor;
varying float vAlpha;
void main() {
  float p = clamp((uProgress - aRand * 0.3) / 0.7, 0.0, 1.0);
  p = p * p * (3.0 - 2.0 * p);
  vec3 pos = mix(aFrom, aTo, p) + aDisp * sin(3.14159265 * p) * 0.6;
  vec3 ecart = pos - uMouse;
  float dist = length(ecart);
  pos += (ecart / max(dist, 0.0001)) * smoothstep(0.6, 0.0, dist) * uStrength;
  float allume = smoothstep(aDelay, aDelay + 0.08, uSceneT);
  float pulse = 1.0 + uPulse * 0.18 * sin(uTime * 2.4 + aRand * 6.2831853) * aGlow * allume;
  vec4 mv = modelViewMatrix * vec4(pos, 1.0);
  gl_PointSize = uSize * mix(1.0, aSize, allume) * pulse * uScale / max(-mv.z, 0.1);
  gl_Position = projectionMatrix * mv;
  vColor = mix(aColor, uAccent, aGlow * allume * 0.85);
  vAlpha = uDim * mix(1.0, aAlpha, p);
}`;
const SHADER_FRAGMENTS = `
varying vec3 vColor;
varying float vAlpha;
void main() {
  vec2 c = gl_PointCoord - 0.5;
  float d = length(c) * 2.0;
  float a = exp(-d * d * 4.0);
  if (a < 0.02) discard;
  gl_FragColor = vec4(vColor, a * vAlpha);
}`;

// ---------------------------------------------------------------------------
// Petit moteur d'animation : plan B si GSAP n'est pas chargé (même idée qu'overwrite:'auto')
// ---------------------------------------------------------------------------
const EASES = {
  'none': function (t) { return t; },
  'power1.in': function (t) { return t * t; },
  'power2.inOut': function (t) { return t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2; },
  'expo.out': function (t) { return t >= 1 ? 1 : 1 - Math.pow(2, -10 * t); },
};
const tweensLocaux = [];
function tuerLocal(cles) {
  for (let i = tweensLocaux.length - 1; i >= 0; i--) {
    const tw = tweensLocaux[i];
    tw.cles = tw.cles.filter(function (k) { return cles.indexOf(k) < 0; });
    if (!tw.cles.length) { tweensLocaux.splice(i, 1); }
  }
}
function animerLocal(cible, vars, duree, ease, fin) {
  const cles = Object.keys(vars);
  tuerLocal(cles);
  const depart = {};
  cles.forEach(function (k) { depart[k] = cible[k]; });
  tweensLocaux.push({ cible, vars, depart, cles, duree: Math.max(duree, 0.0001) * 1000, ease: EASES[ease] || EASES.none, debut: -1, fin });
}
function avancerTweensLocaux(temps) {
  for (let i = tweensLocaux.length - 1; i >= 0; i--) {
    const tw = tweensLocaux[i];
    if (tw.debut < 0) { tw.debut = temps; }
    const t = Math.min((temps - tw.debut) / tw.duree, 1), e = tw.ease(t);
    for (let k = 0; k < tw.cles.length; k++) {
      const c = tw.cles[k];
      tw.cible[c] = tw.depart[c] + (tw.vars[c] - tw.depart[c]) * e;
    }
    if (t >= 1) {
      tweensLocaux.splice(i, 1);
      if (tw.fin) { tw.fin(); }
    }
  }
}

// ---------------------------------------------------------------------------
// Démarrage
// ---------------------------------------------------------------------------
async function demarrer() {
  if (!canvas) {
    return;
  }
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    sans3d('mouvement-reduit');
    return;
  }
  if (!webgl2Disponible()) {
    sans3d('webgl');
    return;
  }
  racine.classList.add('accueil-3d-actif');   // les scènes CSS prennent leur hauteur (repliées sinon)
  let THREE;
  try {
    THREE = await chargerThree();
  } catch (e) {
    sans3d('import');
    return;
  }

  const mobile = window.innerWidth < 768;
  const N = mobile ? 1500 : 5000;
  const souris = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  const gsap = window.gsap;
  const ScrollTrigger = window.ScrollTrigger;

  // État de la boucle (déclaré tôt : gsap.matchMedia appelle son callback tout de suite)
  let ongletVisible = !document.hidden, canvasVisible = true;
  let tempsRepos = 0, dernierTemps = 0, rafId = 0, rendreUneFois = true, morphEcrit = -1;

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: false, alpha: true, powerPreference: 'low-power' });
  } catch (e) {
    sans3d('webgl');
    return;
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, mobile ? 1 : 1.5));
  renderer.setClearColor(0x000000, 0);

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 100);
  camera.position.set(0, 0, VUES.logo.camZ);

  // ---- Scènes (calculées une seule fois) ----
  const SCENES = {
    logo: sceneLogo(N),
    parcours: sceneParcours(N),
    matching: sceneMatching(N),
    maroc: sceneMaroc(N, mobile),
  };

  // ---- Attributs par particule ----
  const rnd = aleatoire(42);
  const aFrom = new Float32Array(N * 3), aTo = new Float32Array(N * 3), aDisp = new Float32Array(N * 3);
  const aColor = new Float32Array(N * 3), aSize = new Float32Array(N).fill(1), aGlow = new Float32Array(N);
  const aDelay = new Float32Array(N), aAlpha = new Float32Array(N).fill(1), aRand = new Float32Array(N), melange = new Float32Array(N);
  for (let i = 0; i < N; i++) {
    aRand[i] = rnd();
    melange[i] = rnd();
    let x, y, z;
    do { x = rnd() * 2 - 1; y = rnd() * 2 - 1; z = rnd() * 2 - 1; } while (x * x + y * y + z * z > 1);
    aDisp[i * 3] = x; aDisp[i * 3 + 1] = y; aDisp[i * 3 + 2] = z;
    // nuage de départ de l'intro (dispersé autour de la scène) ; aTo = aFrom tant que rien n'est chargé
    const lon = Math.hypot(x, y, z) || 1, rayon = 3.5 + aRand[i] * 3;
    aFrom[i * 3] = x / lon * rayon; aFrom[i * 3 + 1] = y / lon * rayon; aFrom[i * 3 + 2] = z / lon * rayon - 1;
  }
  aTo.set(aFrom);
  const geometrie = new THREE.BufferGeometry();
  function attribut(nom, tableau, taille) {
    const a = new THREE.BufferAttribute(tableau, taille);
    geometrie.setAttribute(nom, a);
    return a;
  }
  attribut('position', new Float32Array(N * 3), 3);   // non lu par le shader, mais Three compte les points avec
  const attrFrom = attribut('aFrom', aFrom, 3), attrTo = attribut('aTo', aTo, 3);
  attribut('aDisp', aDisp, 3);
  const attrColor = attribut('aColor', aColor, 3);
  const attrSize = attribut('aSize', aSize, 1), attrGlow = attribut('aGlow', aGlow, 1);
  const attrDelay = attribut('aDelay', aDelay, 1), attrAlpha = attribut('aAlpha', aAlpha, 1);
  attribut('aRand', aRand, 1);

  const uniforms = {
    uProgress: { value: 0 }, uSceneT: { value: 0 }, uDim: { value: 0.35 }, uTime: { value: 0 },
    uSize: { value: mobile ? 0.085 : 0.065 }, uScale: { value: 400 }, uStrength: { value: 0 }, uPulse: { value: 1 },
    uMouse: { value: new THREE.Vector3(100, 100, 100) }, uAccent: { value: new THREE.Color(1, 1, 1) },
  };
  const materiau = new THREE.ShaderMaterial({
    uniforms, vertexShader: SHADER_SOMMETS, fragmentShader: SHADER_FRAGMENTS,
    transparent: true, depthWrite: false, blending: THREE.AdditiveBlending,
  });
  const points = new THREE.Points(geometrie, materiau);
  points.frustumCulled = false;   // les positions sont calculées dans le shader
  scene.add(points);

  // ---- Couleurs du thème (--glacier / --accent), en sRGB : le shader écrit la couleur telle quelle ----
  const cA = new THREE.Color(), cG = new THREE.Color(), cTmp = new THREE.Color(), rgb = { r: 0, g: 0, b: 0 };
  let signatureCouleurs = '';
  function lireCouleurs() {
    const css = getComputedStyle(document.body);
    const accent = css.getPropertyValue('--accent').trim() || '#A8D4FF';
    const glacier = css.getPropertyValue('--glacier').trim() || '#9FBBDB';
    const signature = accent + '|' + glacier;
    if (signature === signatureCouleurs) {
      return false;
    }
    signatureCouleurs = signature;
    try { cA.setStyle(accent); } catch (e) { cA.set(0xa8d4ff); }
    try { cG.setStyle(glacier); } catch (e) { cG.set(0x9fbbdb); }
    for (let i = 0; i < N; i++) {
      cTmp.copy(cG).lerp(cA, melange[i] * 0.35).getRGB(rgb, THREE.SRGBColorSpace);
      aColor[i * 3] = rgb.r; aColor[i * 3 + 1] = rgb.g; aColor[i * 3 + 2] = rgb.b;
    }
    attrColor.needsUpdate = true;
    cA.getRGB(rgb, THREE.SRGBColorSpace);
    uniforms.uAccent.value.setRGB(rgb.r, rgb.g, rgb.b);
    return true;
  }
  lireCouleurs();
  const observateurTheme = new MutationObserver(function () {
    if (lireCouleurs()) { demanderRendu(); }
  });
  observateurTheme.observe(document.body, { attributes: true, attributeFilter: ['data-etu-theme', 'class', 'style'] });
  observateurTheme.observe(racine, { attributes: true, attributeFilter: ['data-etu-theme', 'class', 'style'] });

  // ---- État animé : une seule source de vérité ----
  const etat = { progress: 0, sceneT: 0, offsetX: 0, camZ: VUES.logo.camZ, dim: 0.35, rotX: 0, rotY: 0, osc: 0.3, force: 0 };
  const CLES_VUE = ['offsetX', 'camZ', 'dim', 'rotX', 'rotY', 'osc', 'force'];
  let sceneCourante = null, generation = 0, enPause = false, modeBureau = window.innerWidth >= 992;

  function animer(vars, duree, ease, fin) {
    if (gsap) {
      gsap.to(etat, Object.assign({}, vars, { duration: duree, ease, overwrite: 'auto', onUpdate: demanderRendu, onComplete: fin }));
    } else {
      animerLocal(etat, vars, duree, ease, fin);
      demanderRendu();
    }
  }
  function tuer(cles) {
    if (gsap) { gsap.killTweensOf(etat, cles.join(',')); } else { tuerLocal(cles); }
  }

  /** Copie les positions affichées dans aFrom (même formule que le shader) : une transition interrompue repart d'où elle est. */
  function figerPositions() {
    const g = etat.progress;
    for (let i = 0; i < N; i++) {
      let p = Math.min(Math.max((g - aRand[i] * 0.3) / 0.7, 0), 1);
      p = p * p * (3 - 2 * p);
      const arc = Math.sin(Math.PI * p) * 0.6, j = i * 3;
      aFrom[j] = aFrom[j] + (aTo[j] - aFrom[j]) * p + aDisp[j] * arc;
      aFrom[j + 1] = aFrom[j + 1] + (aTo[j + 1] - aFrom[j + 1]) * p + aDisp[j + 1] * arc;
      aFrom[j + 2] = aFrom[j + 2] + (aTo[j + 2] - aFrom[j + 2]) * p + aDisp[j + 2] * arc;
    }
    attrFrom.needsUpdate = true;
  }
  function chargerCible(nom) {
    const s = SCENES[nom];
    aTo.set(s.pos); aSize.set(s.size); aGlow.set(s.glow); aDelay.set(s.delay); aAlpha.set(s.alpha);
    attrTo.needsUpdate = true; attrSize.needsUpdate = true; attrGlow.needsUpdate = true;
    attrDelay.needsUpdate = true; attrAlpha.needsUpdate = true;
  }

  /** La SEULE fonction qui change la forme : éteint, morphe (en temps, jusqu'au bout), puis allume. */
  function goTo(nom, dureeMorph, easeMorph) {
    if (!SCENES[nom] || nom === sceneCourante) {
      return;
    }
    sceneCourante = nom;
    canvas.dataset.scene = nom;
    const gen = ++generation;
    tuer(['progress', 'sceneT']);
    const d = enPause ? DUREE_PAUSE : (dureeMorph || DUREE_MORPH);
    const lancerMorph = function () {
      if (gen !== generation) { return; }
      figerPositions();
      chargerCible(nom);
      etat.progress = 0;
      animer({ progress: 1 }, d, easeMorph || 'power2.inOut', function () {
        if (gen !== generation) { return; }
        animer({ sceneT: 1 }, enPause ? 0.3 : DUREE_ALLUMAGE, 'none');
      });
    };
    if (etat.sceneT > 0.01) {
      animer({ sceneT: 0 }, enPause ? 0.1 : 0.25, 'power1.in', lancerMorph);
    } else {
      etat.sceneT = 0;
      lancerMorph();
    }
  }

  // ---- Vue (décalage, recul, inclinaison, atténuation) : scène active, sinon section de contenu ----
  let sceneActive = null, contenuActif = null, derniereScene = 'logo', derniereSceneCote = 'centre';
  function demiLargeurVisible(camZ) {
    return Math.tan(camera.fov * Math.PI / 360) * camZ * camera.aspect;   // camera.aspect = vraie largeur du canvas
  }
  function cibleVue() {
    const v = VUES[(sceneActive && sceneActive.nom) || derniereScene] || VUES.logo;
    let camZ = modeBureau ? v.camZ : v.camZ * 1.25;
    if (camera.aspect < 1) {   // portrait : la forme doit tenir en largeur
      camZ = Math.max(camZ, DEMI_LARGEUR_FORME / (Math.tan(camera.fov * Math.PI / 360) * camera.aspect));
    }
    let offsetX = 0, dim = 1, force = 0;
    if (sceneActive) {
      const cote = sceneActive.el.dataset.cote;
      if (modeBureau && cote === 'gauche') { offsetX = -DECALAGE_SCENE * demiLargeurVisible(camZ); }
      if (modeBureau && cote === 'droite') { offsetX = DECALAGE_SCENE * demiLargeurVisible(camZ); }
      force = souris && modeBureau && !enPause ? 0.25 : 0;
    } else {
      const section = contenuActif;
      const d = section ? parseFloat(section.dataset.dim) : 0.2;
      dim = isNaN(d) ? 0.2 : d;
      if (!modeBureau) { dim = Math.min(dim, 0.15); }
      const estHero = !!section && section.classList.contains('accueil-hero');
      if (modeBureau && !estHero) {
        offsetX = (derniereSceneCote === 'gauche' ? -1 : 1) * DECALAGE_CONTENU * demiLargeurVisible(camZ);
      }
    }
    return { offsetX, camZ, dim, rotX: v.rotX, rotY: v.rotY, osc: v.osc, force };
  }
  function majVue(immediat) {
    const c = cibleVue();
    if (immediat) {
      tuer(CLES_VUE);
      Object.assign(etat, c);
      demanderRendu();
    } else {
      animer(c, enPause ? DUREE_PAUSE : DUREE_VUE, 'power2.inOut');
    }
  }

  // ---- Déclencheurs : une scène entre -> goTo ; une section de contenu -> atténuation ----
  const accueil = document.querySelector('.accueil');
  const elScenes = accueil ? Array.from(accueil.querySelectorAll('.accueil-scene[data-scene]')) : [];
  const elContenus = accueil ? Array.from(accueil.querySelectorAll('[data-dim]')) : [];
  function entrerScene(el) {
    sceneActive = { el, nom: el.dataset.scene };
    derniereScene = el.dataset.scene;
    derniereSceneCote = el.dataset.cote || 'centre';
    goTo(el.dataset.scene);
    majVue(false);
  }
  function sortirScene(el) {
    if (sceneActive && sceneActive.el === el) {
      sceneActive = null;
      majVue(false);   // pas de morph : la forme reste, atténuée et sur le côté
    }
  }
  function entrerContenu(el) {
    contenuActif = el;
    if (!sceneActive) { majVue(false); }
  }
  const declencheurs = [];
  if (gsap && ScrollTrigger) {
    gsap.registerPlugin(ScrollTrigger);
    elScenes.forEach(function (el) {
      declencheurs.push(ScrollTrigger.create({
        trigger: el, start: 'top 70%', end: 'bottom 30%',
        onEnter: function () { entrerScene(el); }, onEnterBack: function () { entrerScene(el); },
        onLeave: function () { sortirScene(el); }, onLeaveBack: function () { sortirScene(el); },
      }));
    });
    elContenus.forEach(function (el) {
      declencheurs.push(ScrollTrigger.create({
        trigger: el, start: 'top 70%', end: 'bottom 30%',
        onEnter: function () { entrerContenu(el); }, onEnterBack: function () { entrerContenu(el); },
      }));
    });
    // Ordinateur / mobile : décalage latéral seulement sur grand écran
    gsap.matchMedia().add({ bureau: '(min-width: 992px)', petit: '(max-width: 991.98px)' }, function (ctx) {
      modeBureau = !!ctx.conditions.bureau;
      majVue(true);
    });
  } else if ('IntersectionObserver' in window) {
    // Plan B sans GSAP : une scène visible à plus de 40 % devient active
    const io = new IntersectionObserver(function (entrees) {
      entrees.forEach(function (en) {
        const el = en.target;
        if (el.classList.contains('accueil-scene')) {
          if (en.isIntersecting) { entrerScene(el); } else { sortirScene(el); }
        } else if (en.isIntersecting) {
          entrerContenu(el);
        }
      });
    }, { threshold: 0.4 });
    elScenes.concat(elContenus).forEach(function (el) { io.observe(el); });
    window.matchMedia('(min-width: 992px)').addEventListener('change', function (e) { modeBureau = e.matches; majVue(true); });
  }

  // ---- Souris : les particules s'écartent du curseur (scènes, ordinateur, pointeur fin) ----
  const raycaster = new THREE.Raycaster(), ndc = new THREE.Vector2(), rayon = new THREE.Ray();
  const planLocal = new THREE.Plane(new THREE.Vector3(0, 0, 1), 0), inverse = new THREE.Matrix4(), impact = new THREE.Vector3();
  let sourisX = 0, sourisY = 0, sourisBouge = false;
  if (souris) {
    window.addEventListener('pointermove', function (ev) {
      sourisX = ev.clientX; sourisY = ev.clientY; sourisBouge = true;
      if (etat.force > 0) { demanderRendu(); }
    }, { passive: true });
  }
  function majSouris() {
    if (!sourisBouge || etat.force <= 0) { return; }
    sourisBouge = false;
    const r = canvas.getBoundingClientRect();
    ndc.set(((sourisX - r.left) / r.width) * 2 - 1, -((sourisY - r.top) / r.height) * 2 + 1);
    camera.updateMatrixWorld();
    raycaster.setFromCamera(ndc, camera);
    inverse.copy(points.matrixWorld).invert();
    rayon.copy(raycaster.ray).applyMatrix4(inverse);   // le rayon dans le repère de la forme
    if (rayon.intersectPlane(planLocal, impact)) { uniforms.uMouse.value.copy(impact); }
  }

  // ---- Taille du canvas (avec debounce) ----
  const tailleTampon = new THREE.Vector2();
  function redimensionner() {
    const l = canvas.clientWidth || window.innerWidth;
    const h = canvas.clientHeight || window.innerHeight;
    renderer.setSize(l, h, false);
    camera.aspect = l / h;
    camera.updateProjectionMatrix();
    renderer.getDrawingBufferSize(tailleTampon);
    uniforms.uScale.value = tailleTampon.y / 2;   // taille des points en pixels, comme sizeAttenuation
    demanderRendu();
  }
  let minuterieResize = 0;
  window.addEventListener('resize', function () {
    clearTimeout(minuterieResize);
    minuterieResize = setTimeout(function () {
      redimensionner();
      majVue(true);
      if (ScrollTrigger) { ScrollTrigger.refresh(); }
    }, 180);
  }, { passive: true });

  // ---- Boucle de rendu : en pause si onglet caché ou canvas invisible ; rendu seulement si quelque chose change ----
  const precedent = new Float32Array(9);
  function aChange(k, v) {
    if (precedent[k] !== v) { precedent[k] = v; return true; }
    return false;
  }
  function demanderRendu() {
    rendreUneFois = true;
    lancer();
  }
  function actif() {
    return ongletVisible && canvasVisible;
  }
  function boucle(temps) {
    rafId = 0;
    if (!actif()) {
      return;
    }
    const dt = dernierTemps ? Math.min((temps - dernierTemps) / 1000, 0.1) : 0;
    dernierTemps = temps;
    if (!gsap) { avancerTweensLocaux(temps); }
    let change = rendreUneFois;
    rendreUneFois = false;
    // l'état a-t-il bougé depuis la dernière image ? (aucune allocation)
    if (aChange(0, etat.progress)) { change = true; }
    if (aChange(1, etat.sceneT)) { change = true; }
    if (aChange(2, etat.offsetX)) { change = true; }
    if (aChange(3, etat.camZ)) { change = true; }
    if (aChange(4, etat.dim)) { change = true; }
    if (aChange(5, etat.rotX)) { change = true; }
    if (aChange(6, etat.rotY)) { change = true; }
    if (aChange(7, etat.osc)) { change = true; }
    if (aChange(8, etat.force)) { change = true; }
    if (!enPause) {
      tempsRepos += dt;
      change = true;
    }
    if (change) {
      uniforms.uProgress.value = etat.progress;
      uniforms.uSceneT.value = etat.sceneT;
      uniforms.uDim.value = etat.dim;
      uniforms.uStrength.value = enPause ? 0 : etat.force;
      uniforms.uPulse.value = enPause ? 0 : 1;
      uniforms.uTime.value = tempsRepos;
      points.position.x = etat.offsetX;
      points.rotation.x = etat.rotX;
      points.rotation.y = etat.rotY + etat.osc * Math.sin(tempsRepos * 0.35);   // oscillation douce, pas de rotation continue
      camera.position.z = etat.camZ;
      points.updateMatrixWorld();
      majSouris();
      renderer.render(scene, camera);
      if (etat.progress !== morphEcrit) {
        morphEcrit = etat.progress;
        canvas.dataset.morph = etat.progress.toFixed(2);
      }
    }
    if (!enPause || change || (!gsap && tweensLocaux.length > 0)) {
      rafId = requestAnimationFrame(boucle);
    }
  }
  function lancer() {
    if (!rafId && actif()) {
      dernierTemps = 0;
      rafId = requestAnimationFrame(boucle);
    }
  }
  function arreter() {
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = 0;
    }
  }

  document.addEventListener('visibilitychange', function () {
    ongletVisible = !document.hidden;
    if (ongletVisible) { lancer(); } else { arreter(); }
  });
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (entrees) {
      canvasVisible = entrees[0].isIntersecting;
      if (canvasVisible) { lancer(); } else { arreter(); }
    }).observe(canvas);
  }

  canvas.addEventListener('webglcontextlost', function (ev) {
    ev.preventDefault();
    arreter();
    generation++;
    tuer(['progress', 'sceneT'].concat(CLES_VUE));
    observateurTheme.disconnect();
    declencheurs.forEach(function (t) { t.kill(); });
    geometrie.dispose();
    materiau.dispose();
    renderer.dispose();
    sans3d('contexte-perdu');
  });

  // ---- Bouton pause (vrai <button>, au clavier) : arrête l'oscillation, la pulsation et la répulsion ----
  function majPause() {
    if (bouton) { bouton.setAttribute('aria-pressed', enPause ? 'true' : 'false'); }
    canvas.dataset.etat = enPause ? 'pause' : 'actif';
  }
  if (bouton) {
    bouton.hidden = false;
    bouton.addEventListener('click', function () {
      enPause = !enPause;
      majPause();
      majVue(true);
      demanderRendu();
    });
  }

  // ---- Démarrage : intro en temps (nuage -> logo), puis les déclencheurs prennent le relais ----
  canvas.dataset.points = String(N);
  majPause();
  redimensionner();
  contenuActif = elContenus[0] || null;   // le hero
  majVue(true);
  renderer.render(scene, camera);
  canvas.classList.add('accueil-3d-pret');
  goTo('logo', DUREE_INTRO, 'expo.out');
  if (ScrollTrigger) { ScrollTrigger.refresh(); }   // les scènes ont pris leur hauteur (html.accueil-3d-actif)
  lancer();
}

demarrer().catch(function () {
  sans3d('erreur');
});
