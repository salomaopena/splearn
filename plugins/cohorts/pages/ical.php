<?php
/**
 * Private calendar feed (iCal) of a user: plugin.php?id=cohorts&page=ical&u=ID&k=TOKEN
 * Calendar apps fetch it without a session, so the link itself is the key (HMAC of the user id).
 * It only lists dates and titles of the user's courses: nothing personal beyond that.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$uid   = (int) ($_GET['u'] ?? 0);
$token = (string) ($_GET['k'] ?? '');
$stmt  = db()->prepare("SELECT id, lang FROM users WHERE id = ? AND status = 'active'");
$stmt->execute([$uid]);
$who = $stmt->fetch();
if (!$who || !cohort_ical_token_ok($uid, $token)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Not found\n");
}
$lang = isset(config('app')['languages'][$who['lang'] ?? '']) ? $who['lang'] : config('app')['default_lang'];
$ics  = cohort_ics(cohort_user_schedule($uid, $lang), t_lang($lang, 'cohorts.calendar_name', ['app' => config('app')['name']]));

header('Content-Type: text/calendar; charset=utf-8');
header('Cache-Control: private, max-age=3600');
header('X-Robots-Tag: noindex');
if (isset($_GET['download'])) {
    header('Content-Disposition: attachment; filename="agenda.ics"');
}
echo $ics;
