<?php

declare(strict_types=1);

// No real DB, mail or HTTP. CAS/rollback contract for the canonical WEB writer.
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;

require __DIR__ . '/Support/Uc019SecretaryWebFixture.php';

$pass = 0;
$expect = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$reject = static function (callable $test, int $code, string $name) use ($expect): void {
    try {
        $test();
    } catch (SifException $exception) {
        $expect($exception->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException('Accepted invalid secretary action ' . $name);
};
$writer = new UsocSecretaryLegacyWriter();

$aff = new Uc019SecretaryWebFixture();
$expect($writer->inspect($aff, 101)['payment_model'] === 'AFFILIATE_DISCOUNT', 'affiliate preview');
$expect(count($aff->sql) === 1, 'preview only SELECT');
$approved = $writer->apply($aff, 101, 1);
$expect($approved['valid_desc'] === 1 && $aff->row['VALID_DESC'] === 1, 'approve WEB');
$expect(!$aff->inTransaction(), 'commit close');
$before = count(array_filter($aff->sql, static fn ($sql): bool => str_starts_with($sql, 'UPDATE ')));
$writer->apply($aff, 101, 1);
$after = count(array_filter($aff->sql, static fn ($sql): bool => str_starts_with($sql, 'UPDATE ')));
$expect($before === $after, 'idempotent replay no rewrite');
$reject(static fn () => $writer->apply($aff, 101, 2), 409, 'opposite decision blocked');
$expect(!$aff->inTransaction(), 'rollback conflict');

$funded = new Uc019SecretaryWebFixture('ENTITY_FINANCING');
$approvedFunded = $writer->apply($funded, 101, 1);
$expect($approvedFunded['valid_desc'] === 1, 'approve financed WEB');
$expect($funded->row['USOC_PAYMENT_MODEL'] === 'ENTITY_FINANCING'
    && $funded->row['TIPUS_DESC'] === 4, 'approval preserves commercial contract');
$funded->row['VALID_DESC'] = 0;
$funded->row['ENTITAT'] = '';
$reject(static fn () => $writer->apply($funded, 101, 1), 409, 'unproven entity blocked');

$unset = new Uc019SecretaryWebFixture();
$unset->row['USOC_PAYMENT_MODEL'] = null;
unset($unset->row['CONEGUT']);
$reject(static fn () => $writer->inspect($unset, 101), 409, 'unclassified rejected');
$regular = new Uc019SecretaryWebFixture();
$regular->row['TIPUS_DESC'] = 1;
$reject(static fn () => $writer->apply($regular, 101, 1), 409, 'other discount category not mutated');
$multiple = new Uc019SecretaryWebFixture();
$multiple->rows = [$multiple->row, $multiple->row];
$reject(static fn () => $writer->inspect($multiple, 101), 409, 'duplicate rows rejected');

$myisam = new Uc019SecretaryWebFixture();
$myisam->engine = 'MyISAM';
$reject(static fn () => $writer->assertTransactionalWeb($myisam), 409, 'MyISAM denied');
$expect(!$myisam->inTransaction(), 'not entered WEB transaction');

$race = new Uc019SecretaryWebFixture();
$race->loseUpdate = true;
$reject(static fn () => $writer->apply($race, 101, 1), 409, 'lost CAS rejected');
$expect(!$race->inTransaction() && $race->row['VALID_DESC'] === 0, 'race rollback');

$reject(static fn () => $writer->apply(new Uc019SecretaryWebFixture(), 101, 0), 422, 'invalid action rejected');
$reject(static fn () => $writer->inspect(new Uc019SecretaryWebFixture(), 0), 422, 'invalid identity rejected');
foreach (['D', '2'] as $inactive) {
    $db = new Uc019SecretaryWebFixture();$db->row['INSC CURS'] = $inactive;
    $reject(static fn () => $writer->apply($db, 101, 1), 409, 'inactive enrollment rejected');
    $expect($db->row['VALID_DESC'] === 0 && !$db->inTransaction(), 'inactive source unchanged');
}
$db = new Uc019SecretaryWebFixture();$db->row['TIPUS_INSC'] = 'T';
$reject(static fn () => $writer->apply($db, 101, 1), 409, 'TALLER cannot enter USOC course validation');
foreach (array_merge($aff->sql, $funded->sql, $race->sql) as $query) {
    $expect(!str_contains($query, 'factura') && !str_contains($query, 'notification_outbox'), 'no fiscal/mail write');
}
echo "UC019 secretary CAS: {$pass} PASS / 0 FAIL\n";
