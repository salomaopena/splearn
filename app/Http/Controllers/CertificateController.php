<?php

namespace App\Http\Controllers;

use App\Courses\Badge;
use App\Courses\Certificates;
use App\Courses\Course;
use App\Models\Certificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CertificateController extends Controller
{
    /** The certificates of the user, and a form to check any code. */
    public function index(Request $request): View
    {
        return view('certificates.index', ['certificates' => Certificate::where('user_id', $request->user()->id)->orderByDesc('issued_at')->get()]);
    }

    /** The button on the course page. */
    public function store(Request $request, Course $course, Certificates $certificates): RedirectResponse
    {
        $issued = $certificates->issue($request->user(), $course);

        return is_string($issued)
            ? to_route('courses.show', $course->slug)->with('flash', ['type' => 'danger', 'message' => __($issued)])
            : to_route('certificate.show', ['code' => $issued->formattedCode()])->with('flash', ['type' => 'success', 'message' => __('cert.issued')]);
    }

    /** Public: a school or an employer with the code checks the certificate without signing in. Without a code, the form to type it. */
    public function show(Request $request, ?string $code = null): Response|RedirectResponse
    {
        if ($code === null && ($typed = trim(self::text($request, 'c'))) !== '') {
            return to_route('certificate.show', ['code' => Certificate::findCode($typed)?->formattedCode() ?? mb_substr(str_replace('/', '', $typed), 0, 20) ?: '-'], 301);
        }
        $certificate = $code === null ? null : Certificate::findCode($code);
        $valid = $certificate && ! $certificate->revoked_at;
        $owner = $certificate && $request->user()?->id === $certificate->user_id;

        // Certificates are personal: not for search engines.
        return response()->view('certificates.show', [
            'certificate' => $certificate,
            'typed' => (string) $code,
            'valid' => $valid,
            'owner' => $owner,
            'badge' => $valid && Badge::available(),
        ], $certificate || $code === null ? 200 : 404, ['X-Robots-Tag' => 'noindex']);
    }
}
