<?php
/**
 * Certificates of completion (table `certificates`, database/migrations/006_certificates.sql).
 *
 * A student who completed every lesson of a course gets a certificate with a public code.
 * Anyone can check it at certificate.php?c=CODE (no sign-in): a school, an employer.
 * Courses turn it off with "certificate": false in course.json. Teachers can revoke one in Participants.
 *
 * The student's name, the course title and the workload are copied when the certificate is issued.
 */
const CERT_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';   // no 0/O, 1/I/L: easy to read aloud and type

function course_has_certificate(array $course): bool
{
    return ($course['certificate'] ?? true) !== false;
}

/** 12 random characters (about 59 bits): impossible to guess, short enough to type. */
function certificate_new_code(): string
{
    $code = '';
    $max  = strlen(CERT_ALPHABET) - 1;
    for ($i = 0; $i < 12; $i++) {
        $code .= CERT_ALPHABET[random_int(0, $max)];
    }
    return $code;
}

/** XXXX-XXXX-XXXX for people; the database keeps it without dashes. */
function certificate_code_format(string $code): string
{
    return implode('-', str_split($code, 4));
}

/** Code typed by a person: dashes, spaces and lower case are fine. Returns null when it cannot be a code. */
function certificate_code_clean(?string $input): ?string
{
    $code = strtoupper(preg_replace('/[\s-]+/', '', (string) $input));
    return preg_match('/^[' . CERT_ALPHABET . ']{12}$/', $code) ? $code : null;
}

/** Certificate of a user in a course (also revoked ones), or null. */
function certificate_of(int $userId, string $slug): ?array
{
    try {
        $stmt = db()?->prepare('SELECT * FROM certificates WHERE user_id = ? AND course_slug = ?');
        $stmt?->execute([$userId, $slug]);
        return ($stmt?->fetch()) ?: null;
    } catch (PDOException $e) {                        // table missing: run php database/install.php
        error_log('[certificates] ' . $e->getMessage());
        return null;
    }
}

function certificate_by_code(?string $input): ?array
{
    $code = certificate_code_clean($input);
    if (!$code || !db()) {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT * FROM certificates WHERE code = ?');
        $stmt->execute([$code]);
        return $stmt->fetch() ?: null;
    } catch (PDOException) {
        return null;
    }
}

/** Certificates of the signed-in user, newest first. */
function my_certificates(): array
{
    $user = current_user();
    if (!$user || !db()) {
        return [];
    }
    try {
        $stmt = db()->prepare('SELECT * FROM certificates WHERE user_id = ? ORDER BY issued_at DESC');
        $stmt->execute([$user['id']]);
        return $stmt->fetchAll();
    } catch (PDOException) {
        return [];
    }
}

/** Certificates of a course keyed by user id (Participants page). */
function course_certificates(string $slug): array
{
    try {
        $stmt = db()?->prepare('SELECT * FROM certificates WHERE course_slug = ?');
        $stmt?->execute([$slug]);
        return array_column($stmt?->fetchAll() ?: [], null, 'user_id');
    } catch (PDOException) {
        return [];
    }
}

/**
 * Can the signed-in user get the certificate of this course now?
 * Returns null when yes, otherwise the reason as a translation key.
 */
function certificate_blocker(array $course): ?string
{
    if (!course_has_certificate($course)) {
        return 'cert.err_disabled';
    }
    if (enrollment_status($course['slug']) !== 'active') {
        return 'cert.err_enrolled';
    }
    $ids  = array_column(course_lessons($course), 'id');
    $done = array_intersect($ids, course_done_ids($course));
    if (count($done) !== count($ids) || !$ids) {
        return 'cert.err_incomplete';
    }
    $min = quiz_certificate_grade($course);
    return $min !== null && quiz_course_grade($course, current_user()['id']) < $min ? 'cert.err_grade' : null;
}

/**
 * Issues the certificate of the signed-in user (or returns the one already issued).
 * Returns [certificate, null] or [null, error key]. A revoked certificate is not issued again.
 */
function certificate_issue(array $course): array
{
    $user = current_user();
    if ($existing = certificate_of($user['id'], $course['slug'])) {
        return $existing['revoked_at'] ? [null, 'cert.err_revoked'] : [$existing, null];
    }
    if ($why = certificate_blocker($course)) {
        return [null, $why];
    }
    $totals = course_totals($course);
    $insert = db()->prepare(
        'INSERT INTO certificates (code, user_id, course_slug, student_name, course_title, instructor, hours, lessons)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    for ($try = 0; $try < 5; $try++) {                 // a repeated code is astronomically rare, but possible
        try {
            $insert->execute([
                certificate_new_code(), $user['id'], $course['slug'], $user['name'],
                json_encode($course['title'], JSON_UNESCAPED_UNICODE),
                ($course['instructor'] ?? '') ?: null, $totals['hours'], $totals['lessons'],
            ]);
            break;
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062 || str_contains($e->getMessage(), 'uq_certificates_user_course')) {
                throw $e;
            }
        }
    }
    $cert = certificate_of($user['id'], $course['slug']);
    hook_emit('certificate.issued', ['user_id' => $user['id'], 'course' => $course['slug'], 'code' => $cert['code']]);
    return [$cert, null];
}

/** Revokes or restores a certificate (teachers). */
function certificate_set_revoked(int $userId, string $slug, bool $revoked, int $by): bool
{
    $stmt = db()->prepare($revoked
        ? 'UPDATE certificates SET revoked_at = NOW(), revoked_by = ? WHERE user_id = ? AND course_slug = ? AND revoked_at IS NULL'
        : 'UPDATE certificates SET revoked_at = NULL, revoked_by = NULL WHERE user_id = ? AND course_slug = ? AND revoked_at IS NOT NULL');
    $stmt->execute($revoked ? [$by, $userId, $slug] : [$userId, $slug]);
    if ($stmt->rowCount() > 0) {
        hook_emit($revoked ? 'certificate.revoked' : 'certificate.restored', ['user_id' => $userId, 'course' => $slug, 'by' => $by]);
        return true;
    }
    return false;
}

/** Course title stored in a certificate, in the current language. */
function certificate_title(array $cert): string
{
    $title = json_decode($cert['course_title'], true);
    return tr(is_array($title) || is_string($title) ? $title : (string) $cert['course_title']);
}

function certificate_url(array $cert): string
{
    return url('certificate.php?c=' . certificate_code_format($cert['code']));
}

/**
 * Full URL printed on the certificate. Uses config/app.php "public_url" when set (recommended in production:
 * the Host header of a request can be forged); otherwise the address the page was opened with.
 */
function certificate_absolute_url(array $cert): string
{
    if ($public = config('app')['public_url'] ?? null) {
        return rtrim($public, '/') . '/certificate.php?c=' . certificate_code_format($cert['code']);
    }
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . certificate_url($cert);
}
