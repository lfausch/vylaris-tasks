<?php
use VT\Core\Branding;
$primary = valid_color(Branding::get('brand_primary'));
$logo = Branding::fileUrl('brand_logo');
$footer = Branding::get('brand_mail_footer') ?: Branding::get('brand_footer');
$sender = Branding::get('brand_mail_sender') ?: Branding::name();
?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($subject) ?></title></head>
<body style="margin:0;background:#f4f5f9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f5f9;padding:32px 12px;"><tr><td align="center">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;">
    <tr><td style="padding:0 4px 18px 4px;font-size:18px;font-weight:700;color:<?= e($primary) ?>;">
      <?php if ($logo): ?><img src="<?= e(abs_url(ltrim($logo, '/'))) ?>" alt="<?= e($sender) ?>" style="max-height:36px;max-width:200px;"><?php else: ?><?= e($sender) ?><?php endif; ?></td></tr>
    <tr><td style="background:#ffffff;border-radius:14px;padding:30px 28px;border:1px solid #e5e8f0;">
      <?= $content ?>
    </td></tr>
    <tr><td style="padding:16px 8px;font-size:12px;color:#7b8498;text-align:center;line-height:1.6;"><?= e($footer ?: $sender) ?></td></tr>
  </table>
</td></tr></table></body></html>
