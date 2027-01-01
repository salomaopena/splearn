<?php
/**
 * Schedule tab: plugin.php?id=cohorts
 * Students: their group, the dates of each module and quiz, and the private calendar link (iCal).
 * Teachers (cohorts.manage): create groups with their own dates and mentor, and put students in them.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$slug   = $course['slug'];
$manage = can('cohorts.manage');
$self   = plugin_url('cohorts');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) {
        http_response_code(403);
        exit;
    }
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    $action = (string) ($_POST['action'] ?? '');
    $gid    = (int) ($_POST['group'] ?? 0);
    // The group must belong to this course.
    $own = function () use ($gid, $slug): bool {
        $s = db()->prepare('SELECT 1 FROM cohorts_groups WHERE id = ? AND course_slug = ?');
        $s->execute([$gid, $slug]);
        return (bool) $s->fetchColumn();
    };
    if ($action === 'save') {
        $name   = trim((string) ($_POST['name'] ?? ''));
        $starts = (string) ($_POST['starts'] ?? '');
        $ends   = (string) ($_POST['ends'] ?? '');
        $mentor = (int) ($_POST['mentor'] ?? 0) ?: null;
        if ($mentor) {
            $s = db()->prepare("SELECT 1 FROM users WHERE id = ? AND role IN ('teacher', 'admin') AND status = 'active'");
            $s->execute([$mentor]);
            $mentor = $s->fetchColumn() ? $mentor : null;
        }
        if ($name === '' || mb_strlen($name) > 80 || !cohort_valid_date($starts) || !cohort_valid_date($ends) || $ends < $starts) {
            flash('danger', t('cohorts.err_group'));
            redirect($self);
        }
        if ($gid) {
            if (!$own()) {
                http_response_code(404);
                exit;
            }
            db()->prepare('UPDATE cohorts_groups SET name = ?, starts = ?, ends = ?, mentor_id = ? WHERE id = ?')->execute([$name, $starts, $ends, $mentor, $gid]);
        } else {
            db()->prepare('INSERT INTO cohorts_groups (course_slug, name, starts, ends, mentor_id) VALUES (?, ?, ?, ?, ?)')->execute([$slug, $name, $starts, $ends, $mentor]);
        }
        flash('success', t('cohorts.saved'));
        redirect($self);
    }
    if (!$own()) {
        http_response_code(404);
        exit;
    }
    if ($action === 'delete') {
        db()->prepare('DELETE FROM cohorts_groups WHERE id = ?')->execute([$gid]);
        flash('success', t('cohorts.deleted'));
    } elseif ($action === 'add') {
        // Only students with an active enrolment in this course; one group per course (moves them).
        $ids  = array_map('intval', (array) ($_POST['users'] ?? []));
        $ok   = array_column(course_participants($slug, [])['active'], 'id');
        $n    = 0;
        foreach (array_intersect($ids, array_map('intval', $ok)) as $uid) {
            db()->prepare('DELETE FROM cohorts_members WHERE course_slug = ? AND user_id = ?')->execute([$slug, $uid]);
            db()->prepare('INSERT INTO cohorts_members (group_id, course_slug, user_id) VALUES (?, ?, ?)')->execute([$gid, $slug, $uid]);
            $n++;
        }
        flash('success', t('cohorts.added', ['n' => $n]));
    } elseif ($action === 'remove') {
        db()->prepare('DELETE FROM cohorts_members WHERE group_id = ? AND user_id = ?')->execute([$gid, (int) ($_POST['user'] ?? 0)]);
        flash('success', t('cohorts.removed'));
    }
    redirect($self . '#g-' . $gid);
}

$mine     = cohort_of((int) $user['id'], $slug);
$dates    = course_dates($course, (int) $user['id']);
$schedule = $dates ? cohort_schedule($course, $dates) : [];
$today    = date('Y-m-d');
$groups   = $manage ? cohorts_list($slug) : [];
$mentors  = $manage ? db()->query("SELECT id, name FROM users WHERE role IN ('teacher', 'admin') AND status = 'active' ORDER BY name")->fetchAll() : [];
$inGroup  = [];
foreach ($groups as $g) {
    foreach ($g['members'] as $m) {
        $inGroup[(int) $m['id']] = $g['name'];
    }
}
$students = $manage ? course_participants($slug, [])['active'] : [];
$ical     = cohort_ical_url((int) $user['id']);

/** Form to create (no group) or edit a group. */
$groupForm = function (?array $g, array $mentors) use ($course): void {
    $id = $g ? (int) $g['id'] : 0; ?>
    <form method="post" class="coh-form">
      <?= csrf_field() ?>
      <input type="hidden" name="group" value="<?= $id ?>">
      <div class="coh-form__name">
        <label class="form-label" for="coh-n-<?= $id ?>"><?= e(t('cohorts.name')) ?></label>
        <input class="form-control" id="coh-n-<?= $id ?>" name="name" maxlength="80" required value="<?= e($g['name'] ?? '') ?>" placeholder="<?= e(t('cohorts.name_ph')) ?>">
      </div>
      <div>
        <label class="form-label" for="coh-s-<?= $id ?>"><?= e(t('cohorts.starts')) ?></label>
        <input class="form-control" type="date" id="coh-s-<?= $id ?>" name="starts" required value="<?= e($g['starts'] ?? ($course['starts'] ?? date('Y-m-d'))) ?>">
      </div>
      <div>
        <label class="form-label" for="coh-e-<?= $id ?>"><?= e(t('cohorts.ends')) ?></label>
        <input class="form-control" type="date" id="coh-e-<?= $id ?>" name="ends" required value="<?= e($g['ends'] ?? ($course['ends'] ?? date('Y-m-d', strtotime('+3 months')))) ?>">
      </div>
      <div>
        <label class="form-label" for="coh-m-<?= $id ?>"><?= e(t('cohorts.mentor')) ?></label>
        <select class="form-select" id="coh-m-<?= $id ?>" name="mentor">
          <option value="">—</option>
          <?php foreach ($mentors as $m): ?><option value="<?= (int) $m['id'] ?>"<?= (int) ($g['mentor_id'] ?? 0) === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="coh-form__btn"><button class="btn btn-sm btn-grad" name="action" value="save"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t($id ? 'cohorts.save' : 'cohorts.create')) ?></button></div>
    </form>
<?php };

render_page([
    'title'      => 'cohorts.tab',
    'active_tab' => 'cohorts.schedule',
    'styles'     => [plugin_asset('cohorts', 'cohorts.css')],
], function () use ($course, $mine, $dates, $schedule, $today, $manage, $groups, $mentors, $students, $inGroup, $ical, $self, $groupForm) { ?>
  <div class="coh">
    <section class="panel panel__body coh__mine" aria-labelledby="coh-mine">
      <h2 class="panel__title" id="coh-mine"><i class="bi bi-people" aria-hidden="true"></i> <?= e($mine ? t('cohorts.your_group', ['name' => $mine['name']]) : t('cohorts.course_dates')) ?></h2>
      <?php if ($dates): ?>
        <p class="mb-1"><strong><?= e(fmt_date(new DateTimeImmutable($dates['starts']))) ?> – <?= e(fmt_date(new DateTimeImmutable($dates['ends']))) ?></strong></p>
      <?php else: ?>
        <p class="text-body-secondary mb-1"><?= e(t('cohorts.no_dates')) ?></p>
      <?php endif; ?>
      <?php if ($mine && $mine['mentor_name']): ?>
        <p class="mb-0 text-body-secondary"><?= e(t('cohorts.mentor')) ?>: <strong class="text-body"><?= e($mine['mentor_name']) ?></strong>
          · <a href="mailto:<?= e($mine['mentor_email']) ?>"><?= e(t('cohorts.write')) ?></a></p>
      <?php endif; ?>
    </section>

    <?php if ($schedule): ?>
    <section class="panel coh__agenda" aria-labelledby="coh-agenda">
      <div class="panel__head"><h2 class="panel__title" id="coh-agenda"><i class="bi bi-calendar-week" aria-hidden="true"></i> <?= e(t('cohorts.agenda')) ?></h2></div>
      <ol class="coh-list">
        <?php $nextShown = false; foreach ($schedule as $it):
          $past = $it['date'] < $today; $isNext = !$past && !$nextShown; $nextShown = $nextShown || $isNext; ?>
          <li class="coh-item coh-item--<?= e($it['kind']) ?><?= $past ? ' is-past' : '' ?><?= $isNext ? ' is-next' : '' ?>">
            <time datetime="<?= e($it['date']) ?>"><?= e(fmt_date(new DateTimeImmutable($it['date']))) ?></time>
            <a href="<?= e(url($it['url'])) ?>"><?= e($it['title']) ?></a>
            <?php if ($isNext): ?><span class="coh-next"><?= e(t('cohorts.next')) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>
    <?php endif; ?>

    <section class="panel panel__body coh__sub" aria-labelledby="coh-sub">
      <h2 class="panel__title" id="coh-sub"><i class="bi bi-calendar-plus" aria-hidden="true"></i> <?= e(t('cohorts.subscribe')) ?></h2>
      <p class="text-body-secondary"><?= e(t('cohorts.subscribe_text')) ?></p>
      <div class="coh__sub-actions">
        <a class="btn btn-sm btn-grad" href="<?= e(preg_replace('#^https?://#', 'webcal://', $ical)) ?>"><i class="bi bi-calendar-plus me-1" aria-hidden="true"></i><?= e(t('cohorts.add_calendar')) ?></a>
        <a class="btn btn-sm btn-ghost" href="<?= e($ical . '&download=1') ?>"><i class="bi bi-download me-1" aria-hidden="true"></i><?= e(t('cohorts.download_ics')) ?></a>
      </div>
      <label class="form-label mt-3" for="coh-url"><?= e(t('cohorts.url_label')) ?></label>
      <div class="coh__url">
        <input class="form-control" id="coh-url" value="<?= e($ical) ?>" readonly>
        <button class="btn btn-ghost" type="button" data-copy="#coh-url" data-done="<?= e(t('cohorts.copied')) ?>"><i class="bi bi-clipboard" aria-hidden="true"></i><span class="visually-hidden"><?= e(t('cohorts.copy')) ?></span></button>
      </div>
      <small class="text-body-secondary"><?= e(t('cohorts.url_private')) ?></small>
    </section>

    <?php if ($manage): ?>
    <section class="coh__manage" aria-labelledby="coh-manage">
      <h2 class="h4 coh__h" id="coh-manage"><?= e(t('cohorts.groups')) ?></h2>
      <?php foreach ($groups as $g): ?>
        <details class="panel coh-group" id="g-<?= (int) $g['id'] ?>">
          <summary>
            <strong><?= e($g['name']) ?></strong>
            <span class="text-body-secondary"><?= e(fmt_date(new DateTimeImmutable($g['starts']))) ?> – <?= e(fmt_date(new DateTimeImmutable($g['ends']))) ?></span>
            <span class="counter"><?= count($g['members']) ?></span>
            <?php if ($g['mentor_name']): ?><small class="text-body-secondary"><?= e(t('cohorts.mentor')) ?>: <?= e($g['mentor_name']) ?></small><?php endif; ?>
          </summary>
          <div class="panel__body">
            <?php $groupForm($g, $mentors); ?>
            <h3 class="h6 mt-3"><?= e(t('cohorts.members')) ?></h3>
            <?php if (!$g['members']): ?><p class="text-body-secondary"><?= e(t('cohorts.no_members')) ?></p><?php endif; ?>
            <ul class="coh-members">
              <?php foreach ($g['members'] as $m): ?>
                <li>
                  <?= user_avatar((int) $m['id'], $m['name']) ?><span class="coh-members__who"><?= e($m['name']) ?><small><?= e($m['email']) ?></small></span>
                  <form method="post"><?= csrf_field() ?><input type="hidden" name="group" value="<?= (int) $g['id'] ?>"><input type="hidden" name="user" value="<?= (int) $m['id'] ?>">
                    <button class="btn btn-sm btn-ghost" name="action" value="remove"><?= e(t('cohorts.remove')) ?></button></form>
                </li>
              <?php endforeach; ?>
            </ul>
            <?php $free = array_filter($students, fn($s) => !isset($inGroup[(int) $s['id']]) || $inGroup[(int) $s['id']] !== $g['name']); ?>
            <?php if ($free): ?>
            <form method="post" class="coh-add">
              <?= csrf_field() ?><input type="hidden" name="group" value="<?= (int) $g['id'] ?>">
              <label class="form-label" for="coh-add-<?= (int) $g['id'] ?>"><?= e(t('cohorts.add_students')) ?></label>
              <select class="form-select" id="coh-add-<?= (int) $g['id'] ?>" name="users[]" multiple size="<?= min(6, count($free)) ?>">
                <?php foreach ($free as $s): ?>
                  <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?><?= isset($inGroup[(int) $s['id']]) ? ' · ' . e($inGroup[(int) $s['id']]) : '' ?></option>
                <?php endforeach; ?>
              </select>
              <small class="text-body-secondary"><?= e(t('cohorts.add_hint')) ?></small>
              <button class="btn btn-sm btn-grad" name="action" value="add"><?= e(t('cohorts.add')) ?></button>
            </form>
            <?php endif; ?>
            <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="group" value="<?= (int) $g['id'] ?>">
              <button class="btn btn-sm btn-ghost text-danger" name="action" value="delete" data-confirm="<?= e(t('cohorts.confirm_delete')) ?>"><i class="bi bi-trash3 me-1" aria-hidden="true"></i><?= e(t('cohorts.delete')) ?></button></form>
          </div>
        </details>
      <?php endforeach; ?>
      <details class="panel coh-group coh-group--new"<?= $groups ? '' : ' open' ?>>
        <summary><i class="bi bi-plus-lg" aria-hidden="true"></i> <strong><?= e(t('cohorts.new')) ?></strong></summary>
        <div class="panel__body"><?php $groupForm(null, $mentors); ?></div>
      </details>
    </section>
    <?php endif; ?>
  </div>
  <script>
    document.querySelectorAll('[data-copy]').forEach(function (b) {
      b.addEventListener('click', function () {
        var input = document.querySelector(b.dataset.copy);
        input.select();
        (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).catch(function () { document.execCommand('copy'); })
          .then(function () { b.querySelector('i').className = 'bi bi-clipboard-check'; b.title = b.dataset.done; });
      });
    });
  </script>
<?php });
