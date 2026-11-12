<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceReviewGate;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC116 config scope: ' . $label);
    ++$checks;
};
$environment = [
    'SIF_UC116_ROLES_BY_ACTION_JSON' => '{}',
    'SIF_UC116_PRIVATE_ROOT' => '/synthetic/private',
    'SIF_HTTP_DOCUMENT_ROOT' => '/synthetic/public',
    'SIF_UC116_PURGE_ACTOR' => 'synthetic-purge',
    'SIF_UC116_PURGE_ROLES' => 'PURGE_A,PURGE_B',
];
$previous = [];
foreach ($environment as $name => $value) {
    $previous[$name] = getenv($name);
    putenv($name . '=' . $value);
}

try {
    $policies = [
        ['SUBMIT_EVIDENCE' => ['WEB_UPLOAD']],
        ['READ_EVIDENCE' => ['STAFF'], 'DECIDE_DISCOUNT' => ['STAFF'],
            'SUBMIT_EVIDENCE' => ['WEB_UPLOAD'], 'PURGE_EVIDENCE' => ['PURGE_A']],
        ['PURGE_EVIDENCE' => ['PURGE_A'], 'SUBMIT_EVIDENCE' => ['WEB_UPLOAD'],
            'DECIDE_DISCOUNT' => ['STAFF'], 'READ_EVIDENCE' => ['STAFF']],
        [],
    ];
    foreach ($policies as $expectedPolicy) {
        putenv('SIF_UC116_ROLES_BY_ACTION_JSON=' . json_encode($expectedPolicy, JSON_THROW_ON_ERROR));
        foreach (['submit', 'download', 'resolve', 'preview'] as $requestAction) {
            // Model the consumer's real include scope, including its request
            // action and authenticated roles. The config must export only its
            // returned array, independent of permission-map iteration order.
            (static function (string $expectedAction, array $expectedPolicy) use ($check): void {
                $action = $expectedAction;
                $roles = ['AUTHENTICATED_CALLER_ROLE'];
                $list = ['caller-list'];
                $role = 'caller-role';
                $actor = ['actor_id' => 'synthetic-caller', 'roles' => $roles];
                $intranetDiscountAuthorization = null;
                $before = [$action, $roles, $list, $role, $actor, $intranetDiscountAuthorization];
                $policy = require dirname(__DIR__) . '/config/discount-evidence.php';
                $check($action === $expectedAction,
                    'request action ' . $expectedAction . ' became ' . (string) $action);
                $check([$action, $roles, $list, $role, $actor, $intranetDiscountAuthorization] === $before,
                    'loading policy changed caller variables');
                $check($policy === [
                    'private_root' => '/synthetic/private',
                    'document_root' => '/synthetic/public',
                    'max_bytes' => 2097152,
                    'mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
                    'discount_types' => ['5', '6', '7', '8'],
                    'retention_code' => 'UC116_3M_FROM_MANUAL_RESOLUTION_V1',
                    'roles_by_action' => $expectedPolicy,
                    'purge_actor' => 'synthetic-purge',
                    'purge_roles' => ['PURGE_A', 'PURGE_B'],
                ], 'policy return contract changed');
            })($requestAction, $expectedPolicy);
        }
    }

    // Invalid configuration still rejects and must not corrupt caller state
    // while throwing: an error must not change a retry into another action.
    foreach (['{', '"not-a-policy"', '{"UNKNOWN":["STAFF"]}',
        '{"READ_EVIDENCE":"STAFF"}', '{"SUBMIT_EVIDENCE":[42]}',
        '{"SUBMIT_EVIDENCE":["invalid role"]}'] as $invalidJson) {
        putenv('SIF_UC116_ROLES_BY_ACTION_JSON=' . $invalidJson);
        (static function () use ($check): void {
            $action = 'submit'; $roles = ['WEB_UPLOAD']; $list = ['caller-list']; $role = 'caller-role';
            $before = [$action, $roles, $list, $role];
            $rejected = false;
            try { require dirname(__DIR__) . '/config/discount-evidence.php'; }
            catch (RuntimeException | JsonException $error) { $rejected = true; }
            $check($rejected, 'invalid policy was accepted');
            $check([$action, $roles, $list, $role] === $before, 'rejected policy changed caller variables');
        })();
    }

    // Preserving submit is not a grant of read or decision authority. Exercise
    // the real gate: a WEB upload role must still fail before any scope lookup.
    $scopeChecks = 0;
    $gate = new DiscountEvidenceReviewGate(
        ['READ_EVIDENCE' => ['STAFF'], 'DECIDE_DISCOUNT' => ['STAFF']],
        ['5', '6', '7', '8'], 'UC116_3M_FROM_MANUAL_RESOLUTION_V1',
        static function () use (&$scopeChecks): bool { ++$scopeChecks; return true; },
        static function (): array { throw new RuntimeException('Unexpected custody lookup'); }
    );
    foreach (['READ_EVIDENCE', 'DECIDE_DISCOUNT'] as $reviewAction) {
        $rejected = false;
        try { $gate->assertCaseAccess($reviewAction, 'synthetic-web', ['WEB_UPLOAD'], 'case', 'operation', 'subject'); }
        catch (SifException $error) { $rejected = $error->getCode() === 403; }
        $check($rejected, 'upload-only actor gained ' . $reviewAction);
    }
    $check($scopeChecks === 0, 'denied review reached scope lookup');
} finally {
    foreach ($previous as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
}

echo 'UC116 config scope: ' . $checks . " checks passed\n";
