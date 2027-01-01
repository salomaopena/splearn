<?php
/**
 * CTF challenges: data access and rules.
 *
 * - The flag is never stored: only ctf_flag_hash() (HMAC-SHA256, key in storage/ctf.key). Losing that key means
 *   typing the flags again in the editor.
 * - Points of a solve = challenge points − cost of the hints the student opened before solving (never below 0).
 * - Tries: at most CTF_MISSES_PER_CHALLENGE wrong answers per challenge, and CTF_MISSES_TOTAL in all, every 10 minutes.
 * - Scoreboard: students only; others see "Ana V."; anyone can leave it (ctf_hidden).
 */

const CTF_MISSES_PER_CHALLENGE = 8;
const CTF_MISSES_TOTAL         = 25;
const CTF_WINDOW               = 600;          // seconds

function ctf_flag_hash(string $flag): string
{
    return hash_hmac('sha256', trim($flag), secret_key('ctf'));
}

/** Challenges of a course, with what the user did. Teachers also get drafts. */
function ctf_challenges(string $slug, int $userId, bool $drafts = false): array
{
    $stmt = db()->prepare('SELECT c.id, c.title, c.category, c.points, c.position, c.published,
            (SELECT COUNT(*) FROM ctf_solves s JOIN users u ON u.id = s.user_id AND u.role = \'student\' WHERE s.challenge_id = c.id) AS solves,
            (SELECT s.points FROM ctf_solves s WHERE s.challenge_id = c.id AND s.user_id = ?) AS mine
        FROM ctf_challenges c WHERE c.course_slug = ?' . ($drafts ? '' : ' AND c.published = 1') . '
        ORDER BY c.position, c.id');
    $stmt->execute([$userId, $slug]);
    return $stmt->fetchAll();
}

/** One challenge of the course (published only, unless $drafts). */
function ctf_challenge(int $id, string $slug, bool $drafts = false): ?array
{
    $stmt = db()->prepare('SELECT * FROM ctf_challenges WHERE id = ? AND course_slug = ?' . ($drafts ? '' : ' AND published = 1'));
    $stmt->execute([$id, $slug]);
    return $stmt->fetch() ?: null;
}

/** Hints of a challenge; 'open' says whether the user unlocked each one. */
function ctf_hints(int $challengeId, int $userId): array
{
    $stmt = db()->prepare('SELECT h.id, h.body, h.cost, h.position, (u.user_id IS NOT NULL) AS open
        FROM ctf_hints h LEFT JOIN ctf_unlocks u ON u.hint_id = h.id AND u.user_id = ?
        WHERE h.challenge_id = ? ORDER BY h.position, h.id');
    $stmt->execute([$userId, $challengeId]);
    return $stmt->fetchAll();
}

/** Solve of a user, or null. */
function ctf_solve(int $userId, int $challengeId): ?array
{
    $stmt = db()->prepare('SELECT points, solved_at FROM ctf_solves WHERE user_id = ? AND challenge_id = ?');
    $stmt->execute([$userId, $challengeId]);
    return $stmt->fetch() ?: null;
}

/** Points the user would get now (after the hints opened so far). */
function ctf_points_now(array $challenge, int $userId): int
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(h.cost), 0) FROM ctf_hints h JOIN ctf_unlocks u ON u.hint_id = h.id AND u.user_id = ? WHERE h.challenge_id = ?');
    $stmt->execute([$userId, (int) $challenge['id']]);
    return max(0, (int) $challenge['points'] - (int) $stmt->fetchColumn());
}

/** Wrong answers in the last 10 minutes: [this challenge, all challenges]. */
function ctf_misses(int $userId, int $challengeId): array
{
    // Database clock on both sides (created_at is CURRENT_TIMESTAMP; PHP may use another time zone).
    db()->exec('DELETE FROM ctf_misses WHERE created_at < NOW() - INTERVAL 1 DAY');
    $stmt = db()->prepare('SELECT COALESCE(SUM(challenge_id = ?), 0), COUNT(*) FROM ctf_misses WHERE user_id = ? AND created_at >= NOW() - INTERVAL ' . CTF_WINDOW . ' SECOND');
    $stmt->execute([$challengeId, $userId]);
    [$one, $all] = $stmt->fetch(PDO::FETCH_NUM);
    return [(int) $one, (int) $all];
}

/**
 * Checks a flag. Returns 'solved' (with points), 'already', 'wrong' (with tries left) or 'wait'.
 * @return array{0:string,1:int}
 */
function ctf_submit(int $userId, array $challenge, string $flag): array
{
    $cid = (int) $challenge['id'];
    if ($s = ctf_solve($userId, $cid)) {
        return ['already', (int) $s['points']];
    }
    [$one, $all] = ctf_misses($userId, $cid);
    if ($one >= CTF_MISSES_PER_CHALLENGE || $all >= CTF_MISSES_TOTAL) {
        return ['wait', 0];
    }
    $flag = trim($flag);
    if ($flag === '' || mb_strlen($flag) > 200 || !hash_equals((string) $challenge['flag_hash'], ctf_flag_hash($flag))) {
        db()->prepare('INSERT INTO ctf_misses (user_id, challenge_id) VALUES (?, ?)')->execute([$userId, $cid]);
        return ['wrong', max(0, CTF_MISSES_PER_CHALLENGE - $one - 1)];
    }
    $points = ctf_points_now($challenge, $userId);
    db()->prepare('INSERT IGNORE INTO ctf_solves (user_id, challenge_id, points) VALUES (?, ?, ?)')->execute([$userId, $cid, $points]);
    hook_emit('ctf.solved', ['user_id' => $userId, 'course' => $challenge['course_slug'], 'challenge' => $cid, 'points' => $points]);
    return ['solved', $points];
}

/** "Ana Maria Ventura" → "Ana V." */
function ctf_short_name(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [''];
    $first = $parts[0];
    $last  = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) . '.' : '';
    return trim("$first $last");
}

/**
 * Scoreboard of a course: students with at least one solve, best first (ties: who got there first).
 * Hidden students are left out, except the viewer themself.
 */
function ctf_board(string $slug, int $viewerId, bool $fullNames, int $limit = 50): array
{
    $stmt = db()->prepare('SELECT u.id, u.name, SUM(s.points) AS score, COUNT(*) AS solves, MAX(s.solved_at) AS last
        FROM ctf_solves s
        JOIN ctf_challenges c ON c.id = s.challenge_id AND c.course_slug = ? AND c.published = 1
        JOIN users u ON u.id = s.user_id AND u.role = \'student\'
        LEFT JOIN ctf_hidden h ON h.user_id = u.id
        WHERE h.user_id IS NULL OR u.id = ?
        GROUP BY u.id, u.name ORDER BY score DESC, last ASC LIMIT ' . (int) $limit);
    $stmt->execute([$slug, $viewerId]);
    $rows = [];
    $rank = 0;
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = ['rank' => ++$rank, 'id' => (int) $r['id'], 'name' => $fullNames ? $r['name'] : ctf_short_name($r['name']),
                   'score' => (int) $r['score'], 'solves' => (int) $r['solves'], 'me' => (int) $r['id'] === $viewerId];
    }
    return $rows;
}

function ctf_hidden(int $userId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM ctf_hidden WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (bool) $stmt->fetchColumn();
}

/** Challenge text: plain text, blank lines make paragraphs, `code` becomes <code>. */
function ctf_text_html(string $text): string
{
    $html = '';
    foreach (preg_split("/\R{2,}/", trim($text)) as $para) {
        $p = nl2br(e($para), false);
        $html .= '<p>' . preg_replace('/`([^`\n]+)`/', '<code>$1</code>', $p) . '</p>';
    }
    return $html;
}

/** A lab address must be http(s). */
function ctf_valid_url(string $url): bool
{
    return $url === '' || (filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url));
}
