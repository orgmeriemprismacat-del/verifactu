<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GiftReservationNotificationBoundaryTest
{
    public function testReservationNotificationApiIsSignedScopedAndIdempotent(): void
    {
        $endpoint = $this->read('sif/public/api/gifts/reservation/notifications.php');
        $service = $this->read('sif/src/Service/GiftReservationNotificationService.php');
        $client = $this->read('codi-drive/web-actual/inc/SifGiftReservationNotificationClient.php');

        Assert::stringContainsString('InternalApiAuthenticator', $endpoint);
        Assert::stringContainsString("'PAYMENT_CHANNEL'", $endpoint);
        Assert::stringContainsString('GIFT_RESERVATION_', $endpoint);
        Assert::stringContainsString("action' => 'enqueue'", $client);
        Assert::stringContainsString("action' => 'claim'", $client);
        Assert::stringContainsString("action' => 'complete'", $client);
        Assert::stringContainsString('CURLOPT_SSL_VERIFYPEER => true', $client);
        Assert::stringContainsString('CURLOPT_SSL_VERIFYHOST => 2', $client);
        Assert::stringContainsString('NOTIFY|', $service);
        Assert::stringContainsString("'gift_code_in_payload' => false", $service);
    }

    public function testCutoverUsesOutboxAndLegacyDirectMailOnlyAsRollback(): void
    {
        $source = $this->read('codi-drive/web-actual/RegalCurs.php');
        $method = $this->reservationMethod($source);

        Assert::stringContainsString('SifGiftReservationNotificationClient', $method);
        Assert::stringContainsString('GIFT_RESERVATION_BUYER_CONFIRMATION', $method);
        Assert::stringContainsString('GIFT_RESERVATION_INTERNAL_CONFIRMATION', $method);
        Assert::stringContainsString('$giftReservationNotificationClient->claim(', $method);
        Assert::stringContainsString('$giftReservationNotificationClient->complete(', $method);
        Assert::stringContainsString('if (!$giftCutoverEnabled && $reservationCreated)', $method);
        Assert::stringContainsString('if ($giftCutoverEnabled)', $method);
        Assert::stringContainsString('AMBIGUOUS_SENDING', $method);

        $cutover = strpos($method, 'if ($giftCutoverEnabled)');
        $governed = strpos($method, '$sendGovernedReservationMail');
        Assert::same(true, $cutover !== false && $governed !== false && $cutover < $governed);
    }

    public function testCurrentReservationMailBindsRecipientAndSeparatesInternalCopy(): void
    {
        $writer = $this->read('web/app/RegalCurs.php');
        $mirror = $this->read('sif/private/checkout-release/RegalCurs.php');
        $client = $this->read('web/app/inc/SifGiftReservationNotificationClient.php');
        $endpoint = $this->read('sif/public/api/gifts/reservation/notifications.php');
        Assert::same($writer, $mirror);
        Assert::same($client, $this->read('sif/private/checkout-release/inc/SifGiftReservationNotificationClient.php'));
        Assert::stringContainsString('->claim($uuidNotification, $messageCode, $recipient)', $writer);
        Assert::stringContainsString('$factory($recipient)', $writer);
        Assert::stringContainsString('$recipient, $confirmationInternalSubject, $confirmationInternalBody', $writer);
        Assert::stringContainsString("hash('sha256', " . '$recipient)', $client);
        Assert::stringContainsString('$recipientHash, $messageCode)', $endpoint);
        $start = strpos($writer, '$missatgeGestio =');
        $end = $start === false ? false : strpos($writer, 'if (getenv', $start);
        Assert::same(true, $start !== false && $end !== false);
        $internal = substr($writer, $start, $end - $start);
        foreach (['$urlIdPag', '$hashIdPag', '$codiRegalBD'] as $credential) {
            Assert::same(false, str_contains($internal, $credential));
        }
    }

    public function testWebmasterUsesIndependentGovernedIdentityAndNewAddress(): void
    {
        $writer = $this->read('web/app/RegalCurs.php');
        $service = $this->read('sif/src/Service/GiftReservationNotificationService.php');
        $endpoint = $this->read('sif/public/api/gifts/reservation/notifications.php');
        Assert::stringContainsString('GIFT_RESERVATION_WEBMASTER_CONFIRMATION', $writer);
        Assert::stringContainsString('GIFT_RESERVATION_WEBMASTER_CONFIRMATION', $service);
        Assert::stringContainsString('GIFT_RESERVATION_WEBMASTER_CONFIRMATION', $endpoint);
        Assert::stringContainsString("hash('sha256', 'webmaster@formacio.prisma.cat')", $service);
        Assert::stringContainsString("'webmaster@formacio.prisma.cat'", $writer);
        Assert::same(false, str_contains($writer, "'webmaster@prisma.cat'"));
        Assert::same(false, str_contains($writer, 'botiga@prisma.cat'));
        Assert::same(false, str_contains($writer, '$mailCurtBotiga'));
        Assert::same(false, str_contains($service, 'botiga@prisma.cat'));
        Assert::stringContainsString('array_unshift($definitions', $service);
        Assert::stringContainsString('findByIdempotencyKey($db, $buyerKey)', $service);
    }

    public function testOriginalShortNoticesAreSeparateFromConfirmation(): void
    {
        $writer = $this->read('web/app/RegalCurs.php');
        $service = $this->read('sif/src/Service/GiftReservationNotificationService.php');
        $endpoint = $this->read('sif/public/api/gifts/reservation/notifications.php');
        foreach (['GIFT_RESERVATION_INTERNAL_GESTIO_SHORT', 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION',
                  'GIFT_RESERVATION_INTERNAL_CONFIRMATION', 'GIFT_RESERVATION_BUYER_CONFIRMATION'] as $code) {
            Assert::stringContainsString($code, $writer);
            Assert::stringContainsString($code, $service);
            Assert::stringContainsString($code, $endpoint);
        }
        Assert::stringContainsString('SELECT NOMC, MAILC, NOM_CURS, IMPORT, DATA, DESTI', $writer);
        Assert::stringContainsString('$missatgeCurtGestio', $writer);
        Assert::stringContainsString('$noticeSubject = \'Curs regal: \'', $writer);
        Assert::stringContainsString('(string) $noticeGiftCode', $writer);
        Assert::stringContainsString('GIFT_RESERVATION_INTERNAL_GESTIO_SHORT_PREVIOUS_SUBJECT', $writer);
        Assert::stringContainsString('GIFT_RESERVATION_WEBMASTER_CONFIRMATION_PREVIOUS_SUBJECT', $writer);
        Assert::stringContainsString('previous_short_subjects', $writer);
        Assert::stringContainsString('$previousSubject ? $previousNoticeSubject : $noticeSubject', $writer);
        Assert::stringContainsString('hash_equals($storedFingerprint, $previousFingerprint)', $service);
        Assert::stringContainsString('$missatgeCurtWebmaster = $noticeCommon . $noticeStatus', $writer);
        Assert::stringContainsString('webmaster_required', $writer);
        Assert::stringContainsString('gestio_short_required', $writer);
        Assert::stringContainsString("'recipient_type' => 'WEBMASTER'", $service);
        $start = strpos($writer, '$noticeCommon =');
        $end = strpos($writer, '$noticeStatus =', $start);
        Assert::same(true, $start !== false && $end !== false);
        $technical = substr($writer, $start, $end - $start);
        foreach (['$noticeName', '$noticeEmail', '$noticeDedication', '$noticeComments', '$noticeDestination', '$noticeOrigin'] as $personal) {
            Assert::same(false, str_contains($technical, $personal));
        }
        Assert::stringContainsString('findByIdempotencyKey($db, $gestioShortKey)', $service);
    }

    public function testReservationUsesOriginalConfirmationAndSharedSmtpTransport(): void
    {
        $writer = $this->read('web/app/RegalCurs.php');
        $method = $this->reservationMethod($writer);
        Assert::stringContainsString('GIFT_SMTP_CREDENTIALS_UNAVAILABLE', $method);
        Assert::stringContainsString('$stmtSmtp->num_rows !== 1', $method);
        Assert::same(true, strpos($method, 'GIFT_SMTP_CREDENTIALS_UNAVAILABLE')
            < strpos($method, 'INSERT INTO regal'));
        Assert::same(false, str_contains($method, 'new Mail()'));
        Assert::stringContainsString('getTemplate_Inscripcions_EnviamentRegal(0, 0, true)', $method);
        Assert::stringContainsString("'[TEXT_MANERES_PAGAR]' => " . '$internalPayment', $method);
        Assert::stringContainsString("'[TEXT_ALERT_CONF_INSCR]' => ''", $method);
        Assert::stringContainsString('$internalSubject, $internalBody', $method);
    }

    public function testReservationCreationEvidenceAndInternalRenderFingerprintsCrossSignedBoundary(): void
    {
        $writer = $this->read('web/app/RegalCurs.php');
        $client = $this->read('web/app/inc/SifGiftReservationNotificationClient.php');
        $endpoint = $this->read('sif/public/api/gifts/reservation/notifications.php');
        $service = $this->read('sif/src/Service/GiftReservationNotificationService.php');
        Assert::stringContainsString('$reservationCreated,', $writer);
        Assert::stringContainsString("'reservation_created' => " . '$reservationCreated', $client);
        Assert::stringContainsString("'internal_content_hashes' => " . '$internalContentHashes', $client);
        Assert::stringContainsString('!is_bool($reservationCreated)', $endpoint);
        Assert::stringContainsString('!$hasOriginal && !$hasWebmaster && !$hasShort && !$reservationCreated', $service);
        Assert::stringContainsString('internal_content_sha256', $service);
        Assert::stringContainsString('$db->beginTransaction()', $service);
        Assert::stringContainsString('$db->rollBack()', $service);
        Assert::same(true, strpos($writer, '$missatgeCurtWebmaster =') < strpos($writer, '$reservationBundle ='));
        Assert::same($client, $this->read('sif/private/checkout-release/inc/SifGiftReservationNotificationClient.php'));
    }

    public function testGiftCutoverOrderMailOffersOnlySupportedCardPayment(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['web/app', 'sif/private/checkout-release'] as $prefix) {
            $paymentPath = $root . '/' . $prefix . '/templates/dades/pagaments/missatgeTextManeresPagar2.php';
            $giftPath = $root . '/' . $prefix . '/templates/dades/dadesNecesariesRegal.php';
            $renderPayment = static function (bool $cardOnly) use ($paymentPath): string {
                include $paymentPath;
                return $missatge;
            };
            $renderGift = static function (bool $cardOnly, int $percentatgeBD) use ($giftPath): string {
                include $giftPath;
                return $textPagament;
            };
            $card = $renderPayment(true);
            Assert::stringContainsString('Pagar amb targeta', $card);
            Assert::stringContainsString('[URL_PAGAMENT]', $card);
            Assert::same(false, str_contains($card, 'Transferència'));
            Assert::same(false, str_contains($card, 'IBAN'));
            Assert::same(false, str_contains($card, '[CODI]'));
            Assert::stringContainsString('Transferència', $renderPayment(false));
            Assert::stringContainsString('[PAY_ORIG]', $renderGift(true, 10));
            Assert::stringContainsString('Un cop confirmat el pagament', $renderGift(true, 0));
            Assert::stringContainsString('en un termini màxim d’un dia laborable', $renderGift(true, 0));
            Assert::same(false, str_contains($renderGift(true, 0), 'opcions següents'));
            Assert::stringContainsString('opcions següents', $renderGift(false, 0));
        }
        $writer = $this->read('web/app/RegalCurs.php');
        Assert::stringContainsString('getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar2($giftCutoverEnabled)', $writer);
        Assert::stringContainsString('getTemplate_Inscripcions_EnviamentRegal($codiCurs, $percentatgeBD, $giftCutoverEnabled)', $writer);
    }

    public function testGiftPreflightRequiresReservationNotificationBridge(): void
    {
        $source = $this->read('sif/scripts/preflight-redsys-gift.php');

        Assert::stringContainsString(
            'gift_reservation_notification_signed_path_matches_bridge',
            $source
        );
        Assert::stringContainsString(
            'gift_reservation_notification_endpoint_present',
            $source
        );
    }

    private function reservationMethod(string $source): string
    {
        $start = strpos($source, 'public function enviarInscripcioRegal(');
        $end = strpos($source, 'private function __mostrarClaseTamanyNomCurs', $start ?: 0);

        return ($start !== false && $end !== false)
            ? substr($source, $start, $end - $start)
            : '';
    }

    private function read(string $relativePath): string
    {
        $content = file_get_contents(dirname(__DIR__, 3) . '/' . $relativePath);
        if ($content === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $content;
    }
}
