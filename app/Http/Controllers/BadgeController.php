<?php

namespace App\Http\Controllers;

use App\Courses\Badge;
use App\Courses\CourseRepository;
use App\Models\Certificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Open Badges 3.0, public: other sites and wallets read these addresses. Texts are in the main language, not in the visitor's. */
class BadgeController extends Controller
{
    public function show(string $code): Response
    {
        return $this->certificate($code, fn (Certificate $c) => self::send(Badge::credential($c)));
    }

    public function download(string $code): Response
    {
        return $this->certificate($code, fn (Certificate $c) => self::send(Badge::jwt($c), 200, 'application/vc+jwt')
            ->header('Content-Disposition', 'attachment; filename="open-badge-'.$c->formattedCode().'.jwt"'));
    }

    public function issuer(): Response
    {
        return self::send(['@context' => Badge::CONTEXT] + Badge::issuer() + ['description' => __('badge.issuer_description', [], config('splearn.main_language'))]);
    }

    public function keys(): Response
    {
        return Badge::available() ? self::send(['keys' => [Badge::jwk()]], 200, 'application/jwk-set+json') : self::unavailable();
    }

    public function achievement(CourseRepository $courses, string $slug): Response
    {
        app()->setLocale(config('splearn.main_language'));
        $course = $courses->all()[$slug] ?? null;
        if (! $course || $course->isDraft() || ! $course->hasCertificate()) {
            return self::error(404, 'not found');
        }

        return self::send(['@context' => Badge::CONTEXT] + Badge::achievement($slug, $course->title(), $course->hours(), count($course->lessonIds()), $course->lead()));
    }

    /** badge.php?… : the addresses inside the badges given before Laravel. */
    public function old(Request $request): RedirectResponse
    {
        $code = self::text($request, 'c');

        return match (true) {
            $request->has('jwks') => to_route('badges.keys', [], 301),
            $request->has('issuer') => to_route('badges.issuer', [], 301),
            $request->filled('achievement') => to_route('badges.achievement', ['slug' => self::text($request, 'achievement')], 301),
            $code !== '' => to_route($request->query('format') === 'jwt' ? 'badges.download' : 'badges.show', ['code' => $code], 301),
            default => abort(404),
        };
    }

    private function certificate(string $code, \Closure $answer): Response
    {
        app()->setLocale(config('splearn.main_language'));
        $certificate = Certificate::findCode($code);

        return match (true) {
            ! $certificate => self::error(404, 'not found'),
            $certificate->revoked_at !== null => self::error(410, 'revoked'),
            ! Badge::available() => self::unavailable(),
            default => $answer($certificate),
        };
    }

    private static function unavailable(): Response
    {
        return self::error(503, 'Open Badges are not available: OpenSSL could not create or read the signing key (see docs/BADGES.md).');
    }

    private static function error(int $status, string $text): Response
    {
        return self::send(['error' => $text], $status, 'application/json');
    }

    private static function send(array|string $data, int $status = 200, string $type = 'application/ld+json'): Response
    {
        return response(is_string($data) ? $data : json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $status, [
            'Content-Type' => "$type; charset=utf-8",
            'Access-Control-Allow-Origin' => '*',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
