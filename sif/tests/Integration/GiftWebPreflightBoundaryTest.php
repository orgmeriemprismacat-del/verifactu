<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GiftWebPreflightBoundaryTest
{
    public function testWebPreflightCoversFinalCutoverBoundaryWithoutSecretsInOutput(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/web-actual/preflight-uc017-gift-web.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-017 web preflight.');
        }

        foreach ([
            'cutover_enabled',
            'legacy_drain_confirmed',
            'checkout_url_https',
            'checkout_host_is_pay_domain',
            'checkout_path_is_candidate',
            'checkout_hmac_secret_strong',
            'legacy_checkout_fails_closed_on_cutover',
            'legacy_callback_fails_closed_after_drain',
            'browser_encodes_gift_link_token',
            'SIF_GIFT_CHECKOUT_URL',
            'UC017_GIFT_CHECKOUT_HMAC_SECRET',
        ] as $needle) {
            Assert::stringContainsString($needle, $source);
        }

        if (str_contains($source, "'secret' =>")
            || str_contains($source, '"secret" =>')
        ) {
            Assert::fail('UC-017 web preflight must not serialize the checkout secret.');
        }
    }
}
