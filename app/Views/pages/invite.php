<div class="card card-pad">
  <?php if ($inv): ?>
    <h1 class="text-lg"><?= e(t('invite.title')) ?></h1><p class="mt-1 text-mute"><?= e(t('invite.text', ['email' => $inv['email']])) ?></p>
    <?php if ($error): ?><div class="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-600"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('invite/' . $token)) ?>" class="mt-4 space-y-4"><input type="hidden" name="_csrf" value="<?= e(\VT\Core\Auth::csrf()) ?>">
      <div><label class="label" for="name"><?= e(t('invite.name')) ?></label><input class="input" id="name" name="name" required minlength="2" maxlength="120" autofocus autocomplete="name"></div>
      <button class="btn btn-primary w-full"><?= e(t('invite.accept')) ?></button></form>
  <?php else: ?>
    <div class="text-center"><span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-500/10 text-2xl text-red-600"><i class="bx bx-error"></i></span>
    <h1 class="mt-3 text-lg"><?= e(t('invite.invalid_title')) ?></h1><p class="mt-1 text-mute"><?= e(t('err.invite_invalid')) ?></p></div>
  <?php endif; ?>
</div>
