<?php use VT\Core\Branding; $title = $status; ?>
<!DOCTYPE html>
<html lang="de"><head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="min-h-screen bg-app"><div class="flex min-h-screen flex-col items-center justify-center px-4 text-center">
  <div class="text-6xl font-semibold text-primary-ink"><?= (int)$status ?></div>
  <p class="mt-3 max-w-md text-mute"><?= e($message) ?></p>
  <a href="<?= e(url('')) ?>" class="btn btn-primary mt-6"><i class="bx bx-home"></i><?= e(t('nav.dashboard')) ?></a>
</div></body></html>
