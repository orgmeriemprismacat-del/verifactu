<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Only an actual persisted source block may be presented as a cancellation.
 * Keep block identity in server memory, never in the generic exception text. */
final class PaymentLinkRevocationNotice
{
    /** @var \WeakMap<SifException,string>|null */
    private static ?\WeakMap $blocks = null;

    public static function denied(string $blockId): SifException
    {
        if (!preg_match('/^[1-9][0-9]{0,19}$/D', $blockId)) {
            return SifException::unavailable('Course payment source-block lookup unavailable');
        }
        $error = SifException::conflict('This course payment link has been revoked; use an expressly reauthorized link');
        self::$blocks ??= new \WeakMap();
        self::$blocks[$error] = $blockId;
        return $error;
    }

    /** Generic errors, malformed tokens and unavailable ledgers are not revocations. */
    public static function reference(\Throwable $error): ?string
    {
        $id = self::$blocks[$error] ?? null;
        if ($id === null) return null;
        $reference = 'PAG-' . strtoupper(bin2hex(random_bytes(8)));
        // Reference can be correlated with the durable block by authorized support.
        // No IDPAG, invoice, enrollment, token or personal data in the public view.
        error_log('PAY_LINK_REVOKED reference=' . $reference . ' block_id=' . $id);
        return $reference;
    }

    public static function html(string $reference): string
    {
        if (!preg_match('/^PAG-[A-F0-9]{16}$/D', $reference)) {
            throw new \InvalidArgumentException('Invalid payment notice reference');
        }
        return '<section class="prisma-pay-link-revoked" role="status" style="max-width:640px;margin:2rem auto;padding:2rem;text-align:center;background:#fff;border:1px solid #dfe5ec;border-radius:10px">'
            . '<h1 style="color:#496baa;font-size:1.5rem">Enllaç de pagament anul·lat</h1>'
            . '<p>Aquest enllaç de pagament s’ha anul·lat. Si tens algun dubte, posa’t en contacte amb Secretaria.</p>'
            . '<p style="color:#596779;font-size:.9rem">Codi de referència: ' . $reference . '</p></section>';
    }
}
