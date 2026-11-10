<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/IntranetPaymentLinkAuthorization.php';
require dirname(__DIR__) . '/app/SifPaymentLinkAdminService.php';

final class SifPaymentLinkTestUser
{
    public function __construct(private array $roles = ['4']) {}
    public function getUsuari(): string { return 'FINANCE_TEST_1'; }
    public function getRols(): array { return $this->roles; }
}

final class SifPaymentLinkFakeClient extends SifInternalApiClient
{
    public array $calls = [];
    public array $economicsResponse = [
        'ok' => true, 'read_only' => true,
        'person' => ['anchor_enrollment_id' => 501],
        'pending_review' => [],
    ];
    public function __construct() {}
    public function viewStudentEconomics(
        string $actorId, array $roles, int $idInsc, ?string $correlationId = null
    ): array {
        $this->calls[] = ['read', $actorId, $roles, $idInsc];
        return $this->economicsResponse;
    }
}

final class SifPaymentLinkAdminPureTest
{
    public function testDualPermissionIsRequired(): void
    {
        $this->same(true, IntranetPaymentLinkAuthorization::canWrite(
            ['2','4'], '1|2|4', '1|4'
        ));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(
            ['2'], '1|2|4', '1|4'
        ));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(
            ['4'], '1|2', '4'
        ));
    }

    public function testRoleIdsMustMatchExactly(): void
    {
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(
            ['1'], '11|12', '1'
        ));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(
            ['4'], '14', '4'
        ));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(
            ['PAYMENT_CHANNEL'], 'PAYMENT_CHANNEL', 'PAYMENT_CHANNEL'
        ));
    }

    public function testEmptyAndMalformedAclFailClosed(): void
    {
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(['4'], '', '4'));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(['4'], '4', ''));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(['4'], '004', '4'));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite(['4'], '4', '004'));
        $this->same(false, IntranetPaymentLinkAuthorization::canWrite([], '4', '4'));
    }

    public function testReadOriginalEnrollmentDoesNotRequireActiveStatus(): void
    {
        $client = new SifPaymentLinkFakeClient();
        $result = (new SifPaymentLinkAdminService($client))
            ->viewOriginalCourseEconomics(new SifPaymentLinkTestUser(), 501);
        $this->same(true, $result['read_only']);
        $this->same(['read','FINANCE_TEST_1',['4'],501], $client->calls[0]);
    }

    public function testWrongEnrollmentReturnedBySifIsRejected(): void
    {
        $client = new SifPaymentLinkFakeClient();
        $client->economicsResponse['person']['anchor_enrollment_id'] = 502;
        $this->throws(409, static fn () =>
            (new SifPaymentLinkAdminService($client))->viewOriginalCourseEconomics(
                new SifPaymentLinkTestUser(), 501
            )
        );
    }

    public function testMutationRequiresDatabaseAclAndSignedSifCapability(): void
    {
        $root = dirname(__DIR__);
        $auth = (string) file_get_contents($root . '/app/IntranetPaymentLinkAuthorization.php');
        $service = (string) file_get_contents($root . '/app/SifPaymentLinkAdminService.php');
        $endpoint = (string) file_get_contents(dirname($root) . '/sif/public/api/redsys/payment-link/block.php');
        $this->same(true, str_contains($auth, 'SELECT ROLS_VISUALITZAR, ROLS_EDITAR FROM apartats'));
        $this->same(true, str_contains($service, 'IntranetPaymentLinkAuthorization::signedRolesFor'));
        $this->same(true, str_contains($endpoint, 'INTRANET_PAYMENT_LINK_REVOCATION_GRANTED'));
        $this->same(false, str_contains($endpoint, "'write_roles'"));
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
        try { $test(); }
        catch (Throwable $error) {
            if ($error->getCode() === $code) return;
            throw new RuntimeException('Expected ' . $code . ', got '
                . $error->getCode() . ': ' . $error->getMessage());
        }
        throw new RuntimeException('Expected exception ' . $code);
    }
}

$test = new SifPaymentLinkAdminPureTest();
$pass = $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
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
