<?php

declare(strict_types=1);

// UC049 signed-preview request contract: no MySQL, SMTP, HTTP or fiscal writes.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc049PreviewRequest;

$pass = 0;
$fail = 0;
$assert = static function (bool $ok, string $label) use (&$pass, &$fail): void {
    if ($ok) {
        ++$pass;
        echo "PASS {$label}\n";
    } else {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}\n");
    }
};
foreach ([1, '1', 123456, '2147483647', 2147483647] as $id) {
    $assert(
        Uc049PreviewRequest::documentId(['document_id' => $id]) === (int) $id,
        'positive canonical id ' . (string) $id
    );
}
$cases = [
    'missing' => [],
    'id zero' => ['document_id' => 0],
    'id leading zero' => ['document_id' => '001'],
    'id negative' => ['document_id' => -1],
    'id overflow' => ['document_id' => '2147483648'],
    'id float' => ['document_id' => 7.0],
    'id bool' => ['document_id' => true],
    'id array' => ['document_id' => [7]],
    'id null' => ['document_id' => null],
    'id empty' => ['document_id' => ''],
    'id exponent' => ['document_id' => '7e0'],
    'id newline' => ['document_id' => "7\r\n"],
    'id unicode' => ['document_id' => '٧'],
    'recipient override' => ['document_id' => 7, 'recipient' => 'someone@example.org'],
    'billing email override' => ['document_id' => 7, 'billing_email' => 'someone@example.org'],
    'send toggle' => ['document_id' => 7, 'send' => true],
    'notification kind' => ['document_id' => 7, 'template_code' => 'INVOICE'],
    'secret injected' => ['document_id' => 7, 'secret' => 'x'],
    'nested object' => ['document_id' => ['value' => 7]],
    'different property' => ['other' => 7],
    'extra id' => ['document_id' => 7, 'invoice_uuid' => 'spoof'],
    'wrong key order' => ['send' => false, 'document_id' => 7],
];
foreach ($cases as $name => $body) {
    try {
        Uc049PreviewRequest::documentId($body);
        $assert(false, 'reject ' . $name);
    } catch (SifException $exception) {
        $assert($exception->getCode() === 422, 'reject ' . $name);
    } catch (Throwable $exception) {
        $assert(false, 'unexpected exception ' . $name . ': ' . $exception::class);
    }
}
echo "UC049 preview input: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
