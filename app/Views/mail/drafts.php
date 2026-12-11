<?php
$primary = valid_color(\VT\Core\Branding::get('brand_primary'));
$n = (int)$total;
?>
<h1 style="margin:0 0 10px;font-size:20px;"><?= e($n === 1 ? t('mail.drafts_title_one') : t('mail.drafts_title_many', ['n' => $n])) ?></h1>
<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;"><?= e(t('mail.drafts_intro')) ?></p>
<?php foreach ($items as $d): ?>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 12px;border:1px solid #e5e8f0;border-radius:10px;border-left:4px solid <?= e($primary) ?>;">
  <tr><td style="padding:12px 14px;">
    <div style="font-size:15px;font-weight:600;line-height:1.4;"><?= e($d['title']) ?></div>
    <?php if ($d['description'] !== ''): ?><div style="margin-top:4px;font-size:13px;line-height:1.5;color:#475569;"><?= e($d['description']) ?></div><?php endif; ?>
    <div style="margin-top:8px;font-size:12px;line-height:1.7;color:#64748b;">
      <?= e(t('mail.drafts_prio')) ?>: <strong style="color:#0f172a;"><?= e($d['prio']) ?></strong>
      <?php if ($d['due']): ?> &nbsp;·&nbsp; <?= e(t('mail.drafts_due')) ?>: <strong style="color:#0f172a;"><?= e($d['due']) ?></strong><?php endif; ?><br>
      <?= e(t('mail.drafts_where')) ?>: <?= e($d['where'] ?: t('mail.drafts_unassigned')) ?><br>
      <?= e(t('mail.drafts_from', ['from' => $d['from']])) ?><?php if ($d['subject'] !== ''): ?> – «<?= e($d['subject']) ?>»<?php endif; ?>
    </div>
  </td></tr>
</table>
<?php endforeach; ?>
<?php if ($more > 0): ?><p style="margin:0 0 12px;font-size:13px;color:#64748b;"><?= e(t('mail.drafts_more', ['n' => $more])) ?></p><?php endif; ?>
<p style="margin:20px 0 18px;"><a href="<?= e($link) ?>" style="display:inline-block;background:<?= e($primary) ?>;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:10px;"><?= e(t('mail.drafts_button')) ?></a></p>
<p style="margin:0;font-size:12px;line-height:1.6;color:#7b8498;"><?= e(t('mail.drafts_foot')) ?></p>
