<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifPaymentLinkAdminService.php';

final class SifPaymentLinkTestUser
{
    public function __construct(private array $roles = ['FINANCE'])
    {
    }
    public function getUsuari(): string { return 'FINANCE_TEST_1'; }
    public function getRols(): array { return $this->roles; }
}

final class SifPaymentLinkFakeClient extends SifInternalApiClient
{
    public array $calls = [];
    public array $blockResponse = [
        'ok' => true, 'blocked' => true, '_http_status' => 200,
    ];
    public array $economicsResponse = [
        'ok' => true, 'read_only' => true,
        'person' => ['anchor_enrollment_id' => 501],
        'pending_review' => [],
    ];

    public function __construct() { /* no HTTP client configuration */ }

    public function blockOriginalCoursePaymentLink(
        string $actorId, array $roles, int $idInsc, int $idpag,
        string $reasonCode, string $sourceType = 'CURS'
    ): array {
        $this->calls[] = [$actorId, $roles, $idInsc, $idpag, $reasonCode, $sourceType];
        return $this->blockResponse;
    }

    public function viewStudentEconomics(
        string $actorId, array $roles, int $idInsc, ?string $correlationId = null
    ): array {
        $this->calls[] = ['read', $actorId, $roles, $idInsc];
        return $this->economicsResponse;
    }
}

final class SifPaymentLinkAdminPureTest
{
    public function testAuthorizedWithdrawalForwardsOnlyTrustedActorAndOriginalCourse(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $result = (new SifPaymentLinkAdminService($client))->blockOriginalCourseLink(
                new SifPaymentLinkTestUser(), 501, 950, 'WITHDRAWAL'
            );
            $this->same(true, $result['ok']);
            $this->same([
                'FINANCE_TEST_1', ['FINANCE'], 501, 950, 'WITHDRAWAL', 'CURS',
            ], $client->calls[0]);
        });
    }

    public function testWrongRoleCannotRevokeAnything(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $this->throws(403, static fn () =>
                (new SifPaymentLinkAdminService($client))->blockOriginalCourseLink(
                    new SifPaymentLinkTestUser(['PAYMENT_CHANNEL']), 501, 950, 'WITHDRAWAL'
                )
            );
            $this->same([], $client->calls);
        });
    }

    public function testTransferToSchoolRequiresWholeGroupTransaction(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $this->throws(409, static fn () =>
                (new SifPaymentLinkAdminService($client))->blockOriginalCourseLink(
                    new SifPaymentLinkTestUser(), 501, 950, 'PAYER_TRANSFER'
                )
            );
            $this->same([], $client->calls);
        });
    }

    public function testFailedSifResponseCannotLookLikeSuccessfulRevocation(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $client->blockResponse = ['ok' => false, 'blocked' => false, '_http_status' => 409];
            $this->throws(409, static fn () =>
                (new SifPaymentLinkAdminService($client))->blockOriginalCourseLink(
                    new SifPaymentLinkTestUser(), 501, 950, 'WITHDRAWAL'
                )
            );
        });
    }

    public function testReadOriginalEnrollmentDoesNotRequireActiveStatus(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $result = (new SifPaymentLinkAdminService($client))
                ->viewOriginalCourseEconomics(new SifPaymentLinkTestUser(), 501);
            $this->same(true, $result['read_only']);
            $this->same(['read', 'FINANCE_TEST_1', ['FINANCE'], 501], $client->calls[0]);
        });
    }

    public function testWrongEnrollmentReturnedBySifIsRejected(): void
    {
        $this->finance(function (): void {
            $client = new SifPaymentLinkFakeClient();
            $client->economicsResponse['person']['anchor_enrollment_id'] = 502;
            $this->throws(409, static fn () =>
                (new SifPaymentLinkAdminService($client))->viewOriginalCourseEconomics(
                    new SifPaymentLinkTestUser(), 501
                )
            );
        });
    }

    private function finance(callable $callback): void
    {
        $before = getenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES');
        try {
            putenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES=FINANCE');
            $callback();
        } finally {
            $before === false ? putenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES')
                : putenv('SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES=' . $before);
        }
    }

    private function same(mixed $want, mixed $got): void
    {
        if ($want !== $got) {
            throw new RuntimeException('Expected ' . var_export($want, true)
                . ' got ' . var_export($got, true));
        }
    }

    private function throws(int $code, callable $test): void
    {
        try {
            $test();
        } catch (Throwable $error) {
            if ($error->getCode() === $code) {
                return;
            }
            throw new RuntimeException('Expected status ' . $code
                . ', got ' . $error->getCode() . ': ' . $error->getMessage());
        }
        throw new RuntimeException('Expected exception ' . $code);
    }
}

$test = new SifPaymentLinkAdminPureTest();
$pass = $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        ++$pass;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (Throwable $error) {
        ++$fail;
        echo '[FAIL] ' . $method->getName() . ' ' . $error->getMessage() . PHP_EOL;
    }
}
echo "Intranet link admin pure tests: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail === 0 && $pass > 0 ? 0 : 1);
