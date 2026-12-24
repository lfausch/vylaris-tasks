<div class="relative h-full p-3 sm:p-5" x-data="chatPanel({standalone:true, channel: <?= (int)($boot['channel'] ?? 0) ?>})">
  <h1 class="sr-only"><?= e(t('js.chat')) ?></h1>
  <?php $chatList = true; include __DIR__ . '/../partials/chat_panel.php'; ?>
</div>
