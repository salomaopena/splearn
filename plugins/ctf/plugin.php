<?php
/**
 * CTF challenges. No listeners yet: it loads its library for the pages and emits "ctf.solved"
 * (user_id, course, challenge, points) when a flag is right, for other plugins (badges, messages…).
 * @var array $plugin this plugin's manifest
 */
require_once __DIR__ . '/lib.php';
