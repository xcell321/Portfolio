<?php
// About — intro, feature cards, skills, toolkit and a small terminal.
$tip   = (string)token('about.skills_tip');

// Normalise skill rows: [name, "a / b / c", description, highlighted word]
$skRows = [];
foreach ((array)token('skills', []) as $r) {
  if (!is_array($r) || !isset($r[0], $r[1])) continue;
  $skRows[] = [
    'name'  => (string)$r[0],
    'words' => array_values(array_filter(array_map('trim', explode('/', (string)$r[1])))),
    'desc'  => (string)($r[2] ?? ''),
    'tip'   => (string)($r[3] ?? ''),
  ];
}

// Hover-card payload: one entry per distinct tech word. The note is authored in tokens,
// the shots are derived from project tags — nothing about a project is duplicated here.
$skNotes = (array)token('tech_notes', []);
$skCardData = [];
foreach ($skRows as $r) {
  foreach ($r['words'] as $w) {
    $note  = (string)($skNotes[$w] ?? '');
    $shots = tech_usage($w, $projects);
    if ($note === '' && $shots === []) continue;
    $skCardData[$w] = [
      'note'  => $note,
      'shots' => array_map(static fn(array $s): array => ['t' => $s['title'], 'i' => $s['img'], 'u' => $s['url']], $shots),
    ];
  }
}

// Terminal content is built here so it always matches the tokens and the DB.
$projLines = [];
foreach ($projects as $i => $p) {
  $projLines[] = '  ' . sprintf('%02d', $i + 1) . '  ' . ($p['title'] ?? '') . '  (' . ($p['year'] ?? '') . ')';
}
$skillLines = array_map(fn($r) => '  ' . $r['name'] . ' — ' . implode(', ', $r['words']), $skRows);
$term = [
  'label'  => (string)token('about.term_label'),
  'prompt' => (string)token('about.term_prompt'),
  'intro'  => array_values((array)token('about.term_intro', [])),
  'cmds'   => array_values((array)token('about.term_cmds', [])),
  'out'    => [
    'help' => [
      'Available commands:',
      '  whoami     who I am',
      '  skills     what I work with',
      '  projects   things I have shipped',
      '  contact    how to reach me',
      '  status     current status',
      '  sudo       (just try it)',
      '  clear      clear the screen',
    ],
    'whoami' => [
      token('owner_name') . ' — ' . token('role'),
      'Based in ' . token('location') . '. I take products from the first sketch to the shipped release.',
    ],
    'skills' => array_merge(['What I work with:'], $skillLines),
    'projects' => array_merge(['Things I have shipped:'], $projLines),
    'contact' => [
      'email     ' . token('email'),
      'github    ' . token('social.github'),
      'linkedin  ' . token('social.linkedin'),
    ],
    'status' => [
      token('hero.badge'),
      'Based in ' . token('location') . ' · building personal projects.',
    ],
    'sudo' => ['nice try — permission denied.'],
  ],
];
$termJson = json_encode($term, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<section id="about"><div class="wrap">

  <div class="about-head rv">
    <div class="about-head-main">
      <?=eyebrow(token('about.kicker'))?>
      <h2 class="title"><?=split_title(token('about.title'), 3)?></h2>
      <p class="about-lead"><?=e(token('about.lead'))?></p>
    </div>
    <ul class="about-socials">
      <li><a <?=ext(token('social.github'))?>>GitHub<?=icon('arrow',14)?></a></li>
      <li><a <?=ext(token('social.linkedin'))?>>LinkedIn<?=icon('arrow',14)?></a></li>
      <li><a <?=ext(token('social.facebook'))?>>Facebook<?=icon('arrow',14)?></a></li>
    </ul>
  </div>

  <div class="cards3 about-cards">
    <div class="rv" data-rvd="0"><div class="card spot"><span class="spot-glow" aria-hidden="true"></span><span class="spot-ring" aria-hidden="true"></span><div class="spot-in"><div class="card-ic"><?=icon('layers',24)?></div><h3><?=e(token('about.card1_title'))?></h3><p><?=e(token('about.card1_desc'))?></p></div></div></div>
    <div class="rv" data-rvd="0.06"><div class="card spot"><span class="spot-glow" aria-hidden="true"></span><span class="spot-ring" aria-hidden="true"></span><div class="spot-in"><div class="card-ic"><?=icon('smartphone',24)?></div><h3><?=e(token('about.card2_title'))?></h3><p><?=e(token('about.card2_desc'))?></p></div></div></div>
    <div class="rv" data-rvd="0.12"><div class="card spot"><span class="spot-glow" aria-hidden="true"></span><span class="spot-ring" aria-hidden="true"></span><div class="spot-in"><div class="card-ic"><?=icon('palette',24)?></div><h3><?=e(token('about.card3_title'))?></h3><p><?=e(token('about.card3_desc'))?></p></div></div></div>
  </div>

  <div class="sk rv">
    <div class="sk-head">
      <div><p class="eyebrow"><?=e(token('about.skills_title'))?></p><p class="sk-note"><?=e(token('about.skills_note'))?></p></div>
      <p class="script sk-updated"><?=e(token('about.skills_updated'))?></p>
    </div>
    <div class="sk-rows">
      <?php foreach ($skRows as $i => $r): $words = $r['words']; ?>
      <div class="sk-row<?=$i === 0 ? ' open' : ''?>">
        <h3><button class="sk-head-btn" type="button" aria-expanded="<?=$i === 0 ? 'true' : 'false'?>">
          <span class="sk-label"><span class="mono acc"><?=sprintf('%02d', $i + 1)?></span><span class="sk-slash">/</span><?=e($r['name'])?></span>
          <span class="sk-sum" aria-hidden="true"><?=e(implode(' / ', $words))?></span>
          <span class="sk-meta"><span class="mono sk-count"><?=count($words)?></span><span class="sk-toggle" aria-hidden="true"><?=icon('plus',14)?></span></span>
        </button></h3>
        <div class="sk-body" role="region" aria-label="<?=e($r['name'])?> skills">
          <div class="sk-body-in">
            <?php if ($r['desc']): ?><p class="sk-desc"><?=e($r['desc'])?></p><?php endif; ?>
            <div class="sk-words">
              <?php foreach ($words as $wi => $w): ?>
                <?php if ($wi): ?><span class="sk-sep" aria-hidden="true">/</span><?php endif; ?>
                <button class="sk-word<?=($r['tip'] !== '' && $w === $r['tip']) ? ' has-tip' : ''?>" type="button" data-tech="<?=e($w)?>" aria-expanded="false"><?=e($w)?><?php if ($r['tip'] !== '' && $w === $r['tip']): ?><span class="sk-tip" aria-hidden="true"><svg viewBox="0 0 24 20" fill="none"><path d="M22 3C14 3 6 7 4 17m0 0-3-4m3 4 4-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><?=e($tip)?></span><?php endif; ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="sk-card" id="skCard" role="tooltip" aria-hidden="true">
      <div class="sk-card-body">
        <p class="sk-card-title"></p>
        <p class="sk-card-note"></p>
        <div class="sk-card-shots"></div>
        <p class="sk-card-foot"><?=e(token('about.skills_card_foot'))?></p>
      </div>
    </div>
    <script type="application/json" id="skCardData"><?=json_encode($skCardData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)?></script>
  </div>

  <div class="kit-grid">
    <div class="kit-card kit-tools rv">
      <div class="kit-head">
        <div><p class="eyebrow"><?=e(token('about.toolkit_title'))?></p><p class="kit-note"><?=e(token('about.toolkit_note'))?> <span class="dim"><?=e(token('about.toolkit_sub'))?></span></p></div>
        <button class="kit-tidy" type="button" onclick="tidyUp()" aria-hidden="true" tabindex="-1"><?=icon('rotate',14)?> <?=e(token('about.toolkit_tidy'))?></button>
      </div>
      <div class="kit-arena" id="toolkit">
        <ul class="kit-chips">
          <?php
          $slugs = ['Next.js'=>'nextdotjs','React'=>'react','TypeScript'=>'typescript','Node.js'=>'nodedotjs','Tailwind CSS'=>'tailwindcss','Laravel'=>'laravel','Flutter'=>'flutter','Firebase'=>'firebase','MySQL'=>'mysql','Python'=>'python','Vercel'=>'vercel','Figma'=>'figma'];
          foreach (token('toolkit', []) as $ti => $t):
            $slug = $slugs[$t] ?? '';
            $icon = 'assets/img/tools/' . $slug . '.svg';
            $hasIcon = $slug !== '' && is_file(__DIR__ . '/../' . $icon);
          ?>
          <li class="tool" style="--i:<?=$ti?>"><?php if ($hasIcon): ?><img src="<?=e($icon)?>" alt="" width="14" height="14" loading="lazy"> <?php endif; ?><?=e($t)?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>

    <div class="kit-card rv" data-rvd="0.06">
      <div class="term" id="term" data-term="<?=e($termJson)?>">
        <div class="term-head">
          <span class="term-dot"></span><span class="term-dot"></span><span class="term-dot"></span>
          <span class="mono term-label"><?=e(token('about.term_label'))?></span>
        </div>
        <div class="term-body" id="termBody"></div>
        <div class="term-bar">
          <?php foreach ((array)token('about.term_cmds', []) as $c): ?>
          <button class="term-btn mono" type="button" data-cmd="<?=e($c)?>"><?=e($c)?></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div></section>
