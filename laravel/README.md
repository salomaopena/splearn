# SP.learn in Laravel

The next version of SP.learn, on Laravel 13. It is being built next to the plain PHP version in the folder above, which stays the one to use until this one does the same. Plan and state: [docs/ROADMAP.md](../docs/ROADMAP.md#passagem-para-laravel).

**Do not use it with real students yet.** Lessons, quizzes, notifications, plugins and payments are not here. In particular, a paid course would let anybody enrol, because the rule is in the `payments` plugin.

## Stage 1: what works

Installer, sign-in, registration, password recovery, roles, menus, catalogue, enrolment and the course page. Courses, texts, themes, styles and the database tables are shared with the plain PHP version.

## Try it

It needs PHP 8.3 or newer with `pdo_mysql`, `mbstring` and `sodium` (`intl` is optional), and MySQL 8 or MariaDB 10.6+.

```
cd laravel
composer install
```

Open `http://localhost/splearn/laravel/`: the installer asks for the database, the school and the first administrator, as in the plain PHP version. Use a new database, or a copy of an existing one: accounts, passwords and progress are kept. Then delete `public/install/` (or set `SP_ENV=development` in `.env`, on a test computer).

Without the browser: copy `.env.example` to `.env`, fill in `SP_DB_*`, then `php artisan key:generate`, `php artisan migrate` and `php artisan splearn:admin name@school.ao`.

On a server, point the site at `laravel/public/`. Where the hosting does not allow that, `.htaccess` sends every request there and keeps the other folders closed (Apache only). The final package will include `vendor/`, so schools need neither Composer nor the command line.

## Where things are

| | |
|---|---|
| `config/splearn.php`, `roles.php`, `menus.php` | settings, permissions of each role, menus |
| `app/Courses/` | courses (files), enrolment and progress |
| `app/Support/` | menu, theme, `.env`, installer, `.sql` migrations |
| `app/Http/` | pages; `Middleware/InstallGuard.php` blocks the site while `public/install/` exists |
| `resources/views/` | HTML |

Laravel does the security work: sessions, encrypted cookies, form tokens, password hashing, reset links and attempt limits. Its own tables are `laravel_migrations`, `password_reset_tokens`, `cache` and `cache_locks`.

## Tests

```
mysql -uroot -e "CREATE DATABASE splearn_testing"
php artisan test              # only ever uses the database splearn_testing
php vendor/bin/pint --test    # code style
```

`tests/install-http.php` installs a throwaway copy through the browser pages (see the top of the file). CI runs all three.
