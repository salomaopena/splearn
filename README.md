# SP.learn

Light e-learning platform by &lt;SP/&gt;, in Laravel 13 and Bootstrap 5.3, made for phones and slow internet: lessons that work offline, a data saver, light and dark themes, and an interface in Portuguese and English. Visual identity from [salomaopena.github.io](https://salomaopena.github.io/), font Rajdhani.

> **Do not use it with real students yet.** SP.learn is moving from plain PHP to Laravel ([plan](docs/ROADMAP.md#passagem-para-laravel)). Course editing, participants (including revoking a certificate), administration, plugins and payments are not in this version yet. In particular, a paid course would let anybody enrol, because the rule is in the `payments` plugin. Their old code waits in [`legacy/`](legacy/README.md). The last complete plain PHP version is commit [`ef74fba`](https://github.com/salomaopena/splearn/tree/ef74fba).

## What works

1. **Base:** installer, sign-in, registration, password recovery, roles, menus, catalogue, enrolment and the course page.
2. **Lessons:** player (video, sound or text), progress, personal notes, offline lessons, data saver, search, profile and notifications.

## Installing

It needs PHP 8.3 or newer with `pdo_mysql`, `mbstring` and `sodium` (`intl` is optional; `gd` with WebP is needed for profile photos), and MySQL 8 or MariaDB 10.6+.

1. Copy the files to the site folder. From git, run `composer install` too; the final package will include `vendor/`, so schools need neither Composer nor the command line.
2. Open the site straight away: it takes you to `install/`, which checks the server and asks for the database, the school and the first administrator. It writes `.env` and creates the tables. A database of the plain PHP version works: accounts, passwords and progress are kept. Make a copy first.
3. Delete the folder `public/install/` (the last page has a button). **The site stays blocked while the folder exists.** After an update that brings it back, delete it again. On a test computer, `SP_ENV=development` in `.env` turns this off.

Point the address of the site at `public/`. Where the hosting does not allow that, and in XAMPP (`http://localhost/splearn/`), `.htaccess` sends every request there and keeps the other folders closed. Only Apache reads `.htaccess`: in nginx, `root` must be `public/`.

Without the browser:

```
cp .env.example .env                       # fill in SP_DB_*
php artisan key:generate
php artisan migrate
php artisan splearn:admin name@school.ao   # first administrator
php artisan splearn:demo                   # test computers only: aluno@, formador@ and admin@demo.local, password demo-1234
```

**`.env`** holds what is different in each installation: database, public address, e-mail, tokens. `.env.example` lists every key. It never goes to git. The secret key that signs licences must never be on a server, in `.env` or in git.

## Where things are

| | |
|---|---|
| `config/splearn.php`, `roles.php`, `menus.php` | settings, permissions of each role, menus |
| `app/Courses/` | courses (files), enrolment, lessons, progress and notes |
| `app/Support/` | menu, theme, notifications, profile photos, `.env`, installer, `.sql` migrations |
| `app/Http/` | pages; `Middleware/InstallGuard.php` blocks the site while `public/install/` exists |
| `resources/views/` | HTML |
| `lang/` | texts of the interface: `pt.json`, `en.json` |
| `public/` | the only folder the web sees: `assets/` (styles, scripts), `sw.js` and `offline.html` ([docs/OFFLINE.md](docs/OFFLINE.md)) |
| `courses/<slug>/` | one folder per course: `course.json` and `media/` ([docs/COURSES.md](docs/COURSES.md)) |
| `themes/<id>/` | colours, fonts and logo ([docs/THEMES.md](docs/THEMES.md)) |
| `plugins/<id>/` | optional modules, off until stage 4 ([docs/PLUGINS.md](docs/PLUGINS.md)) |
| `database/migrations/` | tables: `.sql` files, each applied once |
| `storage/` | photos, logs, secret keys. Back it up; it never goes to git |
| `legacy/` | plain PHP code still to be moved. Nothing here runs |

Laravel does the security work: sessions, encrypted cookies, form tokens, password hashing, reset links and attempt limits. Pages ask for a permission, never for a role (`config/roles.php`). Links in e-mails use `SP_PUBLIC_URL`, because the address of a request can be forged.

**New language:** copy `lang/en.json` to `lang/<code>.json`, translate the values (keep the keys and the `:placeholders`) and add the code to `languages` in `config/splearn.php`.

**Colours and spacing** are CSS variables at the top of `public/assets/css/app.css`; `--gutter` sets the side margin.

The sample videos are *Big Buck Bunny* (© Blender Foundation, CC BY 3.0, from Wikimedia Commons) and *Flower* (MDN, CC0); Wikimedia limits repeated hotlinking, so use your own files in production.

## Checks

```
php artisan splearn:check     # translations, courses, themes and plugin manifests; no database needed
php artisan test              # only ever uses the database splearn_testing (create it first)
php vendor/bin/pint --test    # code style
```

`tests/install-http.php` installs a throwaway copy through the browser pages (see the top of the file). GitHub runs all of them on PHP 8.3, 8.4 and 8.5. See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## License

Copyright © 2026 Salomão Pena and contributors. The code is licensed under the [GNU Affero General Public License v3.0 or later](LICENSE): if you run a modified version for other people, you must offer them its source (set `source_url` in `config/splearn.php`). Documentation and sample course text are licensed under CC BY-SA 4.0. Third-party notices and the trademark note are in [NOTICE.md](NOTICE.md). Contributors sign the [CLA](CLA.md); a commercial licence is available from the maintainer.

---

## Em português

O **SP.learn** é uma plataforma de EaD leve, da marca &lt;SP/&gt;, em Laravel 13, pensada primeiro para o telemóvel e para internet fraca. Está a passar de PHP simples para Laravel e **ainda não serve para alunos reais**: faltam o editor de cursos, os participantes, a administração, os plugins e os pagamentos ([plano](docs/ROADMAP.md#passagem-para-laravel)).

- **Instalar:** copia os ficheiros (a partir do Git, corre também `composer install`) e abre logo o site. A página `install/` pede a base de dados, a escola e o primeiro administrador. No fim, apaga a pasta `public/install/`: **o site fica bloqueado enquanto ela existir**. Num computador de testes, põe `SP_ENV=development` no `.env`.
- **Endereço do site:** aponta-o para a pasta `public/`. Onde isso não é possível, e no XAMPP, o `.htaccess` trata disso.
- **Palavras-passe e tokens:** ficam no `.env` (modelo em `.env.example`), que não vai para o Git.
- **Contas de teste:** `php artisan splearn:demo` cria aluno, formador e administrador com a palavra-passe `demo-1234`.
- **Verificar:** `php artisan splearn:check` e `php artisan test`.
