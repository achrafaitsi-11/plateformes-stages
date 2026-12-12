/**
 * Accueil (M5) : décor 3D « Décollage » derrière le contenu. Module ES (type="module", voir $scriptsPage dans index.php).
 * ---------------------------------------------------------------------------
 * Un seul nuage de points (THREE.Points) raconte l'histoire du produit, à partir du logo NEXORA
 * (le N + la flèche qui monte, symbole nexora-symbole-dark.svg) :
 *   logo        (hero)                        au chargement, un nuage se rassemble et dessine le logo ;
 *   decollage   (Qui êtes-vous ? + chiffres)  le N reste, la flèche se détache et monte en traînée (la carrière décolle) ;
 *   matching    (domaines + offres)           deux groupes (étudiants = N, entreprises = flèche) se rapprochent,
 *                                             des liens (THREE.LineSegments) apparaissent entre eux ;
 *   logo-final  (étapes + bande finale)       tout se rassemble en un logo un peu plus grand.
 * Les scènes viennent des attributs data-scene des sections, dans l'ordre du DOM (répétitions fusionnées) :
 * l'interpolation est générique pour K scènes, dans les deux sens de défilement.
 * Le défilement reste natif : GSAP ScrollTrigger (scrub) fait seulement varier etat.morph de 0 à K-1.
 * Le texte reste du vrai HTML : la scène n'est qu'un décor (canvas aria-hidden, pointer-events: none).
 *
 * Transitions (calcul CPU, aucune allocation dans la boucle) : chaque particule part avec un retard
 * (selon son ordre le long du tracé) et passe par un point milieu dispersé (courbe de Bézier quadratique).
 *
 * CSP : aucun eval, aucun worker, aucun WASM, aucun addon Three, aucun fichier chargé (formes écrites en dur).
 * Three est chargé par import dynamique depuis cdn.jsdelivr.net, avec un plan B local (assets/vendor/three/, 0.186.0).
 * Plan B global : sans WebGL 2, si l'import échoue, ou avec « réduire les animations » :
 * pas de scène, classe html.accueil-sans-3d, la page garde ses halos CSS.
 *
 * Pour les tests, l'état est lisible sur le canvas : data-etat, data-points, data-morph, data-scene,
 * data-liens, data-source.
 */

const URL_THREE_CDN = 'https://cdn.jsdelivr.net/npm/three@0.186.0/build/three.module.js';
const URL_THREE_LOCAL = '../vendor/three/three.module.js';

// ---- Logo NEXORA (viewBox "4 -6 60 64", traits de 8 unités) ----
const CHEMIN_N = 'M16 52 L16 14 L44 46';
const CHEMIN_FLECHE = 'M44 50 V15 M33 26 L44 15 L55 26';
const LOGO_CENTRE_X = 35.5;
const LOGO_CENTRE_Y = 33;
const LOGO_ECHELLE = 0.085;          // unités SVG -> unités 3D (le logo fait environ la taille de l'ancienne sphère)
const LOGO_DEMI_EPAISSEUR = 4;       // la moitié du trait de 8 unités SVG
const LOGO_COUCHES_Z = [-0.25, -0.083, 0.083, 0.25];
const LOGO_FINAL_ECHELLE = 1.25;

// ---- Réglages des transitions, selon la scène d'arrivée ----
// amplitude : dispersion du point milieu ; retard : 'ordre' (le tracé se dessine), 'inverse' (la pointe part
// la première, effet comète), 'aleatoire' ; ecartX : pousse les deux groupes vers l'extérieur au milieu ;
// fixeN : les particules du N ne bougent pas (scène décollage).
const TRANSITIONS = {
  'logo':       { amplitude: 0.8,  retard: 'ordre',     ecartX: 0, fixeN: false },
  'decollage':  { amplitude: 0.15, retard: 'inverse',   ecartX: 0, fixeN: true },
  'matching':   { amplitude: 0.45, retard: 'aleatoire', ecartX: 3, fixeN: false },
  'logo-final': { amplitude: 1.1,  retard: 'ordre',     ecartX: 0, fixeN: false },
};
const RETARD_MAX = 0.4;              // retard maximal d'une particule (fraction de la transition)
const OSCILLATION_MAX = 0.3;         // rotation douce de ±0,3 rad : le logo reste lisible de face
const INTRO_DUREE = 1.8;             // secondes

const canvas = document.querySelector('canvas.accueil-3d');
const bouton = document.querySelector('.accueil-pause');
const racine = document.documentElement;

function sans3d(raison) {
  racine.classList.add('accueil-sans-3d');
  if (canvas) {
    canvas.dataset.etat = 'sans-3d:' + raison;
  }
  if (bouton) {
    bouton.hidden = true;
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
      ext.loseContext();   // on libère tout de suite ce contexte d'essai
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
// Outils de géométrie
// ---------------------------------------------------------------------------

/** Petit générateur pseudo-aléatoire déterministe (mêmes formes à chaque visite). */
function aleatoire(graine) {
  let s = graine >>> 0;
  return function () {
    s = (s * 1664525 + 1013904223) >>> 0;
    return s / 4294967296;
  };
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

/**
 * Répartit n points à pas égal le long des segments (selon leur longueur), décalés perpendiculairement
 * de ±4 unités SVG (épaisseur du trait), sur plusieurs couches en z.
 * Écrit dans pos (à partir de la particule debut) et ordre (de ordreDebut à ordreFin le long du tracé).
 */
function echantillonner(segments, n, graine, pos, ordre, debut, ordreDebut, ordreFin) {
  const rand = aleatoire(graine);
  const total = longueurTotale(segments);
  for (let k = 0; k < n; k++) {
    let t = ((k + 0.5) / n) * total;
    const distance = t;
    let s = segments[segments.length - 1];
    for (const seg of segments) {
      if (t <= seg[4]) { s = seg; break; }
      t -= seg[4];
    }
    const u = s[4] > 0 ? Math.min(Math.max(t / s[4], 0), 1) : 0;
    const dx = (s[2] - s[0]) / (s[4] || 1), dy = (s[3] - s[1]) / (s[4] || 1);
    const decalage = (rand() * 2 - 1) * LOGO_DEMI_EPAISSEUR;
    const xs = s[0] + (s[2] - s[0]) * u - dy * decalage;   // perpendiculaire au segment : (-dy, dx)
    const ys = s[1] + (s[3] - s[1]) * u + dx * decalage;
    const i = debut + k;
    pos[i * 3] = (xs - LOGO_CENTRE_X) * LOGO_ECHELLE;
    pos[i * 3 + 1] = -(ys - LOGO_CENTRE_Y) * LOGO_ECHELLE;
    pos[i * 3 + 2] = LOGO_COUCHES_Z[Math.floor(rand() * LOGO_COUCHES_Z.length)] + (rand() - 0.5) * 0.06;
    ordre[i] = ordreDebut + (distance / total) * (ordreFin - ordreDebut);
  }
}

/** Point d'une courbe de Bézier quadratique (dans out[0..2]). */
function bezier(out, a, c, b, t) {
  const q = 1 - t;
  for (let j = 0; j < 3; j++) {
    out[j] = q * q * a[j] + 2 * q * t * c[j] + t * t * b[j];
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
  let THREE;
  try {
    THREE = await chargerThree();
  } catch (e) {
    sans3d('import');
    return;
  }

  const mobile = window.innerWidth < 768;
  const N = mobile ? 1500 : 5000;
  const MAX_LIENS = mobile ? 80 : 300;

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
  camera.position.set(0, 0, 7.5);

  // ---- Particules : groupe (0 = N / étudiants, 1 = flèche / entreprises) et ordre le long du tracé ----
  const segN = segmentsDuChemin(CHEMIN_N);
  const segFleche = segmentsDuChemin(CHEMIN_FLECHE);
  const lN = longueurTotale(segN), lF = longueurTotale(segFleche);
  const nN = Math.round(N * lN / (lN + lF));        // ~55 % pour le N, ~45 % pour la flèche
  const partN = lN / (lN + lF);
  const groupe = new Uint8Array(N);
  const ordre = new Float32Array(N);
  for (let i = nN; i < N; i++) {
    groupe[i] = 1;
  }
  const rand = aleatoire(42);
  const melange = new Float32Array(N);               // légère variation de couleur par particule
  const disp = new Float32Array(N * 3);              // direction de dispersion (calculée une fois)
  const hasard = new Float32Array(N);                // aléatoire fixe par particule
  for (let i = 0; i < N; i++) {
    melange[i] = rand();
    hasard[i] = rand();
    // point au hasard dans une boule de rayon 1
    let x, y, z;
    do { x = rand() * 2 - 1; y = rand() * 2 - 1; z = rand() * 2 - 1; } while (x * x + y * y + z * z > 1);
    disp[i * 3] = x; disp[i * 3 + 1] = y; disp[i * 3 + 2] = z;
  }

  // ---- Les formes (Float32Array N*3, correspondance indice à indice) ----
  const formeLogo = new Float32Array(N * 3);
  echantillonner(segN, nN, 7, formeLogo, ordre, 0, 0, partN);
  echantillonner(segFleche, N - nN, 11, formeLogo, ordre, nN, partN, 1);

  function formeDecollage() {
    // Le N reste ; la flèche suit une courbe qui monte et part un peu à droite, jusqu'en haut du cadre.
    const f = new Float32Array(formeLogo);
    const depart = [(44 - LOGO_CENTRE_X) * LOGO_ECHELLE, -(50 - LOGO_CENTRE_Y) * LOGO_ECHELLE, 0];
    const controle = [depart[0] + 0.3, 1.2, 0.2];
    const arrivee = [depart[0] + 1.9, 3.7, 0.4];
    const p = [0, 0, 0];
    for (let i = nN; i < N; i++) {
      const u = (ordre[i] - partN) / (1 - partN);      // 0 = base de la flèche, 1 = pointe
      bezier(p, depart, controle, arrivee, u);
      const rayon = 0.06 + 0.3 * (1 - u);              // tête serrée, traînée plus large (comète)
      f[i * 3] = p[0] + disp[i * 3] * rayon;
      f[i * 3 + 1] = p[1] + disp[i * 3 + 1] * rayon;
      f[i * 3 + 2] = p[2] + disp[i * 3 + 2] * rayon;
    }
    return f;
  }

  function formeMatching() {
    // Deux nuages : étudiants à gauche (x ≈ -1,3), entreprises à droite (x ≈ +1,3).
    const f = new Float32Array(N * 3);
    for (let i = 0; i < N; i++) {
      const cx = groupe[i] === 0 ? -1.3 : 1.3;
      f[i * 3] = cx + disp[i * 3] * 0.85;
      f[i * 3 + 1] = disp[i * 3 + 1] * 0.95;
      f[i * 3 + 2] = disp[i * 3 + 2] * 0.6;
    }
    return f;
  }

  function formeLogoFinal() {
    const f = new Float32Array(N * 3);
    for (let j = 0; j < N * 3; j++) {
      f[j] = formeLogo[j] * LOGO_FINAL_ECHELLE;
    }
    return f;
  }

  const FABRIQUES = {
    'logo': function () { return formeLogo; },
    'decollage': formeDecollage,
    'matching': formeMatching,
    'logo-final': formeLogoFinal,
  };

  // ---- Liste des scènes : [data-scene] dans l'ordre du DOM, répétitions qui se suivent fusionnées ----
  const accueil = document.querySelector('.accueil');
  const scenes = [];                                 // [{nom, section}] (section = la première du groupe)
  if (accueil) {
    accueil.querySelectorAll('[data-scene]').forEach(function (s) {
      const nom = s.dataset.scene;
      if (!FABRIQUES[nom]) {
        return;
      }
      if (!scenes.length || scenes[scenes.length - 1].nom !== nom) {
        scenes.push({ nom: nom, section: s });
      }
    });
  }
  if (!scenes.length) {
    scenes.push({ nom: 'logo', section: accueil || document.body });
  }
  const K = scenes.length;
  const formes = scenes.map(function (s) { return FABRIQUES[s.nom](); });

  // Points milieux et retards de chaque transition k -> k+1 (calculés une seule fois).
  const milieux = [], retards = [];
  for (let k = 0; k < K - 1; k++) {
    const regle = TRANSITIONS[scenes[k + 1].nom] || TRANSITIONS.logo;
    const A = formes[k], B = formes[k + 1];
    const m = new Float32Array(N * 3), r = new Float32Array(N);
    for (let i = 0; i < N; i++) {
      const fixe = regle.fixeN && groupe[i] === 0;
      for (let j = 0; j < 3; j++) {
        m[i * 3 + j] = (A[i * 3 + j] + B[i * 3 + j]) / 2 + (fixe ? 0 : disp[i * 3 + j] * regle.amplitude);
      }
      if (regle.ecartX && !fixe) {
        m[i * 3] = (groupe[i] === 0 ? -1 : 1) * regle.ecartX + disp[i * 3] * 0.4;
      }
      r[i] = regle.retard === 'inverse' ? (1 - ordre[i]) * RETARD_MAX
           : regle.retard === 'aleatoire' ? hasard[i] * RETARD_MAX
           : ordre[i] * RETARD_MAX;
    }
    milieux.push(m);
    retards.push(r);
  }

  // Intro (en temps, pas au scroll) : un nuage dispersé converge vers la forme courante.
  const formeNuage = new Float32Array(N * 3);
  for (let i = 0; i < N; i++) {
    const rayon = 3.5 + hasard[i] * 3;
    const lon = Math.hypot(disp[i * 3], disp[i * 3 + 1], disp[i * 3 + 2]) || 1;
    formeNuage[i * 3] = disp[i * 3] / lon * rayon;
    formeNuage[i * 3 + 1] = disp[i * 3 + 1] / lon * rayon;
    formeNuage[i * 3 + 2] = disp[i * 3 + 2] / lon * rayon - 1;
  }

  // ---- Géométrie et matériau des points ----
  const positions = new Float32Array(N * 3);
  const cibles = new Float32Array(N * 3);            // forme « scroll » courante (sert pendant l'intro)
  const couleurs = new Float32Array(N * 3);
  const geometrie = new THREE.BufferGeometry();
  geometrie.setAttribute('position', new THREE.BufferAttribute(positions, 3).setUsage(THREE.DynamicDrawUsage));
  geometrie.setAttribute('color', new THREE.BufferAttribute(couleurs, 3));

  // Points ronds : petite texture dessinée en JS (dégradé radial blanc -> transparent).
  const dessin = document.createElement('canvas');
  dessin.width = dessin.height = 64;
  const ctx = dessin.getContext('2d');
  const grad = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
  grad.addColorStop(0, 'rgba(255,255,255,1)');
  grad.addColorStop(0.35, 'rgba(255,255,255,0.85)');
  grad.addColorStop(1, 'rgba(255,255,255,0)');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 64, 64);
  const texture = new THREE.CanvasTexture(dessin);
  texture.colorSpace = THREE.SRGBColorSpace;

  const materiau = new THREE.PointsMaterial({
    size: mobile ? 0.07 : 0.05,
    sizeAttenuation: true,
    map: texture,
    vertexColors: true,
    transparent: true,
    opacity: 0.8,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
  });
  const points = new THREE.Points(geometrie, materiau);
  points.frustumCulled = false;                      // les particules sortent de la boîte du logo (intro, décollage)
  scene.add(points);

  // ---- Liens du matching : un seul LineSegments, buffer préalloué ----
  const indexMatching = scenes.findIndex(function (s) { return s.nom === 'matching'; });
  const paires = [];                                 // [étudiant, entreprise]
  if (indexMatching >= 0) {
    const formeM = formes[indexMatching];
    const nbChoix = mobile ? Math.min(80, MAX_LIENS) : 120;
    const parEtudiant = mobile ? 1 : 2;
    const etudiants = [], entreprises = [];
    for (let k = 0; k < nbChoix; k++) {
      etudiants.push(Math.floor((k + 0.5) * nN / nbChoix));
      entreprises.push(nN + Math.floor((k + 0.5) * (N - nN) / nbChoix));
    }
    etudiants.forEach(function (e) {
      const proches = entreprises.map(function (c) {
        const dx = formeM[e * 3] - formeM[c * 3], dy = formeM[e * 3 + 1] - formeM[c * 3 + 1], dz = formeM[e * 3 + 2] - formeM[c * 3 + 2];
        return [c, dx * dx + dy * dy + dz * dz];
      }).sort(function (a, b) { return a[1] - b[1]; });
      for (let j = 0; j < parEtudiant && paires.length < MAX_LIENS; j++) {
        paires.push([e, proches[j][0]]);
      }
    });
  }
  const lienPositions = new Float32Array(MAX_LIENS * 2 * 3);
  const lienCouleurs = new Float32Array(MAX_LIENS * 2 * 3);
  const geoLiens = new THREE.BufferGeometry();
  geoLiens.setAttribute('position', new THREE.BufferAttribute(lienPositions, 3).setUsage(THREE.DynamicDrawUsage));
  geoLiens.setAttribute('color', new THREE.BufferAttribute(lienCouleurs, 3));
  geoLiens.setDrawRange(0, 0);
  const matLiens = new THREE.LineBasicMaterial({
    vertexColors: true, transparent: true, opacity: 0, blending: THREE.AdditiveBlending, depthWrite: false,
  });
  const liens = new THREE.LineSegments(geoLiens, matLiens);
  liens.frustumCulled = false;                       // les extrémités bougent : pas de boîte englobante figée
  points.add(liens);                                 // même oscillation que les points
  let liensVisibles = 0;

  // ---- Couleurs du thème : N / étudiants = --glacier, flèche / entreprises = --accent ----
  const cA = new THREE.Color(), cG = new THREE.Color(), cTmp = new THREE.Color();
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
      // couleur du groupe, avec une légère part de l'autre couleur (variation)
      if (groupe[i] === 0) { cTmp.copy(cG).lerp(cA, melange[i] * 0.25); }
      else { cTmp.copy(cA).lerp(cG, melange[i] * 0.25); }
      couleurs[i * 3] = cTmp.r;
      couleurs[i * 3 + 1] = cTmp.g;
      couleurs[i * 3 + 2] = cTmp.b;
    }
    geometrie.attributes.color.needsUpdate = true;
    for (let l = 0; l < paires.length; l++) {
      lienCouleurs.set([cG.r, cG.g, cG.b, cA.r, cA.g, cA.b], l * 6);
    }
    geoLiens.attributes.color.needsUpdate = true;
    return true;
  }
  lireCouleurs();
  const observateurTheme = new MutationObserver(function () {
    if (lireCouleurs()) {
      demanderRendu();
    }
  });
  observateurTheme.observe(document.body, { attributes: true, attributeFilter: ['data-etu-theme', 'class', 'style'] });
  observateurTheme.observe(racine, { attributes: true, attributeFilter: ['data-etu-theme', 'class', 'style'] });

  // ---- Taille du canvas (avec debounce) ----
  function redimensionner() {
    const l = canvas.clientWidth || window.innerWidth;
    const h = canvas.clientHeight || window.innerHeight;
    renderer.setSize(l, h, false);
    camera.aspect = l / h;
    // Écran étroit (portrait) : on recule la caméra pour que le logo tienne en largeur.
    camera.position.z = camera.aspect < 1 ? 7.5 / Math.max(camera.aspect, 0.45) * 0.8 : 7.5;
    camera.updateProjectionMatrix();
    demanderRendu();
  }
  let minuterieResize = 0;
  window.addEventListener('resize', function () {
    clearTimeout(minuterieResize);
    minuterieResize = setTimeout(function () {
      redimensionner();
      construireDefilement();
    }, 180);
  }, { passive: true });

  // ---- Morph piloté par le défilement (0 .. K-1) ----
  const etat = { morph: 0, intro: 0 };
  let timeline = null;

  /**
   * Segments [début, durée, scène d'arrivée] en fraction du défilement de .accueil (top top -> bottom bottom).
   * La scène k est atteinte quand le centre de sa première section arrive au centre de l'écran ;
   * la transition commence quand la scène k-1 est elle-même centrée. Générique pour K scènes.
   */
  function segments() {
    if (!accueil) {
      return { liste: [], debut: 0, longueur: 0 };
    }
    const debut = accueil.getBoundingClientRect().top + window.scrollY;
    const longueur = accueil.offsetHeight - window.innerHeight;
    const liste = [];
    if (longueur <= 0 || K < 2) {
      return { liste, debut, longueur };
    }
    const fraction = function (s) {
      const r = s.getBoundingClientRect();
      const y = r.top + window.scrollY + r.height / 2 - debut - window.innerHeight / 2;
      return Math.min(Math.max(y / longueur, 0), 1);
    };
    let posPrecedente = fraction(scenes[0].section);
    for (let k = 1; k < K; k++) {
      const fin = Math.min(Math.max(fraction(scenes[k].section), posPrecedente + 0.01), 1);
      liste.push([posPrecedente, Math.max(fin - posPrecedente, 0.005), k]);
      posPrecedente = Math.min(fin, 0.995);
    }
    return { liste, debut, longueur };
  }

  const gsap = window.gsap;
  const ScrollTrigger = window.ScrollTrigger;
  let suiviManuel = null;

  function construireDefilement() {
    const seg = segments();
    if (gsap && ScrollTrigger) {
      gsap.registerPlugin(ScrollTrigger);
      if (timeline) {
        if (timeline.scrollTrigger) {
          timeline.scrollTrigger.kill();
        }
        timeline.kill();
      }
      timeline = gsap.timeline({
        scrollTrigger: { trigger: '.accueil', start: 'top top', end: 'bottom bottom', scrub: 1 },
      });
      timeline.set({}, {}, 1);   // durée totale = 1 = tout le défilement
      seg.liste.forEach(function (s) {
        timeline.fromTo(etat, { morph: s[2] - 1 }, { morph: s[2], duration: s[1], ease: 'none', immediateRender: false }, s[0]);
      });
      ScrollTrigger.refresh();
      return;
    }
    // Plan B sans GSAP : même calcul, directement sur l'événement scroll.
    suiviManuel = seg;
    calculManuel();
  }
  function calculManuel() {
    if (!suiviManuel || suiviManuel.longueur <= 0) {
      return;
    }
    const t = Math.min(Math.max((window.scrollY - suiviManuel.debut) / suiviManuel.longueur, 0), 1);
    let m = 0;
    suiviManuel.liste.forEach(function (s) {
      if (t >= s[0] + s[1]) {
        m = s[2];
      } else if (t > s[0]) {
        m = s[2] - 1 + (t - s[0]) / s[1];
      }
    });
    etat.morph = m;
  }
  if (!(gsap && ScrollTrigger)) {
    window.addEventListener('scroll', calculManuel, { passive: true });
  }

  // ---- Interpolation générique entre K scènes (aucune allocation) ----
  function lisser(x) {
    return x * x * (3 - 2 * x);
  }
  /** Forme « scroll » courante dans out, d'après etat.morph. */
  function calculerScroll(out) {
    const m = Math.min(Math.max(etat.morph, 0), K - 1);
    if (K < 2) {
      out.set(formes[0]);
      return;
    }
    const k = Math.min(Math.floor(m), K - 2);
    const f = m - k;
    const A = formes[k], B = formes[k + 1], M = milieux[k], R = retards[k];
    if (f <= 0) { out.set(A); return; }
    if (f >= 1) { out.set(B); return; }
    for (let i = 0; i < N; i++) {
      let p = (f - R[i]) / (1 - RETARD_MAX);
      p = p <= 0 ? 0 : (p >= 1 ? 1 : lisser(p));
      const q = 1 - p, a = q * q, b = 2 * q * p, c = p * p;
      const j = i * 3;
      out[j] = a * A[j] + b * M[j] + c * B[j];
      out[j + 1] = a * A[j + 1] + b * M[j + 1] + c * B[j + 1];
      out[j + 2] = a * A[j + 2] + b * M[j + 2] + c * B[j + 2];
    }
  }
  /** Positions finales : forme scroll, précédée de l'intro (nuage -> forme) tant qu'elle n'est pas finie. */
  function interpoler() {
    calculerScroll(etat.intro < 1 ? cibles : positions);
    if (etat.intro < 1) {
      const t = etat.intro;
      for (let i = 0; i < N; i++) {
        let p = (t - ordre[i] * 0.35) / 0.65;           // le logo « se dessine » selon l'ordre du tracé
        p = p <= 0 ? 0 : (p >= 1 ? 1 : lisser(p));
        const q = 1 - p, a = q * q, b = 2 * q * p, c = p * p;
        const j = i * 3;
        for (let d = 0; d < 3; d++) {
          const milieu = (formeNuage[j + d] + cibles[j + d]) / 2 + disp[j + d] * 0.8;
          positions[j + d] = a * formeNuage[j + d] + b * milieu + c * cibles[j + d];
        }
      }
    }
    geometrie.attributes.position.needsUpdate = true;
    majLiens();
    const m = Math.min(Math.max(etat.morph, 0), K - 1);
    canvas.dataset.morph = m.toFixed(2);
    canvas.dataset.scene = scenes[Math.round(m)].nom;
  }
  /** Liens : visibles autour de la scène matching, extrémités sur les positions courantes. */
  function majLiens() {
    const force = indexMatching < 0 || etat.intro < 1 ? 0 : Math.max(0, 1 - Math.abs(etat.morph - indexMatching));
    const visibles = Math.round(force * paires.length);
    if (visibles > 0) {
      for (let l = 0; l < visibles; l++) {
        const a = paires[l][0] * 3, b = paires[l][1] * 3, o = l * 6;
        lienPositions[o] = positions[a]; lienPositions[o + 1] = positions[a + 1]; lienPositions[o + 2] = positions[a + 2];
        lienPositions[o + 3] = positions[b]; lienPositions[o + 4] = positions[b + 1]; lienPositions[o + 5] = positions[b + 2];
      }
      geoLiens.attributes.position.needsUpdate = true;
    }
    geoLiens.setDrawRange(0, 2 * visibles);
    matLiens.opacity = force * 0.35;
    if (visibles !== liensVisibles) {
      liensVisibles = visibles;
      canvas.dataset.liens = String(visibles);
    }
  }

  // ---- Intro au chargement (~1,8 s, expo.out), en temps et non au scroll ----
  let tweenIntro = null, introManuelle = 0;
  function lancerIntro() {
    if (gsap) {
      tweenIntro = gsap.to(etat, { intro: 1, duration: INTRO_DUREE, ease: 'expo.out', onUpdate: demanderRendu });
    } else {
      introManuelle = performance.now();   // plan B : avancée calculée dans la boucle
    }
  }
  function finirIntro() {
    if (tweenIntro) {
      tweenIntro.kill();
      tweenIntro = null;
    }
    introManuelle = 0;
    etat.intro = 1;
  }

  // ---- Boucle de rendu : en pause si onglet caché, canvas invisible ou bouton pause ----
  let enPause = false, ongletVisible = !document.hidden, canvasVisible = true;
  let tempsRepos = 0, dernierTemps = 0, rafId = 0, rendreUneFois = true;
  let dernierMorph = -1, derniereIntro = -1;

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
    let change = rendreUneFois;
    rendreUneFois = false;
    if (introManuelle) {   // intro sans GSAP : expo.out calculé à la main
      const t = Math.min((temps - introManuelle) / (INTRO_DUREE * 1000), 1);
      etat.intro = t >= 1 ? 1 : 1 - Math.pow(2, -10 * t);
      if (t >= 1) { introManuelle = 0; }
    }
    if (etat.morph !== dernierMorph || etat.intro !== derniereIntro) {
      dernierMorph = etat.morph;
      derniereIntro = etat.intro;
      interpoler();
      change = true;
    }
    if (!enPause) {
      tempsRepos += dt;
      points.rotation.y = OSCILLATION_MAX * Math.sin(tempsRepos * 0.35);   // oscillation douce, ±0,3 rad
      points.rotation.x = 0.06 * Math.sin(tempsRepos * 0.23);
      change = true;
    }
    if (change) {
      renderer.render(scene, camera);
    }
    rafId = requestAnimationFrame(boucle);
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
    finirIntro();
    observateurTheme.disconnect();
    if (timeline && timeline.scrollTrigger) {
      timeline.scrollTrigger.kill();
    }
    geometrie.dispose();
    materiau.dispose();
    texture.dispose();
    geoLiens.dispose();
    matLiens.dispose();
    renderer.dispose();
    sans3d('contexte-perdu');
  });

  // ---- Bouton pause (vrai <button>, utilisable au clavier) : arrête l'oscillation et l'intro ----
  function majPause() {
    if (bouton) {
      bouton.setAttribute('aria-pressed', enPause ? 'true' : 'false');
    }
    canvas.dataset.etat = enPause ? 'pause' : 'actif';
  }
  if (bouton) {
    bouton.hidden = false;
    bouton.addEventListener('click', function () {
      enPause = !enPause;
      if (enPause) {
        finirIntro();   // plus aucun mouvement automatique
      }
      majPause();
      demanderRendu();
    });
  }

  canvas.dataset.points = String(N);
  canvas.dataset.liens = '0';
  majPause();
  redimensionner();
  construireDefilement();
  interpoler();
  renderer.render(scene, camera);
  canvas.classList.add('accueil-3d-pret');   // fondu d'apparition (CSS)
  lancerIntro();
  lancer();
}

demarrer().catch(function () {
  sans3d('erreur');
});
