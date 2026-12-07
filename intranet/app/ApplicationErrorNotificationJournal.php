<?php
declare(strict_types=1);

/** Portable private journal. Canonical source: intranet/app; WEB carries an exact copy. */
final class ApplicationErrorNotificationJournal
{
    public const MAX_BYTES = 67108864;

    public static function directory(string $applicationRoot): string
    {
        $root = realpath($applicationRoot);
        $private = realpath($applicationRoot . '/private');
        $public = realpath($applicationRoot . '/public');
        if ($root === false || $private !== $root . '/private' || $public !== $root . '/public') {
            throw new RuntimeException('ERROR_JOURNAL_PRIVATE_ROOT_REQUIRED');
        }
        $documentRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;
        if ($documentRoot !== false && $documentRoot !== $root . '/public'
            && ($private === $documentRoot || str_starts_with($private, $documentRoot . '/'))) {
            throw new RuntimeException('ERROR_JOURNAL_PUBLIC_PATH_REFUSED');
        }
        $dir = $private . '/notifications';
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            throw new RuntimeException('ERROR_JOURNAL_DIRECTORY_UNAVAILABLE');
        }
        if (is_link($dir) || realpath($dir) !== $dir) {
            throw new RuntimeException('ERROR_JOURNAL_UNSAFE_DIRECTORY');
        }
        return $dir;
    }

    /** The ID is persisted once; import retries reuse it. No raw diagnostics are accepted. */
    public static function append(string $applicationRoot, string $code, string $severity): string
    {
        $event = [
            'event_id' => bin2hex(random_bytes(16)), 'code' => $code, 'severity' => $severity,
            'occurred_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ];
        self::validateEvent($event);
        $path = self::directory($applicationRoot) . '/errors.jsonl';
        if (is_link($path)) throw new RuntimeException('ERROR_JOURNAL_UNSAFE_FILE');
        $mask = umask(0077);
        try { $file = @fopen($path, 'c+b'); } finally { umask($mask); }
        if ($file === false) throw new RuntimeException('ERROR_JOURNAL_UNAVAILABLE');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('ERROR_JOURNAL_LOCK_FAILED');
            $size = fstat($file)['size'];
            if ($size === 0) {
                self::write($file, json_encode(['stream' => bin2hex(random_bytes(16))], JSON_THROW_ON_ERROR) . "\n");
            }
            rewind($file);
            self::header($file);
            fseek($file, 0, SEEK_END);
            $before = ftell($file);
            $line = json_encode($event, JSON_THROW_ON_ERROR) . "\n";
            if ($before + strlen($line) > self::MAX_BYTES) throw new RuntimeException('ERROR_JOURNAL_CAPACITY_REACHED');
            try {
                self::write($file, $line);
                if (!fflush($file) || !fsync($file)) throw new RuntimeException('ERROR_JOURNAL_FLUSH_FAILED');
            } catch (Throwable $error) {
                ftruncate($file, $before);
                throw $error;
            }
        } finally { fclose($file); }
        return $event['event_id'];
    }

    /** A stream change or a partial/corrupt record stops import rather than skipping events. */
    public static function page(string $applicationRoot, ?string $stream, int $offset, int $limit = 50): array
    {
        if ($offset < 0 || $offset > self::MAX_BYTES || $limit < 1 || $limit > 100
            || ($stream !== null && preg_match('/^[a-f0-9]{32}$/D', $stream) !== 1)
            || ($stream === null && $offset !== 0)) {
            throw new DomainException('ERROR_JOURNAL_CURSOR_INVALID');
        }
        $path = self::directory($applicationRoot) . '/errors.jsonl';
        if (is_link($path)) throw new RuntimeException('ERROR_JOURNAL_UNSAFE_FILE');
        if (!file_exists($path)) {
            if ($offset !== 0 || $stream !== null) throw new RuntimeException('ERROR_JOURNAL_STREAM_MISSING');
            return ['stream' => null, 'offset' => 0, 'events' => [], 'has_more' => false];
        }
        $file = @fopen($path, 'rb');
        if ($file === false) throw new RuntimeException('ERROR_JOURNAL_UNAVAILABLE');
        try {
            if (!flock($file, LOCK_SH)) throw new RuntimeException('ERROR_JOURNAL_LOCK_FAILED');
            $current = self::header($file);
            $start = ftell($file);
            $size = fstat($file)['size'];
            if (($stream !== null && !hash_equals($current, $stream)) || $offset > $size
                || ($offset !== 0 && $offset < $start)) {
                throw new RuntimeException('ERROR_JOURNAL_STREAM_CHANGED');
            }
            if ($offset !== 0) {
                fseek($file, $offset - 1);
                if (fread($file, 1) !== "\n") throw new DomainException('ERROR_JOURNAL_OFFSET_INVALID');
            }
            $events = [];
            while (count($events) < $limit && ftell($file) < $size) {
                $line = fgets($file, 1024);
                if (!is_string($line) || !str_ends_with($line, "\n")) throw new RuntimeException('ERROR_JOURNAL_RECORD_INCOMPLETE');
                $event = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
                if (!is_array($event)) throw new DomainException('ERROR_JOURNAL_RECORD_INVALID');
                self::validateEvent($event);
                $events[] = $event;
            }
            return ['stream' => $current, 'offset' => ftell($file), 'events' => $events, 'has_more' => ftell($file) < $size];
        } finally { fclose($file); }
    }

    public static function validateEvent(array $event): void
    {
        $keys = array_keys($event); sort($keys);
        if ($keys !== ['code','event_id','occurred_at','severity']
            || !is_string($event['event_id']) || preg_match('/^[a-f0-9]{32}$/D', $event['event_id']) !== 1
            || !is_string($event['code']) || preg_match('/^[A-Z0-9_-]{1,80}$/D', $event['code']) !== 1
            || !in_array($event['severity'], ['LOW','MEDIUM','HIGH','CRITICAL'], true)
            || !is_string($event['occurred_at'])) throw new DomainException('ERROR_JOURNAL_EVENT_INVALID');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $event['occurred_at'], new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d H:i:s.u') !== $event['occurred_at']) {
            throw new DomainException('ERROR_JOURNAL_DATE_INVALID');
        }
    }

    private static function header($file): string
    {
        $line = fgets($file, 128);
        if (!is_string($line) || !str_ends_with($line, "\n")) throw new RuntimeException('ERROR_JOURNAL_HEADER_INVALID');
        $header = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($header) || array_keys($header) !== ['stream'] || !is_string($header['stream'])
            || preg_match('/^[a-f0-9]{32}$/D', $header['stream']) !== 1) throw new RuntimeException('ERROR_JOURNAL_HEADER_INVALID');
        return $header['stream'];
    }

    private static function write($file, string $bytes): void
    {
        if (fwrite($file, $bytes) !== strlen($bytes)) throw new RuntimeException('ERROR_JOURNAL_WRITE_FAILED');
    }
}
