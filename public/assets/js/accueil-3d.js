/**
 * Accueil (M5) : décor 3D derrière le contenu. Module ES (type="module", voir $scriptsPage dans index.php).
 * ---------------------------------------------------------------------------
 * Un seul nuage de points (THREE.Points) qui change de forme au fil du défilement :
 *   sphère (hero) → grille (chiffres clés) → anneau / cible (domaines, offres) → vague (étapes, fin).
 * Le défilement reste natif : GSAP ScrollTrigger (scrub) fait seulement varier etat.morph de 0 à 3.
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
const FORMES = { sphere: 0, grille: 1, anneau: 2, vague: 3 };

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

function formeSphere(n) {
  const p = new Float32Array(n * 3);
  const or = Math.PI * (3 - Math.sqrt(5));   // angle d'or (répartition de Fibonacci)
  const r = 2.1;
  for (let i = 0; i < n; i++) {
    const y = 1 - (i / Math.max(n - 1, 1)) * 2;
    const rayon = Math.sqrt(1 - y * y);
    const theta = or * i;
    p[i * 3] = Math.cos(theta) * rayon * r;
    p[i * 3 + 1] = y * r;
    p[i * 3 + 2] = Math.sin(theta) * rayon * r;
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

  const formes = [formeSphere(N), formeGrille(N), formeAnneau(N), formeVague(N)];
  const positions = new Float32Array(formes[0]);
  const couleurs = new Float32Array(N * 3);
  const melange = new Float32Array(N);   // part de --glacier (0) à --accent (1) de chaque point
  const rand = aleatoire(42);
  for (let i = 0; i < N; i++) {
    melange[i] = rand();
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
    size: mobile ? 0.075 : 0.06,
    sizeAttenuation: true,
    map: texture,
    vertexColors: true,
    transparent: true,
    opacity: 0.85,
    depthWrite: false,
    blending: THREE.AdditiveBlending,
  });
  const points = new THREE.Points(geometrie, materiau);
  points.rotation.x = 0.18;
  scene.add(points);

  // ---- Couleurs du thème (--accent, --glacier), mises à jour quand le thème change ----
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
      cTmp.copy(cG).lerp(cA, melange[i]);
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
    let precedente = 0, posPrecedente = 0;
    accueil.querySelectorAll('[data-forme]').forEach(function (s) {
      const k = FORMES[s.dataset.forme];
      if (k === undefined) {
        return;
      }
      if (k === 0) {
        posPrecedente = fraction(s);
        return;
      }
      if (k <= precedente) {
        return;
      }
      const fin = Math.max(fraction(s), posPrecedente + 0.01);
      liste.push([posPrecedente, Math.min(fin, 1) - posPrecedente, k, precedente]);
      precedente = k;
      posPrecedente = Math.min(fin, 0.99);
    });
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
    const m = Math.min(Math.max(etat.morph, 0), 3);
    const i0 = Math.min(Math.floor(m), 2);
    let f = m - i0;
    f = f * f * (3 - 2 * f);   // adoucissement (smoothstep)
    const a = formes[i0], b = formes[i0 + 1];
    for (let j = 0; j < positions.length; j++) {
      positions[j] = a[j] + (b[j] - a[j]) * f;
    }
    geometrie.attributes.position.needsUpdate = true;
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
    const rotY = rotationRepos + etat.rot;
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
