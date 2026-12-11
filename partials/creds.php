<?php
$label = token('nav.certs');
?>
<section id="certs"><div class="wrap">
  <?=eyebrow(token("certs.kicker"))?>
  <h2 class="title rv"><?=split_title(token('certs.title'), 2)?></h2>
  <p style="color:var(--mut);max-width:640px;margin-bottom:40px"><?=e(token('certs.lead'))?></p>
  <div class="certs"><?php foreach ($certs as $i => $c):
    $title = (string)($c['title'] ?? '');
    $org   = (string)($c['org'] ?? '');
    $date  = (string)($c['date'] ?? '');
    $url   = trim((string)($c['verify_url'] ?? '#'));
    $img   = $c['image'] ?? null;
    if ($url === '#') $url = '';
  ?>
    <article class="cert rv" data-rvd="<?= e(number_format(($i % 3) * 0.06, 2, '.', '')) ?>">
      <?php if ($img): ?>
      <button class="cert-thumb cert-thumb--img" type="button" style="cursor:pointer"
              data-cert-open
              data-cert-title="<?=e($title)?>"
              data-cert-org="<?=e($org)?>"
              data-cert-date="<?=e($date)?>"
              data-cert-url="<?=e($url)?>"
              aria-label="View <?=e($title)?> certificate">
        <img src="<?=e($img)?>" alt="<?=e($title)?> certificate" loading="lazy" style="object-fit:contain">
      </button>
      <?php else: ?>
      <div class="cert-thumb">
        <div style="height:100%;display:flex;align-items:center;justify-content:center;background:#1c1c1c;color:var(--mut)"><?=icon('award', 40)?></div>
      </div>
      <?php endif; ?>
      <div class="cert-body">
        <div class="cert-org"><?=e($org)?> · <?=e($date)?></div>
        <h3><?=e($title)?></h3>
        <?php if ($url): ?>
        <a class="cert-link" <?=ext($url)?>><?=e(token('certs.verify_btn'))?> <?=icon('arrow', 13)?></a>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?></div>
</div>
</section>
<div class="cert-modal" id="certModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="certModalTitle">
  <div class="cert-modal-ov" data-cert-close></div>
  <div class="cert-modal-box">
    <button class="cert-modal-x" type="button" data-cert-close aria-label="Close"><?=icon('plus', 16)?></button>
    <div class="cert-modal-preview" id="certModalPreview"></div>
    <div class="cert-modal-copy">
      <div class="cert-modal-meta"><span id="certModalOrg"></span><span id="certModalDate"></span></div>
      <h3 id="certModalTitle"></h3>
      <a class="btn" id="certModalLink" href="#" target="_blank" rel="noopener"><?=e(token('certs.verify_btn'))?> <?=icon('arrow', 14)?></a>
    </div>
  </div>
</div>
