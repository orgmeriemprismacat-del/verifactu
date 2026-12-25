<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;

/** DEV release only. No configuration is set by code. */
final class InvoicePaymentLinkRuntime
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED')==='1'
            && ManualLinkedRuntime::fenceEnabled();
    }
    public static function assertAdmission(PDO $sif, PDO $web): void
    {
        if (!self::enabled() || $sif===$web) throw SifException::unavailable('Invoice payment link disabled');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        self::key(); self::merchant();
    }
    public static function key(): string
    {
        $key=(string)getenv('SIF_INVOICE_PAYMENT_LINK_TOKEN_KEY_HEX');
        if (!preg_match('/^[a-fA-F0-9]{64}$/D',$key)) throw SifException::unavailable('Invoice token signing unavailable');
        return hex2bin($key);
    }
    public static function merchant(): array
    {
        $gateway=(string)getenv('REDSYS_GATEWAY_URL');
        $callback=(string)getenv('SIF_REDSYS_CALLBACK_URL');
        $merchant=(string)getenv('REDSYS_MERCHANT_CODE');
        $terminal=(string)getenv('REDSYS_TERMINAL');
        $key=(string)getenv('REDSYS_MERCHANT_KEY');
        if ($gateway!=='https://sis-t.redsys.es:25443/sis/realizarPago'
            || $callback!=='https://pay-dev.prisma.cat/api/redsys/callback.php'
            || getenv('SIF_REDSYS_EXPECTED_PAY_HOST')!=='pay-dev.prisma.cat'
            || getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')!=='sis-t.redsys.es'
            || !preg_match('/^[0-9]{9}$/D',$merchant)||!preg_match('/^[0-9]{1,3}$/D',$terminal)||$key===''
            || !is_readable(dirname(__DIR__,2).'/private/checkout-release/inc/apiRedsys.php'))
            throw SifException::unavailable('Invoice card terminal configuration unqualified');
        return compact('gateway','callback','merchant','terminal','key');
    }
}
