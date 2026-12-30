<?php
require_once __DIR__ . '/PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/PaymentMailAltBody.php');

/**
    * @class MailSMTP
    * @brief Conté tota la informació relacionada amb un MailSMTP
*/
class MailSMTPComvive {
    private $mailer; /**< Text PHPMailerAutoload*/
    private $firma; /**< Text firma del missatge */
    private $enviat = false; /**< bool resultat retornat per PHPMailer::send() */
    private $motiuError = 'SMTP_UNCONFIRMED'; /**< categoria segura, mai el text SMTP */
    private $devMocked = false; /**< DEV: cap SMTP real ni destinatari */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/
   /*
   * @brief Constructor de la classe.
   * @return Es crea un mailstmp.
             Afegeix l'autentificació del smtp.
             Afegeix el header on el from del missatge es $nomFrom i el $correuFrom i com a reply $correuReply
             Afegeix el subjecte $subject en el teu correu
             Afegeix el to $nomto en el teu correu
             Afegeix el missatge  del correu
   */
   public function __construct($username, $password, $nomFrom, $correuFrom, $nomReply, $correuReply, $nomTo, $correuTo, $subject, $missatge) {
      date_default_timezone_set('Europe/Madrid');
      // Development is isolated from PrisMa's real SMTP transport by default.
      // Mock mode intentionally does not deliver; sink mode uses loopback only.
      $devMode = '';
      $devRecipient = '';
      if (strtolower(trim((string) getenv('SIF_ENV'))) === 'development') {
         $devMode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
         if ($devMode === 'mock') {
            $this->devMocked = true;
            return;
         }
         if ($devMode === 'redirect') {
            $devRecipient = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
            if ($devRecipient === '' || filter_var($devRecipient, FILTER_VALIDATE_EMAIL) === false
                || strpbrk($devRecipient, "\r\n") !== false) {
                throw new RuntimeException('WEB_DEV_SMTP_TEST_RECIPIENT_REQUIRED');
            }
         } elseif ($devMode !== 'sink') {
            throw new RuntimeException('WEB_DEV_SMTP_MODE_MUST_BE_MOCK_SINK_OR_REDIRECT');
         }
      }


      require_once PrismaWebLayout::path('PHPMailerAutoload.php');
      $this->mailer = new PHPMailer(true); // retain the actual auth/TLS failure before PHPMailer closes the SMTP session
      $this->mailer->CharSet = 'UTF-8';
      $this->mailer->isSMTP();
      $this->mailer->SMTPDebug = 0;
      $this->mailer->Debugoutput = 'html';
      $this->mailer->Host = 'prisma.cat';
      $this->mailer->Port = '587';
      $this->mailer->SMTPSecure = 'tls';
      $this->mailer->SMTPAuth = true;
      if ($devMode === 'sink') {
         // Mailpit/MailHog on the same DEV host, never a remote recipient.
         $this->mailer->Host = '127.0.0.1';
         $this->mailer->Port = 1025;
         $this->mailer->SMTPSecure = '';
         $this->mailer->SMTPAuth = false;
      }


      $depart = ("Departament de Formaci&oacute;<br>
   	Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
   	972 21 75 65 - 678 12 36 87<br>
      <a style='text-decoration:none; font-size: 16px; color: #496baa!important' href='" . PrismaPayUrls::webBase() . "' target='_blank'>www.prisma.cat</a><br />");
      $xarxes = ("<div style='padding-top: 6px; border-bottom: 1px solid #7a7a7b; padding-bottom: 6px; max-width: 352px'>
   		<a title='Instagram' name='Instagram' href='https://www.instagram.com/prisma.educacio/' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 28px;' src='" . PrismaPayUrls::webBase() . "/img/social/firma/instagram.png'>
   		</a><a title='YouTube' name='YouTube' href='https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 28px;' src='" . PrismaPayUrls::webBase() . "/img/social/firma/youtube.png'>
   		</a><a title='Facebook' name='Facebook' href='https://www.facebook.com/PrisMaFormacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 28px;' src='" . PrismaPayUrls::webBase() . "/img/social/firma/facebook.png'>
   		</a><a title='X' name='X' href='https://x.com/PrisMaFormacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 28px;' src='" . PrismaPayUrls::webBase() . "/img/social/firma/x.png'>
   		</a><a title='Tiktok' name='Tiktok' href='https://www.tiktok.com/@prisma.educacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 28px;' src='" . PrismaPayUrls::webBase() . "/img/social/firma/tiktok.png'>
   		</a>
   	</div>");
   	$priv = ("<p style='font-size:10px' align=justify><br />Aquest missatge es dirigeix exclusivament al seu destinatari; si no &eacute;s aix&iacute;, et preguem que ens ho comuniquis i l’esborris. La informaci&oacute; tractada pot ser confidencial i no est&agrave; permesa la seva comunicaci&oacute;, reproducci&oacute; o distribuci&oacute;. De conformitat amb el que disposa la normativa vigent en protecció de dades (<em>RGPD</em> i <em>LOPD</em>), les teves dades personals estan incorporades als nostres fitxers amb la finalitat de dur a terme correctament les gestions acad&eacute;miques i administratives i mantenir el contacte amb tu per via correu electr&ograve;nic. En qualsevol moment pots exercir els teus drets d'acc&eacute;s, rectificaci&oacute;, cancel·laci&oacute; i oposici&oacute; escrivint a l'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa  a atencio.usuari@formacio.prisma.cat. Consulta l’<a title=\"Avís legal\" name=\"Avís legal\" href=\"" . PrismaPayUrls::webBase() . "/avis-legal\" target=\"_blank\">Av&iacute;s legal</a> per a més informaci&oacute;.</p>");

      $firma = "<div style='font: 13px/ 1.5  Arial,Helvetica,sans-serif; '>
         ".$depart."
         ".$xarxes."
         ".$priv."
      </div>";

      $this->firma = new Text($firma);

      $this->mailer->Username = trim((string) $username);
   	$this->mailer->Password = $password;
      try {
         $this->mailer->setFrom($correuFrom, $nomFrom);
         // DEV redirect preserves the visible From and the configured credentials.
         // PHPMailer defaults MAIL FROM to the visible alias; use the authenticated
         // mailbox as the envelope reverse-path where it is an actual email address.
         // No alternative account, transport or unapproved header alias is tried.
         if ($devMode === 'redirect'
             && filter_var($this->mailer->Username, FILTER_VALIDATE_EMAIL) !== false) {
            $this->mailer->Sender = $this->mailer->Username;
         }
         if ($devMode === 'redirect') {
            // The original recipient never becomes an SMTP RCPT TO in DEV.
            // Reply-To must not target the original learner either.
            $this->mailer->addReplyTo($devRecipient, 'Proves PrisMa');
            $this->mailer->addAddress($devRecipient, 'Proves PrisMa');
            $this->mailer->Subject = '[DEV · ' . $subject . ']';
            $destinacioOriginal = htmlspecialchars((string) $correuTo, ENT_QUOTES, 'UTF-8');
            $missatges = '<p><strong>Prova DEV · destinatari original previst:</strong> '
               . $destinacioOriginal . '</p>' . $missatge . $this->firma->obtenirText();
         } else {
            $this->mailer->addReplyTo($correuReply, $nomReply);
            $this->mailer->addAddress($correuTo, $nomTo);
            $this->mailer->Subject = $subject;
            $missatges = $missatge.$this->firma->obtenirText();
         }
         $this->mailer->msgHTML($missatges);
         $this->mailer->AltBody = PaymentMailAltBody::withCardLink(
            (string) $this->mailer->AltBody, $missatges
         );
         $this->enviat = $this->mailer->send() === true;
         if (!$this->enviat) {
            $this->motiuError = self::classifySmtpFailure((string) $this->mailer->ErrorInfo);
         }
      } catch (phpmailerException $error) {
         // Keep the historical false return contract, not the raw SMTP exception.
         // PHPMailer error text can contain addresses, server replies and message data.
         $this->enviat = false;
         $this->motiuError = self::classifySmtpFailure($error->getMessage());
      }
      if (!$this->enviat) {
         error_log('WEB_ENROLLMENT_SMTP_FAILED reason=' . $this->motiuError
            . ' build=WEB-SMTP-20261230-01');
      }
   }

   /**
   * @brief Indica si PHPMailer ha acceptat l'enviament.
   * @return true si send() ha retornat true; false altrament.
   */
   public function enviat() {
      return $this->enviat;
   }

   /**
   * Fixed classification for failure diagnostics. Never emit raw SMTP replies.
   */
   public static function classifySmtpFailure(string $error): string {
      $prefixes = [
         'SMTP Error: Could not authenticate.' => 'SMTP_AUTH_REFUSED',
         'The following From address failed:' => 'SMTP_ENVELOPE_SENDER_REFUSED',
         'SMTP Error: The following recipients failed:' => 'SMTP_RECIPIENT_REFUSED',
         'SMTP Error: data not accepted.' => 'SMTP_DATA_UNCONFIRMED',
         'SMTP Error: Could not connect to SMTP host.' => 'SMTP_CONNECT_OR_TLS_FAILED',
         'SMTP connect() failed.' => 'SMTP_CONNECT_OR_TLS_FAILED',
         'Invalid address:' => 'SMTP_ADDRESS_INVALID',
         'You must provide at least one recipient email address.' => 'SMTP_ADDRESS_INVALID',
         'Invalid header name or value' => 'SMTP_MESSAGE_INVALID',
         'Message body empty' => 'SMTP_MESSAGE_INVALID',
      ];
      foreach ($prefixes as $prefix => $reason) {
         if (str_starts_with($error, $prefix)) return $reason;
      }
      return 'SMTP_UNCONFIRMED';
   }

   /**
   * Authenticated operator-only DEV probe: same transport/profile as the writer.
   * Does not call send(), DATA, or use a real learner/secretary recipient.
   * The original and corrected envelope can be compared without delivering mail.
   */
   public static function probeDevTransport(string $username, string $password, string $visibleFrom): array {
      $qa = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
      if (strtolower(trim((string) getenv('SIF_ENV'))) !== 'development'
          || strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) !== 'redirect'
          || filter_var($qa, FILTER_VALIDATE_EMAIL) === false
          || strpbrk($qa, "\r\n") !== false) {
         throw new RuntimeException('WEB_DEV_SMTP_PROBE_REFUSED');
      }
      require_once PrismaWebLayout::path('PHPMailerAutoload.php');
      $mailer = new PHPMailer(true);
      $mailer->isSMTP();
      $mailer->Host = 'prisma.cat';
      $mailer->Port = '587';
      $mailer->SMTPSecure = 'tls';
      $mailer->SMTPAuth = true;
      $mailer->SMTPDebug = 0;
      $mailer->Timeout = 12;
      $mailer->Username = trim($username);
      $mailer->Password = $password;
      $result = ['auth' => 'NOT_CHECKED', 'legacy_envelope' => 'NOT_CHECKED',
         'authenticated_envelope' => 'NOT_CHECKED', 'qa_recipient' => 'NOT_CHECKED'];
      try {
         if (!$mailer->smtpConnect()) {
            $result['auth'] = 'SMTP_CONNECT_OR_TLS_FAILED';
            return $result;
         }
         $result['auth'] = 'ACCEPTED';
         $smtp = $mailer->getSMTPInstance();
         $result['legacy_envelope'] = $smtp->mail($visibleFrom) ? 'ACCEPTED' : 'REFUSED';
         if (!$smtp->reset()) return $result;
         $envelope = filter_var($mailer->Username, FILTER_VALIDATE_EMAIL) !== false
            ? $mailer->Username : $visibleFrom;
         $result['authenticated_envelope'] = $smtp->mail($envelope) ? 'ACCEPTED' : 'REFUSED';
         if ($result['authenticated_envelope'] === 'ACCEPTED') {
            $result['qa_recipient'] = $smtp->recipient($qa) ? 'ACCEPTED' : 'REFUSED';
         }
         $smtp->reset();
      } catch (phpmailerException $error) {
         if ($result['auth'] === 'NOT_CHECKED') {
            $result['auth'] = self::classifySmtpFailure($error->getMessage());
         }
      } finally {
         $mailer->smtpClose();
      }
      return $result;
   }

   public function obtenirMotiuError(): string {
      return $this->motiuError;
   }

   /** Retorna l'ErrorInfo de PHPMailer per als consumidors històrics. */
   public function obtenirError() {
      return $this->devMocked ? 'DEV_SMTP_MOCK_NOT_SENT' : $this->mailer->ErrorInfo;
   }
}
?>
