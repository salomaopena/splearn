<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const PASSWORD = 'chuva-de-abril-9';

    /** The tests delete every table: never run them on another database, whatever the settings of this computer are. */
    protected function refreshApplication()
    {
        parent::refreshApplication();
        if (config('database.connections.mysql.database') !== 'splearn_testing') {
            throw new \RuntimeException('The tests only run on the database splearn_testing.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => 'pt']);
    }

    /** Each request starts afresh, as on a real server. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function user(string $role = 'student', array $with = []): User
    {
        static $n = 0;
        $n++;
        $user = (new User)->forceFill($with + ['name' => "Pessoa $n", 'email' => "p$n@escola.local", 'role' => $role, 'status' => 'active', 'password_hash' => self::PASSWORD]);
        $user->save();

        return $user;
    }
}
