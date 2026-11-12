<?php
declare(strict_types=1);

/** Synthetic boundaries for uc116-manage-action-dispatch-test.php only. */
namespace {
    if (PHP_SAPI !== 'cli-server' || getenv('UC116_DISPATCH_FIXTURE_ACTIVE') !== '1') {
        http_response_code(404);
        exit;
    }
    $policy = [
        'READ_EVIDENCE' => ['TEST_STAFF'],
        'DECIDE_DISCOUNT' => ['TEST_STAFF'],
        'SUBMIT_EVIDENCE' => ['TEST_WEB'],
    ];
    if (($_SERVER['HTTP_X_UC116_TEST_ORDER'] ?? '') === 'reverse') $policy = array_reverse($policy, true);
    putenv('SIF_UC116_ROLES_BY_ACTION_JSON=' . json_encode($policy, JSON_THROW_ON_ERROR));
    putenv('SIF_UC116_PRIVATE_ROOT=' . dirname(__DIR__) . '/private');
    putenv('SIF_HTTP_DOCUMENT_ROOT=' . dirname(__DIR__) . '/public');
    $GLOBALS['uc116_fixture_calls'] = [];
}

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException
    {
        public static function forbidden(string $message): self { return new self($message, 403); }
        public static function validation(string $message): self { return new self($message, 422); }
        public static function unavailable(string $message): self { return new self($message, 503); }
    }
}

namespace Prisma\Sif\Database {
    final class ConnectionFactory
    {
        public static function make(array $config): FixtureDatabase { return new FixtureDatabase(); }
    }
    final class FixtureDatabase
    {
        public function prepare(string $sql): FixtureStatement
        {
            if ($sql !== 'SELECT UUID_OPERATION,SUBJECT_PARTY_KEY FROM discount_validation WHERE UUID_VALIDATION=?') {
                throw new \RuntimeException('Unexpected fixture SQL.');
            }
            return new FixtureStatement();
        }
    }
    final class FixtureStatement
    {
        public function execute(array $params): bool
        {
            if ($params !== ['11111111-1111-4111-8111-111111111111']) throw new \RuntimeException('Unexpected fixture case.');
            return true;
        }
        public function fetch(int $mode): array
        {
            return ['UUID_OPERATION' => '22222222-2222-4222-8222-222222222222', 'SUBJECT_PARTY_KEY' => 'INSCRIPCIO:1'];
        }
    }
}

namespace Prisma\Sif\Repository { final class InternalApiRequestRepository {} }

namespace Prisma\Sif\Http {
    final class JsonResponse
    {
        public static function send(array $body, int $status = 200): void
        {
            http_response_code($status);
            header('Content-Type: application/json');
            // Trace is a test-only assertion channel, absent from production.
            $body['_fixture_calls'] = $GLOBALS['uc116_fixture_calls'];
            echo json_encode($body, JSON_THROW_ON_ERROR);
        }
    }
}

namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;

    final class InternalApiAuthenticator
    {
        public function __construct(...$unused) {}
        public function authenticate(array $server, string $raw, string $method, string $path): array
        {
            if ($method !== 'POST' || $path !== '/api/discount-evidence/manage.php' || $raw === '') {
                throw new \RuntimeException('Unexpected fixture authentication call.');
            }
            $role = match ($server['HTTP_X_UC116_TEST_IDENTITY'] ?? '') {
                'WEB' => 'TEST_WEB', 'STAFF' => 'TEST_STAFF', 'DENIED' => 'TEST_DENIED',
                default => throw new \RuntimeException('Unknown fixture identity.'),
            };
            return ['actor_id' => 'synthetic-actor', 'roles' => [$role], 'source_channel' => 'INTERNAL_API'];
        }
    }
    final class DiscountSectionIntranetAcl
    {
        public static function hasAssertion(array $actor): bool { return false; }
    }
    final class FixtureAccess
    {
        public function __construct(private array $byAction) {}
        public function assertAllowed($actor, $validation, $operation, $subject, string $action, array $roles): void
        {
            $GLOBALS['uc116_fixture_calls'][] = 'authorize:' . $action;
            if (array_intersect($roles, $this->byAction[$action] ?? []) === []) {
                throw SifException::forbidden('Fixture policy denies this action.');
            }
        }
    }
    final class FixtureSubmission
    {
        public function submit($db, $validation, $operation, $subject, $actor, string $path, string $request): array
        {
            $GLOBALS['uc116_fixture_calls'][] = 'submission';
            $bytes = file_get_contents($path);
            if ($bytes !== "%PDF-1.4\nSynthetic UC116 dispatch fixture\n"
                || (fileperms($path) & 0777) !== 0600 || $request !== 'UC116-DISPATCH-TEST') {
                throw new \RuntimeException('Incorrect submission boundary arguments.');
            }
            return ['called' => 'submission', 'uuid_validation' => $validation,
                'storage_status' => 'READY', 'content_hash' => hash('sha256', $bytes)];
        }
    }
    final class FixtureReadAndResolve
    {
        public function __construct(private FixtureAccess $access) {}
        public function read($db, $actor, $roles, $validation, $operation, $subject): array
        {
            $GLOBALS['uc116_fixture_calls'][] = 'download';
            $this->access->assertAllowed($actor, $validation, $operation, $subject, 'READ_EVIDENCE', $roles);
            return ['called' => 'download', 'bytes' => "%PDF-1.4\nSynthetic UC116 dispatch fixture\n"];
        }
        public function preview($db, $actor, $roles, $validation, $operation, $subject): array
        {
            $GLOBALS['uc116_fixture_calls'][] = 'preview';
            $this->access->assertAllowed($actor, $validation, $operation, $subject, 'READ_EVIDENCE', $roles);
            return ['called' => 'preview'];
        }
        public function resolve($db, $actor, $roles, $validation, $operation, $subject, $request, $decision, $hash, $now): array
        {
            $GLOBALS['uc116_fixture_calls'][] = 'resolve';
            $this->access->assertAllowed($actor, $validation, $operation, $subject, 'DECIDE_DISCOUNT', $roles);
            return ['called' => 'resolve'];
        }
    }
    final class DiscountEvidenceServices
    {
        public FixtureAccess $access;
        public FixtureSubmission $submission;
        public FixtureReadAndResolve $content;
        public FixtureReadAndResolve $gate;
        public FixtureReadAndResolve $resolution;
        public function __construct($db, array $policy, array $roles)
        {
            $this->access = new FixtureAccess($policy['roles_by_action']);
            $this->submission = new FixtureSubmission();
            $this->content = $this->gate = $this->resolution = new FixtureReadAndResolve($this->access);
        }
    }
}

namespace { require __DIR__ . '/Http/Uc116EnrollmentFailureDiagnostic.php'; }
