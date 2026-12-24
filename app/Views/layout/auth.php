<?php use VT\Core\{Branding, Auth}; ?>
<!DOCTYPE html>
<html lang="de">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="min-h-screen bg-app">
<div class="flex min-h-screen flex-col items-center justify-center px-4 py-10">
  <div class="mb-6 flex flex-col items-center gap-3 text-center">
    <?php $logo = Branding::fileUrl('brand_login_logo') ?: Branding::fileUrl('brand_logo'); ?>
    <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e(Branding::name()) ?>" class="max-h-14 max-w-[220px] object-contain">
    <?php else: ?><span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-strong text-2xl text-white shadow-card"><i class="bx bx-check-double"></i></span><span class="text-lg font-semibold tracking-tight"><?= e(Branding::name()) ?></span><?php endif; ?>
  </div>
  <div class="w-full max-w-[400px]"><?= $content ?></div>
  <?php if (Branding::get('brand_footer') !== ''): ?><p class="mt-8 text-center text-xs text-mute"><?= e(Branding::get('brand_footer')) ?></p><?php endif; ?>
</div>
</body></html>
