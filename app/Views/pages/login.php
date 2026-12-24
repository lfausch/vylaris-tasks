<div class="card card-pad">
  <?php if ($sent): ?>
    <div class="text-center"><span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-2xl text-primary-ink"><i class="bx bx-envelope"></i></span>
    <h1 class="mt-3 text-lg"><?= e(t('login.sent_title')) ?></h1><p class="mt-2 text-mute"><?= e(t('login.sent_text', ['email' => $email])) ?></p>
    <a href="<?= e(url('login')) ?>" class="btn btn-ghost mt-4"><?= e(t('login.again')) ?></a></div>
  <?php else: ?>
    <h1 class="text-lg"><?= e(t('login.title')) ?></h1><p class="mt-1 text-mute"><?= e(t('login.text')) ?></p>
    <?php if ($error): ?><div class="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-600"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('login')) ?>" class="mt-4 space-y-4">
      <input type="hidden" name="_csrf" value="<?= e(\VT\Core\Auth::csrf()) ?>">
      <div><label class="label" for="email"><?= e(t('login.email')) ?></label>
        <input class="input" id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="email" placeholder="name@firma.ch"></div>
      <button class="btn btn-primary w-full"><i class="bx bx-link"></i><?= e(t('login.submit')) ?></button>
    </form>
    <p class="mt-4 text-center text-xs text-mute"><?= e(t('login.invite_only')) ?></p>
  <?php endif; ?>
</div>
