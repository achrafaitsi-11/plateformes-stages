/**
 * Accueil (M5) : décor 3D derrière le contenu. Module ES (type="module", voir $scriptsPage dans index.php).
 * ---------------------------------------------------------------------------
 * Un seul nuage de points (THREE.Points) qui change de forme au fil du défilement :
 *   N du logo NEXORA (hero) → chemin courbe (la caméra zoome sur la diagonale du N, qui s'étire en route)
 *   → grille (chiffres clés) → anneau / cible (domaines, offres) → vague (étapes, fin).
 * Le défilement reste natif : GSAP ScrollTrigger (scrub) fait seulement varier etat.morph de 0 à 4.
 * Le texte de la page reste du vrai HTML : la scène n'est qu'un décor (canvas aria-hidden, pointer-events: none).
 *
 * CSP : aucun eval, aucun worker, aucun WASM. Three est chargé par import dynamique depuis
 * cdn.jsdelivr.net (autorisé), avec un plan B local (assets/vendor/three/, même version 0.186.0).
 * Plan B global : sans WebGL 2, si l'import échoue, ou avec « réduire les animations » :
 * pas de scène, classe html.accueil-sans-3d, la page garde ses halos CSS.
 *
 * Pour les tests, l'état est lisible sur le canvas : data-etat, data-points, data-morph, data-source.
 */

const URL_THREE_CDN = 'https://cdn.jsdelivr.net/npm/three@0.186.0/build/three.module.js';
const URL_THREE_LOCAL = '../vendor/three/three.module.js';
const FORMES = { logo: 0, sphere: 0, chemin: 1, grille: 2, anneau: 3, vague: 4 };   // « sphere » : ancien nom du hero
const DERNIERE_FORME = 4;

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
// Les 4 formes : même nombre de points, positions dans des Float32Array.
// ---------------------------------------------------------------------------

/** Petit générateur pseudo-aléatoire déterministe (mêmes formes à chaque visite). */
function aleatoire(graine) {
  let s = graine >>> 0;
  return function () {
    s = (s * 1664525 + 1013904223) >>> 0;
    return s / 4294967296;
  };
}

// Répartition des points du N : la diagonale (le « chemin ») en premier, puis la barre gauche, puis la flèche.
// Même ordre dans formeChemin : le point i de la diagonale devient le point i du ruban.
const PART_DIAGONALE = 0.50;
const PART_GAUCHE = 0.20;

/** Le N du logo NEXORA (même tracé que nexora-icone.svg : barre gauche, diagonale, flèche à droite), un peu épais. */
function formeLogo(n) {
  const p = new Float32Array(n * 3);
  const rand = aleatoire(11);
  const nd = Math.floor(n * PART_DIAGONALE);
  const ng = Math.floor(n * PART_GAUCHE);
  const demi = 4;                       // demi-épaisseur du trait (trait de 8 dans le SVG)
  const echelle = 0.1, cx = 35.5, cy = 32.5;

  // Point à l'abscisse t du segment A→B (rallongé de e0 / e1 aux extrémités), décalé de s sur le côté.
  function poser(i, ax, ay, bx, by, t, e0, e1) {
    const dx = bx - ax, dy = by - ay, l = Math.hypot(dx, dy), ux = dx / l, uy = dy / l;
    const lon = -e0 + t * (l + e0 + e1);
    const s = (rand() * 2 - 1) * demi;
    const x = ax + ux * lon - uy * s, y = ay + uy * lon + ux * s;
    p[i * 3] = (x - cx) * echelle;
    p[i * 3 + 1] = -(y - cy) * echelle;
    p[i * 3 + 2] = (rand() - 0.5) * 0.4;
  }
  for (let i = 0; i < n; i++) {
    if (i < nd) {
      poser(i, 16, 14, 44, 46, (i + rand()) / nd, 3, 3);                 // diagonale
    } else if (i < nd + ng) {
      poser(i, 16, 52, 16, 14, rand(), 0, 4);                            // barre gauche
    } else {
      const r = rand();                                                  // flèche : tige 53 %, deux ailes 23,5 % chacune
      if (r < 0.53) {
        poser(i, 44, 50, 44, 15, rand(), 0, 4);
      } else if (r < 0.765) {
        poser(i, 33, 26, 44, 15, rand(), 0, 3);
      } else {
        poser(i, 44, 15, 55, 26, rand(), 3, 0);
      }
    }
  }
  return p;
}

/** Point de la courbe du chemin à l'abscisse u (0 = loin, en haut à gauche ; 1 = tout près, en bas à droite). */
function pointChemin(u) {
  const a = u * Math.PI * 2;
  return [
    (u - 0.5) * 7.6 + 0.95 * Math.sin(a),
    -(u - 0.5) * 2.4 + 1.1 * Math.sin(a + 0.6),
    (u - 0.5) * 2.2 + 0.3 * Math.cos(a),
  ];
}

/** Un chemin sinueux : ruban + pointillés centraux (venant de la diagonale du N), étapes lumineuses, poussière. */
function formeChemin(n) {
  const p = new Float32Array(n * 3);
  const rand = aleatoire(23);
  const nd = Math.floor(n * PART_DIAGONALE);
  const ng = Math.floor(n * PART_GAUCHE);
  const nEtapes = Math.floor((n - nd - ng) * 0.45);
  const etapes = [0.2, 0.44, 0.68];
  const gauss = function () { return rand() + rand() + rand() - 1.5; };   // ≈ cloche, écart-type 0,5
  const largeur = function (u) { return 0.7 + 0.7 * u; };               // plus large près de la caméra

  for (let i = 0; i < n; i++) {
    let x, y, z;
    if (i < nd) {
      // ruban : bords lumineux (≈ 50 %), remplissage, pointillés au centre
      let u = (i + rand()) / nd;
      const type = rand();
      let s;
      if (type < 0.14) {
        u = Math.min((Math.floor(u * 28) + rand() * 0.55) / 28, 1);
        s = 0;
      } else if (type < 0.62) {
        s = (rand() < 0.5 ? -0.5 : 0.5) * largeur(u) + (rand() - 0.5) * 0.04;
      } else {
        s = (rand() - 0.5) * largeur(u);
      }
      const c = pointChemin(u), c2 = pointChemin(Math.min(u + 0.01, 1)), c1 = pointChemin(Math.max(u - 0.01, 0));
      const tx = c2[0] - c1[0], ty = c2[1] - c1[1], l = Math.hypot(tx, ty) || 1;
      x = c[0] - (ty / l) * s;
      y = c[1] + (tx / l) * s;
      z = c[2] + (rand() - 0.5) * 0.05;
    } else if (i >= nd + ng && i < nd + ng + nEtapes) {
      // étapes : trois petites sphères lumineuses sur le chemin + une cible (anneau) à l'arrivée
      const k = i - nd - ng;
      const quota = Math.floor(nEtapes * 0.7 / etapes.length);
      if (k < quota * etapes.length) {
        const c = pointChemin(etapes[Math.floor(k / quota)]);
        x = c[0] + gauss() * 0.22; y = c[1] + gauss() * 0.22; z = c[2] + gauss() * 0.22;
      } else {
        const c = pointChemin(0.97), a = rand() * Math.PI * 2;
        const r = rand() < 0.65 ? 0.46 + (rand() - 0.5) * 0.04 : rand() * 0.16;
        x = c[0] + Math.cos(a) * r; y = c[1] + Math.sin(a) * r; z = c[2] + 0.05;
      }
    } else {
      // poussière autour du chemin (jamais collée dessus pour que le ruban reste lisible)
      const c = pointChemin(rand());
      const d = (rand() < 0.5 ? -1 : 1) * (0.55 + Math.abs(gauss()) * 1.9);
      x = c[0] + (rand() - 0.5) * 0.8; y = c[1] + d; z = c[2] + gauss() * 1.4;
    }
    p[i * 3] = x; p[i * 3 + 1] = y; p[i * 3 + 2] = z;
  }
  return p;
}

function formeGrille(n) {
  const p = new Float32Array(n * 3);
  const cote = Math.ceil(Math.cbrt(n));
  const total = cote * cote * cote;
  const pas = 3.3 / Math.max(cote - 1, 1);
  const centre = (cote - 1) / 2;
  for (let i = 0; i < n; i++) {
    const k = Math.floor((i * total) / n);   // échantillonnage régulier du cube
    const x = k % cote;
    const y = Math.floor(k / cote) % cote;
    const z = Math.floor(k / (cote * cote));
    p[i * 3] = (x - centre) * pas;
    p[i * 3 + 1] = (y - centre) * pas;
    p[i * 3 + 2] = (z - centre) * pas;
  }
  return p;
}

function formeAnneau(n) {
  // Cible : 3 cercles concentriques (plus de points sur les grands cercles) + un petit centre.
  const p = new Float32Array(n * 3);
  const rand = aleatoire(7);
  const rayons = [0.55, 1.45, 2.35];
  const poidsCentre = 0.06;
  const somme = rayons.reduce((a, r) => a + r, 0);
  for (let i = 0; i < n; i++) {
    const u = i / n;
    let r;
    if (u < poidsCentre) {
      r = rand() * 0.18;
    } else {
      // choix du cercle proportionnel à son rayon
      let cible = ((u - poidsCentre) / (1 - poidsCentre)) * somme;
      r = rayons[rayons.length - 1];
      for (const rc of rayons) {
        if (cible < rc) { r = rc; break; }
        cible -= rc;
      }
      r += (rand() - 0.5) * 0.12;   // épaisseur du trait
    }
    const a = rand() * Math.PI * 2;
    p[i * 3] = Math.cos(a) * r;
    p[i * 3 + 1] = Math.sin(a) * r;
    p[i * 3 + 2] = (rand() - 0.5) * 0.15;
  }
  return p;
}

function formeVague(n) {
  // Plan ondulé (sinus) incliné vers la caméra.
  const p = new Float32Array(n * 3);
  const colonnes = Math.ceil(Math.sqrt(n * 1.6));
  const lignes = Math.ceil(n / colonnes);
  const inclinaison = 1.05;
  const c = Math.cos(inclinaison), s = Math.sin(inclinaison);
  for (let i = 0; i < n; i++) {
    const u = (i % colonnes) / Math.max(colonnes - 1, 1) - 0.5;   // -0.5 .. 0.5
    const v = Math.floor(i / colonnes) / Math.max(lignes - 1, 1) - 0.5;
    const x = u * 7.2;
    const z = v * 4.6;
    const h = 0.38 * Math.sin(x * 1.5 + z * 0.8) + 0.22 * Math.cos(z * 2.1 - x * 0.6);
    p[i * 3] = x;
    p[i * 3 + 1] = h * c - z * s;
    p[i * 3 + 2] = h * s + z * c;
  }
  return p;
}

/** Zoom de la caméra selon le morph : on plonge sur la diagonale du N, puis on recule pour voir le chemin entier. */
const ZOOM = [[0, 1], [0.55, 0.52], [1, 0.92], [2, 1]];
function facteurZoom(m) {
  if (m <= 0) { return 1; }
  for (let k = 1; k < ZOOM.length; k++) {
    if (m <= ZOOM[k][0]) {
      const t = (m - ZOOM[k - 1][0]) / (ZOOM[k][0] - ZOOM[k - 1][0]);
      const f = t * t * (3 - 2 * t);
      return ZOOM[k - 1][1] + (ZOOM[k][1] - ZOOM[k - 1][1]) * f;
    }
  }
  return 1;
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
  let zBase = 7.5;   // recul de la caméra au repos (le zoom du défilement le multiplie)

  const formes = [formeLogo(N), formeChemin(N), formeGrille(N), formeAnneau(N), formeVague(N)];
  const positions = new Float32Array(formes[0]);
  const couleurs = new Float32Array(N * 3);
  const melange = new Float32Array(N);   // part de --glacier (0) à --accent (1) de chaque point
  const violet = new Float32Array(N);    // part de violet « logo » : la flèche du N (et ses points ensuite)
  const rand = aleatoire(42);
  const debutFleche = Math.floor(N * (PART_DIAGONALE + PART_GAUCHE));
  for (let i = 0; i < N; i++) {
    melange[i] = rand();
    violet[i] = i >= debutFleche ? 0.55 + rand() * 0.3 : 0;
  }

  const geometrie = new THREE.BufferGeometry();
  geometrie.setAttribute('position', new THREE.BufferAttribute(positions, 3).setUsage(THREE.DynamicDrawUsage));
  geometrie.setAttribute('color', new THREE.BufferAttribute(couleurs, 3));

  // Points ronds : petite texture dessinée en JS (dégradé radial blanc → transparent).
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
    size: mobile ? 0.085 : 0.072,
    sizeAttenuation: true,
    map: texture,
    vertexColors: true,
    transparent: true,
    opacity: 0.92,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
  });
  const points = new THREE.Points(geometrie, materiau);
  points.rotation.x = 0.18;
  scene.add(points);

  // ---- Couleurs du thème (--accent, --glacier), mises à jour quand le thème change ----
  const cA = new THREE.Color(), cG = new THREE.Color(), cTmp = new THREE.Color(), cV = new THREE.Color(0x8b80ff);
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
      cTmp.copy(cG).lerp(cA, melange[i]);
      if (violet[i] > 0) {
        cTmp.lerp(cV, violet[i]);
      }
      couleurs[i * 3] = cTmp.r;
      couleurs[i * 3 + 1] = cTmp.g;
      couleurs[i * 3 + 2] = cTmp.b;
    }
    geometrie.attributes.color.needsUpdate = true;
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
    // Écran étroit (portrait) : on recule la caméra pour que la forme tienne en largeur.
    zBase = camera.aspect < 1 ? 7.5 / Math.max(camera.aspect, 0.45) * 0.8 : 7.5;
    camera.position.z = zBase * facteurZoom(etat.morph);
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

  // ---- Morph piloté par le défilement ----
  const etat = { morph: 0, rot: 0 };
  let timeline = null;

  /** Segments [début, durée, forme cible] en fraction du défilement de .accueil (top top → bottom bottom). */
  function segments() {
    const accueil = document.querySelector('.accueil');
    if (!accueil) {
      return { liste: [], debut: 0, longueur: 0 };
    }
    const debut = accueil.getBoundingClientRect().top + window.scrollY;
    const longueur = accueil.offsetHeight - window.innerHeight;
    const liste = [];
    if (longueur <= 0) {
      return { liste, debut, longueur };
    }
    // Chaque forme est atteinte quand le centre de sa (première) section arrive au centre de l'écran ;
    // la transition commence quand la section de la forme précédente est elle-même centrée.
    // Ainsi même une section courte (chiffres clés) montre bien sa forme.
    const fraction = function (s) {
      const r = s.getBoundingClientRect();
      const y = r.top + window.scrollY + r.height / 2 - debut - window.innerHeight / 2;
      return Math.min(Math.max(y / longueur, 0), 1);
    };
    // Une ancre par forme (la première section qui la porte). Sans section « chemin » (visiteur connecté :
    // pas de bloc « Qui êtes-vous ? »), le chemin est placé à mi-chemin entre le hero et la forme suivante.
    const ancres = {};
    accueil.querySelectorAll('[data-forme]').forEach(function (s) {
      const k = FORMES[s.dataset.forme];
      if (k !== undefined && ancres[k] === undefined) {
        ancres[k] = fraction(s);
      }
    });
    if (ancres[1] === undefined) {
      const suivante = [2, 3, 4].find(function (k) { return ancres[k] !== undefined; });
      ancres[1] = suivante === undefined ? 0.1 : (ancres[0] || 0) + (ancres[suivante] - (ancres[0] || 0)) / 2;
    }
    let precedente = 0, posPrecedente = ancres[0] || 0;
    for (let k = 1; k <= DERNIERE_FORME; k++) {
      if (ancres[k] === undefined) {
        continue;
      }
      const fin = Math.max(ancres[k], posPrecedente + 0.01);
      liste.push([posPrecedente, Math.min(fin, 1) - posPrecedente, k, precedente]);
      precedente = k;
      posPrecedente = Math.min(fin, 0.99);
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
      // Légère rotation sur toute la page (fixe la durée totale à 1 = tout le défilement).
      timeline.fromTo(etat, { rot: 0 }, { rot: Math.PI * 0.75, duration: 1, ease: 'none', immediateRender: false }, 0);
      seg.liste.forEach(function (s) {
        timeline.fromTo(etat, { morph: s[3] }, { morph: s[2], duration: s[1], ease: 'power1.inOut', immediateRender: false }, s[0]);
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
        m = s[3] + (s[2] - s[3]) * ((t - s[0]) / s[1]);
      }
    });
    etat.morph = m;
    etat.rot = t * Math.PI * 0.75;
  }
  if (!(gsap && ScrollTrigger)) {
    window.addEventListener('scroll', calculManuel, { passive: true });
  }

  // ---- Interpolation entre deux formes (seulement quand morph change) ----
  let dernierMorph = -1;
  function interpoler() {
    const m = Math.min(Math.max(etat.morph, 0), DERNIERE_FORME);
    const i0 = Math.min(Math.floor(m), DERNIERE_FORME - 1);
    let f = m - i0;
    f = f * f * (3 - 2 * f);   // adoucissement (smoothstep)
    const a = formes[i0], b = formes[i0 + 1];
    for (let j = 0; j < positions.length; j++) {
      positions[j] = a[j] + (b[j] - a[j]) * f;
    }
    geometrie.attributes.position.needsUpdate = true;
    camera.position.z = zBase * facteurZoom(m);
    canvas.dataset.morph = m.toFixed(2);
  }

  // ---- Boucle de rendu : en pause si onglet caché, canvas invisible ou bouton pause ----
  let enPause = false, ongletVisible = !document.hidden, canvasVisible = true;
  let rotationRepos = 0, dernierTemps = 0, rafId = 0, rendreUneFois = true;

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
    if (!enPause) {
      rotationRepos += dt * 0.05;   // rotation au repos très lente
      change = true;
    }
    if (etat.morph !== dernierMorph) {
      dernierMorph = etat.morph;
      interpoler();
      change = true;
    }
    // Le N reste de face (léger balancement) ; la rotation du défilement ne commence qu'une fois le chemin formé.
    const k = Math.min(Math.max(etat.morph - 1, 0), 1);
    const rotY = Math.sin(rotationRepos * 3) * 0.28 * (1 - k) + (rotationRepos + etat.rot) * k;
    if (points.rotation.y !== rotY) {
      points.rotation.y = rotY;
      change = true;
    }
    if (change) {
      renderer.render(scene, camera);
    }
    // En pause et sans défilement, la boucle continue à vérifier le morph (coût négligeable).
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
    observateurTheme.disconnect();
    if (timeline && timeline.scrollTrigger) {
      timeline.scrollTrigger.kill();
    }
    sans3d('contexte-perdu');
  });

  // ---- Bouton pause (vrai <button>, utilisable au clavier) ----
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
      majPause();
      demanderRendu();
    });
  }

  canvas.dataset.points = String(N);
  majPause();
  redimensionner();
  construireDefilement();
  interpoler();
  renderer.render(scene, camera);
  canvas.classList.add('accueil-3d-pret');   // fondu d'apparition (CSS)
  lancer();
}

demarrer().catch(function () {
  sans3d('erreur');
});
