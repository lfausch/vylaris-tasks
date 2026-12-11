<div class="mx-auto flex h-full max-w-[1280px] flex-col px-4 py-6 sm:px-8" x-data="taskViews({scope:'mine'})">
  <div class="mb-4"><h1 class="text-2xl"><?= e(t('nav.my_tasks')) ?></h1><p class="text-mute"><?= e(t('js.my_tasks_sub')) ?></p></div>
  <div class="min-h-0 flex-1 overflow-y-auto"><?php include __DIR__ . '/../partials/task_views.php'; ?></div>
</div>
