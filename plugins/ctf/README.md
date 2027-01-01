# CTF challenges (`ctf`)

Hands-on security challenges (Capture the Flag) inside each course. The teacher writes a statement and, optionally, a link to a lab. Students find the flag and submit it in the **Challenges** tab.

## Rules

- **Flags** are never stored. Only an HMAC-SHA256 is kept, keyed with `storage/ctf.key`, which is created on first use and is not in git. Copy that key along with the database: without it, the flags must be typed again in the editor. Flags are case sensitive, and spaces around them are ignored.
- **Points**: a solve is worth the challenge's points minus the cost of the hints opened before it, and never less than 0. Hints opened after the solve cost nothing.
- **Tries**: at most 8 wrong answers per challenge and 25 in total every 10 minutes. Then even the right flag has to wait. Only the time of each wrong answer is kept, never the text. These rows are deleted after a day.
- **Scoreboard**: students only, ranked by points, with the earliest last solve breaking ties. Classmates see a short name ("Ana V."), and each student can leave the scoreboard. Teachers see full names.
- **Drafts**: a challenge that is not published is visible only to teachers (`ctf.manage`).

## Editor

`plugin.php?id=ctf&page=edit`. Each challenge has a title, category, points (1–1000), statement, lab address (http/https), flag, up to 3 hints with a cost, a published flag and an order. The statement is plain text: a blank line starts a paragraph, and `backticks` show as code. When editing, leave the flag empty to keep the current one.

## For other plugins

When a flag is right, the event `ctf.solved` (`user_id`, `course`, `challenge`, `points`) is emitted. It can be used for badges, messages and similar.

## Tables

`ctf_challenges`, `ctf_hints`, `ctf_unlocks`, `ctf_solves`, `ctf_misses`, `ctf_hidden`. Deleting a challenge deletes its hints and scores. Disabling the plugin keeps everything.

## Labs

The plugin does not run labs. Point `lab_url` at your own environment, for example a container per class, a deliberately vulnerable app, or a file to download. Only use systems you are allowed to attack.
