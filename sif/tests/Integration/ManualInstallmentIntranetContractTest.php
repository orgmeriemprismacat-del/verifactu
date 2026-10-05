<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ManualInstallmentIntranetContractTest
{
    public function testPaymentsWorkspaceRoutesInstallmentsThroughCanonicalSifPaymentFlow(): void
    {
        $root = dirname(__DIR__, 3);

        $page = $this->read($root . '/codi-drive/intranet-actual/alumnes-pagaments.php');
        $js = $this->read($root . '/codi-drive/intranet-actual/js/alumnes-pagaments.js');
        $endpoint = $this->read(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );
        $workspace = $this->read(
            $root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php'
        );

        Assert::stringContainsString('alumnes-pagaments.js', $page);

        Assert::stringContainsString('sif-installment', $js);
        Assert::stringContainsString('sif-installment-enrollment', $js);
        Assert::stringContainsString('is_installment:', $js);
        Assert::stringContainsString('payload.inscription_id', $js);
        Assert::stringContainsString('maxlength="120"', $js);
        Assert::stringContainsString(
            'Cal indicar una referència bancària estable',
            $js
        );
        Assert::stringContainsString(
            'sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)',
            $js
        );
        Assert::stringContainsString('method: "POST"', $js);
        Assert::stringContainsString(
            'contentType: "application/json; charset=utf-8"',
            $js
        );

        Assert::stringContainsString(
            'SifPaymentWorkspace::buildPaymentPayload',
            $endpoint
        );
        Assert::stringContainsString(
            '$client->registerPayment(',
            $endpoint
        );
        Assert::stringContainsString(
            '$client->issueInvoiceWithPayment(',
            $endpoint
        );
        Assert::stringContainsString(
            '$client->applyCredit(',
            $endpoint
        );

        Assert::stringContainsString(
            '(bool) ($input[\'is_installment\'] ?? false)',
            $workspace
        );
        Assert::stringContainsString(
            "return 'INSTALLMENT_PAYMENT';",
            $workspace
        );
        Assert::stringContainsString(
            '\'allocation_type\' => $allocationType',
            $workspace
        );
        Assert::stringContainsString(
            '\'enrollment_ids\' => $enrollmentIds',
            $workspace
        );
        Assert::stringContainsString(
            '$payload[\'inscription_id\'] = $inscriptionId',
            $workspace
        );

        Assert::same(false, str_contains($endpoint, '$intranetObject->efectuarPagament'));
        Assert::same(false, str_contains($endpoint, '$_GET'));
    }

    private function read(string $path): string
    {
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Could not read UC-023 SIF payment contract file: ' . $path);
        }

        return $source;
    }
}
