<?php use VT\Core\ApiDocs; $base = abs_url('api/v1'); ?>
<div class="mx-auto max-w-[980px] px-4 py-6 sm:px-8" x-data="{q:''}">
  <h1 class="text-2xl"><?= e(t('apidocs.title')) ?></h1>
  <p class="mt-1 text-mute"><?= e(t('apidocs.intro')) ?></p>
  <div class="card card-pad mt-5 space-y-4 text-sm">
    <div><div class="font-medium">Basis-URL</div><code class="mt-1 block break-all rounded-md bg-sunken p-2 font-mono text-xs"><?= e($base) ?></code></div>
    <div><div class="font-medium"><?= e(t('apidocs.auth')) ?></div><p class="mt-1 text-mute"><?= e(t('apidocs.auth_text')) ?></p></div>
    <div><div class="font-medium"><?= e(t('apidocs.format')) ?></div><p class="mt-1 text-mute"><?= e(t('apidocs.format_text')) ?></p></div>
    <div><div class="font-medium"><?= e(t('apidocs.limits')) ?></div><p class="mt-1 text-mute"><?= e(t('apidocs.limits_text')) ?></p></div>
    <div><div class="font-medium"><?= e(t('apidocs.example')) ?></div>
      <pre class="mt-1 overflow-x-auto rounded-md bg-sunken p-3 font-mono text-xs leading-relaxed">curl -H "Authorization: Bearer vt_IHR_SCHLUESSEL" \
     <?= e($base) ?>/tasks

curl -X POST -H "Authorization: Bearer vt_IHR_SCHLUESSEL" -H "Content-Type: application/json" \
     -d '{"title":"Angebot erstellen","priority":3,"due_date":"2027-01-15"}' \
     <?= e($base) ?>/projects/12/tasks</pre></div>
  </div>
  <div class="relative mt-6"><i class="bx bx-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-mute"></i><input type="search" class="input !pl-9" x-model="q" placeholder="<?= e(t('apidocs.search')) ?>" aria-label="<?= e(t('apidocs.search')) ?>"></div>
  <?php foreach (ApiDocs::groups() as $g): ?>
    <section class="mt-6" x-data="{n:0}" x-show="$el.querySelectorAll('[data-row]:not([hidden])').length>0 || q===''">
      <h2 class="mb-2 text-base font-semibold"><?= e($g['title']) ?></h2>
      <div class="card divide-y divide-line overflow-hidden">
        <?php foreach ($g['items'] as $i):
            $mc = ['GET' => 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400', 'POST' => 'bg-blue-500/10 text-blue-700 dark:text-blue-400', 'PATCH' => 'bg-amber-500/10 text-amber-700 dark:text-amber-400', 'PUT' => 'bg-amber-500/10 text-amber-700 dark:text-amber-400', 'DELETE' => 'bg-red-500/10 text-red-700 dark:text-red-400'][$i['method']] ?? ''; ?>
          <div data-row class="px-3 py-2.5 text-sm" x-show="q==='' || <?= e(json_encode(mb_strtolower($i['method'] . ' ' . $i['path'] . ' ' . $i['desc']))) ?>.includes(q.toLowerCase())">
            <div class="flex flex-wrap items-center gap-2"><span class="badge w-16 justify-center font-mono <?= $mc ?>"><?= e($i['method']) ?></span><code class="font-mono text-[13px]">/api/v1<?= e($i['path']) ?></code></div>
            <div class="mt-1 text-mute"><?= e($i['desc']) ?></div>
            <?php if ($i['params'] !== ''): ?><div class="mt-0.5 text-xs text-mute"><span class="font-medium"><?= e(t('apidocs.params')) ?>:</span> <code class="font-mono"><?= e($i['params']) ?></code></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>
