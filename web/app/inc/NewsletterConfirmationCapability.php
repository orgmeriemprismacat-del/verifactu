<?php
declare(strict_types=1);

require_once __DIR__ . '/NewsletterSubmissionRequest.php';

/** A failure BEFORE an INSERT attempt can retry; an uncertain outcome cannot. */
final class NewsletterConfirmationWriteRejected extends RuntimeException {}

/**
 * Short-lived, single-use mailbox capabilities, never a subscriber/consent list.
 * Only mailing(mail) is authoritative. Fixed private paths are not HTTP inputs.
 */
final class NewsletterConfirmationCapability
{
    public const VALIDITY_SECONDS = 86400;
    private string $directory;
    private int $now;

    public function __construct(?int $now = null)
    {
        // Validate the environment before deriving any filesystem path.
        PrismaPayUrls::webBase();
        $environment = trim((string) getenv('SIF_ENV'));
        $public = str_replace('/', DIRECTORY_SEPARATOR, dirname(PrismaWebLayout::path('index.php')));
        $root = dirname($public);
        if (realpath($root) !== $root || realpath($public) !== $public || is_link($public)) {
            throw new RuntimeException('NEWSLETTER_PRIVATE_PATH_UNAVAILABLE');
        }
        $this->directory = $root . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR
            . 'newsletter-confirmations' . DIRECTORY_SEPARATOR . $environment;
        $documentRootValue = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        $documentRoot = $documentRootValue === '' ? false : realpath($documentRootValue);
        if (($documentRoot === false && !in_array(PHP_SAPI, ['cli', 'phpdbg'], true))
            || ($documentRoot !== false && ($this->directory === $documentRoot
                || str_starts_with($this->directory, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)))) {
            throw new RuntimeException('NEWSLETTER_PRIVATE_PATH_EXPOSED');
        }
        $this->now = $now ?? time();
    }

    /** Called before loading DB/mail classes; creates only private security state. */
    public function prepare(): void
    {
        $private = dirname(dirname($this->directory));
        foreach ([$private, dirname($this->directory), $this->directory] as $index => $path) {
            if (!file_exists($path) && !is_link($path) && !@mkdir($path, 0700) && !is_dir($path)) {
                throw new RuntimeException('NEWSLETTER_PRIVATE_PATH_UNAVAILABLE');
            }
            $this->assertDirectory($path, $index === 0 ? 0022 : 0077);
            // An operator-owned private/ parent can remain read-only to PHP
            // once the dedicated security-state leaf has been provisioned.
            if ($path === $this->directory && !is_writable($path)) {
                throw new RuntimeException('NEWSLETTER_PRIVATE_PATH_UNAVAILABLE');
            }
        }
    }

    /** One current generation per normalized email. Older links become invalid. */
    public function issue(string $email, callable $recordRequest): string
    {
        $email = NewsletterSubmissionRequest::email(['correu'=>$email, 'comprova'=>''], []);
        $this->prepare();
        $key = hash('sha256', trim((string) getenv('SIF_ENV')) . "\0" . $email);
        return $this->withLock($key, function () use ($key, $email, $recordRequest): string {
            $previous = $this->read('e-' . $key, false);
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $state = ['email'=>$email, 'tokenHash'=>$tokenHash, 'state'=>'pending',
                'expiresAt'=>$this->now + self::VALIDITY_SECONDS];
            $this->write('t-' . $tokenHash, ['emailKey'=>$key]);
            try {
                $this->write('e-' . $key, $state);
                if (is_array($previous) && isset($previous['tokenHash'])
                    && is_string($previous['tokenHash']) && preg_match('/^[a-f0-9]{64}$/D', $previous['tokenHash'])) {
                    $this->remove('t-' . $previous['tokenHash']);
                }
                // Existing REQUEST writer runs only after safe persistent storage.
                $recordRequest();
            } catch (Throwable $error) {
                // A failed request must never leave an actionable emailed link.
                $this->write('e-' . $key, ['tokenHash'=>$tokenHash, 'state'=>'failed',
                    'expiresAt'=>$state['expiresAt']]);
                $this->remove('t-' . $tokenHash);
                throw $error;
            }
            return $token;
        });
    }

    /** GET inspection reads security state only, with no DB, mail or state writes. */
    public function inspect(string $token): array
    {
        [$key, $tokenHash] = $this->locate($token);
        $state = $this->pending($key, $tokenHash);
        return ['email'=>$state['email'], 'expiresAt'=>$state['expiresAt']];
    }

    /** The email lock also serializes different capabilities for the same email. */
    public function confirm(string $token, callable $apply): string
    {
        [$key, $tokenHash] = $this->locate($token);
        return $this->withLock($key, function () use ($key, $tokenHash, $apply): string {
            $state = $this->pending($key, $tokenHash);
            $state['state'] = 'committing';
            // Persist BEFORE any possible mailing write. A crash/unknown outcome
            // stays closed: a fresh request is needed, never a blind replay.
            $this->write('e-' . $key, $state);
            try {
                $result = $apply($state['email']);
                if (!in_array($result, ['INSERTED', 'EXISTING'], true)) {
                    throw new RuntimeException('NEWSLETTER_CONFIRMATION_OUTCOME_UNKNOWN');
                }
            } catch (NewsletterConfirmationWriteRejected $error) {
                $state['state'] = 'pending';
                $this->write('e-' . $key, $state);
                throw $error;
            }
            $this->write('e-' . $key, ['tokenHash'=>$tokenHash, 'state'=>'consumed',
                'expiresAt'=>$state['expiresAt']]);
            $this->remove('t-' . $tokenHash);
            return $result;
        });
    }

    /** CLI maintenance only; no DB, mail or subscription decisions. Never called on GET. */
    public function cleanupExpired(int $limit = 1000): array
    {
        if ($limit < 1 || $limit > 10000) throw new InvalidArgumentException('INVALID_CLEANUP_LIMIT');
        $this->assertStore();
        $inspected = 0;
        $removed = 0;
        $temporaryFilesRemoved = 0;
        foreach (new FilesystemIterator($this->directory, FilesystemIterator::SKIP_DOTS) as $file) {
            // A worker may die between writing its temporary file and rename.
            // Only expired, strictly named private regular files are eligible.
            if (preg_match('/^tmp-[a-f0-9]{32}$/D', $file->getFilename()) === 1) {
                if ($inspected >= $limit) break;
                ++$inspected;
                $path = $file->getPathname();
                $this->assertFile($path);
                $modified = @filemtime($path);
                if ($modified === false) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
                if ($modified <= $this->now - self::VALIDITY_SECONDS) {
                    if (!@unlink($path)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
                    $this->syncDirectory();
                    ++$temporaryFilesRemoved;
                }
                continue;
            }
            if (preg_match('/^e-([a-f0-9]{64})\.json$/D', $file->getFilename(), $match) !== 1) continue;
            if ($inspected >= $limit) break;
            ++$inspected;
            $key = $match[1];
            $deleted = $this->withLock($key, function () use ($key): bool {
                $state = $this->read('e-' . $key, false);
                if ($state === null || !is_int($state['expiresAt'] ?? null) || $state['expiresAt'] > $this->now) return false;
                if (!is_string($state['tokenHash'] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D', $state['tokenHash']) !== 1) {
                    throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
                }
                $this->remove('t-' . $state['tokenHash']);
                // Remove expired plaintext email and state. Keep lock inode so
                // another process cannot acquire a different lock for this key.
                $this->remove('e-' . $key);
                return true;
            });
            if ($deleted) ++$removed;
        }
        return ['inspected'=>$inspected, 'removed'=>$removed, 'temporaryFilesRemoved'=>$temporaryFilesRemoved,
            'limitReached'=>$inspected >= $limit];
    }

    private function locate(string $token): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) $this->invalid();
        $this->assertStore();
        $tokenHash = hash('sha256', $token);
        $pointer = $this->read('t-' . $tokenHash, false);
        $key = is_array($pointer) ? ($pointer['emailKey'] ?? null) : null;
        if (!is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) $this->invalid();
        return [$key, $tokenHash];
    }

    private function pending(string $key, string $tokenHash): array
    {
        $state = $this->read('e-' . $key, false);
        if (!is_array($state) || ($state['state'] ?? '') !== 'pending'
            || !is_string($state['tokenHash'] ?? null) || !hash_equals($state['tokenHash'], $tokenHash)
            || !is_int($state['expiresAt'] ?? null) || $state['expiresAt'] <= $this->now
            || $state['expiresAt'] > $this->now + self::VALIDITY_SECONDS
            || !is_string($state['email'] ?? null)) $this->invalid();
        $email = NewsletterSubmissionRequest::email(['correu'=>$state['email'], 'comprova'=>''], []);
        if (!hash_equals($key, hash('sha256', trim((string) getenv('SIF_ENV')) . "\0" . $email))) $this->invalid();
        return $state;
    }

    private function invalid(): never
    {
        throw new InvalidArgumentException('INVALID_NEWSLETTER_CAPABILITY');
    }

    private function assertDirectory(string $path, int $unsafeMask): void
    {
        clearstatcache(true, $path);
        $permissions = @fileperms($path);
        if (realpath($path) !== $path || !is_dir($path) || is_link($path)
            || $permissions === false || ($permissions & $unsafeMask) !== 0) {
            throw new RuntimeException('NEWSLETTER_PRIVATE_PATH_UNAVAILABLE');
        }
    }

    private function assertStore(): void
    {
        $this->assertDirectory(dirname(dirname($this->directory)), 0022);
        $this->assertDirectory(dirname($this->directory), 0077);
        $this->assertDirectory($this->directory, 0077);
    }

    private function file(string $name): string
    {
        if (preg_match('/^[et]-[a-f0-9]{64}$/D', $name) !== 1) {
            throw new LogicException('INVALID_INTERNAL_NEWSLETTER_PATH');
        }
        return $this->directory . DIRECTORY_SEPARATOR . $name . '.json';
    }

    private function assertFile(string $file): void
    {
        clearstatcache(true, $file);
        $stat = @lstat($file);
        if (realpath($file) !== $file || !is_file($file) || is_link($file)
            || $stat === false || ($stat['mode'] & 0077) !== 0 || $stat['nlink'] !== 1) {
            throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        }
    }

    private function read(string $name, bool $required): ?array
    {
        $this->assertStore();
        $file = $this->file($name);
        if (!file_exists($file) && !is_link($file)) {
            if ($required) $this->invalid();
            return null;
        }
        $this->assertFile($file);
        $raw = @file_get_contents($file, false, null, 0, 4097);
        if ($raw === false || strlen($raw) > 4096) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        try { $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
        catch (Throwable $error) { throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE'); }
        if (!is_array($data)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        return $data;
    }

    private function write(string $name, array $data): void
    {
        $this->assertStore();
        $file = $this->file($name);
        if (file_exists($file) || is_link($file)) $this->assertFile($file);
        $temporary = $this->directory . DIRECTORY_SEPARATOR . 'tmp-' . bin2hex(random_bytes(16));
        $handle = @fopen($temporary, 'x+b');
        if ($handle === false) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        try {
            if (!@chmod($temporary, 0600)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
            $json = json_encode($data, JSON_THROW_ON_ERROR);
            if (fwrite($handle, $json) !== strlen($json) || !fflush($handle)
                || (function_exists('fsync') && !fsync($handle))) {
                throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
            }
            if (!@rename($temporary, $file)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
            $this->syncDirectory();
        } finally {
            fclose($handle);
            if (is_file($temporary)) @unlink($temporary);
        }
    }

    private function remove(string $name): void
    {
        $file = $this->file($name);
        if (file_exists($file) || is_link($file)) {
            $this->assertFile($file);
            if (!@unlink($file)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
            $this->syncDirectory();
        }
    }

    private function syncDirectory(): void
    {
        if (!function_exists('fsync')) return;
        $handle = @fopen($this->directory, 'r');
        if ($handle === false) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        try {
            if (!@fsync($handle)) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        } finally { fclose($handle); }
    }

    private function withLock(string $key, callable $callback): mixed
    {
        $this->assertStore();
        $file = $this->directory . DIRECTORY_SEPARATOR . 'l-' . $key . '.lock';
        if (file_exists($file) || is_link($file)) {
            $this->assertFile($file);
            $handle = @fopen($file, 'r+b');
        } else {
            $handle = @fopen($file, 'x+b');
            if ($handle !== false && !@chmod($file, 0600)) { fclose($handle); $handle = false; }
            // Another issuer may have created the same lock concurrently.
            if ($handle === false && is_file($file)) {
                $this->assertFile($file);
                $handle = @fopen($file, 'r+b');
            }
        }
        if ($handle === false) throw new RuntimeException('NEWSLETTER_PRIVATE_FILE_UNAVAILABLE');
        try {
            $this->assertFile($file);
            if (!flock($handle, LOCK_EX)) throw new RuntimeException('NEWSLETTER_PRIVATE_LOCK_UNAVAILABLE');
            return $callback();
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }
}
