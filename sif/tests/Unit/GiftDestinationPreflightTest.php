<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Service\GiftEntitlementIssuerService;
use Prisma\Sif\Service\GiftRedemptionTrustedContextResolver;
use Prisma\Sif\Tests\Support\Assert;

final class GiftDestinationPreflightTest
{
    public function testGenericAndConcreteGiftAllowMatchingHours(): void
    {
        foreach (['30', 'OTHER', 'TARGET'] as $purchased) {
            [$resolver, $sif, $legacy] = $this->fixture($purchased, 30, true);
            $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
            Assert::same(['TARGET', '30', 'TARGET'], $legacy->ruleParams);
            Assert::same(['TARGET', 2027, '01', 30, 8], $legacy->editionParams);
        }
    }

    public function testWrongHoursAndClosedEditionAreRejectedBeforeMutation(): void
    {
        foreach ([['40', 30, true], ['OTHER', 40, true], ['30', 30, false], ['30', 0, true]] as [$purchased, $hours, $open]) {
            [$resolver, $sif, $legacy] = $this->fixture($purchased, $hours, $open);
            Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
                $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
            }, 409);
        }
    }

    public function testInactiveCourseInformationIsRejectedBeforeMutation(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('30', 30, true);
        $legacy->activeInformation = false;
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
        }, 409);
    }

    public function testMissingOrInvalidDeadlineAndUsedGiftFailClosed(): void
    {
        foreach ([null, '30|invalid', '30|8|extra'] as $rule) {
            [$resolver, $sif, $legacy] = $this->fixture('30', 30, true);
            $legacy->rule = $rule;
            Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
                $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
            }, 409);
        }
        [$resolver, $sif, $legacy] = $this->fixture('30', 30, true);
        $legacy->gift['USAT'] = 501;
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
        }, 409);
    }

    public function testImmutableTargetMismatchIsRejected(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('30', 30, true);
        $legacy->gift['CCURS'] = '40';
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->assertNewDestination($sif, $legacy, 77, 'test-code', 'TARGET', 2027, '01');
        }, 409);
    }

    public function testWriterPreflightsOnlyNewEnrollmentBeforeIdpagAndInsert(): void
    {
        $writer = file_get_contents(dirname(__DIR__, 3) . '/web/public/ajax/enviarInscripcioBescanvia.php');
        Assert::same(true, is_string($writer));
        $preflight = strpos($writer, '->isDestinationAvailable(');
        $reserve = strpos($writer, '->reserveIdPag(');
        $insert = strpos($writer, 'INSERT INTO inscripcions');
        $commit = strpos($writer, '->commit()');
        $redeem = strpos($writer, '->redeemCommittedEnrollment(');
        Assert::same(true, $preflight !== false && $reserve !== false && $insert !== false
            && $commit !== false && $redeem !== false
            && $preflight < $reserve && $reserve < $insert && $insert < $commit && $commit < $redeem);
    }

    public function testCommittedPendingEnrollmentRechecksEligibility(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('TARGET', 30, true);
        $context = $resolver->resolve($sif, $legacy, 501, 'test-code');
        Assert::same('ACTIVE', $context['entitlement']['status']);
        Assert::same(['TARGET', 2027, '01', 30, 8], $legacy->editionParams);
        $legacy->open = false;
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->resolve($sif, $legacy, 501, 'test-code');
        }, 409);
    }

    public function testTypedGiftDoesNotDependOnObservations(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('TARGET', 30, true);
        $legacy->enrollment['TIPUS_INSC'] = 'R';
        $legacy->enrollment['OBSERVACIONS'] = '';
        Assert::same('ACTIVE', $resolver->resolve($sif, $legacy, 501, 'test-code')['entitlement']['status']);
        $legacy->enrollment['TIPUS_INSC'] = 'I';
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->resolve($sif, $legacy, 501, 'test-code');
        }, 409);
    }

    public function testAmbiguousUnusedGiftCannotSelectAnEnrollment(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('TARGET', 30, true);
        $legacy->candidateIds = [501, 502];
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->resolve($sif, $legacy, 501, 'test-code');
        }, 409);
        Assert::same([], $legacy->editionParams);
    }

    public function testReservedReplayNeedsOriginalOperationAndConsumedReplayDoesNotReopenEdition(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('TARGET', 30, false);
        $sif->entitlement['STATUS'] = 'RESERVED';
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->resolve($sif, $legacy, 501, 'test-code');
        }, 409);
        $sif->operation = ['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '502'];
        Assert::throws(SifException::class, static function () use ($resolver, $sif, $legacy): void {
            $resolver->resolve($sif, $legacy, 501, 'test-code');
        }, 409);
        $sif->operation['SOURCE_ID'] = '501';
        Assert::same('RESERVED', $resolver->resolve($sif, $legacy, 501, 'test-code')['entitlement']['status']);
        $sif->entitlement['STATUS'] = 'CONSUMED';
        $legacy->gift['USAT'] = 501;
        Assert::same('CONSUMED', $resolver->resolve($sif, $legacy, 501, 'test-code')['entitlement']['status']);
        Assert::same([], $legacy->editionParams);
    }

    public function testConcurrentConsumptionDuringPreflightReusesOriginalContext(): void
    {
        [$resolver, $sif, $legacy] = $this->fixture('TARGET', 30, true);
        $consumed = $sif->entitlement;
        $consumed['STATUS'] = 'CONSUMED';
        $sif->entitlementReads = [$sif->entitlement, $consumed, $consumed];
        $used = $legacy->gift;
        $used['USAT'] = 501;
        $legacy->giftReads = [$legacy->gift, $used, $used];
        Assert::same('CONSUMED', $resolver->resolve($sif, $legacy, 501, 'test-code')['entitlement']['status']);
        Assert::same([], $legacy->giftReads);
        Assert::same([], $sif->entitlementReads);
    }

    public function testLegacyAcademicQueriesAndDirectActionsAreGuarded(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['Intranet.php' => 46, 'IntranetProva.php' => 44] as $file => $count) {
            $code = file_get_contents($root . '/intranet/app/' . $file);
            Assert::same(true, is_string($code));
            Assert::same($count + 1, substr_count($code, "NOT LIKE '%CURS REGAL%'"));
            Assert::same($count + 1, substr_count($code, ".TIPUS_INSC, '') <> 'R'"));
            Assert::same(12, substr_count($code, '$this->assertAcademicEnrollmentAvailable('));
            foreach (['pujar_AO', 'pujar_Inscripcions'] as $name) {
                $start = strpos($code, 'public function ' . $name . '(');
                Assert::same(true, $start !== false);
                $end = strpos($code, 'fopen(', $start);
                $guard = strpos($code, '$stmt->affected_rows < 1', $start);
                Assert::same(true, $guard !== false && $end !== false && $guard < $end);
            }
        }
    }

    public function testModernAccessGuardsAndPayMirrors(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['ExistingCoursePaymentAccess.php' => 3, 'Uc106VerifiedCampusAccess.php' => 1] as $file => $count) {
            $web = file_get_contents($root . '/web/app/inc/' . $file);
            $pay = file_get_contents($root . '/sif/private/checkout-release/inc/' . $file);
            Assert::same($web, $pay);
            Assert::same($count, substr_count($web, "NOT LIKE '%CURS REGAL%'"));
            Assert::same($count, substr_count($web, 'g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA'));
            Assert::same($count, substr_count($web, 'AND i.A_PAGAR = 0'));
        }
    }

    private function fixture(string $purchased, int $hours, bool $open): array
    {
        $sif = new GiftDestinationSpyPdo();
        $sif->entitlement = [
            'UUID_ENTITLEMENT' => '11111111-1111-4111-8111-111111111111',
            'STATUS' => 'ACTIVE',
            'HOLDER_PARTY_KEY' => CommercialEntitlementRepository::unclaimedGiftHolderKey(hash('sha256', 'test-code')),
            'ENTITLEMENT_TYPE' => 'GIFT', 'FACE_VALUE' => '120.00', 'CURRENCY' => 'EUR',
            'RULE_VERSION' => GiftEntitlementIssuerService::RULE_VERSION,
            'RULE_SNAPSHOT_JSON' => json_encode(['legacy_gift_id' => 77, 'legacy_course_code' => $purchased]),
        ];
        $legacy = new GiftDestinationSpyPdo();
        $legacy->gift = ['ID' => 77, 'CODI' => 'test-code', 'IMPORT' => '120.00', 'USAT' => 0, 'CCURS' => $purchased, 'FACT_REL' => 987];
        $legacy->enrollment = ['ID' => 501, 'CURS' => 'TARGET', 'ANY' => 2027, 'MES' => '01',
            'DNI' => '12345678Z', 'A_PAGAR' => '0.00', 'FACTURA_RELACIONADA' => 987,
            'pag_observacions' => 'test-code', 'OBSERVACIONS' => 'CURS REGAL', 'TIPUS_INSC' => 'I'];
        $legacy->hours = $hours;
        $legacy->open = $open;
        return [new GiftRedemptionTrustedContextResolver(new CommercialEntitlementRepository(new UuidGenerator())), $sif, $legacy];
    }
}

/** Scripted read-only PDO: an unexpected query (including a write) fails the test. */
final class GiftDestinationSpyPdo extends \PDO
{
    public array $entitlement = [];
    public array $entitlementReads = [];
    public array $giftReads = [];
    public array $gift = [];
    public array $enrollment = [];
    public array $candidateIds = [501];
    public ?array $operation = null;
    public int $hours = 30;
    public bool $open = true;
    public bool $activeInformation = true;
    public ?string $rule = '30|8';
    public array $ruleParams = [];
    public array $editionParams = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new GiftDestinationSpyStatement(function (array $params) use ($query): array {
            if (str_contains($query, 'FROM commercial_entitlement')) {
                return [$this->entitlementReads !== [] ? array_shift($this->entitlementReads) : $this->entitlement];
            }
            if (str_contains($query, 'FROM commercial_operation')) {
                return $this->operation === null ? [] : [$this->operation];
            }
            if (str_contains($query, 'FROM inscripcions WHERE ID')) {
                return [$this->enrollment];
            }
            if (str_contains($query, 'SELECT ID FROM inscripcions WHERE pag_observacions')) {
                return array_map(static fn (int $id): array => ['ID' => $id], $this->candidateIds);
            }
            if (str_contains($query, 'FROM regal WHERE CODI')) {
                return [$this->giftReads !== [] ? array_shift($this->giftReads) : $this->gift];
            }
            if (str_contains($query, 'FROM regal WHERE ID')) {
                return [$this->giftReads !== [] ? array_shift($this->giftReads) : $this->gift];
            }
            if (str_contains($query, 'SELECT DISTINCT HORES')) {
                return [['HORES' => count($params) === 1 ? 30 : $this->hours]];
            }
            if (str_contains($query, 'FROM params')) {
                $this->ruleParams = $params;
                Assert::same(true, str_contains($query, 'CURRENT_TIMESTAMP') && str_contains($query, 'ORDER BY CASE'));
                return $this->rule === null ? [] : [['VALOR' => $this->rule]];
            }
            if (str_contains($query, 'FROM curs AS c')) {
                $this->editionParams = $params;
                Assert::same(true, str_contains($query, "c.ESTAT NOT IN ('0', 'T')")
                    && str_contains($query, 'c.PUBLIC = 1') && str_contains($query, 'r.ACTIU = 1')
                    && str_contains($query, 'EXISTS (SELECT 1 FROM informacio i WHERE i.CODI_CURS = c.CURS AND i.ESTAT = 1)')
                    && str_contains($query, 'DATE_ADD(c.DATAI, INTERVAL ? DAY) > CURRENT_DATE'));
                return $this->open && $this->activeInformation ? [['1' => 1]] : [];
            }
            throw new \LogicException('Unexpected gift destination SQL: ' . $query);
        });
    }
}

final class GiftDestinationSpyStatement extends \PDOStatement
{
    private array $rows = [];

    public function __construct(private \Closure $resolve) {}

    public function execute(?array $params = null): bool
    {
        $this->rows = ($this->resolve)($params ?? []);
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?? false;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $mode === \PDO::FETCH_COLUMN
            ? array_map(static fn (array $row) => reset($row), $this->rows)
            : $this->rows;
    }
}
