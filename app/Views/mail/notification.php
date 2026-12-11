<?php $primary = valid_color(\VT\Core\Branding::get('brand_primary')); ?>
<h1 style="margin:0 0 10px;font-size:18px;"><?= e($title) ?></h1>
<?php if (!empty($body)): ?><p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;"><?= e($body) ?></p><?php endif; ?>
<p style="margin:0;"><a href="<?= e($link) ?>" style="display:inline-block;background:<?= e($primary) ?>;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 20px;border-radius:10px;"><?= e(t('mail.notification_button')) ?></a></p>
