<?php
declare(strict_types=1);
// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.
class MailSMTPComvive
{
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
