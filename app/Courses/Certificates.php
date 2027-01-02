<?php

namespace App\Courses;

use App\Models\Certificate;
use App\Models\User;
use App\Support\Notifications;
use Illuminate\Database\UniqueConstraintViolationException;

/** When a student may have the certificate of a course, and issuing it. */
class Certificates
{
    public function __construct(private readonly Enrolments $enrolments, private readonly Grades $grades) {}

    /** What is missing, as a translation key. Null = the certificate can be issued now. */
    public function blocker(User $user, Course $course): ?string
    {
        $minimum = $course->certificateGrade();

        return match (true) {
            ! $course->hasCertificate() => 'cert.err_disabled',
            $this->enrolments->status($user, $course) !== 'active' => 'cert.err_enrolled',
            count($this->enrolments->lessonsDone($user, $course)) < count($course->lessonIds()) => 'cert.err_incomplete',
            $minimum !== null && Grades::average($course, $this->grades->results($user, $course)) < $minimum => 'cert.err_grade',
            default => null,
        };
    }

    /**
     * Issues the certificate, or returns the one the student already has. A revoked one is not issued again.
     *
     * @return Certificate|string a translation key when it is not possible
     */
    public function issue(User $user, Course $course): Certificate|string
    {
        if ($certificate = Certificate::ownedBy($user, $course)) {
            return $certificate->revoked_at ? 'cert.err_revoked' : $certificate;
        }
        if ($problem = $this->blocker($user, $course)) {
            return $problem;
        }
        for ($try = 1; ; $try++) {
            try {
                $certificate = Certificate::create([
                    'code' => Certificate::newCode(),
                    'user_id' => $user->id,
                    'course_slug' => $course->slug,
                    'student_name' => $user->name,
                    'course_title' => json_encode($course->data['title'], JSON_UNESCAPED_UNICODE),
                    'instructor' => $course->instructor(),
                    'hours' => $course->hours(),
                    'lessons' => count($course->lessonIds()),
                    'issued_at' => now(),
                ]);
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($existing = Certificate::ownedBy($user, $course)) {
                    return $existing;                     // the button was pressed twice
                }
                if ($try === 5) {
                    throw $e;
                }
            }
        }
        Notifications::send($user, 'cert_issued', ['course' => $course->slug, 'code' => $certificate->formattedCode()]);

        return $certificate;
    }

    /** The public page then says that it is not valid. */
    public function revoke(Certificate $certificate, User $by): void
    {
        if (! $certificate->revoked_at) {
            $certificate->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id])->save();
            Notifications::send($certificate->user, 'cert_revoked', ['course' => $certificate->course_slug]);
        }
    }

    public function restore(Certificate $certificate): void
    {
        if ($certificate->revoked_at) {
            $certificate->forceFill(['revoked_at' => null, 'revoked_by' => null])->save();
            Notifications::send($certificate->user, 'cert_restored', ['course' => $certificate->course_slug]);
        }
    }
}
