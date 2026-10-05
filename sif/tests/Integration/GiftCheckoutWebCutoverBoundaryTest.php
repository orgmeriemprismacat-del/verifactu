<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GiftCheckoutWebCutoverBoundaryTest
{
    public function testWwwCheckoutHasExplicitHttpsPayCutoverAndSignedGiftToken(): void
    {
        $source = $this->read('codi-drive/web-actual/PagamentRegalAutomatic.php');

        Assert::stringContainsString('SIF_REDSYS_GIFT_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_GIFT_CHECKOUT_URL', $source);
        Assert::stringContainsString("str_starts_with(\$urlEfectPagament, 'https://')", $source);
        Assert::stringContainsString('GiftCheckoutToken::issue($this->idRegal)', $source);
        Assert::stringContainsString("id='giftToken' name='giftToken'", $source);
        Assert::stringContainsString("if (\$giftCutoverEnabled)", $source);
    }

    public function testCutoverJavascriptDoesNotRequirePostedAmount(): void
    {
        $source = $this->read('codi-drive/web-actual/js1619773569/mostrarPagamentRegal.min.js');

        Assert::stringContainsString("if (\$('#giftToken').length) return '';", $source);
        Assert::stringContainsString('encodeURIComponent(keyEncr)', $source);
    }

    public function testPaymentAndConfirmationLinkEndpointsUseTypedTokenVerifier(): void
    {
        $payment = $this->read(
            'codi-drive/web-actual/ajax/mostrar_pagina_pagament_regal_automatic.php'
        );
        $confirmation = $this->read(
            'codi-drive/web-actual/ajax/mostrar_confirmacio_regal_pagament_automatic.php'
        );

        Assert::stringContainsString("\$_GET['keyEncr']", $payment);
        Assert::stringContainsString("'payment'", $payment);
        Assert::stringContainsString('GiftLegacyLinkToken::verify(', $payment);
        Assert::stringContainsString('LIMIT 2', $payment);

        Assert::stringContainsString("\$_GET['keyEncr']", $confirmation);
        Assert::stringContainsString("'confirmation'", $confirmation);
        Assert::stringContainsString('GiftLegacyLinkToken::verify(', $confirmation);
        Assert::stringContainsString('ctype_digit($giftIdRaw)', $confirmation);

        foreach ([$payment, $confirmation] as $source) {
            if (str_contains($source, 'REQUEST_URI')
                || str_contains($source, 'openssl_decrypt(')
                || str_contains($source, 'substr(explode("?")')
            ) {
                Assert::fail('Gift link endpoint still contains legacy inline token parsing.');
            }
        }
    }

    public function testNewGiftLinksAreIssuedThroughAuthenticatedV2Helper(): void
    {
        $gift = $this->read('codi-drive/web-actual/RegalCurs.php');
        $legacyCallback = $this->read('codi-drive/web-actual/realitzaPagamentRegalAutomatic.php');

        Assert::stringContainsString("GiftLegacyLinkToken::issue(", $gift);
        Assert::stringContainsString("'payment'", $gift);
        Assert::stringContainsString("'confirmation'", $gift);
        Assert::stringContainsString('GiftLegacyLinkToken::issue(', $legacyCallback);

        if (str_contains($gift, "hash_hmac('sha256', \$ciphertext_raw")
            || str_contains($legacyCallback, "hash_hmac('sha256', \$ciphertext_raw")
        ) {
            Assert::fail('New UC-017 gift links must not use the unauthenticated-IV v1 encoder.');
        }
    }

    public function testLegacyWwwFallbackBindsGiftContextToSignedMerchantData(): void
    {
        $checkout = $this->read(
            'codi-drive/web-actual/pagina_efectuar_pagament_regal_automatic.php'
        );
        $callback = $this->read(
            'codi-drive/web-actual/realitzaPagamentRegalAutomatic.php'
        );

        Assert::stringContainsString('DS_MERCHANT_MERCHANTDATA', $checkout);
        Assert::stringContainsString("'UC017G' . (int) \$giftId . 'A' . \$amount", $checkout);
        Assert::stringContainsString('FROM regal WHERE CODI=? LIMIT 2', $checkout);
        Assert::stringContainsString('REDSYS_GATEWAY_URL', $checkout);

        Assert::stringContainsString('createMerchantSignatureNotifForVersion', $callback);
        Assert::stringContainsString('INVALID_REDSYS_MERCHANT_CONTEXT', $callback);
        Assert::stringContainsString('FROM regal WHERE ID=? LIMIT 2', $callback);
        Assert::stringContainsString('GET_LOCK(?, 5)', $callback);
        Assert::stringContainsString('REDSYS_AMOUNT_MISMATCH', $callback);
        Assert::stringContainsString('LEGACY_GIFT_AUTHORITATIVE_AMOUNT_MISMATCH', $callback);

        foreach ([
            "\$_GET['order']",
            "\$_GET['codiCurs']",
            "\$_GET['codiRegal']",
            "\$_GET['dni']",
            "\$_GET['import']",
        ] as $forbidden) {
            if (str_contains($callback, $forbidden)) {
                Assert::fail('Legacy callback still trusts unsigned gift query context: ' . $forbidden);
            }
        }

        if (preg_match('/\$kc\s*=\s*[\'"][A-Za-z0-9+\/=]{16,}[\'"]/', $checkout) === 1
            || preg_match('/\$kc\s*=\s*[\'"][A-Za-z0-9+\/=]{16,}[\'"]/', $callback) === 1
        ) {
            Assert::fail('Legacy fallback still embeds a Redsys secret.');
        }
    }

    public function testLegacyCallbackErrorPathHasNoDebugMailSideEffect(): void
    {
        $callback = $this->read(
            'codi-drive/web-actual/realitzaPagamentRegalAutomatic.php'
        );

        Assert::stringContainsString('catch(Throwable $e)', $callback);
        Assert::stringContainsString("error_log(", $callback);
        if (str_contains($callback, '$nomMe')
            || str_contains($callback, '$correuMe')
            || str_contains($callback, '$mailMe')
            || str_contains($callback, 'echo $mostrar')
        ) {
            Assert::fail('Legacy callback error path still depends on debug-mail/output globals.');
        }
    }

    public function testLegacyWwwBrowserReturnsFailClosedAfterCutoverAndEscapeLegacyEmail(): void
    {
        foreach ([
            'codi-drive/web-actual/respostaOkPagamentRegal.php',
            'codi-drive/web-actual/respostaKoPagamentRegal.php',
        ] as $path) {
            $source = $this->read($path);
            Assert::stringContainsString('SIF_REDSYS_GIFT_CUTOVER_ENABLED', $source);
            Assert::stringContainsString('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED', $source);
            Assert::stringContainsString('http_response_code(410)', $source);
            Assert::stringContainsString('htmlspecialchars(', $source);
            if (str_contains($source, "\$email = \$_GET['email'];")) {
                Assert::fail('Legacy gift browser return still renders raw email from query string.');
            }
        }
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $source;
    }
}
