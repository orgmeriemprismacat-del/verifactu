<?php
declare(strict_types=1);
require_once __DIR__ . '/ApplicationErrorNotificationJournal.php';

/** Persist a source cursor only AFTER every upsert has committed. Crash replays are safe. */
final class ApplicationErrorNotificationImporter
{
    public static function run(string $directory, string $source, callable $fetch, callable $publish): array
    {
        if (!in_array($source, ['WEB','INTRANET'], true) || realpath($directory) !== $directory) {
            throw new DomainException('ERROR_IMPORT_PATH_INVALID');
        }
        $path = $directory . '/' . strtolower($source) . '.cursor';
        if (is_link($path) || is_link($path . '.lock')) throw new RuntimeException('ERROR_IMPORT_UNSAFE_CURSOR');
        $mask = umask(0077);
        try { $lock = @fopen($path . '.lock', 'c+b'); } finally { umask($mask); }
        if ($lock === false) throw new RuntimeException('ERROR_IMPORT_LOCK_UNAVAILABLE');
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('ERROR_IMPORT_ALREADY_RUNNING');
            $cursor = ['stream' => null, 'offset' => 0];
            if (file_exists($path)) {
                $bytes = file_get_contents($path, false, null, 0, 257);
                if ($bytes === false || strlen($bytes) > 256) throw new RuntimeException('ERROR_IMPORT_CURSOR_INVALID');
                $cursor = json_decode($bytes, true, 4, JSON_THROW_ON_ERROR);
                self::cursor($cursor);
            }
            $count = 0;
            for ($pageNumber = 1; $pageNumber <= 20; ++$pageNumber) {
                $page = $fetch($cursor);
                self::page($page, $cursor);
                foreach ($page['events'] as $event) $publish($event);
                $next = ['stream' => $page['stream'], 'offset' => $page['offset']];
                self::save($path, $next);
                $cursor = $next;
                $count += count($page['events']);
                if (!$page['has_more']) break;
            }
            return ['projected' => $count, 'has_more' => $page['has_more']];
        } finally { fclose($lock); }
    }

    private static function cursor(mixed $cursor): void
    {
        if (!is_array($cursor) || array_keys($cursor) !== ['stream','offset']
            || !is_int($cursor['offset']) || $cursor['offset'] < 0 || $cursor['offset'] > ApplicationErrorNotificationJournal::MAX_BYTES
            || ($cursor['stream'] !== null && (!is_string($cursor['stream'])
                || preg_match('/^[a-f0-9]{32}$/D', $cursor['stream']) !== 1))
            || ($cursor['stream'] === null && $cursor['offset'] !== 0)) {
            throw new RuntimeException('ERROR_IMPORT_CURSOR_INVALID');
        }
    }

    private static function page(mixed $page, array $cursor): void
    {
        if (!is_array($page)) throw new RuntimeException('ERROR_IMPORT_RESPONSE_INVALID');
        $keys = array_keys($page); sort($keys);
        if ($keys !== ['events','has_more','offset','stream'] || !is_bool($page['has_more'])
            || !is_array($page['events']) || !array_is_list($page['events']) || count($page['events']) > 100) {
            throw new RuntimeException('ERROR_IMPORT_RESPONSE_INVALID');
        }
        self::cursor(['stream' => $page['stream'], 'offset' => $page['offset']]);
        if (($cursor['stream'] !== null && $cursor['stream'] !== $page['stream'])
            || $page['offset'] < $cursor['offset']
            || ($page['events'] !== [] && ($page['stream'] === null || $page['offset'] <= $cursor['offset']))
            || ($page['has_more'] && $page['events'] === [])) {
            throw new RuntimeException('ERROR_IMPORT_STREAM_CHANGED');
        }
        foreach ($page['events'] as $event) {
            if (!is_array($event)) throw new RuntimeException('ERROR_IMPORT_EVENT_INVALID');
            ApplicationErrorNotificationJournal::validateEvent($event);
        }
    }

    private static function save(string $path, array $cursor): void
    {
        $tmp = tempnam(dirname($path), '.cursor-');
        if ($tmp === false) throw new RuntimeException('ERROR_IMPORT_CURSOR_WRITE_FAILED');
        try {
            $json = json_encode($cursor, JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json, LOCK_EX) !== strlen($json) || !rename($tmp, $path)) {
                throw new RuntimeException('ERROR_IMPORT_CURSOR_WRITE_FAILED');
            }
        } finally { if (file_exists($tmp)) unlink($tmp); }
    }
}
