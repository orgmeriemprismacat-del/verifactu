<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/intranet/SifPaymentLinkAdminService.php';

final class GroupSchoolIntranetAdministrationTest
{
    public function testTrustedSessionActorAndExistingRolesAreSentToSif(): void
    {
        $this->withEnv(function (): void {
            $client = new SchoolAdminFakeClient();
            $admin = new \SifPaymentLinkAdminService($client);
            $r = $admin->manageGroupSchoolPayer($this->user(['FINANCE']), $this->request());
            Assert::same('COMMITTED', $r['status']);
            Assert::same('session-finance', $client->seen['actor']);
            Assert::same(['FINANCE'], $client->seen['roles']);
        });
    }

    public function testMissingFinanceRoleAndPaymentChannelAreDeniedBeforeHttp(): void
    {
        $this->withEnv(function (): void {
            foreach ([['READER'], ['FINANCE', 'PAYMENT_CHANNEL']] as $roles) {
                $client = new SchoolAdminFakeClient();
                Assert::throws(\RuntimeException::class, fn () =>
                    (new \SifPaymentLinkAdminService($client))
                        ->manageGroupSchoolPayer($this->user($roles), $this->request()), 403);
                Assert::same([], $client->seen);
            }
        });
    }

    public function testProductionAndDisabledFeatureNeverCallSif(): void
    {
        $this->withEnv(function (): void {
            foreach ([['SIF_ENV', 'production'], ['SIF_GROUP_SCHOOL_ADMIN_ENABLED', '0']] as [$key, $value]) {
                $old = getenv($key); putenv($key . '=' . $value);
                try {
                    $client = new SchoolAdminFakeClient();
                    Assert::throws(\RuntimeException::class, fn () =>
                        (new \SifPaymentLinkAdminService($client))
                            ->manageGroupSchoolPayer($this->user(['FINANCE']), $this->request()), 403);
                    Assert::same([], $client->seen);
                } finally { putenv($key . '=' . $old); }
            }
        });
    }

    public function testForeignScopeIncompleteCommitOrPayableResponseAreRefused(): void
    {
        $this->withEnv(function (): void {
            foreach ([['idpag' => 941], ['uuid_operation' => 'foreign'],
                ['status' => 'REVIEW'], ['can_start_redsys' => true]] as $variation) {
                $client = new SchoolAdminFakeClient($variation);
                Assert::throws(\RuntimeException::class, fn () =>
                    (new \SifPaymentLinkAdminService($client))
                        ->manageGroupSchoolPayer($this->user(['FINANCE']), $this->request()), 409);
            }
        });
    }

    private function request(): array
    {
        return ['action' => 'commit', 'idpag' => 940,
            'uuid_operation' => '11111111-1111-4111-8111-111111111111'];
    }

    private function user(array $roles): object
    {
        return new class($roles) {
            public function __construct(private array $roles) {}
            public function getUsuari(): string { return 'session-finance'; }
            public function getRols(): array { return $this->roles; }
        };
    }

    private function withEnv(callable $run): void
    {
        $previous = [];
        foreach (['SIF_ENV' => 'development', 'SIF_GROUP_SCHOOL_ADMIN_ENABLED' => '1',
            'SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES' => 'FINANCE'] as $key => $value) {
            $previous[$key] = getenv($key); putenv($key . '=' . $value);
        }
        try { $run(); } finally {
            foreach ($previous as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }
}

final class SchoolAdminFakeClient extends \SifInternalApiClient
{
    public array $seen = [];
    public function __construct(private array $variation = []) {}
    public function manageGroupSchoolPayer(string $actorId, array $roles, array $request): array
    {
        $this->seen = ['actor' => $actorId, 'roles' => $roles, 'request' => $request];
        return ['ok' => true, '_http_status' => 200, 'result' => array_replace([
            'status' => 'COMMITTED', 'idpag' => $request['idpag'],
            'uuid_operation' => $request['uuid_operation'], 'can_start_redsys' => false,
        ], $this->variation)];
    }
}
