<?php

namespace App\Providers;

use App\Courses\Course;
use App\Courses\CourseRepository;
use App\Courses\Enrolments;
use App\Courses\Grades;
use App\Models\User;
use App\Support\Theme;
use App\View\LayoutComposer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CourseRepository::class);
        $this->app->scoped(Enrolments::class);
        $this->app->scoped(Grades::class);
    }

    public function boot(): void
    {
        // Every permission comes from the role (config/roles.php).
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability));

        // {course}: a course this user may see (drafts only for who edits courses); otherwise "not found".
        Route::bind('course', fn (string $slug): Course => app(CourseRepository::class)->visibleTo(request()->user())[$slug] ?? abort(404));

        View::composer('partials.head', fn ($view) => $view->with('theme', Theme::active()));
        View::composer('partials.brand', fn ($view) => $view->with('theme', Theme::active()));
        View::composer('layouts.app', LayoutComposer::class);
    }
}
