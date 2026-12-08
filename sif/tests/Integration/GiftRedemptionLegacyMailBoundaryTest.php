<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GiftRedemptionLegacyMailBoundaryTest
{
    public function testLegacyWriterCannotSendSmtpBeforeRedeemAndClaim(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/enviarInscripcioBescanvia.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read legacy gift enrollment writer');
        }

        $redeem = strpos($source, 'redeemCommittedEnrollment');
        $closure = strpos($source, '$sendGovernedGiftMail = static function');
        $claim = $closure === false ? false : strpos($source, 'claimNotificationBundle', $closure);
        $factory = $closure === false ? false : strpos($source, '$mailer = $factory();', $closure);
        $complete = $closure === false ? false : strpos($source, 'completeNotificationBundle', $closure);
        $firstMail = strpos($source, 'new MailSMTPComvive');

        if ($redeem === false || $closure === false || $claim === false
            || $factory === false || $complete === false || $firstMail === false
        ) {
            Assert::fail('UC-018 mail governance calls are incomplete');
        }

        Assert::same(true, $redeem < $closure);
        Assert::same(true, $claim < $factory);
        Assert::same(true, $factory < $complete);
        Assert::same(true, $redeem < $firstMail);
        Assert::same(6, substr_count($source, 'new MailSMTPComvive'));
        Assert::same(true, str_contains($source, '$giftMailIssues'));
        Assert::same(true, str_contains($source, ':AMBIGUOUS_SENDING'));
    }

    public function testCurrentWritersUseAuthoritativeEditionAndGuardReplayMailFields(): void
    {
        $root = dirname(__DIR__, 3);
        foreach ([
            '/web/public/ajax/enviarInscripcioBescanvia.php',
            '/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php',
        ] as $path) {
            $source = file_get_contents($root . $path);
            Assert::same(true, is_string($source));
            Assert::same(false, str_contains($source, '$_POST[\'titolCurs\']'));
            Assert::same(true, str_contains($source, 'SELECT DISTINCT DATAI, DATAF, HORES, DATA_RESOL, NOM_CURS FROM curs'));
            Assert::same(true, str_contains($source, "['Yes', 'No', 'Registred']"));
            Assert::same(true, str_contains($source, '$escapeMail($nomCognoms)'));
            Assert::same(true, str_contains($source, '$escapeMail($comentaris)'));
            Assert::same(true, str_contains($source, '$storedAny, $storedMes'));
            Assert::same(true, str_contains($source, '$storedMailing'));
            $replay = strpos($source, 'Les dades del reintent');
            $redeem = strpos($source, 'redeemCommittedEnrollment');
            Assert::same(true, $replay !== false && $redeem !== false && $replay < $redeem);
            Assert::same(true, str_contains($source, '$dataInsc = $storedDate'));
            Assert::same(true, str_contains($source, 'CLAIM_REQUIRES_REVIEW'));
            Assert::same(6, substr_count($source, 'new MailSMTPComvive'));
        }
    }

    public function testRecoveredEnrollmentMailUsesLockedFieldsAndNeutralAcademicText(): void
    {
        $root = dirname(__DIR__, 3);
        foreach ([
            '/web/public/ajax/enviarInscripcioBescanvia.php',
            '/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php',
        ] as $path) {
            $source = file_get_contents($root . $path);
            Assert::same(true, is_string($source));
            $guard = strpos($source, 'Les dades del reintent');
            $storedEmail = strpos($source, '$email = (string) $storedEmail;');
            $redeem = strpos($source, 'redeemCommittedEnrollment');
            $render = strpos($source, '$missatge = "<p>Benvolgut/da');
            $firstSend = strpos($source, 'new MailSMTPComvive');
            Assert::same(true, $guard !== false && $storedEmail !== false && $redeem !== false
                && $render !== false && $firstSend !== false
                && $guard < $storedEmail && $storedEmail < $redeem && $redeem < $render
                && $render < $firstSend);
            Assert::same(true, str_contains($source, '$isRecoveredEnrollment = true;'));
            Assert::same(true, str_contains($source, '$nom = (string) $storedNom;'));
            Assert::same(true, str_contains($source, '$titulacions = (string) $storedTitulacio;'));
            Assert::same(true, str_contains($source, '$comentaris = (string) $storedComentaris;'));
            Assert::same(true, str_contains($source, 'Si encara no disposes de les dades'));
            Assert::same(true, str_contains($source, 'Referència de matrícula:'));
            Assert::same(false, str_contains($source, '<strong>Codi regal:</strong>'));
            $subject = strpos($source, '$subjectMailInsc =');
            $ack = strpos($source, 'GIFT_REDEMPTION_ACK_UNCERTAIN');
            Assert::same(true, $subject !== false && $ack !== false && $ack < $subject);
            $line = substr($source, $subject, strpos($source, "\n", $subject) - $subject);
            Assert::same(false, str_contains($line, '(int) $idInserit'));
            Assert::same(true, str_contains($line, '$documentacio'));
            Assert::same(false, str_contains($line, '$codiRegal'));
            $subjectDate = strpos($source, '$subject2 =', $ack);
            Assert::same(true, $subjectDate !== false && $subjectDate < $firstSend);
            Assert::same(false, str_contains($source, '2020-2021'));
            Assert::same(6, substr_count($source, 'new MailSMTPComvive'));
        }
    }

    public function testCurrentGiftRedemptionWritersHaveSameSmtpContractAndMirror(): void
    {
        $root = dirname(__DIR__, 3);
        $web = file_get_contents($root . '/web/public/ajax/enviarInscripcioBescanvia.php');
        $pay = file_get_contents($root . '/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php');
        Assert::same(true, is_string($web) && is_string($pay));
        Assert::same($web, $pay);
        Assert::same(true, str_contains($web, "'autentificacioInscripcioCopiaInscripcionsFormacio'"));
        Assert::same(false, str_contains($web, "'autentificacioInscripcioCopiaInscripcions'"));
        Assert::same(false, str_contains($web, '->num_rows()'));
        Assert::same(true, str_contains($web, '->free_result()'));
    }

    public function testConfirmedRedemptionKeepsAckWhenMailBundleFails(): void
    {
        $root = dirname(__DIR__, 3);
        $api = file_get_contents($root . '/sif/public/api/gifts/redemption/redeem.php');
        $web = file_get_contents($root . '/web/public/ajax/enviarInscripcioBescanvia.php');
        $pay = file_get_contents($root . '/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php');
        Assert::same(true, is_string($api) && is_string($web) && is_string($pay));
        Assert::same($web, $pay);
        $guard = strpos($api, 'Gift redemption acknowledgement uncertain');
        $enqueue = strpos($api, '))->enqueueAtomically(');
        $catch = strpos($api, 'catch (\Throwable $mailFailure)');
        $success = strpos($api, "'notification_bundle' => " . '$notificationBundle');
        Assert::same(true, $guard !== false && $enqueue !== false && $catch !== false
            && $success !== false && $guard < $enqueue && $enqueue < $catch && $catch < $success);
        Assert::same(true, str_contains($api, "'status' => 'REVIEW_REQUIRED'"));
        Assert::same(true, str_contains($api, "'notifications' => []"));
        Assert::same(true, str_contains($api, '$db->inTransaction() || $legacyDb->inTransaction()'));
        $ack = strpos($web, 'GIFT_REDEMPTION_ACK_UNCERTAIN');
        $token = strpos($web, 'GiftRedemptionConfirmationToken::issue(');
        $bundle = strpos($web, 'catch (Throwable $bundleFailure)');
        $claim = strpos($web, 'claimNotificationBundle(');
        $postCommit = strpos($web, 'catch (Throwable $postCommitFailure)');
        $response = strpos($web, 'echo $hashIdInserit;');
        Assert::same(true, $ack !== false && $token !== false && $bundle !== false && $claim !== false
            && $postCommit !== false && $response !== false
            && $ack < $token && $token < $bundle && $bundle < $claim && $claim < $postCommit && $postCommit < $response);
        Assert::same(true, str_contains($web, 'isset($giftMailNotifications[$messageCode])'));
        Assert::same(true, str_contains($web, 'in_array($uuidNotification, $giftMailNotifications, true)'));
        Assert::same(true, str_contains($web, 'in_array($messageCode, $expectedCodes, true)'));
        Assert::same(true, str_contains($web, 'BUNDLE_REQUIRES_REVIEW'));
        Assert::same(6, substr_count($web, 'new MailSMTPComvive'));
        Assert::same(1, substr_count($web, 'echo $hashIdInserit;'));
        Assert::same(1, substr_count($web, 'GiftRedemptionConfirmationToken::issue('));
        Assert::same(true, str_contains($api, 'GiftRedemptionNotificationBundleService::recordPreparationFailure('));
        Assert::same(true, str_contains($web, 'CLAIM_IDENTITY_REVIEW'));
        Assert::same(true, str_contains($web, 'Gift notification completion acknowledgement uncertain'));
        $credentials = strpos($web, '$loadMailCredentials = static function');
        $student = strpos($web, "'GIFT_REDEEM_STUDENT_CONFIRMATION',", $credentials);
        $mailing = strpos($web, 'Gift mailing lookup failed');
        $postal = strpos($web, 'Gift postal lookup failed');
        Assert::same(true, $credentials !== false && $student !== false
            && $mailing !== false && $postal !== false
            && $ack < $credentials && $credentials < $student && $student < $mailing && $mailing < $postal);
        Assert::same(true, str_contains($web, 'PRIMARY_SMTP_CONFIGURATION_REVIEW'));
        Assert::same(true, str_contains($web, 'STANDARD_SMTP_CONFIGURATION_REVIEW'));
        Assert::same(true, str_contains($web, 'if (!$transportReady)'));
    }

    public function testNotificationApiIsPostHmacAndHasNoAutomaticRetryAction(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents(
            $root . '/public/api/gifts/redemption/notifications.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read gift notification API');
        }

        Assert::same(true, str_contains($source, "!== 'POST'"));
        Assert::same(true, str_contains($source, 'InternalApiAuthenticator'));
        Assert::same(true, str_contains($source, "action === 'claim'"));
        Assert::same(true, str_contains($source, "action === 'complete'"));
        Assert::same(true, str_contains($source, 'assertGiftNotificationScope'));
        Assert::same(true, str_contains($source, "'GIFT_REDEEM_'"));
        Assert::same(false, str_contains($source, "action === 'retry'"));
        Assert::same(false, str_contains($source, '$_GET'));
    }

    public function testWebClientSignsRedeemClaimAndCompletionThroughSameCanonicalPath(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/inc/SifGiftRedemptionClient.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read gift redemption client');
        }

        Assert::same(
            true,
            str_contains(
                $source,
                'SIF_INTERNAL_GIFT_REDEMPTION_NOTIFICATION_SIGNED_PATH'
            )
        );
        Assert::same(true, str_contains($source, 'claimNotificationBundle'));
        Assert::same(true, str_contains($source, 'completeNotificationBundle'));
        Assert::same(3, substr_count($source, '$this->postSigned('));
        Assert::same(
            true,
            str_contains($source, "hash('sha256', " . '$body' . ")")
        );
        Assert::same(false, str_contains($source, '?gift_code='));
    }
}
