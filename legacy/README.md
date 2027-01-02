# Plain PHP code still to be moved to Laravel

Nothing in this folder runs: the files it depended on were replaced by the Laravel version and deleted. It is here to be read while each part is moved, and every file goes away once Laravel does the same. Plan: [docs/ROADMAP.md](../docs/ROADMAP.md#passagem-para-laravel). To run the old version, use commit `ef74fba`.

| Stage | Files |
|---|---|
| 4 | `plugin.php`, `api/video-upload.php`, `pages/course-edit.php`, `pages/admin/{plugins,themes}.php`, `includes/{course_editor,hooks,images,license,plugins,themes}.php`, `config/license.php`, `tools/` |

One exception works: `php legacy/tools/license.php`, which signs the licences of the paid modules (maintainer only).
