# Toolkit card — mikedev-style drag + spring (2026-10-28)

Related: [[about-cards-design]] · [[project]] · [[decisions]]

## What changed
- `partials/about.php` toolkit card now uses `kit-tools` + per-chip `--i` for the stagger.
- `assets/css/style.css` `.kit-tools` matches the reference surface: `rgba(255,255,255,.025)`
  background, `rgba(255,255,255,.06)` border, `16px` radius, `24px` padding (`28px` >=640px).
- The dashed `.kit-arena` was removed. The list is absolute inside a `flex:1; min-height:13rem`
  arena, like the reference.
- Chips match the reference: `14px/20px`, `6px 12px`, `#181818`, `8px` gap, `1.08` drag scale,
  `-2px` hover lift, `20` drag z-index, entry stagger `0.02s * i` over `0.3s`.
- Drag is constrained to the arena with `0.15` elastic overshoot and a `stiffness 300 /
  damping 18` spring back. `Tidy up` clears `--tx/--ty` with a `0.35s` transition.

## Exact port from the reference page chunk (2026-11-03)
- Reference list, in order: Next.js, React, TypeScript, Node.js, Tailwind CSS, Laravel,
  Flutter, Firebase, MySQL, Python, Vercel, Figma.
- Chip: `inline-flex`, `gap 8px`, `rounded-full`, `border white/.08`, `bg #181818`,
  `padding 6px 12px`, `14px/20px`, `text-stone-300`; icon 14x14 from Simple Icons.
- Chip hover: `translateY(-2px)`, `border white/.20`, `text stone-100`. No shadow,
  no bounce keyframe, no accent border.
- Tidy up: `opacity 0` + `pointer-events:none` until the first drag, then `opacity 1`;
  button is `aria-hidden` and `tabindex -1` while hidden. Clicking it resets every chip
  and replays the 0.3s entry stagger (`0.02s * i`), exactly like the Framer remount.
- Drag: arena has `touch-action:pan-y`; each chip has `touch-action:none`. Constraints are
  the arena, elastic `0.15`, drag scale `1.08`, `z-index 20`, bounce `300/18`.
- Reference source uses Framer Motion `drag`/`dragConstraints`; this project keeps the
  vanilla pointer + spring port but now matches the same computed values.

## Gotcha
- Use individual CSS transform properties: `translate` for drag, `scale` for drag scale,
  `transform: translateY()` for hover lift. This lets the spring update translate every frame
  without the hover/scale transitions lagging it. Do not put drag offsets in `transform`.
- Do not bring back the old accent hover, `-3px` lift, `toolBounce`, or shadow: those were
  the visible differences from the reference.
- `html { scroll-behavior:smooth }` means headless tests must wait for
  `typeof tidyUp === 'function'` (the footer script arrives late while MySQL is down), then
  set `scroll-behavior:auto` before `scrollIntoView`/coordinates.
- CSS/JS are query-versioned in `partials/head.php` and `partials/footer.php`; bump both when
  changing them or returning visitors may keep the old asset.
