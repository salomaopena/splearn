<?php

namespace App\Console\Commands;

use App\Courses\CourseRepository;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('splearn:demo')]
#[Description('Create demo accounts with the password demo-1234, and some progress (test computers only)')]
class CreateDemo extends Command
{
    private const ACCOUNTS = [
        'aluno@demo.local' => ['Ana Ventura (aluna)', 'student'],
        'formador@demo.local' => ['Rui Mateus (formador)', 'teacher'],
        'admin@demo.local' => ['Administração', 'admin'],
    ];

    public function handle(CourseRepository $courses): int
    {
        if (app()->isProduction()) {
            $this->error('Everybody knows this password. Set SP_ENV=development in .env, on a test computer.');

            return self::FAILURE;
        }
        foreach (self::ACCOUNTS as $email => [$name, $role]) {
            $user = User::firstOrNew(['email' => $email]);
            $user->forceFill(['name' => $user->name ?? $name, 'role' => $role, 'status' => 'active', 'password_hash' => 'demo-1234'])->save();
        }

        // The student follows the default course; the others show the "Enroll" button.
        $student = User::where('email', 'aluno@demo.local')->value('id');
        $slug = config('splearn.default_course');
        DB::table('enrollments')->insertOrIgnore(['user_id' => $student, 'course_slug' => $slug, 'status' => 'active', 'approved_at' => now()]);
        foreach (array_slice($courses->all()[$slug]?->lessonIds() ?? [], 0, 12) as $i => $lesson) {
            DB::table('lesson_progress')->insertOrIgnore(['user_id' => $student, 'course_slug' => $slug, 'lesson_id' => $lesson,
                'completed_at' => now()->subDays(30 - $i * 2), 'watched_seconds' => 600]);
        }
        $this->info('Password demo-1234: '.implode(', ', array_keys(self::ACCOUNTS)));

        return self::SUCCESS;
    }
}
