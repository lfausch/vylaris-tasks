<?php $primary = valid_color(\VT\Core\Branding::get('brand_primary')); ?>
<h1 style="margin:0 0 10px;font-size:20px;"><?= e(t('mail.login_title', ['app' => $app])) ?></h1>
<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;"><?= e(t('mail.login_text', ['minutes' => $minutes])) ?></p>
<p style="margin:0 0 22px;"><a href="<?= e($link) ?>" style="display:inline-block;background:<?= e($primary) ?>;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:10px;"><?= e(t('mail.login_button')) ?></a></p>
<p style="margin:0 0 6px;font-size:12px;color:#7b8498;"><?= e(t('mail.link_fallback')) ?></p>
<p style="margin:0 0 18px;font-size:12px;word-break:break-all;"><a href="<?= e($link) ?>" style="color:<?= e($primary) ?>;"><?= e($link) ?></a></p>
<p style="margin:0;font-size:12px;color:#7b8498;"><?= e(t('mail.login_ignore')) ?></p>
