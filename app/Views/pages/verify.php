<div class="card card-pad text-center">
  <?php if ($valid): ?>
    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-2xl text-primary-ink"><i class="bx bx-log-in-circle"></i></span>
    <h1 class="mt-3 text-lg"><?= e(t('verify.title')) ?></h1><p class="mt-1 text-mute"><?= e(t('verify.text')) ?></p>
    <form method="post" action="<?= e(url('auth/verify')) ?>" class="mt-5"><input type="hidden" name="_csrf" value="<?= e(\VT\Core\Auth::csrf()) ?>"><input type="hidden" name="token" value="<?= e($token) ?>">
      <button class="btn btn-primary w-full"><?= e(t('verify.confirm')) ?></button></form>
  <?php else: ?>
    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-500/10 text-2xl text-red-600"><i class="bx bx-error"></i></span>
    <h1 class="mt-3 text-lg"><?= e(t('verify.invalid_title')) ?></h1><p class="mt-1 text-mute"><?= e(t('verify.invalid_text')) ?></p>
    <a href="<?= e(url('login')) ?>" class="btn btn-primary mt-5"><?= e(t('verify.new_link')) ?></a>
  <?php endif; ?>
</div>
