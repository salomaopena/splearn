# Plain PHP code still to be moved to Laravel

Nothing in this folder runs: the files it depended on were replaced by the Laravel version and deleted. It is here to be read while each part is moved, and every file goes away once Laravel does the same. Plan: [docs/ROADMAP.md](../docs/ROADMAP.md#passagem-para-laravel). To run the old version, use commit `ef74fba`.

| Stage | Files |
|---|---|
| 3 | `badge.php`, `certificate.php`, `pages/{quizzes,grades,certificates,reports}.php`, `includes/{quiz,certificates,badges,qr,reports,risk}.php` |
| 4 | `plugin.php`, `api/video-upload.php`, `pages/{course-edit,participants}.php`, `pages/admin/`, `includes/{course_editor,hooks,images,license,plugins,themes}.php`, `config/license.php`, `tools/` |

One exception works: `php legacy/tools/license.php`, which signs the licences of the paid modules (maintainer only).
