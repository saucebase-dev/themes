---
name: saucebase-themes-development
description: Work on the Themes module (modules/themes) — the ThemePanel editor, theme JSON, CSS variable layers, shadow/radius/tracking scales, and saucebase:theme:apply. Use when changing theming, theme.css generation, or the panel in either stack.
---

# Themes Module

Paths are relative to `modules/themes/` unless they say otherwise. Commands run from the application root.

A developer-facing visual theming system for Saucebase. Lets the SaaS owner design a global app theme without writing CSS by hand.

**Core flow (local):** design in ThemePanel → **Set as default** → `resources/css/theme.css` and `resources/themes/default.json` are rewritten → commit both. The `saucebase:theme:apply {theme}` command does the same from a terminal or CI (then `npm run build`).

---

## Frontend layout

- `resources/js/lib/` — plain TypeScript (fields, theme vars, colour maths, the Tailwind palette). Theme logic goes here, not into a component, so the components stay thin. No UI-framework, Inertia, i18n or app imports (`@/`, `@js/`); `themeFields(trans)` takes the translator as an argument.
- `resources/js/components/` — the panel, picker and dialogs. Save/Command dialogs render inside the sheet so focus in them isn't treated as "outside".

---

## Features

- Seven built-in themes, each WCAG AA in light and dark: `default` (the Saucebase site theme), beetroot, coffee, lollipop, mango, sushi, tomato. `tests/Unit/BuiltInThemesContrastTest.php` checks the set and the contrast pairs (text 4.5:1, `ring` and `input` 3:1 on `background`), including what core's components render: `dark:bg-input/30` fills under placeholders, addons and invalid text, the destructive Alert and Button, and `/NN` text. Because `--input` is both the 3:1 border and the dark fill, it stays at its 3:1 minimum and the text on it lightens instead. A failing pair is fixed by moving lightness, not hue. On a light fill in dark mode, the `*-foreground` is the theme's own dark `background`
- Live visual editor (ThemePanel): colour pickers, fonts, shadow & radius sliders
- Light/dark: each theme defines both modes; per-field cross-mode sync (link toggle)
- Shadow, radius and tracking scales computed from single base vars (see below)
- Google Fonts loaded on demand
- Theme picker with circle-reveal transition (`@saucebase/core/lib/themeReveal`)
- Preview persists in `localStorage` key `sb-theme-theme` (this browser only)
- Footer: Delete (saved presets) · Reset · **Set as default** (`writable`) · Save menu (Save / Save as)
- Filament admin theme: a separate settings page (`AdminThemeSettings`), colours/font/radius for the admin panel via `ThemesPlugin`. A palette picker on top offers the shipped themes (`AdminThemeSettings::presets()`, read from `resources/themes/*.json`: each theme's light `primary`, and its `sidebar` as the base; the `default` theme is keyed `app-default`, since `default` is the no-colour option, labelled Neutral), or Custom, which shows the colour pickers. The palette isn't stored: picking one fills the colour settings, and `AdminTheme::presetFor()` reads it back from them. Every colour goes through `AdminTheme::generate()`, not Filament's `generatePalette()`: that one keeps only the hue, with a fixed vivid chroma and a light 600, so muted colours came out vivid and buttons pale. `generate()` uses Filament's Indigo shade curve with the chroma scaled to the colour's own, and reads lightness as `0.52` or `52%`.

---

## Intended Usage

| Where | What the panel can do |
|-------|-----------------------|
| Local | Everything: preview, save/delete presets, Set as default |
| Demo (`THEMES_ENABLED=true`) | Preview only; edits stay in the visitor's browser |
| Production (defaults) | Panel hidden; the app shows the committed `theme.css` |

Theme selection is **global** (one theme for all users). Per-user or per-tenant theming is out of scope.

---

## Architecture

### Admin Permission

`manage themes` covers the `AdminThemeSettings` page (`canAccess()`). `access admin panel` alone only opens the panel. `Database\Seeders\DatabaseSeeder` creates it, granted to nobody; the app's roles seeder decides who gets it, and `admin` passes every check. The frontend theme write routes, Set as default included, are gated by `themes.writable`, not by this permission.

### Data flow

```
ThemePanel "Set as default" (POST /themes/apply, `themes.writable`)
        ↓  ThemeService::applyToCss() + replaceDefault() (merges into default.json, so vars the editor doesn't manage stay)
resources/css/theme.css        ←  baked CSS vars (:root / .dark), what everyone sees
resources/themes/default.json  ←  the picker's "Default" entry, kept equal to theme.css
storage/app/themes/default.json.backup ← previous default; not listed; copy back to restore

ThemesServiceProvider  ←  discovers bundled + storage/app/themes/*.json, shares `themes` prop
        ↓  (items, fonts, canSave)
ThemePanel            ←  previews via inline CSS var overrides (applyThemeVars)
```

`saucebase:theme:apply {id}` calls the same `ThemeService::applyToCss()` (it does not touch `default.json`).

The panel writes font names quoted (a family left unchanged keeps its stored stack, so the default's
`"Outfit Fallback"` face survives) and both modes' shadow scales, and `default.json` and core's
`theme.css` ship in that same form, so applying the default over itself would change nothing. The
button is disabled then (default selected, no edits) and the route answers 422. `panel.test.ts`
fails if the shipped default stops matching what the panel writes.

### JSON theme structure

Three sections per theme:

```json
{
  "cssVars": {
    "theme": {
      /* Mode-agnostic / structural:
         font-sans, font-serif, font-mono, spacing, tracking-normal
         radius + computed scale: radius-sm … radius-4xl
         tracking scale: tracking-tighter … tracking-widest
         shadow geometry: shadow-blur, shadow-spread, shadow-offset-x, shadow-offset-y
         shadow strings (light): shadow-2xs … shadow-2xl  ← computed from light values */
    },
    "light": {
      /* ONLY: all color vars + shadow-color + shadow-opacity */
    },
    "dark": {
      /* ONLY: all color vars + shadow-color + shadow-opacity */
    }
  }
}
```

**Important — PHP merge:** `ThemesServiceProvider::parseThemeFile()` merges
`theme + light` → `Theme.light` and `theme + dark` → `Theme.dark` before sending to the
frontend. The frontend `Theme` object always has all vars in both `.light` and `.dark`.

### What belongs where

| Var | Section | Reason |
|-----|---------|--------|
| `font-*`, `spacing` | `theme` | Never mode-specific |
| `radius` + `radius-sm … radius-4xl` | `theme` | Structural; scale computed by JS and stored |
| `tracking-normal` + `tracking-tighter … tracking-widest` | `theme` | Structural; scale computed by JS |
| `shadow-blur/spread/offset-x/offset-y` | `theme` | Structural — same in light/dark |
| `shadow-2xs … shadow-2xl` | `theme` | Computed from light shadow vars; stored for CLI bake |
| `shadow-opacity` | `light` + `dark` | Legitimately varies (dark needs higher opacity) |
| `shadow-color` | `light` + `dark` | Always different per mode |
| All color vars | `light` + `dark` | Mode-specific appearance |
| `letter-spacing` | ❌ nowhere | Dead var — use `tracking-normal` |

### CSS variable layers

```
theme.css :root          ← baked defaults (light mode + mode-agnostic)
theme.css .dark          ← baked dark overrides (ONLY colors + shadow-color + shadow-opacity)
theme.css @theme inline  ← Tailwind mappings + radius scale
    ↓ overridden by
documentElement inline styles  ← set by applyThemeVars() when a theme is active
```

---

## Key Files

| File | Role |
|------|------|
| `resources/themes/*.json` | Shipped themes; `default.json` mirrors theme.css |
| `storage/app/themes/*.json` | Saved presets (editable, deletable) |
| `resources/css/theme.css` | (app, not module) baked CSS output |
| `src/Services/ThemeService.php` | Discovery, parsing, `applyToCss()`, `replaceDefault()` |
| `src/Console/Commands/ApplyThemeCommand.php` | CLI wrapper around `applyToCss()` |
| `src/Http/Controllers/ThemesController.php` | store / update / destroy presets, apply |
| `src/Http/Requests/ApplyThemeRequest.php` | `cssVars` rules: size caps, keys `[a-z0-9-]`, values without `;{}\`, `/*` `*/`, `url(`, `image-set(` (they end up in theme.css); `SaveThemeRequest` extends it |
| `src/Http/Middleware/EnsureThemesWritable.php` | 404 on every write (presets and Set as default) unless `themes.enabled` and `themes.writable` are both on |
| `src/Providers/ThemesServiceProvider.php` | Shares the `themes` Inertia prop |
| `src/Filament/…`, `src/Admin/AdminTheme.php`, `src/Settings/AdminThemeSettings.php` | Filament admin theme |
| `resources/js/lib/fields.ts` | `themeFields()`: every editable field with type, vars, constraints |
| `resources/js/lib/theme.ts` | `applyThemeVars`, scale computations, font loading, `readCssVar`, `swatchRadiusSm` |
| `resources/js/lib/panel.ts` | `themeToJson` (panel state → payload, incl. the other mode's cached edits and both modes' shadow scales), `isPerMode`, `modeEdits`, mode sync helpers |
| `resources/js/lib/color.ts` | Colour conversions, `colorToHsv`, `contrastingIconColor`, `swatchBackground` |
| `resources/js/lib/tailwind.ts` | Tailwind palette for the colour picker, `filterPalette` |
| `resources/js/components/ThemePanel` | The editor; reads the page and sends every theme request (save, Save as, delete, Set as default). No stories: E2E covers it |
| `resources/js/components/ThemePicker` | Theme switcher |
| `resources/js/components/DialogSave` | Save as dialog (same layout as the app confirm dialog): takes `saving`, emits `save` with the name; ThemePanel posts `themes.store` and closes it |
| `resources/js/{vue,react}/components/*.stories.{ts,tsx}` | Stories for the pickers, inputs and dialogs; they take props only, so they need no page |

---

## Shadow System

Shadows are defined by **6 component vars** and computed into **8 shadow scale strings**.

**Component vars (stored in JSON):**
- `--shadow-color` — base color (per-mode, in light/dark)
- `--shadow-opacity` — opacity multiplier (per-mode, in light/dark; `perMode: true` in `themeFields()` — loaded, cached and restored per mode like colours)
- `--shadow-blur` — blur radius in px (mode-agnostic, in theme section)
- `--shadow-spread` — spread in px (mode-agnostic)
- `--shadow-offset-x` — x offset in px (mode-agnostic)
- `--shadow-offset-y` — y offset in px (mode-agnostic)

**Computed strings:** `--shadow-2xs` through `--shadow-2xl` — stored per mode in the JSON (light scale in `theme`, dark scale in `dark`, so `theme.css` bakes both `:root` and `.dark`) and recomputed by JS on every theme load / mode switch.

`computeShadows()` in `lib/theme.ts` generates all 8 strings using `color-mix(in srgb, <color> X%, transparent)`. Called in:
1. `applyThemeVars()` — on every theme load / mode switch
2. ThemePanel — on every shadow field edit (live preview)

---

## Radius Scale

Single source: `--radius` (stored in `theme` section of JSON).

`computeRadiusScale()` in `lib/theme.ts` returns 7 `calc()` strings:

```
--radius-sm:  calc(--radius - 4px)
--radius-md:  calc(--radius - 2px)
--radius-lg:  --radius  (no offset)
--radius-xl:  calc(--radius + 4px)
--radius-2xl: calc(--radius + 8px)
--radius-3xl: calc(--radius + 16px)
--radius-4xl: calc(--radius + 24px)
```

Computed scale is stored in the JSON `theme` section (for CLI bake) and applied as inline styles by `applyThemeVars()`.

---

## Tracking Scale

Single source: `--tracking-normal` (stored in `theme` section).

`computeTrackingScale()` in `lib/theme.ts` returns 6 em-offset strings:

```
--tracking-tighter: base - 0.050em
--tracking-tight:   base - 0.025em
--tracking-normal:  base + 0.000em
--tracking-wide:    base + 0.025em
--tracking-wider:   base + 0.050em
--tracking-widest:  base + 0.100em
```

---

## Field System (`fields.ts`)

All editable theme properties come from `themeFields()`. Each field has:
- `key` — matches JSON var name (without `--`)
- `type` — `color` | `unit` | `font`
- `vars` — CSS var names to write (always `--` prefixed)
- `group` — UI group (Brand, Surfaces, Typography, Shape, Shadow, Sidebar, Chart)
- `perMode` — `true` on `shadow-opacity` → `themeToJson()` writes it to `light`/`dark`, not `theme`

**Type behaviour in `themeToJson()` (`lib/panel.ts`):**
- `color` → written to `light` + `dark`
- `unit` (default) → written to `theme` section, mode-agnostic
- `unit` with `perMode: true` → written to `light` + `dark` (like color)
- `font` → written to `theme` section; triggers Google Fonts load + class injection

`MANAGED_VARS_SET` (derived from `themeFields()`) is the allowlist — `applyThemeVars()` ignores any vars not in this set, including pre-computed shadow strings.

---

## Per-Field Mode Sync

`fieldSynced: Record<string, boolean>` (keyed by `field.key`) tracks which fields are linked across light/dark modes. Clicking the lock/link icon button on a field row toggles its sync state.

When a synced field is edited in one mode, the value is mirrored to `modeSyncCache` and applied when switching modes. On mode switch, the watcher restores all synced field values from the cache.

---

## Config

```env
THEMES_ENABLED=   # show the ThemePanel — default: on in local only
THEMES_WRITABLE=  # allow save/update/delete of presets and Set as default — default: on in local only
```

Owners may opt in outside local (e.g. a demo shows the panel with writes off). With `enabled` or `writable` off the write routes return 404 and the panel hides Save and Set as default (`themes.canSave`). The write routes are `themes.store`, `themes.update`, `themes.destroy` and `themes.apply` (Set as default, which rewrites `theme.css`, a source file: keep `writable` off in production). The E2E suite turns `enabled` and `writable` on per test with `laravel.config()`. All are throttled (30/min) and `cssVars` is capped (100 keys per section, 255 chars per value).

---

## Commands

```bash
# Set a theme as default from the terminal (the panel's Set as default does this locally)
php artisan saucebase:theme:apply {theme-id}
npm run build   # or keep `npm run dev` running
```

---

## Testing

```bash
php -d memory_limit=2048M artisan test --compact modules/themes/tests/   # PHP
npm run test:unit                                                        # lib/ (Vitest)
npx playwright test --project="@themes*"                                 # E2E
```

- `tests/Feature/ThemesApplyTest.php`: Set as default (`themes.writable`, theme.css + default.json + backup)
- `tests/Feature/ThemesAccessTest.php`: `enabled`/`writable` flags, throttling, payload caps
- `tests/Feature/ThemesControllerTest.php`, `ThemesConfigTest.php`: preset CRUD, shared props
- `tests/Unit/BuiltInThemesContrastTest.php`: the seven built-in themes, WCAG AA pairs in light and dark (no app needed)
- `tests/Feature/ApplyThemeCommandTest.php`: CSS patching via the command
- `tests/Feature/AdminTheme*Test.php`: Filament admin theme
- `resources/js/lib/*.test.ts`: colour maths, fields, theme vars, panel payload, Tailwind palette

Feature tests use `Modules\Themes\Tests\Support\IsolatesUserThemes`, which points storage at a temporary directory per test: an app's own `storage/app/themes/*.json` (a template ships a `default.json`) must neither change what a test sees nor be overwritten by it. A new feature test that reads or writes user themes uses it too.

Tests that post to the write routes disable `PreventRequestForgery` (`allowWrites()` in `ThemesApplyTest`), so the CSRF check stays out of what they test.
