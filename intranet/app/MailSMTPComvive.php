<?php
/**
    * @class MailSMTP
    * @brief Conté tota la informació relacionada amb un MailSMTP
*/
class MailSMTPComvive {
    private $enviat = false;
    private $mailer; /**< Text PHPMailerAutoload*/
    private $firma; /**< Text firma del missatge */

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
   public function __construct($username, $password, $nomFrom, $correuFrom, $nomReply, $correuReply, $nomTo, $correuTo, $subject, $missatge, $qui, $departament) {
      date_default_timezone_set('Europe/Madrid');

      require_once __DIR__ . '/IntranetPrivateDependencies.php';
      require_once __DIR__ . '/MailConfig.php';
      try { $this->mailer = IntranetPrivateDependencies::newMailer(); }
      catch (RuntimeException) { return; }
      $this->mailer->CharSet = 'UTF-8';
      if (!MailConfig::configure($this->mailer, $username, $password, $correuFrom)) {
         return;
      }

      require_once __DIR__.'/Text.php';
      $this->firma=self::signatura($qui,$departament);

      if (!$this->mailer->setFrom($correuFrom, $nomFrom) ||
          !$this->mailer->addAddress($correuTo, $nomTo)) {
         MailConfig::failure('From o destinatari invalid');
         return;
      }
      if (trim((string)$correuReply) !== '' && !$this->mailer->addReplyTo($correuReply, $nomReply)) {
         MailConfig::failure('Reply-To invalid');
         return;
      }
      $this->mailer->Subject = $subject;
      $missatges = $missatge.$this->firma->get();
      $this->mailer->msgHTML($missatges);
      $this->enviat = MailConfig::send($this->mailer);
   }

   /**
    * Indica si el servidor SMTP ha acceptat el correu.
    * No garanteix el lliurament final al destinatari.
    */
   public function isSent(): bool {
       return $this->enviat;
   }

   /** Prepare the existing signed HTML envelope without constructing PHPMailer,
    * opening a connection, accessing credentials or sending a message. */
   public static function prepareEnvelope(array $message): array {
      require_once __DIR__.'/Text.php';
      foreach (['recipient','from','reply_to'] as $field) {
         if (!is_string($message[$field]??null) || !filter_var($message[$field],FILTER_VALIDATE_EMAIL))
            throw new InvalidArgumentException('CUR010_MAIL_ADDRESS_REVIEW');
      }
      foreach (['recipient_name','from_name','reply_to_name','subject','signature_name','signature_department'] as $field) {
         if (!is_string($message[$field]??null) || trim($message[$field])==='' ||
             preg_match('/[\x00-\x1f\x7f]/',$message[$field]))
            throw new InvalidArgumentException('CUR010_MAIL_HEADER_REVIEW');
      }
      if (!is_string($message['html']??null) || trim($message['html'])==='' ||
          str_contains($message['html'],'[URL_PAGAMENT_CONFIRMADA]'))
         throw new InvalidArgumentException('CUR010_MAIL_BODY_REVIEW');
      $name=htmlspecialchars($message['signature_name'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
      $department=htmlspecialchars($message['signature_department'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
      $message['html'].=self::signatura($name,$department)->get();
      return $message;
   }

   /** QA-only envelope routing. The original signed HTML stays unchanged;
    * no real recipient or Reply-To survives the transport boundary. */
   public static function qaEnvelope(array $message, string $qa): array {
      if (!filter_var($qa,FILTER_VALIDATE_EMAIL)
          || !is_string($message['recipient']??null)
          || !filter_var($message['recipient'],FILTER_VALIDATE_EMAIL)
          || strcasecmp(trim($message['recipient']),$qa)===0
          || !is_string($message['subject']??null) || trim($message['subject'])===''
          || preg_match('/[\x00-\x1f\x7f]/',$message['subject'])
          || !is_string($message['html']??null) || trim($message['html'])===''
          || str_contains($message['html'],'[URL_PAGAMENT_CONFIRMADA]'))
         throw new InvalidArgumentException('CUR010_MAIL_QA_REVIEW');
      return ['recipient'=>$qa, 'recipient_name'=>'QA PrisMa',
         'reply_to'=>$qa, 'reply_to_name'=>'QA PrisMa',
         'subject'=>'[DEV QA CUR010] '.$message['subject'], 'html'=>$message['html']];
   }

   /**
    * Explicitly composed DEV transport. Reuses candidate shared MailConfig
    * without changing the historical constructor or enabling Workspace.
    * Never call with natural recipients, never retry uncertain SMTP.
    */
   public static function sendQaEnvelope(array $message, object $intranet): string {
      $send=self::prepareQaTransport($message,$intranet);
      return $send===null?'not_sent':$send();
   }

   /** Finish all local validation/configuration before reserving an outbox
    * attempt. Constructing the mailer does not connect to SMTP. Only the
    * returned closure may send, after the caller has claimed the intent. */
   public static function prepareQaTransport(array $message, object $intranet): ?Closure {
      if (getenv('SIF_ENV')!=='development' || getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1')
         return null;
      require_once __DIR__.'/MailConfig.php';
      $qa=MailConfig::tpvIncidentQaRecipient();
      if ($qa===null || !filter_var($qa,FILTER_VALIDATE_EMAIL)) return null;
      $envelope=self::qaEnvelope($message,$qa);
      $auth=$intranet->getAuthSMTP_Secretaria();
      if (!is_array($auth) || !is_string($auth[0]??null) || !is_string($auth[1]??null)
          || !is_string($auth[2]??null) || !filter_var($auth[0],FILTER_VALIDATE_EMAIL)
          || strcasecmp($auth[0],(string)($message['from']??''))!==0
          || $auth[2]!==($message['from_name']??null)) return null;
      require_once __DIR__ . '/IntranetPrivateDependencies.php';
      try { $mailer=IntranetPrivateDependencies::newMailer(); }
      catch (RuntimeException) { return null; }
      $mailer->CharSet='UTF-8';
      if (!MailConfig::configureCur010Qa($mailer,$auth[0],$auth[1],$qa)) return null;
      if (!$mailer->setFrom($auth[0],$auth[2])
          || !$mailer->addReplyTo($envelope['reply_to'],$envelope['reply_to_name'])
          || !$mailer->addAddress($envelope['recipient'],$envelope['recipient_name']))
         return null;
      $mailer->Subject=$envelope['subject'];
      $mailer->msgHTML($envelope['html']);
      if (!MailConfig::validateCur010Qa($mailer,$qa)) return null;
      return static function()use($mailer,$qa):string {
         if (MailConfig::tpvIncidentQaRecipient()!==$qa) return 'not_sent';
         $result=MailConfig::sendCur010Qa($mailer,$qa);
         return $result==='sent'?'qa':($result==='blocked'?'not_sent':'review');
      };
   }

   // Shared by delivery and preview. Never construct a mailer to preview.
   public static function signatura($qui, $departament): Text {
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

      $firma = new Text("<div style='font: 13px/ 1.5 Arial,Helvetica,sans-serif; '>");
      $firma->addLast($depart);
      $firma->addLast($urlPrisma);
      $firma->addLast($xarxes);
      $firma->addLast($priv);
      $firma->addLast('</div>');

      return $firma;
   }
}
?>
