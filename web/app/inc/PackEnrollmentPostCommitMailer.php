<?php

declare(strict_types=1);

/**
 * UC-015 enrollment notices must never be transmitted until the N-inscription
 * transaction has committed. The sender is injected for no-network tests.
 * This is not a durable outbox and does not retry automatically after failure.
 */
final class PackEnrollmentPostCommitMailer
{
    /**
     * @param list<list<string>> $messages PHPMailer constructor arguments, in existing order.
     * @param callable(list<string>):object $sender Sends and returns a MailSMTPComvive-like object.
     * @return array{attempted:int,accepted:int,mocked:int,failed:int}
     */
    public static function deliver(
        bool $committed,
        array $messages,
        callable $sender,
        bool $isDevMock = false
    ): array {
        if (!$committed) {
            throw new RuntimeException('PACK_MAIL_BEFORE_COMMIT_DENIED');
        }
        if (!array_is_list($messages) || $messages === [] || count($messages) > 10) {
            throw new RuntimeException('PACK_MAIL_BATCH_INVALID');
        }
        // Validate the complete batch before sending even the first message.
        foreach ($messages as $fields) {
            if (!is_array($fields) || !array_is_list($fields) || count($fields) !== 10) {
                throw new RuntimeException('PACK_MAIL_MESSAGE_INVALID');
            }
            foreach ($fields as $field) {
                if (!is_string($field)) {
                    throw new RuntimeException('PACK_MAIL_MESSAGE_INVALID');
                }
            }
        }

        $result = ['attempted' => 0, 'accepted' => 0, 'mocked' => 0, 'failed' => 0];
        foreach ($messages as $fields) {
            ++$result['attempted'];
            try {
                $mail = $sender($fields);
                if (!is_object($mail) || !method_exists($mail, 'enviat')) {
                    ++$result['failed'];
                    continue;
                }
                if ($mail->enviat() === true) {
                    ++$result['accepted'];
                } elseif ($isDevMock) {
                    ++$result['mocked'];
                } else {
                    ++$result['failed'];
                }
            } catch (Throwable) {
                // Main enrollment commit is immutable; review, do not roll it back.
                ++$result['failed'];
            }
        }
        return $result;
    }
}
