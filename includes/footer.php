</main>
<footer class="text-center text-muted py-3 border-top">
  <strong>NEXORA</strong> · Projet 10 · ENSA El Jadida · 2026
  <nav class="accueil-pied-liens" aria-label="Informations légales">
    <a href="<?= e(BASE_URL) ?>/mentions_legales.php#contact">Contact</a>
    <span aria-hidden="true">·</span>
    <a href="<?= e(BASE_URL) ?>/mentions_legales.php">Mentions légales</a>
  </nav>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/etudiant.js')) ?>" defer></script>
<?php
/*
 * Scripts propres à une page (facultatif), à définir AVANT le require du footer :
 *   $scriptsPage = [
 *       ['src' => 'https://cdn.jsdelivr.net/npm/...', 'module' => false],   // classique (defer)
 *       ['src' => asset('js/ma-page.js'), 'module' => true],                 // module ES (type="module")
 *   ];
 * Une simple chaîne vaut ['src' => chaîne, 'module' => false]. Ordre conservé.
 * Seuls 'self' et cdn.jsdelivr.net sont autorisés par la CSP (includes/securite.php).
 */
foreach ($scriptsPage ?? [] as $script):
    $src = is_array($script) ? (string)($script['src'] ?? '') : (string)$script;
    $module = is_array($script) && !empty($script['module']);
    if ($src === '') {
        continue;
    }
?>
<script src="<?= e($src) ?>"<?= $module ? ' type="module"' : ' defer' ?>></script>
<?php endforeach; ?>
</body>
</html>
