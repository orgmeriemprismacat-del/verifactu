<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientFrozenRecipientGuard;
use Prisma\Sif\Tests\Support\Assert;

final class PackMultiRecipientFrozenRecipientGuardTest
{
    private function commercial(): array
    {
        return [
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' => [
                'id_insc' => 701, 'recipient_key' => 'NIF:12345678Z',
            ],
            'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb' => [
                'id_insc' => 702, 'recipient_key' => 'NIF:B12345678',
            ],
        ];
    }

    private function frozen(): array
    {
        $digest = str_repeat('a', 64);
        return [
            'billing_confirmed_at' => '2026-10-14T00:00:00Z',
            'confirmed_pack_scope' => [
                'idpag' => 940, 'pack_id' => 21, 'snapshot_sha256' => $digest,
                'inscription_ids' => [701, 702],
            ],
            'confirmed_pack_recipients' => [
                'idpag' => 940, 'pack_id' => 21, 'snapshot_sha256' => $digest,
                'recipients' => [
                    ['id_insc' => 701, 'recipient_key' => 'NIF:12345678Z'],
                    ['id_insc' => 702, 'recipient_key' => 'NIF:B12345678'],
                ],
            ],
        ];
    }

    public function testExactImmutableRecipientScopeCanPassThePreflightGate(): void
    {
        PackMultiRecipientFrozenRecipientGuard::assertMatches(
            $this->frozen(), $this->commercial(), 940
        );
        Assert::same(2, count($this->frozen()['confirmed_pack_recipients']['recipients']));
    }

    public function testMissingFrozenMultiConsentCannotUsePlanner(): void
    {
        $snapshot = $this->frozen();
        unset($snapshot['confirmed_pack_recipients']);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches(
                $snapshot, $this->commercial(), 940
            ), 409);
    }

    public function testChangedOrOmittedRecipientFailsBeforeRedsysSettlement(): void
    {
        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['recipients'][1]['recipient_key'] = 'NIF:C12345678';
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);

        $bad = $this->frozen();
        array_pop($bad['confirmed_pack_recipients']['recipients']);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);
    }

    public function testDuplicateAndUnorderedOrForeignEnrolmentsFail(): void
    {
        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['recipients'][1]['id_insc'] = 701;
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);

        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['recipients'][0]['id_insc'] = 703;
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);

        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['recipients'] = array_reverse(
            $bad['confirmed_pack_recipients']['recipients']
        );
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);
    }

    public function testStaleCommercialIdentityAndOneRecipientCannotMasqueradeAsMulti(): void
    {
        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['snapshot_sha256'] = str_repeat('b', 64);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);

        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['idpag'] = 941;
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $this->commercial(), 940), 409);

        $one = $this->commercial();
        $one['bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']['recipient_key'] = 'NIF:12345678Z';
        $bad = $this->frozen();
        $bad['confirmed_pack_recipients']['recipients'][1]['recipient_key'] = 'NIF:12345678Z';
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches($bad, $one, 940), 409);
    }
    public function testUc087NoncanonicalNifLengthsCannotBecomeFiscalRecipientKeys(): void
    {
        // The canonical AEAT NIF is exactly nine ASCII alphanumerics.
        // Reject length 5/10 before an N-F1 PACK settlement is possible.
        foreach (['NIF:ABCDE', 'NIF:ABCDEFGHIJ'] as $invalidKey) {
            $commercial = $this->commercial();
            $commercial['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']['recipient_key'] = $invalidKey;
            Assert::throws(SifException::class, fn () =>
                PackMultiRecipientFrozenRecipientGuard::assertMatches(
                    $this->frozen(), $commercial, 940
                ), 409);

            $frozen = $this->frozen();
            $frozen['confirmed_pack_recipients']['recipients'][0]['recipient_key'] = $invalidKey;
            Assert::throws(SifException::class, fn () =>
                PackMultiRecipientFrozenRecipientGuard::assertMatches(
                    $frozen, $this->commercial(), 940
                ), 409);
        }
    }

    public function testForgedOrOverflowingFiscalScopeIdentityIsNeverCoerced(): void
    {
        // Scope identity is frozen SIF data. A value that PHP can CAST to
        // 940/21 is not necessarily the same immutable fiscal identity.
        foreach (['940junk', '0940', '9.4e2', '9223372036854775808',
            '940.0', 940.0, true, [], 0, -1, null] as $invalidId) {
            foreach (['confirmed_pack_scope', 'confirmed_pack_recipients'] as $field) {
                $snapshot = $this->frozen();
                $snapshot[$field]['idpag'] = $invalidId;
                Assert::throws(SifException::class, fn () =>
                    PackMultiRecipientFrozenRecipientGuard::assertMatches(
                        $snapshot, $this->commercial(), 940
                    ), 409);
            }
        }

        foreach (['21junk', '021', '2.1e1', '9223372036854775808',
            '21.0', 21.0, true, [], 0, -1, null] as $invalidPack) {
            foreach (['confirmed_pack_scope', 'confirmed_pack_recipients'] as $field) {
                $snapshot = $this->frozen();
                $snapshot[$field]['pack_id'] = $invalidPack;
                Assert::throws(SifException::class, fn () =>
                    PackMultiRecipientFrozenRecipientGuard::assertMatches(
                        $snapshot, $this->commercial(), 940
                    ), 409);
            }
        }

        // Canonical JSON integer strings are permitted ONLY when both fiscal
        // scopes carry the very same literal pack identity.
        $canonical = $this->frozen();
        $canonical['confirmed_pack_scope']['idpag'] = '940';
        $canonical['confirmed_pack_recipients']['idpag'] = '940';
        $canonical['confirmed_pack_scope']['pack_id'] = '21';
        $canonical['confirmed_pack_recipients']['pack_id'] = '21';
        PackMultiRecipientFrozenRecipientGuard::assertMatches(
            $canonical, $this->commercial(), 940
        );
        Assert::same('21', $canonical['confirmed_pack_scope']['pack_id']);

        $differentType = $canonical;
        $differentType['confirmed_pack_recipients']['pack_id'] = 21;
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientFrozenRecipientGuard::assertMatches(
                $differentType, $this->commercial(), 940
            ), 409);
    }

    public function testImpossibleUtcCalendarCannotPassFrozenConsentGate(): void
    {
        foreach ([
            '2026-02-30T00:00:00Z',
            '2026-13-01T00:00:00Z',
            '2026-10-14T25:00:00Z',
            '2026-10-14T00:00:60Z',
        ] as $invalid) {
            $snapshot = $this->frozen();
            $snapshot['billing_confirmed_at'] = $invalid;
            Assert::throws(SifException::class, fn () =>
                PackMultiRecipientFrozenRecipientGuard::assertMatches(
                    $snapshot, $this->commercial(), 940
                ), 409);
        }
    }

    public function testImmutablePackIdMustMatchBothLockedSifSources(): void
    {
        $valid = $this->frozen();
        $valid['pack'] = ['ID_PACK' => 21];
        PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(
            $valid, 940, 'IDPAG:940|PACK:21', '21'
        );

        foreach ([
            [940, 'IDPAG:940|PACK:22', '21'],
            [940, 'IDPAG:941|PACK:21', '21'],
            [940, 'IDPAG:0940|PACK:21', '21'],
            [940, 'IDPAG:940|PACK:021', '21'],
            [940, 'IDPAG:940|PACK:21', '22'],
            [941, 'IDPAG:940|PACK:21', '21'],
        ] as [$idpag, $operationSource, $intentSource]) {
            Assert::throws(SifException::class, fn () =>
                PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(
                    $valid, $idpag, $operationSource, $intentSource
                ), 409);
        }
        foreach ([
            ['pack', 'ID_PACK', 22],
            ['pack', 'ID_PACK', '00021'],
            ['confirmed_pack_scope', 'pack_id', 22],
            ['confirmed_pack_recipients', 'pack_id', 22],
        ] as [$section, $field, $value]) {
            $bad = $valid;
            $bad[$section][$field] = $value;
            Assert::throws(SifException::class, fn () =>
                PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(
                    $bad, 940, 'IDPAG:940|PACK:21', '21'
                ), 409);
        }
    }

    public function testHistoricalButValidFrozenConsentCanStillBeReplayed(): void
    {
        $snapshot = $this->frozen();
        $snapshot['billing_confirmed_at'] = '2020-02-29T23:59:59Z';
        PackMultiRecipientFrozenRecipientGuard::assertMatches(
            $snapshot, $this->commercial(), 940
        );
        Assert::same('2020-02-29T23:59:59Z', $snapshot['billing_confirmed_at']);
    }

}
