<?php
/**
 * Events ("hooks") between the core and plugins. The event names and payloads are part of the
 * plugin contract in docs/PLUGINS.md, so they stay the same in any future implementation (e.g. Python).
 *
 *   hook_on('lesson.completed', function (array $e) { ... }, 10);  // listen (lower priority runs first)
 *   hook_emit('lesson.completed', ['user_id' => 1, ...]);          // action: notify, return value ignored
 *   $menus = hook_filter('menus', $menus);                         // filter: each listener returns the new value
 *
 * Payloads are plain arrays of scalars/arrays (JSON-compatible): no objects, no PDO, no closures.
 */

function hook_on(string $event, callable $listener, int $priority = 10): void
{
    $GLOBALS['__hooks'][$event][$priority][] = $listener;
}

/** Listeners of an event, in priority order. */
function hook_listeners(string $event): array
{
    $byPriority = $GLOBALS['__hooks'][$event] ?? [];
    ksort($byPriority);
    return $byPriority ? array_merge(...array_values($byPriority)) : [];
}

/**
 * Action: tells every listener that something happened.
 * A failing plugin is logged and skipped: it never breaks the page or the request of the core.
 */
function hook_emit(string $event, array $payload = []): void
{
    foreach (hook_listeners($event) as $listener) {
        try {
            $listener($payload);
        } catch (Throwable $e) {
            error_log("[hook $event] " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }
}

/** Filter: passes a value through every listener; each returns the (possibly changed) value. */
function hook_filter(string $event, mixed $value, array $context = []): mixed
{
    foreach (hook_listeners($event) as $listener) {
        try {
            $value = $listener($value, $context);
        } catch (Throwable $e) {
            error_log("[hook $event] " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }
    return $value;
}
