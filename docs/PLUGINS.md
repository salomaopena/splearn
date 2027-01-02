# Plugins and paid modules

> **Resumo em português.** Um plugin é uma pasta em `plugins/<id>/` com um manifesto `plugin.json`. Pode acrescentar páginas, itens de menu, permissões, traduções e tabelas, e reagir a eventos do núcleo (`lesson.completed`, `user.registered`, …). O administrador liga e desliga os plugins em **Administração → Plugins** ou com `php tools/plugins.php`. Desligar nunca apaga dados.
>
> Os **módulos pagos** são plugins com `"edition": "pro"`. Só ficam ativos com uma licença assinada pelo mantenedor (assinatura Ed25519), verificada sem ligação à internet. O parceiro recebe uma **chave de licença** (uma linha que começa por `SP1.`), cola-a em **Administração → Plugins → Licença dos módulos pagos** e carrega em **Ativar licença**; a chave é verificada antes de ser gravada em `config/license.json`. Se a licença expirar, só os módulos pagos se desligam: o núcleo, os estudantes e os dados nunca são afetados.
>
> O **contrato** (manifesto, eventos, tabelas, licença) não depende do PHP. Uma versão futura em Python lê os mesmos ficheiros e a mesma base de dados (ver o fim deste documento).

> ⚠️ Plugins do not run in the Laravel version yet: they arrive in stage 4, and part of this page (PHP functions, commands, `tools/`) will change then. The code of the plugin system is in `legacy/` ([plano](ROADMAP.md#passagem-para-laravel)).

Contents: [Contract v1](#contract-v1) · [Writing a plugin](#writing-a-plugin) · [Paid modules](#paid-modules) · [Python services](#python-services)

---

## Contract v1

The contract is what a plugin may rely on. It is language-neutral: `plugins/plugin.schema.json` (JSON Schema) defines the manifest, and this page defines the events, the folders and the database rules. The PHP files in `includes/` are one implementation of it. Breaking changes need a new major core version (`config/app.php` → `version`).

### Folder

```
plugins/<id>/
├─ plugin.json          manifest (required)
├─ plugin.php           runs on every request while active: registers listeners, no output
├─ pages/<name>.php     pages, served at plugin.php?id=<id>&page=<name>
├─ lang/<code>.json     translations (flat JSON object); every key starts with "<id>."
├─ migrations/*.sql     tables; applied in name order when the plugin is turned on
└─ assets/              css, js, images: the only files the web server serves directly
```

`<id>`: 2–40 characters, lowercase letters, digits and `-`, starting with a letter. It must match the folder name.

### Manifest

```json
{
  "$schema": "../plugin.schema.json",
  "id": "glossary",
  "name": { "pt": "Glossário", "en": "Glossary" },
  "description": { "pt": "…", "en": "…" },
  "version": "1.0.0",
  "requires": { "core": "0.3.0" },
  "license": "AGPL-3.0-or-later",
  "edition": "community",
  "entry": { "php": "plugin.php" },
  "permissions": { "glossary.edit": ["teacher"] },
  "menus": {
    "tabs": [{ "id": "terms", "label": "glossary.tab", "icon": "bi-book", "page": "index", "after": "materials" }]
  },
  "events": ["menus"]
}
```

| Field | Meaning |
|---|---|
| `requires.core` | Lowest core version. The major version must be the same. |
| `edition` | `community` (free) or `pro` (needs a licence). |
| `feature` | `pro` only: the licence feature that turns the plugin on. |
| `entry` | Code per language: `php` today, `python` later. Optional. |
| `permissions` | New permission → roles that receive it. Administrators have every permission. |
| `menus` | Items for `drawer`, `tabs` and `sidebars.<section>`. Each needs `id`, `label` (translation key) and `page`. The item id becomes `<plugin id>.<id>`: use that as `active_tab` / `active_side`. Optional: `icon`, `after` (place after an existing item), `perm` (hide from users without it). |
| `events` | Informative list of the events the plugin listens to. |

### States

A plugin is **active** only if every step passes, in this order:

1. **invalid**: the manifest has errors (shown on the admin page and by `tools/check.php`).
2. **incompatible**: `requires.core` does not fit this core.
3. **disabled**: not turned on by an administrator (`plugins` table).
4. **needs_license**: a `pro` plugin whose feature the licence does not include.
5. **active**: its translations and entry code are loaded on every request.

### Events

Listeners receive one payload: a JSON-compatible array (strings, numbers, booleans, lists, maps). Payloads never contain objects, database handles or closures, so a different implementation can send the same data, for example as a webhook.

| Event | Type | Payload | When |
|---|---|---|---|
| `plugins.loaded` | action | `ids` | after every active plugin is loaded |
| `user.registered` | action | `user_id`, `role` | an account was created |
| `user.login` | action | `user_id` | a user signed in |
| `lesson.completed` | action | `user_id`, `course`, `lesson` | a lesson changed to completed (once, not on repeats) |
| `lesson.uncompleted` | action | `user_id`, `course`, `lesson` | a completed lesson was unmarked |
| `enrollment.requested` | action | `user_id`, `course`, `by` | a student asked to join a course with `"enrollment": "approval"` |
| `enrollment.created` | action | `user_id`, `course`, `by` | a student was enrolled (by themselves, or by the teacher `by`, also when approving) |
| `enrollment.removed` | action | `user_id`, `course`, `by` | an enrollment or request was removed (progress is kept) |
| `certificate.issued` | action | `user_id`, `course`, `code` | a student got the certificate of a completed course |
| `certificate.revoked` / `certificate.restored` | action | `user_id`, `course`, `by` | a teacher revoked or restored a certificate |
| `quiz.submitted` | action | `user_id`, `course`, `quiz`, `score`, `passed` | a student handed in a quiz attempt (graded automatically) |
| `search.results` | filter | list of results; extra: `q` (the query as typed), `user_id` | add results to the search page; each item has `group` (translation key of the heading), `icon`, `title`, `text`, `url` |
| `course.saved` | action | `course`, `user_id` | a course was saved in the editor (`courses/<slug>/course.json` changed) |
| `course.dates` | filter | `['starts', 'ends']` or null; extra: `course`, `user_id` | change a student's course dates (e.g. the dates of their cohort); used by the calendar and the risk alerts |
| `notification.created` | action | `user_id`, `type`, `text`, `lang`, `link` (absolute URL) | a notification was stored; `text` is already translated into the user's language (used to forward it to Telegram or WhatsApp) |
| `auth.login.providers` | render | `next` | below the sign-in form; print extra sign-in buttons (e.g. single sign-on) |
| `lesson.tabs` / `lesson.panes` | render | `course`, `lesson`, `user_id`, `mode` | add a tab and its pane under the video of a lesson (next to Notes) |
| `enroll.self` | filter | null → a translated refusal message, or null to allow; extra: `course`, `user_id` | stop a student from enrolling themselves (e.g. until they have paid) |
| `enroll.action` | filter | the HTML of the enrol button; extra: `course`, `mode`, `status`, `btn_class` | replace the enrol button (e.g. with "Buy") |
| `enroll.note` | filter | the note under the course title; extra: `course`, `mode` | add to the note shown before enrolling (e.g. the price) |
| `menus` | filter | the menus array → return it | before menus are drawn |
| `layout.head` | render | `title` | inside `<head>`; print tags (PHP only) |
| `layout.footer` | render | `title` | before `</body>`; print tags (PHP only) |

- **action**: only notifies. Return values are ignored.
- **filter**: must return the value, changed or not.
- **render**: specific to the server-rendered PHP layout. They are not part of the cross-language contract.

A listener that throws is logged and skipped: a broken plugin cannot break the request.

```php
hook_on('lesson.completed', function (array $e) {
    // $e = ['user_id' => 7, 'course' => 'programacao-web', 'lesson' => '3-3']
}, 10);                                  // lower priority runs first
```

Events of the bundled plugins, for other plugins to listen to:

| Event | Payload | Plugin |
|---|---|---|
| `discussion.asked` | `user_id`, `course`, `lesson`, `post_id`, `time` (second of the video) | discussion |
| `exercise.passed` | `user_id`, `course`, `exercise` (the first time a student passes it) | exercises |
| `ctf.solved` | `user_id`, `course`, `challenge`, `points` | ctf |
| `payment.paid` | `order`, `user_id`, `course`, `amount` (minor units), `currency`, `method` | payments |

New events are added as needed. Ask in an issue for one rather than editing core files from a plugin.

### Notifications

`notify($userId, $type, $params, $link)` stores a notification and sends the e-mail. Core types are short (`enrolled`, `certificate`, …) and translated as `notif.<type>`. A plugin uses a type with a dot, which is its own translation key, e.g. `notify($uid, 'payments.notif_paid', ['course' => $title], $link)` → `payments.notif_paid` in the plugin's `lang/*.json`. Plugin translations are used for every language, also when the e-mail goes out in a language other than the current page's.

### JavaScript

Pages load `assets/js/app.js`, which defines `window.SP`:

- `SP.player` (lesson pages, once the video is ready; also sent as the `sp:player` event on `document`): `video`, `course`, `lesson`, `time()`, `seek(seconds, play = true)`, `toast(html, ms)`.
- `SP.offline`: `list()`, `has(key)`, `save({key, url, title, course, urls})`, and the rest of the offline store described in [OFFLINE.md](OFFLINE.md).

```js
document.addEventListener('sp:player', (e) => {
  const player = e.detail;            // = window.SP.player
  player.toast('Minute ' + Math.floor(player.time() / 60));
});
```

### Database rules

- Tables are named after the plugin: `<id with - replaced by _>_<name>` (e.g. `glossary_terms`).
- A plugin **never** alters or drops core tables. It may reference them with foreign keys (`users.id`, with `ON DELETE CASCADE` or `SET NULL`).
- Migrations are additive and never edited after release. Each one is recorded in `migrations` as `<id>/<file>`.
- Turning a plugin off keeps its tables and data. Removal is a manual decision of the administrator.
- New migrations in an updated plugin are applied by `php database/install.php` or by turning the plugin off and on.

### Security rules

The same rules as the core ([CONTRIBUTING.md](../CONTRIBUTING.md)): prepared statements, `e()` for output, CSRF on every change, and a `'permission'` in `render_page()` on every page. Plugin pages are reached only through `plugin.php`, which accepts only active plugins and checks the page name. The rest of the plugin folder is blocked by `plugins/.htaccess`.

---

## Writing a plugin

1. Copy `plugins/glossary` to `plugins/my-plugin` and change `id` in `plugin.json`.
2. Rename the translation keys to start with `my-plugin.`.
3. Write pages in `pages/`. Each one calls `render_page([...])` like the core pages. Use `plugin_url('my-plugin', 'page')` for links and `plugin_asset('my-plugin', 'x.css')` for styles.
4. Run `php tools/check.php`.
5. Turn it on: `php tools/plugins.php enable my-plugin`, or use the admin Plugins page.

Examples in this repository:

Free plugins are in this repository; the paid ones are delivered separately to customers. All but the glossary come **off**: an administrator turns them on in **Admin → Plugins**. Each has a `README.md`.

| Plugin | Edition | What it does |
|---|---|---|
| `glossary` | free | a tab, a page, a table, a teacher permission and the `menus` filter (term count on the tab): the smallest example |
| `discussion` | free | questions and answers linked to a minute of the video (`lesson.tabs`, `SP.player`); the teacher marks the best answer |
| `cohorts` | free | cohorts with their own dates, mentors and an iCal calendar (`course.dates`) |
| `messaging` | free | notifications by Telegram and WhatsApp (`notification.created`); tokens in `config/messaging.local.php` |
| `exercises` | free | HTML/CSS, JavaScript and Python exercises run in the browser and checked with the teacher's tests; exam mode that blocks pasting and shows the teacher signals (practice, not graded) |
| `ctf` | free | cybersecurity challenges with flags (stored as HMAC), hints that cost points and a scoreboard |
| `institution-reports` | paid, `reports.institution` | institution overview, module funnel (per cohort), quiz question analysis (difficulty, discrimination, common wrong answer), students per course; CSV |
| `sso` | paid, `auth.sso` | sign-in with OpenID Connect (Google, Microsoft, Keycloak…); SAML and LDAP through an OIDC broker such as Keycloak |
| `payments` | paid, `payments` | paid courses: bank transfer with proof upload, or Stripe Checkout (`enroll.*` filters, `payment.paid`) |
| `sis` | paid, `sis.api` | REST API with keys for academic systems (users, enrolments, grades, certificates) and signed webhooks |

Plugin secrets live in `.env` (read them with `env('SP_…')`, and add the key to `.env.example`) or in `config/*.local.php` files. Both are in `.gitignore`. Items in `menus.tabs` appear in the course group of the hamburger menu (and in the bar under the top bar while they are open, or always when the person has 6 pages or fewer), and items in `menus.drawer` in the general or management group.

---

## Paid modules

### What is never paid

Everything a **student** needs to learn stays free in the community edition:

- watching lessons, captions, progress, notes;
- offline use and accessibility;
- certificates and the forum;
- exporting their own data.

A school must never have to pay so that a student can study. This is a public promise: it is what lets the community trust and contribute to the project.

### What can be paid

Features that institutions need and that cost real work to maintain:

- institutional reports and exports for registrars;
- single sign-on with school systems (LDAP, SAML, Google Workspace);
- integration with payment, invoicing and academic systems;
- multi-school management;
- white-label branding (paid themes, see [THEMES.md](THEMES.md#paid-themes));
- priority support and managed hosting.

### How a licence works

1. **Once**, the maintainer creates a key pair **outside** the project folder:
   `php tools/license.php keygen <private folder>`.
   - The public key goes into `config/license.php` (`public_key`), so it ships with the code.
   - The private key stays with the maintainer and must be backed up: losing it means re-issuing every licence.
2. **Per customer**, the maintainer signs a licence:
   ```bash
   php tools/license.php issue --key <file.secret.key> --licensee "Escola X" \
       --features reports.institution --domains escola.ao --expires 2027-12-31 --out license.json
   ```
   Besides the file, the command prints the **licence key**: the same signed licence in one line, `SP1.<payload>.<signature>` (base64url), easy to send by e-mail.
3. The partner pastes the key in **Admin → Plugins → Paid modules licence** and presses **Activate licence**. The server checks the signature, the domain and the expiry date **before** writing `config/license.json`; a key that fails is refused with the reason and the current licence is kept. Keys wrapped over several lines by an e-mail program, and the content of the JSON file, are accepted too. The same box replaces a licence (renewal) and a button removes it. If the web server cannot write to `config/`, the customer copies the file there by hand.
4. **Admin → Plugins** shows the licence state, and each paid plugin shows whether its feature is included. `php tools/license.php verify` does the same check from the command line.

The licence file:

```json
{ "payload": "<base64url of the JSON below>", "signature": "<base64url Ed25519 signature of those bytes>" }
```
```json
{ "v": 1, "id": "LIC-2026-0001", "licensee": "Escola X", "edition": "pro",
  "features": ["reports.institution"], "domains": ["escola.ao"],
  "issued": "2026-12-14", "expires": "2027-12-31" }
```

- Verification is **offline**: no calls to a licence server, which matters for schools with unreliable internet.
- `features: ["*"]` unlocks every paid module. `expires: null` means no end date.
- `domains` covers subdomains. `localhost`, `*.local` and `*.test` are always allowed for development.
- **After expiry** there are 14 days of grace (`grace_days`). Then the paid modules turn off. Their data stays, and they come back as soon as a new licence is installed. The core and the free plugins are never affected.

### What the licence check does and does not do

The core is AGPL: anyone may read it, and could remove the check. That is fine. The check is there so that honest customers can see what they have bought, not to stop determined copying. The real protection is elsewhere:

- **The paid modules themselves are not in this repository.** They live in a private repository under a commercial licence (`"license": "LicenseRef-SP-Commercial"`) and are delivered only to customers. To install one, copy its folder into `plugins/` and add the licence. `.gitignore` lists the paid folders so that they are never committed here by mistake.
- Customers pay for updates, support, hosting and a legal licence, which institutions require anyway.
- The maintainer can sell this because the CLA gives the right to relicense contributions ([CLA.md](../CLA.md)), and the `<SP/>` trademark covers the name.

### Paid plugins by other people

- A plugin that runs inside the core (PHP code loaded by `plugin.php`) is very likely a work based on the AGPL core, so it must be AGPL too. Its author can still charge for it, but the buyer receives the source code and may share it.
- A **separate service** (its own process, talking to the platform over HTTP or webhooks) can use any licence. This is also the natural path for Python modules (below).

*Not legal advice. Confirm the licensing points with a lawyer before selling.*

---

## Python services

**Decision (2026-12-14): the core stays in PHP** (since 2027-01-02, moving to [Laravel](ROADMAP.md#passagem-para-laravel)). It must install on cheap shared hosting (cPanel, PHP, MySQL), which most schools and resellers already have. A full rewrite in Python is not planned.

Python is for **optional services** that need their own server (a VPS), installed only by those who want them:

- a grading service that runs exam code in an isolated sandbox (not possible on shared hosting);
- video processing, an AI assistant, heavier analytics.

The PHP core talks to such a service through an API with a key and signed messages, in the way the `payments` and `sis` plugins already do with other systems. The service receives the events above as signed webhooks and the core shows its results. The `plugin.json` field `entry.python` stays reserved; a `"service": {"url": …}` field and webhook delivery of events are not built yet (*contract v2*).

What a service can share with the core:

| Part | Shared format |
|---|---|
| Events | names and JSON payloads in the table above |
| Database | MySQL/MariaDB schema in plain SQL migrations |
| Licences | Ed25519 + base64url + JSON: `nacl.signing.VerifyKey(pk).verify(payload, sig)` (PyNaCl) |
| Passwords | `password_hash` bcrypt `$2y$`: Python's `bcrypt` package checks them |
| Translations | `lang/*.json`, flat `{"key": "text"}` objects with `:placeholders` |
