<?php

namespace App\Console\Commands;

use App\Rules\AcceptablePassword;
use App\Support\Installer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('splearn:admin {email} {--name=Administrador}')]
#[Description('Create an administrator, or promote an existing account and set a new password')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = (string) $this->secret('Password');
        $check = Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email:filter', 'max:190'],
            'password' => ['required', new AcceptablePassword($email)],
        ]);
        if ($check->fails()) {
            $this->error(implode(PHP_EOL, $check->errors()->all()));

            return self::FAILURE;
        }
        Installer::admin($this->option('name'), $email, $password);
        $this->info("Administrator ready: $email");

        return self::SUCCESS;
    }
}
