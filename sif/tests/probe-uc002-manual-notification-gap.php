<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\CoursePaymentNotificationService;
use Prisma\Sif\Exception\SifException;

// Characterization of the dependency owned by #969. Exit 3 means KNOWN GAP,
// not a passing manual notification test. No DB, mail or fake DS_ORDER.
$db = new class extends PDO { public function __construct() {} };
try {
    (new CoursePaymentNotificationService(new NotificationOutboxRepository(new UuidGenerator())))->enqueue(
        $db, '',
        ['inscription' => ['ID' => 10, 'IDPAG' => 110, 'CORREU' => 'synthetic@example.invalid', 'A_PAGAR' => '60.00', 'CURS' => 'TEST'],
            'course' => ['NOM_CURS' => 'Synthetic course'], 'payment' => ['idpag' => 110, 'amount' => '60.00']],
        ['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'uuid_payment' => '22222222-2222-4222-8222-222222222222', 'num_visible' => 'A2026/TEST'],
        ['idpag' => 110, 'id_insc' => 10, 'projected_payment' => '60.00', 'confirmed_amount' => '60.00', 'status' => 'PAID']
    );
} catch (SifException $error) {
    if ($error->getCode() === 422 && $error->getMessage() === 'Missing course notification DS_ORDER') {
        echo "KNOWN GAP UC002: manual receipt has no DS_ORDER; CURS producer rejects it. Owner #969.\n";
        exit(3);
    }
    throw $error;
}
throw new RuntimeException('Notification contract changed: revalidate #969 and this characterization');
