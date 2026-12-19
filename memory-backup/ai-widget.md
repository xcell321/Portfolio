# AI chat pill - exact mikedev expanded state (2026-11-08)

## Trigger and geometry
- Reference widget is a fixed FAB: `right/bottom 32px`, `z 9999`, collapsed `56x56`.
- It expands to `240x56` on scroll (`window.scrollTo(0,500)` in probe), not on hover.
- At 1440x900 after scroll: wrapper `x1152 y661 w240 h56`; radius `28px`.
- Inner shadow `0 8px 32px rgba(0,0,0,.4)`; border `1px rgba(255,255,255,.1)`.
- Inline row: `left 20px`, `right 64px`, `gap 12px`, `h 22px`, `y 678`.
- Icon `16x16` at `x1172 y681`; input `x1200 y678 w191 h22`, `14px/22px`, no padding/margin/radius.
- Button `48x48` at `right 4px top 4px`; gradient `#d4fd73`; shadow `0 4px 20px rgb(acc/.3)`.

## Gotchas
- Global `input{width:100%;margin-top:8px;padding:12px;border-radius:10px}` breaks the pill.
- Override in `.ai-inline input`: `width:auto;margin:0;padding:0;border-radius:0;height:22px;line-height:22px`.
- Keep `flex:1` with intrinsic min-width so the input stays `191px` like the reference; do not re-add `min-width:0`.
- Global `input:focus{box-shadow:0 0 0 3px ...}` paints a green rectangle. Kill it with `.ai-inline input:focus{outline:none;border:0;box-shadow:none}`.
- Reference button hover changes shadow only, no scale.
- `.ai-inline` end transform is effectively centered; wrapper height must be `22px` for exact y alignment.

## Validation
- Local computed matches reference at 1440: wrapper `240x56`, input `191x22`, button `48x48`.
- Visual check: `reference-ai.png` vs `local-ai.png` (temp probe output).
- `node verify/motion.mjs check`: `58 passed, 0 failed`.

[[project-scrollytelling]] [[contact-clone]] [[project]]
