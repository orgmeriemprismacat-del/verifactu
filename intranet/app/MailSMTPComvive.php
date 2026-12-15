<?php
/**
    * @class MailSMTP
    * @brief Conté tota la informació relacionada amb un MailSMTP
*/
class MailSMTPComvive {
    private $mailer; /**< PHPMailer 7.x */
    private $firma; /**< Text firma del missatge */
    private bool $sent = false;
    private bool $ready = false;
    private bool $attempted = false;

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
   public function __construct($username, $password, $nomFrom, $correuFrom, $nomReply, $correuReply, $nomTo, $correuTo, $subject, $missatge, $qui, $departament, bool $deferSend = false) {
      date_default_timezone_set('Europe/Madrid');

      $this->mailer = $this->createMailer();
      $this->mailer->CharSet = 'UTF-8';
      require_once __DIR__ . '/MailConfig.php';
      if (!MailConfig::configure($this->mailer, $username, $password, $correuFrom)) {
          return;
      }

      $depart = $qui."<br>".$departament."<br>
   	Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
   	972 21 75 65 - 678 12 36 87<br>";

      $urlPrisma = "<a style='text-decoration:none; font-size: 16px; color: #496baa!important' href='https://www.prisma.cat' target='_blank'>www.prisma.cat</a><br />";

      $xarxes = "<div style='padding-top: 6px; border-bottom: 1px solid #7a7a7b; padding-bottom: 6px; max-width: 352px'>
   		<a title='Instagram' name='Instagram' href='https://www.instagram.com/prisma.educacio/' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 30px;' src='https://www.prisma.cat/img/social/firma/instagram.png'>
   		</a><a title='YouTube' name='YouTube' href='https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 30px;' src='https://www.prisma.cat/img/social/firma/youtube.png'>
   		</a><a title='Facebook' name='Facebook' href='https://www.facebook.com/PrisMaFormacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 30px;' src='https://www.prisma.cat/img/social/firma/facebook.png'>
   		</a><a title='X' name='X' href='https://x.com/PrisMaFormacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 30px;' src='https://www.prisma.cat/img/social/firma/x.png'>
   		</a><a title='Tiktok' name='Tiktok' href='https://www.tiktok.com/@prisma.educacio' target='_blank' style='text-decoration: none!important;'>
   			<img border='0' style='height: 30px;' src='https://www.prisma.cat/img/social/firma/tiktok.png'>
   		</a>
   	</div>";

   	$priv = "<p style='font-size:10px' align=justify><br />Aquest missatge es dirigeix exclusivament al seu destinatari; si no &eacute;s aix&iacute;, et preguem que ens ho comuniquis i l’esborris. La informaci&oacute; tractada pot ser confidencial i no est&agrave; permesa la seva comunicaci&oacute;, reproducci&oacute; o distribuci&oacute;. De conformitat amb el que disposa la normativa vigent en protecció de dades (<em>RGPD</em> i <em>LOPD</em>), les teves dades personals estan incorporades als nostres fitxers amb la finalitat de dur a terme correctament les gestions acad&eacute;miques i administratives i mantenir el contacte amb tu per via correu electr&ograve;nic. En qualsevol moment pots exercir els teus drets d'acc&eacute;s, rectificaci&oacute;, cancel·laci&oacute; i oposici&oacute; escrivint a l'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa a atencio.usuari@formacio.prisma.cat. Consulta l’<a title=\"Avís legal\" name=\"Avís legal\" href=\"https://www.prisma.cat/avis-legal\" target=\"_blank\">Av&iacute;s legal</a> per a més informaci&oacute;.</p>";

      require_once __DIR__ . '/Text.php';
      $this->firma = new Text("<div style='font: 13px/ 1.5 Arial,Helvetica,sans-serif; '>");
      $this->firma->addLast($depart);
      $this->firma->addLast($urlPrisma);
      $this->firma->addLast($xarxes);
      $this->firma->addLast($priv);
      $this->firma->addLast('</div>');

      if (!$this->mailer->setFrom($correuFrom, $nomFrom)
          || !$this->mailer->addReplyTo($correuReply, $nomReply)
          || !$this->mailer->addAddress($correuTo, $nomTo)) {
          MailConfig::failure('capcaleres SMTP no valides');
          return;
      }
      $this->mailer->Subject = $subject;
      $missatges = $missatge.$this->firma->get();
      $this->mailer->msgHTML($missatges);
      $this->ready = true;
      if (!$deferSend) {
          $this->sendPrepared();
      }
   }

   /**
    * Map the shared, server-rendered envelope to the existing sender and
    * signature. The delivery owner supplies the final To/Reply-To (including
    * the existing DEV QA policy) and credentials from the current mail profile.
    * This method ONLY prepares; it does not claim or authorize a delivery.
    */
   public static function prepareEnvelope(array $message, array $auth): self {
       foreach (['from','from_name','recipient','recipient_name','reply_to',
                 'reply_to_name','subject','html','signature_name','signature_department'] as $field) {
           if (!is_string($message[$field] ?? null) || trim($message[$field]) === '') {
               throw new InvalidArgumentException('Incomplete mail envelope');
           }
           if ($field !== 'html' && preg_match('/[\\x00-\\x1f\\x7f]/', $message[$field])) {
               throw new InvalidArgumentException('Invalid mail envelope header');
           }
       }
       if (!is_string($auth[0] ?? null) || !is_string($auth[1] ?? null)
           || !is_string($auth[2] ?? null)
           || strcasecmp($auth[0], $message['from']) !== 0
           || $auth[2] !== $message['from_name']
           || str_contains($message['html'], '[URL_PAGAMENT_CONFIRMADA]')) {
           throw new InvalidArgumentException('Mail envelope not resolved');
       }
       foreach (['from','recipient','reply_to'] as $field) {
           if (!filter_var($message[$field], FILTER_VALIDATE_EMAIL)) {
               throw new InvalidArgumentException('Invalid mail envelope address');
           }
       }
       return new static($auth[0], $auth[1], $message['from_name'], $message['from'],
           $message['reply_to_name'], $message['reply_to'], $message['recipient_name'],
           $message['recipient'], $message['subject'], $message['html'],
           htmlspecialchars($message['signature_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
           htmlspecialchars($message['signature_department'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), true);
   }

   /**
    * The old constructor sends immediately unless deferSend is explicitly set.
    * A deferred envelope belongs to the existing owner of the confirmed
    * operation; construction does not send anything. This in-memory guard
    * is NOT a durable idempotency ledger and does not authorize retries.
    */
   public function sendPrepared(): bool {
       if (!$this->ready || $this->attempted) {
           return false;
       }
       $this->attempted = true;
       $this->sent = MailConfig::send($this->mailer);
       return $this->sent;
   }

   public function isPrepared(): bool {
       return $this->ready && !$this->attempted;
   }

   /** Same private, pinned PHPMailer loader; protected for offline tests. */
   protected function createMailer(): object {
       require_once __DIR__ . '/IntranetPhpMailerLoader.php';
       return new \PHPMailer\PHPMailer\PHPMailer();
   }

   /** SMTP acceptance only; false is NOT permission for automatic retry. */
   public function wasSent(): bool {
       return $this->sent;
   }
}
?>
