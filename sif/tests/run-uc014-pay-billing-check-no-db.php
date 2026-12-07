<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/web/app/SifCourseBillingContinuityClient.php';

$env = [];
foreach (['SIF_INTERNAL_API_BASE_URL', 'SIF_INTERNAL_API_KEY_ID',
    'SIF_INTERNAL_API_SECRET', 'SIF_REDSYS_EXPECTED_PAY_HOST'] as $name) {
    $env[$name] = getenv($name);
}
putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=qa-signed-client');
putenv('SIF_INTERNAL_API_SECRET=synthetic-secret-for-non-db-test');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');

$count = 0;
$ok = static function (string $title, callable $f) use (&$count): void {
    $f();
    ++$count;
    echo 'PASS ' . $title . PHP_EOL;
};
$deny = static function (string $title, callable $f, int $expected) use (&$count): void {
    try {
        $f();
    } catch (RuntimeException $error) {
        if ($error->getCode() !== $expected) throw $error;
        ++$count;
        echo 'PASS ' . $title . PHP_EOL;
        return;
    }
    throw new RuntimeException('Expected a denial: ' . $title);
};
$billing = ['nif'=>'12345678Z', 'name'=>'Original',
    'address'=>'Carrer Major 1', 'cp'=>'08001', 'city'=>'Barcelona',
    'province'=>'Barcelona', 'country'=>'ES', 'email'=>'a@example.test'];
try {
    $client = new SifCourseBillingContinuityClient(
        static function (string $url, string $body, array $headers): array {
            if ($url !== 'https://pay-dev.prisma.cat/api/redsys/course-billing-check.php') {
                throw new RuntimeException('Unexpected signed endpoint');
            }
            $input = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
            if (($input['idpag'] ?? null) !== 2000074
                || ($input['enrollment_id'] ?? null) !== 125374) {
                throw new RuntimeException('Signed scope not bounded to course');
            }
            if (count(array_filter($headers, static fn(string $x):bool=>
                str_starts_with($x, 'X-SIF-Signature: '))) !== 1) {
                throw new RuntimeException('Missing signature');
            }
            return ['status'=>200, 'body'=>json_encode([
                'ok'=>true, 'status'=>'MATCHED_PREVIOUS_INVOICES'
            ], JSON_THROW_ON_ERROR)];
        }
    );
    $ok('matching previous F1 accepts signed read-only check', static fn()=>
        $client->assertMatching(2000074,125374,$billing));

    $denial = new SifCourseBillingContinuityClient(static fn()=>[
        'status'=>409,'body'=>'{"ok":false,"error_code":"COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED"}'
    ]);
    $deny('different fiscal recipient blocks before bank', static fn()=>
        $denial->assertMatching(2000074,125374,$billing),409);

    $server = new SifCourseBillingContinuityClient(static fn()=>[
        'status'=>503,'body'=>'{"ok":false,"error_code":"COURSE_BILLING_CHECK_UNAVAILABLE"}'
    ]);
    $deny('SIF down never becomes an allowed checkout', static fn()=>
        $server->assertMatching(2000074,125374,$billing),503);

    $deny('wrong IDPAG blocked before transport', static fn()=>
        $client->assertMatching(0,125374,$billing),503);

    $empty = new SifCourseBillingContinuityClient(static fn()=>[
        'status'=>200,'body'=>'{"ok":true,"status":"NO_PREVIOUS_INVOICE"}'
    ]);
    $ok('first checkout accepts no prior fiscal invoice', static fn()=>
        $empty->assertMatching(2000074,125374,$billing));
    echo "{$count} PAY signed-check client tests PASS\n";
} finally {
    foreach ($env as $key => $previous) {
        putenv($previous === false ? $key : $key . '=' . $previous);
    }
}
