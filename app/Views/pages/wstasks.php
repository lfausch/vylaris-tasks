<div class="mx-auto flex h-full max-w-[1400px] flex-col px-4 py-6 sm:px-8" x-data="taskViews({scope:'workspace', id: <?= (int)$wid ?>, wid: <?= (int)$wid ?>})">
  <div class="mb-4 flex items-center gap-2"><a href="<?= e(url('w/' . $wid)) ?>" class="btn btn-ghost btn-icon" aria-label="<?= e(t('js.back')) ?>"><i class="bx bx-arrow-back"></i></a><h1 class="text-2xl"><?= e($title) ?></h1></div>
  <div class="min-h-0 flex-1 overflow-y-auto"><?php include __DIR__ . '/../partials/task_views.php'; ?></div>
</div>
