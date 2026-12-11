<?php use VT\Core\{Branding, Auth}; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= e(Branding::get('brand_primary')) ?>">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' . Branding::name() : Branding::name()) ?></title>
<?php if ($fav = Branding::fileUrl('brand_favicon')): ?><link rel="icon" href="<?= e($fav) ?>"><?php else: ?><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='<?= e(rawurlencode(Branding::get('brand_primary'))) ?>'/%3E%3Cpath d='m9 17 5 5 9-11' fill='none' stroke='white' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/boxicons/css/boxicons.min.css')) ?>">
<style><?= Branding::css() ?></style>
<script>
(function () {
  var pref = <?= json_encode(($pref = ($me['prefs']['theme'] ?? null)) ?: 'default') ?>;
  var brand = <?= json_encode(Branding::get('brand_theme')) ?>;
  var mode = pref === 'default' ? brand : pref;
  var dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.classList.toggle('dark', dark);
})();
</script>
