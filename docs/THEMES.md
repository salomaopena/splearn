# Themes

> **Resumo em português.** Um tema é uma pasta `themes/<id>/` com um `theme.json` e CSS que muda as variáveis de cor e de letra de `public/assets/css/app.css`. Pode trazer o seu tipo de letra, o seu logótipo e o seu favicon. O administrador escolhe o tema em **Administração → Aparência**, e cada pessoa continua a poder alternar entre claro e escuro. Os temas pagos (`"edition": "pro"`) só ficam disponíveis com uma licença que inclua a sua `feature`, tal como os plugins pagos. Se a licença acabar, o site volta ao tema predefinido sem perder nada.

> ⚠️ The page **Admin → Appearance** and the paid themes arrive in stage 4 of the move to Laravel. Until then the theme is `default_theme` in `config/splearn.php` ([plano](ROADMAP.md#passagem-para-laravel)).

Contents: [How themes work](#how-themes-work) · [Manifest](#manifest) · [Design tokens](#design-tokens) · [Writing a theme](#writing-a-theme) · [Paid themes](#paid-themes)

## How themes work

- One theme is active for the whole site. Administrators choose it in **Admin → Appearance**; the choice is stored in the `settings` table.
- `config/splearn.php` → `default_theme` is used before any choice, and whenever the chosen theme cannot be used: missing, invalid, incompatible or without a licence. It must be a free theme.
- Every theme supports **both colour schemes**. Visitors switch light/dark themselves. The order is: their saved choice, then their system setting, then the theme's `default_scheme`.
- A theme only changes how things look. Layout, menus and accessibility stay in the core, so every theme keeps working on phones.

```
themes/
├─ theme.schema.json
├─ sp-cyber/            default: no CSS, the base tokens of app.css
├─ savana/              free: colours only
└─ escola-pro/          paid example (not in this repository): logo, font, light by default
   ├─ theme.json
   ├─ theme.css
   └─ assets/logo.svg, logo-dark.svg, favicon.svg
```

## Manifest

```json
{
  "$schema": "../theme.schema.json",
  "id": "savana",
  "name": { "pt": "Savana", "en": "Savanna" },
  "description": { "pt": "…", "en": "…" },
  "version": "1.0.0",
  "requires": { "core": "0.4.0" },
  "license": "AGPL-3.0-or-later",
  "author": "…",
  "edition": "community",
  "styles": ["theme.css"],
  "fonts": ["https://fonts.googleapis.com/css2?family=…&display=swap"],
  "logo": "assets/logo.svg",
  "logo_dark": "assets/logo-dark.svg",
  "favicon": "assets/favicon.svg",
  "theme_color": "#17120E",
  "default_scheme": "dark",
  "swatches": { "dark": ["#17120E", "#241D17", "#F5A524", "#E2553A"], "light": ["#FBF7F1", "#FFFFFF", "#9A5B00", "#B23A22"] }
}
```

| Field | Meaning |
|---|---|
| `id`, `name`, `version`, `requires.core`, `edition`, `feature` | Same rules as plugins ([PLUGINS.md](PLUGINS.md#manifest)). |
| `styles` | CSS files inside the theme, loaded after `app.css`. |
| `fonts` | Stylesheet URLs from `fonts.googleapis.com` or `fonts.bunny.net` (a privacy-friendly mirror). |
| `logo`, `logo_dark` | Replace the `<SP/>` text logo. `logo_dark` is used in the dark scheme. Inside an `<img>`, an SVG cannot use the page's fonts or colours: use fixed colours, and outline the text or use `textLength`. |
| `favicon`, `theme_color` | Browser tab icon, and the browser bar colour on phones. |
| `default_scheme` | `dark` or `light`. |
| `swatches` | Up to 6 colours per scheme, shown on the Appearance page. |

## Design tokens

A theme sets CSS variables. Use the same selectors as `app.css`, so that the theme always wins:

```css
[data-bs-theme="dark"]  { --bg: …; --primary: …; }
[data-bs-theme="light"] { --bg: …; --primary: …; }
:root { --font: "…", system-ui, sans-serif; --fs-body: 16px; }
```

| Token | Use |
|---|---|
| `--bg`, `--bg-alt`, `--surface` | page background, secondary background, cards and panels |
| `--line` | borders |
| `--ink`, `--muted` | text, secondary text |
| `--primary`, `--primary-rgb` | links, active tab, focus ring (the `-rgb` form is `R, G, B`, used for transparency) |
| `--accent`, `--accent-rgb` | second colour; with primary it makes `--grad` |
| `--on-accent` | text on top of primary/accent colours |
| `--hover`, `--glow` | hover background, shadow of highlighted buttons |
| `--ok`, `--warn`, `--danger` | states |
| `--font`, `--mono` | main font, monospace font |
| `--fs-body`, `--fw-body` | body size and weight (Rajdhani needs 17px/500; most fonts look right at 16px/400) |
| `--r` | corner radius |

Any other CSS is allowed, but keep it small: themes that restyle components break more easily when the core changes.

**Contrast.** Check text against its background in both schemes. Aim for at least 4.5:1 for normal text and 3:1 for large text and icons. A white label on a light colour fails this. That is why `savana` and `escola-pro` set the button text to `--on-accent`.

## Writing a theme

1. Copy `themes/savana` to `themes/my-theme` and change `id` and `name`.
2. Change the colours in `theme.css` and the `swatches` in `theme.json`.
3. Run `php artisan splearn:check`.
4. Choose it in **Admin → Appearance**. Test both schemes, on a phone and on a wide screen.

## Paid themes

A theme with `"edition": "pro"` and `"feature": "themes.white-label"` (or any other feature name) can be chosen only when the licence includes that feature. Licences work as described in [PLUGINS.md → Paid modules](PLUGINS.md#paid-modules).

- **White label** themes are a natural paid offer for schools. They bring the school's logo, colours and font, and remove the `<SP/>` brand from the interface. The example is `themes/escola-pro`.
- The **default theme stays free** and complete. Paying for a theme changes how the platform looks, never what students can do.
- When a licence expires, the site falls back to `default_theme`. The Appearance page tells the administrator why, and the paid theme comes back when the licence is renewed.
- Real paid themes live in a private repository under a commercial licence, like paid plugins. Third-party themes are mostly CSS and images, which are probably not a work based on the AGPL core, so their authors can likely choose their own licence. *Not legal advice: confirm with a lawyer before selling.*
