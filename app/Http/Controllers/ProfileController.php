<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\AcceptablePassword;
use App\Support\Avatar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The signed-in user's own account. */
class ProfileController extends Controller
{
    public function show(): View
    {
        return view('profile');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['name' => trim(self::text($request, 'name')), 'email' => strtolower(trim(self::text($request, 'email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => $request->input('email') === $user->email ? ['required'] : ['bail', 'required', 'string', 'email:filter', 'max:190', Rule::unique(User::class)->ignore($user->id)],
            'lang' => ['required', Rule::in(array_keys(config('splearn.languages')))],
        ], ['name' => __('auth.err_name'), 'email' => __('auth.err_email'), 'email.unique' => __('profile.err_email_taken')]);
        if ($data['email'] !== $user->email) {
            self::checkPassword($request, 'current');
        }
        $user->forceFill($data)->save();
        app()->setLocale($data['lang']);

        return self::saved('profile.saved')->withCookie(preference_cookie('lang', $data['lang']));
    }

    public function notifications(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['notify_email' => $request->boolean('notify_email')])->save();

        return self::saved('profile.saved');
    }

    /** The other devices are signed out (middleware auth.session); this one stays. */
    public function password(Request $request): RedirectResponse
    {
        self::checkPassword($request, 'current_password');
        $data = $request->validate([
            'password' => ['required', new AcceptablePassword($request->user()->email)],
            'password_confirmation' => ['same:password'],
        ], ['password.required' => __('auth.err_password_short'), 'password_confirmation' => __('auth.err_password_match')]);
        $request->user()->forceFill(['password_hash' => $data['password']])->save();
        $request->session()->regenerate();

        return self::saved('profile.password_changed');
    }

    public function photo(Request $request): RedirectResponse
    {
        $file = $request->file('photo');
        $problem = Avatar::save($request->user(), is_array($file) ? null : $file);

        return self::saved($problem ?? 'avatar.saved', $problem ? 'danger' : 'success');
    }

    public function deletePhoto(Request $request): RedirectResponse
    {
        Avatar::delete($request->user());

        return self::saved('avatar.deleted');
    }

    /** Everything the platform keeps about the user, as a JSON file. */
    public function data(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $rows = fn (string $table, array $columns) => DB::table($table)->where('user_id', $user->id)->get($columns);

        return response()->json([
            'exported_at' => now()->toIso8601String(),
            'platform' => config('splearn.name'),
            'account' => $user->only(['name', 'email', 'role', 'lang', 'notify_email', 'created_at', 'last_login_at']) + ['profile_photo' => Avatar::url($user)],
            'player' => $rows('user_preferences', ['volume', 'muted', 'playback_rate', 'captions'])->first(),
            'enrollments' => $rows('enrollments', ['course_slug', 'status', 'created_at', 'approved_at']),
            'progress' => $rows('lesson_progress', ['course_slug', 'lesson_id', 'position_seconds', 'duration_seconds', 'watched_seconds', 'completed_at', 'first_seen_at', 'updated_at']),
            'notes' => $rows('lesson_notes', ['course_slug', 'lesson_id', 'time_seconds', 'body', 'created_at']),
            'quiz_attempts' => $rows('quiz_attempts', ['course_slug', 'quiz_id', 'answers', 'correct', 'score', 'passed', 'created_at'])
                ->map(fn ($r) => ['answers' => json_decode($r->answers, true), 'correct' => json_decode($r->correct, true)] + (array) $r),
            'certificates' => $rows('certificates', ['code', 'course_slug', 'student_name', 'hours', 'issued_at', 'revoked_at']),
            'activity' => $rows('activity_daily', ['course_slug', 'day', 'seconds', 'completed']),
            'notifications' => $rows('notifications', ['type', 'params', 'read_at', 'created_at'])
                ->map(fn ($r) => ['params' => json_decode((string) $r->params, true)] + (array) $r),
        ], 200, [
            'Content-Disposition' => 'attachment; filename="my-data-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The current password, with the same limit of attempts as the sign-in page. */
    private static function checkPassword(Request $request, string $field): void
    {
        $key = 'password-check:'.$request->user()->id;
        if (RateLimiter::hit($key, config('splearn.throttle.window') * 60) > config('splearn.throttle.email')) {
            throw ValidationException::withMessages([$field => __('auth.err_throttled', ['n' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        if (! password_verify(self::text($request, $field), (string) $request->user()->password_hash)) {
            throw ValidationException::withMessages([$field => __('profile.err_current')]);
        }
        RateLimiter::clear($key);
    }

    private static function saved(string $text, string $type = 'success'): RedirectResponse
    {
        return to_route('profile.show')->with('flash', ['type' => $type, 'message' => __($text)]);
    }
}
