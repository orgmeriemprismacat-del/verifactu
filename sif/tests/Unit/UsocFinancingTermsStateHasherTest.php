<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocFinancingTermsStateHasher;
use Prisma\Sif\Tests\Support\Assert;

final class UsocFinancingTermsStateHasherTest
{
    private function record(string $amount): array
    {
        return [
            'ID'=>42, 'IDPAG'=>31, 'ANY'=>2026, 'MES'=>'10', 'CURS'=>'01',
            'TIPUS_DESC'=>4, 'VALID_DESC'=>1, 'A_PAGAR'=>$amount,
        ];
    }
    public function testSameAmountWithDifferentDecimalRepresentations(): void
    {
        $h = new UsocFinancingTermsStateHasher();
        Assert::same($h->hash($this->record('00012.30')), $h->hash($this->record('12.3')));
        Assert::same($h->hash($this->record('0.00')), $h->hash($this->record('-0.00')));
    }
    public function testDistinctCentsNeverCollapse(): void
    {
        $h = new UsocFinancingTermsStateHasher();
        Assert::notSame($h->hash($this->record('9999999999.98')), $h->hash($this->record('9999999999.99')));
    }
    public function testExactCanonicalJsonIsHashed(): void
    {
        $h = new UsocFinancingTermsStateHasher();
        $payload = $this->record('1234567890.01');
        $expected = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Assert::same(hash('sha256', $expected), $h->hash($payload));
    }
    public function testRejectsUnrepresentableDecimalsInsteadOfRounding(): void
    {
        $h = new UsocFinancingTermsStateHasher();
        foreach (['0.001', '1e3', '10000000000.00', 'nan', '2,20', ''] as $bad) {
            Assert::throws(SifException::class, fn() => $h->hash($this->record($bad)), 422);
        }
    }
    public function testMissingRequiredFieldIsRejected(): void
    {
        $h = new UsocFinancingTermsStateHasher();
        $data = $this->record('10.00');
        unset($data['IDPAG']);
        Assert::throws(SifException::class, fn() => $h->hash($data), 422);
    }
}
