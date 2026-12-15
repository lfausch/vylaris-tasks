<?php $primary = valid_color(\VT\Core\Branding::get('brand_primary')); ?>
<h1 style="margin:0 0 14px;font-size:18px;"><?= e(t('mail.bundle_heading', ['n' => $total])) ?></h1>
<?php foreach ($items as $it): ?>
<div style="margin:0 0 12px;padding:0 0 12px;border-bottom:1px solid #e2e8f0;">
  <a href="<?= e($it['link']) ?>" style="color:#0f172a;font-weight:600;font-size:14px;text-decoration:none;"><?= e($it['title']) ?></a>
  <?php if ($it['body'] !== ''): ?><div style="margin-top:3px;font-size:13px;line-height:1.5;color:#475569;"><?= e($it['body']) ?></div><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($more > 0): ?><p style="margin:0 0 14px;font-size:13px;color:#64748b;"><?= e(t('mail.bundle_more', ['n' => $more])) ?></p><?php endif; ?>
<p style="margin:16px 0 0;"><a href="<?= e($link) ?>" style="display:inline-block;background:<?= e($primary) ?>;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 20px;border-radius:10px;"><?= e(t('mail.notification_button')) ?></a></p>
