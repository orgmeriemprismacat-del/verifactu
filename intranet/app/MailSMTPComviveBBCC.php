<?php
/**
    * @class MailSMTP
    * @brief Conté tota la informació relacionada amb un MailSMTP
*/
class MailSMTPComviveBBCC {
    private $preparat = false;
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
      try { $this->mailer = IntranetPrivateDependencies::newMailer(); }
      catch (RuntimeException) { return; }
      $this->mailer->CharSet = 'UTF-8';
      require_once __DIR__ . '/MailConfig.php';
      require_once __DIR__ . '/Text.php';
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
         
      $this->firma = new Text("<div style='font: 13px/ 1.5 Arial,Helvetica,sans-serif; '>");
      $this->firma->addLast($depart);
      $this->firma->addLast($urlPrisma);
      $this->firma->addLast($xarxes);
      $this->firma->addLast($priv);
      $this->firma->addLast('</div>');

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
      $this->preparat = true;
   }

   /** Afegeix un destinatari en copia oculta abans de l'enviament. */
   public function addBCC($email, $name) {
      if (!$this->preparat || $this->enviat) return false;
      if (!$this->mailer->addBCC($email, $name)) {
         $this->preparat = false;
         return MailConfig::failure('BCC invalid o duplicat');
      }
      return true;
   }

   /** Retorna si el servidor SMTP ha acceptat el missatge. */
   public function send() {
      if ($this->enviat) return true;
      if (!$this->preparat) return false;
      $this->enviat = MailConfig::send($this->mailer);
      return $this->enviat;
   }

   public function isSent(): bool {
      return $this->enviat;
   }
}
?>
