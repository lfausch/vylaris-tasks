<?php use VT\Core\Branding; $title = ''; ?>
<!DOCTYPE html>
<html lang="de"><head><?php include __DIR__ . '/../partials/head.php'; ?><meta http-equiv="refresh" content="20"></head>
<body class="min-h-screen bg-app"><div class="flex min-h-screen flex-col items-center justify-center px-4 text-center">
  <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-3xl text-primary-ink"><i class="bx bx-refresh"></i></span>
  <h1 class="mt-4 text-xl"><?= e(t('maintenance.title')) ?></h1>
  <p class="mt-2 max-w-md text-mute"><?= e(t('err.maintenance')) ?></p>
</div></body></html>
