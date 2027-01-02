# SP.learn

Lightweight e-learning (EaD) platform by &lt;SP/&gt;, in PHP and Bootstrap 5.3, made for phones and slow internet: top bar with a hamburger drawer, breadcrumb (institution / course), one menu with the pages of the course and the platform, a vertical side menu in reports, page title with actions, light/dark themes and a PT/EN interface. Visual identity from [salomaopena.github.io](https://salomaopena.github.io/), font Rajdhani.

Built mobile first: every page is in the hamburger menu, and the bar under the top bar keeps up to 6 fixed pages plus the open one; the side menu becomes a dropdown, search opens under the bar, and language/theme move into the drawer. The content uses the full width of the browser with small side margins.

Open `http://localhost/splearn/` with XAMPP's Apache running. It needs PHP 8.2 or newer with `pdo_mysql` and `sodium`; the `intl` extension is optional and gives localized dates and numbers.

The next version, in Laravel, is being built in [`laravel/`](laravel/README.md). It is not ready for real use yet.

## Installing on a server

1. Copy the files to the site folder and create an empty database in the hosting panel.
2. Open the site straight away: it takes you to `install/`, which checks the server and asks for the database, the school and the first administrator. It writes `.env` and creates the tables.
3. Delete the folder `install/` (the last page has a button). **The site stays blocked while the folder exists.** After an update that brings it back, delete it again.

On a development computer put `SP_ENV=development` in `.env`: the folder then does not block anything. The command line below does the same as the installer.

**`.env`** holds what is different in each installation: database, public address, e-mail, tokens. Copy `.env.example`, which lists every key. It is ignored by git, and `.htaccess` refuses to serve it. Servers that do not read `.htaccess` (nginx) need a rule:

```
location ~ /\. { deny all; }
location ~ ^/(config|database|includes|lang|laravel|storage|tools)/ { deny all; }
location ~* \.(key|pem)$ { deny all; }
```

Real environment variables win over `.env`; the older `config/*.local.php` files still work. The secret key that signs licences must never be on a server, in `.env` or in git; `config/license.php` has only the public key, which is meant to be public.

## Database, accounts and roles

```
php database/install.php            # creates the database "sp_elearning" and applies database/migrations
php database/create-admin.php       # creates the first administrator (asks for name, e-mail, password)
php database/install.php --demo     # local testing only: demo accounts, password demo-1234
                                    #   aluno@demo.local · formador@demo.local · admin@demo.local
php database/install.php --fresh    # drops every table first (deletes all data)
```

Connection settings are in `config/database.php` (XAMPP defaults: root, no password). Put real credentials in `.env` (`SP_DB_*`). Schema changes go in a new numbered file in `database/migrations/`; `install.php` applies each file once.

**Accounts.** `auth/login.php`, `auth/register.php` (turn off with `allow_registration` in `config/app.php`), `auth/forgot.php` and `auth/reset.php`. Every page built with `render_page()` requires a signed-in user.

**Roles and permissions.** `config/roles.php` lists what `student`, `teacher` and `admin` may do. Pages ask for a permission, never for a role: `render_page(['permission' => 'reports.view', ...])`, and menu items take `'perm' => '...'` to be hidden from users without it. Admins manage users in `pages/admin/users.php`.

**E-mail.** With `'mail' => ['driver' => 'log']` (the default) messages, such as password reset links, are written to `storage/mail.log`. Use `'mail'` with a configured mail server, or plug PHPMailer into `includes/mailer.php` for SMTP.

**Security measures:**
- passwords hashed with `password_hash()`; at least 8 characters, with a short blocklist of common passwords
- 5 failed sign-ins per e-mail, or 20 per IP, in 15 minutes lock that e-mail or IP for 15 minutes
- the session id changes on sign-in; a new password signs out every other device
- at most 60 new accounts per hour from one address
- headers on every page against framing, file type guessing and address leaks; HSTS on https
- on a real site errors go to the PHP log and the visitor sees a plain page
- links in e-mails use `SP_PUBLIC_URL`, because the address of a request can be forged
- Bootstrap, its icons and Chart.js are served from `assets/vendor/`, not from another company's server
- CSRF token on every form and API call; sign-out by POST only
- reset links are single-use and expire after 60 minutes; only their SHA-256 is stored
- the address to return to after sign-in must be a path inside the app
- `config/`, `database/`, `includes/`, `lang/`, `storage/` and `tools/` are blocked from the web (`.htaccess`); in `courses/`, `plugins/` and `themes/` only static files (captions, images, CSS) are served

| Table | What it stores |
|---|---|
| `users` | name, e-mail, role, status, password hash, last sign-in |
| `lesson_progress` | resume position, seconds actually watched (seeking does not count), completion date |
| `lesson_notes` | personal notes linked to a time in the video |
| `user_preferences` | volume, speed, captions |
| `password_resets`, `login_attempts` | password recovery and sign-in throttling |
| `migrations` | which migration files have been applied (core and plugins) |
| `plugins`, `settings` | plugins switched on; settings changed in the admin pages (e.g. the theme) |

The player talks to `api/progress.php` (JSON, POST only, CSRF token, prepared statements; watched time is capped at 30 s per save).

See [docs/ROADMAP.md](docs/ROADMAP.md) for where the project is going.

## Layout

```
config/app.php      platform name, institution, default course and theme, languages, accounts, e-mail
config/menus.php    menu (platform and course pages) and side menus (ids, icons, links, translation keys)
lang/pt.json, en.json interface text
includes/layout.php render_page(): builds the whole page
includes/partials/  head, topbar, tabs, drawer, sidebar, page-header, footer
assets/css/app.css  colour tokens (light/dark), spacing (--gutter) and components
assets/js/app.js    theme toggle, responsive tabs, "/" focuses search
courses/<slug>/     one folder per course: course.json + media/ (captions, images)
includes/course.php helpers to read them (course(), course_lessons(), course_next_pending())
themes/<id>/        visual themes: theme.json + CSS (+ logo, fonts)
plugins/<id>/       optional modules: plugin.json + pages, translations, tables
pages/              courses.php (catalogue), course-edit.php (course editor), overview.php (course page), lessons.php (video player), quizzes.php (quizzes, graded automatically), grades.php (gradebook), reports.php (real reports from lesson_progress and activity_daily, students at risk, CSV export), participants.php (enrolments, CSV import), search.php, notifications.php, profile.php, offline.php ("On this device": saved lessons, data saver), tab.php (empty state), admin/ (users, plugins, themes, mail)
tools/              check.php, smoke.php, courses.php, plugins.php, license.php
assets/js/player.js lesson player
assets/css/lessons.css
```

## Lessons and the video player

`pages/lessons.php?l=<lesson id>` shows a lesson; without `?l=` it opens the first lesson not completed. The player is a native `<video>` with its own controls:

- play/pause, ±10 s, volume, speed (0.75×–2×), captions, picture in picture, full screen (on iPhone it falls back to the native player)
- keyboard: Space/K play, J/L ±10 s, ←/→ ±5 s, ↑/↓ volume, M mute, C captions, F full screen, 0–9 jump to 0–90 %
- touch: tap shows/hides the controls, double-tap the left or right side to go back/forward 10 s
- resumes where the student stopped, marks the lesson complete at 90 % watched, and offers the next lesson with a 5 s countdown
- notes linked to the time in the video; clicking a time jumps there

Progress, notes, volume, speed and captions are saved in MySQL through `api/progress.php`, or in `localStorage` when the database is not set up (see `backend` at the top of `assets/js/player.js`).

**Offline and data saver.** The site is an installable web app (`manifest.php`, `sw.js`). A student can save a lesson on the device and watch it without a connection; progress and notes made offline wait in a queue and are sent when the connection comes back. The data saver (on **On this device**, or automatic when the browser asks for it) stops videos from preloading and skips web fonts. Details: [docs/OFFLINE.md](docs/OFFLINE.md).

**E-mail and notifications.** Mail goes through SMTP, PHP `mail()` or a log file (`.env`, see [docs/MAIL.md](docs/MAIL.md)). Enrolments, certificates and reminders create a notification in the bell and an e-mail in the user's language.

## Courses

Each course is a folder `courses/<slug>/` with a `course.json` (titles, modules, lessons, videos, captions) and a `media/` folder. Teachers and admins create and edit courses in the interface (**Edit course** tab: details, videos, modules and lessons, captions and images; validated before saving, previous version kept in `storage/course-history/`), or with `php tools/courses.php new <slug> "Título" "Title"`. A new course starts as a draft, visible only to teachers and admins. The catalogue (`pages/courses.php`) lists the published courses. Students enroll per course (open, with teacher approval, or closed: teachers enroll them in **Participants**, which also shows each student's progress); leaving a course keeps the progress. Students who complete every lesson get a **certificate** with a code, a QR code and a public verification page (`certificate.php`); teachers can revoke it. Each certificate is also a signed Open Badges 3.0 credential (`badge.php`, see [docs/BADGES.md](docs/BADGES.md)). Set `public_url` in `config/app.php` in production: it is printed on certificates. Full guide, in Portuguese: [docs/COURSES.md](docs/COURSES.md).

The sample videos are *Big Buck Bunny* (© Blender Foundation, CC BY 3.0, from Wikimedia Commons) and *Flower* (MDN, CC0); Wikimedia limits repeated hotlinking, so use your own files in production.

## Add a page

```php
<?php
require __DIR__ . '/../includes/layout.php';

render_page([
    'title'       => 'tab.forum',    // translation key or plain text
    'active_tab'  => 'forum',        // tab id from config/menus.php
    // 'sidebar'     => 'reports',   // optional side menu
    // 'active_side' => 'summary',
    // 'actions'     => function () { echo '<button class="btn btn-sm btn-grad">New topic</button>'; },
], function () { ?>
    <div class="panel panel__body">Content</div>
<?php });
```

Then point the tab's `href` in `config/menus.php` to the new file.

## Add a tab or a side menu item

Add an entry to `tabs` or `sidebars[...]` in `config/menus.php`, and its `label` key to every file in `lang/`. Icons are [Bootstrap Icons](https://icons.getbootstrap.com/) class names. `count` shows a counter.

## Add a language

1. Copy `lang/en.json` to `lang/<code>.json` and translate the values (keep the keys and the `:placeholders`).
2. Add `'<code>' => 'XX'` to `languages` in `config/app.php`.

The language comes from `?lang=`, then the `lang` cookie, then the browser, then `default_lang`. Missing keys fall back to `fallback_lang`.

## Themes

A theme is a folder `themes/<id>/` with a `theme.json` and CSS that sets the colour and font tokens of `assets/css/app.css`; it may bring its own logo and fonts. Administrators choose it in **Admin → Appearance**; everyone can still switch light/dark. Paid themes (`"edition": "pro"`, e.g. white label) need a licence feature, like paid plugins. Guide: [docs/THEMES.md](docs/THEMES.md).

## Plugins and paid modules

A plugin is a folder in `plugins/<id>/` with a `plugin.json` manifest. It can add pages, menu items, permissions, translations and tables, and listen to core events (`lesson.completed`, `user.registered`, …). Administrators turn plugins on and off in **Admin → Plugins** or with `php tools/plugins.php list | enable <id> | disable <id>`. Turning a plugin off keeps its data.

Paid modules are plugins with `"edition": "pro"`. They run only with a licence file signed by the maintainer (`config/license.json`, Ed25519, checked offline). The contract (manifest schema, events, database rules) does not depend on PHP, so optional services (for example in Python) can use it. Full details: [docs/PLUGINS.md](docs/PLUGINS.md).

Bundled plugins (all off except the glossary; each folder has a `README.md`):

- free: `glossary`, `exercises` (HTML, JavaScript and Python exercises run in the browser), `discussion` (questions on a minute of the video), `cohorts` (cohorts with dates, mentors and iCal), `messaging` (Telegram and WhatsApp alerts), `ctf` (cybersecurity challenges with flags);
- paid, delivered separately (not in this repository): `institution-reports` (institution overview, module funnel, quiz question analysis, CSV), `sso` (OpenID Connect sign-in; SAML/LDAP through Keycloak), `payments` (bank transfer or Stripe), `sis` (REST API and webhooks for academic systems).

## Checks

- `php tools/check.php` lints every PHP file, validates the JSON translations (same keys and placeholders in every language, plugins included) and each `plugin.json`.
- `php tools/smoke.php http://localhost/splearn` signs in with the demo accounts and checks roles, CSRF, the progress API and that internal folders are not served.
- GitHub Actions runs both on PHP 8.2, 8.4 and 8.5 with MariaDB (`.github/workflows/ci.yml`). See [CONTRIBUTING.md](CONTRIBUTING.md), [SECURITY.md](SECURITY.md) and the [Code of Conduct](CODE_OF_CONDUCT.md).

## Theme and spacing

Colours are CSS variables at the top of `assets/css/app.css`, one block per theme, mapped onto Bootstrap's variables. `--gutter` sets the side margin (14px on phones, 20px on tablets, 28px on wide screens). The theme choice is saved in `localStorage`; the first visit follows the system setting. Pages with charts can listen for the `themechange` event and read colours with `SP.cssVar('--primary')`.

## License

Copyright © 2026 Salomão Pena and contributors. The code is licensed under the [GNU Affero General Public License v3.0 or later](LICENSE): if you run a modified version for other people, you must offer them its source (set `source_url` in `config/app.php`). Documentation and sample course text are licensed under CC BY-SA 4.0. Third-party notices and the trademark note are in [NOTICE.md](NOTICE.md). Contributors sign the [CLA](CLA.md); a commercial licence is available from the maintainer.

---

## Em português

O **SP.learn** é uma plataforma de EaD leve, da marca &lt;SP/&gt;, em PHP e Bootstrap 5.3, com a fonte Rajdhani. Tem barra de topo com menu hambúrguer, breadcrumb (instituição / curso), um só menu com as páginas do curso e da plataforma, título com ações, tema claro/escuro e interface em português e inglês. Foi pensado primeiro para o telemóvel e usa a largura toda do navegador.

- **Instalar num servidor:** copia os ficheiros, cria uma base de dados vazia e abre logo o site; a página `install/` pede os dados e escreve o `.env`. No fim, apaga a pasta `install/`: **o site fica bloqueado enquanto ela existir**. Num computador de desenvolvimento, põe `SP_ENV=development` no `.env`.
- **Palavras-passe e tokens:** ficam no `.env` (modelo em `.env.example`), que não vai para o Git. Em nginx, bloqueia-o com a regra indicada acima.
- **Menus:** edita `config/menus.php`. Os textos ficam em `lang/pt.json` e `lang/en.json`.
- **Nova página:** copia o exemplo acima para `pages/` e liga-a ao menu em `config/menus.php`.
- **Nova língua:** copia `lang/en.json`, traduz e acrescenta o código em `config/app.php`.
- **Testes:** `php tools/check.php` e `php tools/smoke.php http://localhost/splearn`; o GitHub corre-os em cada *pull request*.
- **Segurança e conduta:** [SECURITY.md](SECURITY.md) e [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).
- **Aulas:** `pages/lessons.php` tem o leitor de vídeo (atalhos de teclado, gestos de toque, legendas, velocidade, retomar, notas).
- **Sem internet:** a plataforma instala-se como aplicação. O aluno guarda aulas no aparelho e vê-as sem rede; o progresso feito sem rede é enviado quando a ligação volta. A poupança de dados não pré-carrega vídeos nem descarrega fontes. Ver [docs/OFFLINE.md](docs/OFFLINE.md).
- **Avaliações, pauta e alunos em risco:** avaliações por módulo com correção automática, pauta com exportação CSV e alertas de risco com o motivo de cada alerta (menu **Relatórios**).
- **E-mail e notificações:** SMTP no `.env` (guia em [docs/MAIL.md](docs/MAIL.md)); o sino no topo mostra as notificações. Cada utilizador tem uma página de perfil.
- **Cursos:** cada curso é uma pasta `courses/<slug>/` com um `course.json` e as legendas em `media/`. Cria e edita na interface (menu **Editar curso**) ou com `php tools/courses.php new <slug>`. Os alunos inscrevem-se por curso (aberta, com aprovação ou fechada); o formador gere os inscritos em **Participantes**. Ao concluir todas as aulas, o aluno obtém um **certificado** com código e página pública de verificação. Guia completo: [docs/COURSES.md](docs/COURSES.md).
- **Temas:** pastas em `themes/`, escolhidas em **Administração → Aparência**. Os temas pagos (marca própria) precisam de licença. Guia: [docs/THEMES.md](docs/THEMES.md).
- **Base de dados:** corre `php database/install.php` e depois `php database/create-admin.php`. Para testar localmente, `--demo` cria três contas (aluno, formador, admin) com a palavra-passe `demo-1234`.
- **Contas e papéis:** entrada, registo e recuperação da palavra-passe ficam em `auth/`. O que cada papel pode fazer está em `config/roles.php`; os administradores gerem as contas em `pages/admin/users.php`.
- **Plugins e módulos pagos:** cada plugin é uma pasta em `plugins/` com um `plugin.json`. Liga-se em **Administração → Plugins** ou com `php tools/plugins.php`. Os módulos pagos precisam de uma licença assinada em `config/license.json`. Vêm incluídos, desligados: discussão ligada ao vídeo, turmas, alertas por Telegram/WhatsApp e desafios CTF (livres); os pagos (relatórios avançados, SSO, pagamentos e API para sistemas académicos) são entregues à parte e não estão neste repositório. Tudo em [docs/PLUGINS.md](docs/PLUGINS.md).
- **Licença:** código em AGPL-3.0 ou posterior ([LICENSE](LICENSE)); documentação e cursos de exemplo em CC BY-SA 4.0. Quem contribui assina o [CLA](CLA.md). Como contribuir: [CONTRIBUTING.md](CONTRIBUTING.md).
- **Roteiro:** ideias e fases do projeto em [docs/ROADMAP.md](docs/ROADMAP.md).
- **Cores e margens:** variáveis no início de `assets/css/app.css` (`--gutter` controla as margens laterais).
