<?php
declare(strict_types=1);

require_once __DIR__ . '/NewsletterConfirmationCapability.php';

/** Reviewed adaptation of original/web/mailing/subscripcio.php (c42655dd4). */
final class NewsletterConfirmation
{
    public static function confirm(NewsletterConfirmationCapability $capability, string $token): string
    {
        $email = null;
        $result = $capability->confirm($token, static function (string $subscriber) use (&$email): string {
            $email = $subscriber;
            // Invalid/replayed capabilities never load or instantiate DB classes.
            require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
            $connection = new ConnexioBBDDSTMT();
            $connected = false;
            $statementOpen = false;
            try {
                $connection->connectarBD();
                $connected = true;
                $statement = $connection->prepare('SELECT mail FROM mailing WHERE mail=?');
                $statementOpen = is_object($statement);
                if (!$statementOpen || !$statement->bind_param('s', $subscriber)
                    || !$statement->execute() || !$statement->store_result()) {
                    throw new RuntimeException('NEWSLETTER_LOOKUP_UNAVAILABLE');
                }
                $exists = $statement->num_rows > 0;
                $connection->closeStmt();
                $statementOpen = false;
                if ($exists) return 'EXISTING';

                $statement = $connection->prepare('INSERT INTO mailing (mail) VALUES (?)');
                $statementOpen = is_object($statement);
                if (!$statementOpen || !$statement->bind_param('s', $subscriber)) {
                    throw new NewsletterConfirmationWriteRejected('NEWSLETTER_INSERT_REJECTED');
                }
                if (!$statement->execute()) {
                    // A lost acknowledgement may hide an already committed
                    // MyISAM/auto-commit INSERT. Never reuse this capability.
                    throw new RuntimeException('NEWSLETTER_INSERT_OUTCOME_UNKNOWN');
                }
                if ($statement->affected_rows !== 1) {
                    throw new RuntimeException('NEWSLETTER_INSERT_OUTCOME_UNKNOWN');
                }
                return 'INSERTED';
            } finally {
                if ($statementOpen) {
                    try { $connection->closeStmt(); } catch (Throwable $ignored) {}
                }
                if ($connected) {
                    try { $connection->desconectarBD(); } catch (Throwable $ignored) {}
                }
            }
        });
        // The original sent BEFORE INSERT. Only a completed insertion and
        // consumed capability can now attempt either original notification.
        if ($result === 'INSERTED') {
            try { self::notify((string) $email); }
            catch (Throwable $error) { error_log('NEWSLETTER_CONFIRMATION_NOTIFICATION_UNAVAILABLE'); }
        }
        return $result;
    }

    private static function notify(string $email): void
    {
        require_once PrismaWebLayout::path('Mail.php');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Confirmation identity differs from the existing REQUEST identity.
        $identity = 'atencio.usuari@formacio.prisma.cat';
        $internal = new Mail();
        $internal->addSubject('Afegir nou subscriptor');
        $internal->addHeaders("Atenció a l'usuari", $identity, $email);
        $internal->addTo($identity);
        $internal->addMissatge('<p>Subscripció enregistrada: ' . $safeEmail . '</p>');
        $subscriber = new Mail();
        $subscriber->addSubject('Confirmació subscripció butlletí PrisMa');
        $subscriber->addHeaders("Atenció a l'usuari", $identity, $identity);
        $subscriber->addTo($email);
        $subscriber->addMissatge('<p>Hola,</p><p>Hem afegit l’adreça <strong>' . $safeEmail
            . '</strong> a la llista de distribució del nostre butlletí electrònic.</p>'
            . '<p>Si vols deixar de rebre el butlletí, pots donar-te de baixa escrivint a '
            . '<a href="mailto:' . $identity . '">' . $identity . '</a>.</p><p>Equip PrisMa</p>');
        foreach ([$internal, $subscriber] as $notification) {
            try { $notification->sendMessage(); }
            catch (Throwable $error) { error_log('NEWSLETTER_CONFIRMATION_NOTIFICATION_UNAVAILABLE'); }
        }
    }
}
