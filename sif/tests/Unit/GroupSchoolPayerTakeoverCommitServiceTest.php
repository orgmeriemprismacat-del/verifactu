<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverCommitService;
use Prisma\Sif\Tests\Support\Assert;

final class GroupSchoolPayerTakeoverCommitServiceTest
{
    public function testCommittedReplayRequiresUnchangedAuthority(): void
    {
        $service = new GroupSchoolPayerTakeoverCommitService();
        $method = new \ReflectionMethod($service, 'assertSameReplay');
        $method->invoke($service, $this->saved(), $this->decision(), str_repeat('a', 64));
        Assert::same(true, true);
    }

    public function testChangedSchoolActorOrDecisionVersionRefusesReplay(): void
    {
        $service = new GroupSchoolPayerTakeoverCommitService();
        $method = new \ReflectionMethod($service, 'assertSameReplay');
        foreach ([
            ['school_party_ref' => 'SCHOOL-B'],
            ['authorized_actor' => 'another-administrator'],
            ['authorization_ref' => 'OTHER-DECISION'],
            ['decision_version' => 2],
            ['evidence_sha256' => str_repeat('b', 64)],
        ] as $variation) {
            $decision = array_merge($this->decision(), $variation);
            Assert::throws(SifException::class, fn () =>
                $method->invoke($service, $this->saved(), $decision, str_repeat('a', 64)), 409
            );
        }
    }

    public function testScopeAndFiscalModeAreFrozenOnReplay(): void
    {
        $service = new GroupSchoolPayerTakeoverCommitService();
        $method = new \ReflectionMethod($service, 'assertSameReplay');
        foreach ([
            ['scope' => 'ONE_PERSON'],
            ['tax_recipient_resolution' => 'SCHOOL_NEW'],
        ] as $variation) {
            $decision = array_merge($this->decision(), $variation);
            Assert::throws(SifException::class, fn () =>
                $method->invoke($service, $this->saved(), $decision, str_repeat('a', 64)), 409
            );
        }
    }

    public function testChangedOriginalSnapshotCannotReplay(): void
    {
        $service = new GroupSchoolPayerTakeoverCommitService();
        $method = new \ReflectionMethod($service, 'assertSameReplay');
        Assert::throws(SifException::class, fn () =>
            $method->invoke($service, $this->saved(), $this->decision(), str_repeat('c', 64)), 409
        );
    }

    public function testNonCommittedStatusCannotReplay(): void
    {
        $service = new GroupSchoolPayerTakeoverCommitService();
        $method = new \ReflectionMethod($service, 'assertSameReplay');
        $row = $this->saved();
        $row['STATUS'] = 'REVIEW';
        Assert::throws(SifException::class, fn () =>
            $method->invoke($service, $row, $this->decision(), str_repeat('a', 64)), 409
        );
    }

    public function testCannotCommitWhenWebLegacyCourseCheckoutIsStillAvailable(): void
    {
        $keys = [
            'SIF_ENV' => 'DEV',
            'SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED' => '1',
            'SIF_PAYMENT_LINK_REVOCATION_ENABLED' => '1',
            'SIF_REDSYS_COURSE_CUTOVER_ENABLED' => '1',
            'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED' => '1',
        ];
        $saved = [];
        foreach ($keys as $key => $value) {
            $saved[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            $method = new \ReflectionMethod(
                new GroupSchoolPayerTakeoverCommitService(), 'assertEnabled'
            );
            // The fake PDO cannot connect to any DB. Each missing
            // prerequisite must fail BEFORE the database is consulted.
            $db = new class extends \PDO {
                public function __construct() {}
            };
            foreach ([
                'SIF_PAYMENT_LINK_REVOCATION_ENABLED',
                'SIF_REDSYS_COURSE_CUTOVER_ENABLED',
                'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED',
            ] as $blocked) {
                putenv($blocked . '=0');
                Assert::throws(SifException::class, fn () =>
                    $method->invoke(new GroupSchoolPayerTakeoverCommitService(), $db), 409
                );
                putenv($blocked . '=1');
            }
        } finally {
            foreach ($saved as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }

    private function decision(): array
    {
        return [
            'scope' => 'ALL_UNPAID',
            'tax_recipient_resolution' => 'PRESERVE_ORIGINAL',
            'school_party_ref' => 'SCHOOL-A',
            'authorization_ref' => 'AUTH-123',
            'authorized_actor' => 'finance-reviewer',
            'evidence_sha256' => str_repeat('d', 64),
            'decision_version' => 1,
        ];
    }

    private function saved(): array
    {
        return [
            'STATUS' => 'COMMITTED',
            'ORIGINAL_SNAPSHOT_SHA256' => str_repeat('a', 64),
            'SCHOOL_PARTY_REF' => 'SCHOOL-A',
            'AUTHORIZATION_REF' => 'AUTH-123',
            'AUTHORIZED_ACTOR' => 'finance-reviewer',
            'EVIDENCE_SHA256' => str_repeat('d', 64),
            'DECISION_VERSION' => 1,
            'FISCAL_RECIPIENT_MODE' => 'PRESERVE_ORIGINAL',
        ];
    }
}
