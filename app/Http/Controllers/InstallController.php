<?php

namespace App\Http\Controllers;

use App\Http\Middleware\InstallGuard;
use App\Rules\AcceptablePassword;
use App\Support\EnvFile;
use App\Support\Installer;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDOException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web installer: checks the server, asks for the database, the school and the first administrator, writes .env and
 * creates the tables. It only answers while public/install/ exists, and never installs twice.
 */
class InstallController extends Controller
{
    private EnvFile $env;

    public function __construct()
    {
        abort_unless(Installer::present(), 404);
        $this->env = new EnvFile(base_path('.env'));
    }

    public function show(Request $request): Response
    {
        $state = Installer::state();
        if ($state === 'locked') {
            return InstallGuard::page('setup.locked_title', 'setup.locked_text', '.env');
        }
        $development = app()->environment('development');
        if ($state === 'installed') {
            return $request->session()->get('installed_here')     // this browser did the installation
                ? $this->page('setup.done', ['development' => $development, 'canDelete' => ! $development && is_writable(public_path())])
                : InstallGuard::page(...($development ? ['setup.dev_title', 'setup.dev_text'] : ['setup.blocked_title', 'setup.blocked_text']), code: 'public/install/');
        }

        $checks = $this->checks();

        return $this->page('setup.form', [
            'checks' => $checks,
            'ready' => ! in_array(false, array_column($checks, 1), true),
            'fixed' => $this->fixed(),
            'value' => $this->current(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Installer::state() === 'new' && ! in_array(false, array_column($this->checks(), 1), true), 403);

        $fixed = $this->fixed();
        $request->merge(array_intersect_key($this->current(), array_flip($fixed)));   // what the server sets cannot be changed here
        $request->merge(['email' => strtolower(self::text($request, 'email')), 'url' => rtrim(self::text($request, 'url'), '/')]);
        $field = __('setup.err_field');
        $data = $request->validate([
            'db_host' => ['required', 'string', 'regex:/^[A-Za-z0-9.:_-]+$/'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_name' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'db_user' => ['required', 'string'],
            'db_pass' => ['nullable', 'string'],
            'school' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'url:http,https'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:filter', 'max:190'],
            'password' => ['required', new AcceptablePassword($request->input('email'))],
        ], [
            'db_host' => $field, 'db_port' => $field, 'db_name' => __('setup.err_db_name'), 'db_user' => $field,
            'school' => $field, 'url' => __('setup.err_url'), 'name' => $field, 'email' => __('setup.err_email'),
            'password.required' => __('auth.err_password_short'),
        ]);

        @set_time_limit(120);
        $fail = fn (string $message) => back()->withInput($request->except(['password', 'db_pass']))->withErrors(['form' => $message]);
        try {
            Installer::connect([
                'host' => $data['db_host'], 'port' => $data['db_port'], 'database' => $data['db_name'],
                'username' => $data['db_user'], 'password' => (string) $data['db_pass'],
            ]);
        } catch (PDOException $e) {
            Log::error('[install] '.$e->getMessage());

            return $fail(match (Installer::code($e)) {
                1045, 1698 => __('setup.err_db_login'),
                1044, 1049 => __('setup.err_db_create'),
                default => __('setup.err_db_connect'),
            });
        }
        try {
            Installer::migrate();
            if (! Installer::hasAdmin()) {                // a database brought from another server keeps its administrators
                Installer::admin($data['name'], $data['email'], $data['password']);
            }
        } catch (QueryException $e) {
            Log::error('[install] '.$e->getMessage());

            return $fail(__('setup.err_tables', ['error' => $e->getPrevious()?->getMessage() ?? '']));
        }

        $values = ['SP_INSTITUTION' => $data['school'], 'SP_PUBLIC_URL' => $data['url']];
        foreach (Installer::DB_KEYS as $name => $key) {
            if (! in_array($name, $fixed, true)) {
                $values[$key] = (string) $data[$name];
            }
        }
        if (! $this->env->write($values + ['SP_INSTALLED' => date('Y-m-d')])) {
            return $fail(__('setup.err_env'));
        }
        if (app()->configurationIsCached()) {
            Artisan::call('config:clear');
        }
        $request->session()->regenerate();
        $request->session()->put('installed_here', true);

        return redirect(url('install').'/');
    }

    /**
     * Deletes the installer folder, which opens the site. Its address is outside that folder on purpose: Windows does not
     * delete a folder while a program in it is running.
     */
    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->session()->get('installed_here') && ! app()->environment('development'), 403);
        File::deleteDirectory(Installer::folder());
        clearstatcache();
        if (Installer::present()) {
            return redirect(url('install').'/')->withErrors(['form' => __('setup.delete_failed')]);
        }
        $request->session()->forget('installed_here');

        return to_route('login')->with('flash', ['type' => 'success', 'message' => __('setup.deleted')]);
    }

    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data, 200, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** @return list<array{string, bool, string}> text, is it fine?, detail */
    private function checks(): array
    {
        $env = base_path('.env');

        return [
            ['setup.req_php83', PHP_VERSION_ID >= 80300, PHP_VERSION],
            ['setup.req_pdo', extension_loaded('pdo_mysql'), 'pdo_mysql'],
            ['setup.req_sodium', extension_loaded('sodium'), 'sodium'],
            ['setup.req_mb', extension_loaded('mbstring'), 'mbstring'],
            ['setup.req_env', is_file($env) ? is_writable($env) : is_writable(base_path()), '.env'],
            ['setup.req_storage', is_writable(storage_path('framework/sessions')) && is_writable(storage_path('logs')) && is_writable(storage_path('app/private')), 'storage/'],
            ['setup.req_storage', is_writable(base_path('bootstrap/cache')), 'bootstrap/cache/'],
            ['setup.req_courses', is_writable(config('splearn.paths.courses')), 'courses/'],
        ];
    }

    /** @return list<string> database fields the server sets by itself: they win over .env, so they cannot be changed here */
    private function fixed(): array
    {
        $file = $this->env->read();

        return array_keys(array_filter(Installer::DB_KEYS, fn ($key) => (string) env($key) !== '' && ($file[$key] ?? '') === ''));
    }

    /** @return array<string, string> what is already configured */
    private function current(): array
    {
        $db = config('database.connections.mysql');

        return [
            'db_host' => $db['host'], 'db_port' => (string) $db['port'], 'db_name' => $db['database'], 'db_user' => $db['username'], 'db_pass' => $db['password'],
            'school' => config('splearn.institution') === 'splearn' ? '' : config('splearn.institution'),
            'url' => config('splearn.public_url') ?? url('/'),
            'name' => '', 'email' => '', 'password' => '',
        ];
    }
}
