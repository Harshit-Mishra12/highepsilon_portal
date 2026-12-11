# Mobile — Design system and UX rules

Updated 9 December 2026. Code: `mobile/src/theme.ts` (tokens) and `mobile/src/ui.tsx` (components). New screens must use these; do not hand-roll colours, font sizes or buttons. Update this file in the same change as any design change.

## 1. Principles

1. **Calm and trustworthy.** A legal tool: deep navy and a restrained brass accent on warm paper. No decoration without a job.
2. **One primary action per screen.** Primary button (navy, filled) once; everything else secondary, ghost or a list row.
3. **Lists over button stacks.** Navigation is a grouped list of rows with an icon, title, optional subtitle and chevron, never a column of identical buttons.
4. **Status is colour plus words.** A `Badge` always carries the status text; colour is never the only signal.
5. **Destructive actions look destructive** (red outline) and ask for a reason or confirmation before they act.
6. **Every state is designed:** loading, empty (`EmptyState`), error (`Notice error`), success, offline.
7. **Thumb-friendly.** Minimum touch target 48 dp; primary actions inside the lower two thirds; forms scroll above the keyboard.

## 2. Tokens

| Group | Values |
| --- | --- |
| Brand | ink `#0f1d2e` (text, primary), inkSoft `#1d3350` (pressed), brass `#9a7434` (accent) |
| Surfaces | paper `#f4f2ed` (app background), surface `#fff` (cards, inputs), line `#e3ded2` |
| Text | text `#0f1d2e`, muted `#566273` (4.5:1+), faint `#8791a0` (placeholders only) |
| Status | success `#1e6b46`, warning `#8a5a00`, error `#a4262c`, info `#1d4f91`, each with a tinted background |
| Spacing | 4-point scale: 4, 8, 12, 16, 24, 32 |
| Radius | 8, 12, 16, pill |
| Type | display 28, title 22, heading 17, body 15, small 13, caption 12 (uppercase labels) — system font, scales with the user's font size |

## 3. Components (`ui.tsx`)

`Screen` (safe areas, keyboard, pull-to-refresh) · `H1` · `Section` · `GroupLabel` · `Card` (optionally pressable) · `CardTitle` · `Meta` · `Line` (icon + fact) · `FormCard` (heading + form) · `Detail` (label/value for receipts) · `Notice` (info, success, warning, error) · `Button` (primary, secondary, ghost, danger; icon, busy, disabled) · `Link` · `Field` (label, hint, error, focus ring, show/hide password) · `Chips` (single or multi-select, checkmark when selected) · `Badge` + `toneFor(status)` · `Avatar` · `StatTile` · `Row` + `Group` · `EmptyState` · `Loading` · `Pager`.

## 4. Navigation

- **Bottom tabs, five at most.** Lawyer: Home, Practice, Consults, Messages, Account. Client: Home, Find lawyer, Bookings, Messages, Account. Everything else (Files, Earnings, Shared with me, billing, settings) is one tap from Account or Home.
- **Tab roots** show a large title and own the status-bar inset; **stack screens** use the native header and never repeat its title (`H1` hides itself when it equals the header title; titles live in `SCREEN_TITLES`).
- Sign-in is a branded full-bleed screen without a header.

## 5. Accessibility

Roles and labels on buttons, links, headers and alerts; selected and disabled states announced; contrast AA; touch targets 48 dp; text uses scalable font sizes (check with the largest system font before release); no information by colour alone.

## 6. Still to do (design debt)

- ~~Convert the older screens~~ Done 9 Dec 2026: every screen now uses the component set, including DraftEdit, DraftSign, Scanner, Profile, Security, AccountSettings and ForgotPassword. Only the GPS stamp overlay in Scanner keeps its own styling on purpose (it is burned into the photo).
- Dark theme (tokens are centralised, so this is a token swap plus a review).
- Skeleton loading instead of a spinner on slow lists; haptics on primary actions.
- Brand assets: real logo, app icon, splash (owner input; the current mark is a placeholder icon).
- Text scaling and small phone, tested 9 Dec 2026 on the emulator at 360 × 640 dp with system font 1.3× (Home, Practice, Cases, Messages, chat composer, Account) and 2.0× (Home, Account). Fixed: tab labels clipped (now capped at 1.1× and one line), practice name truncated, Account name/email truncated, avatar initials overflowing their circle (no scaling), stat values breaking mid-word (single line, shrink to fit). Known at 2.0×: short stat captions such as "Professional review" still break inside a word on a 360 dp screen. Not tested: sign-in screen at these sizes, every other screen, iOS Dynamic Type.
- Screen reader: not run (no TalkBack here). Checked the Android accessibility tree on Home, Practice, Account, Credentials and the chat screen instead: every on-screen tappable element has a label and is at least 48 dp; tab buttons are announced as the tab name. Real TalkBack/VoiceOver on a physical device is still to do (focus order, announcements of status changes, reading of badges).
- Hindi and other language strings (MOB-LANG) need layout checks for longer text.
