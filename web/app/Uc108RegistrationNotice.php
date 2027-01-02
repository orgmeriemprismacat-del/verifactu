<?php
declare(strict_types=1);

require_once __DIR__ . '/PrismaWebLayout.php';
require_once PrismaWebLayout::path('Uc108Registration.php');

/** Original operational recipients; called only AFTER an acknowledged insert.
 * Newsletter REQUEST remains separate from the academic operation and cannot
 * silently re-activate a previously removed subscriber. No SMTP inside DB lock.
 */
final class Uc108RegistrationNotice
{
    private static function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

    public static function send(object $db, array $c, array $result): void
    {
        require_once PrismaWebLayout::path('MailConfig.php');
        require_once PrismaWebLayout::path('Text.php');
        require_once PrismaWebLayout::path('MailSMTPComvive.php');
        require_once PrismaWebLayout::path('inc/NewsletterConfirmationCapability.php');
        require_once PrismaWebLayout::path('inc/NewsletterSubmissionRequest.php');

        $id = (int)$result['id'];
        $newsletter = '';
        try {
            // Fixed original mailing=1 means request, not proof of mailbox
            // ownership. Preserve the current single consent master (mailing).
            $existing = Uc108Registration::select($db, 'SELECT 1 FROM mailing WHERE MAIL=? LIMIT 1', 's', [$c['email']], 1);
            if ($existing === []) {
                if (!NewsletterSubmissionRequest::dependencyStatus()['available']) throw new RuntimeException('UC108_NEWSLETTER_DEPENDENCY_UNAVAILABLE');
                $capability = new NewsletterConfirmationCapability();
                $capability->prepare();
                $token = $capability->issue($c['email'], static function () use ($db,$c) {
                    $stmt = $db->prepare('INSERT INTO subscriptors (CORREU, DATA) VALUES (?, CURRENT_DATE)');
                    $email = $c['email'];
                    if (!$stmt) throw new RuntimeException('UC108_NEWSLETTER_REQUEST_UNAVAILABLE');
                    try {
                        if (!$stmt->bind_param('s',$email) || !$stmt->execute() || (int)$stmt->affected_rows !== 1) {
                            throw new RuntimeException('UC108_NEWSLETTER_REQUEST_UNAVAILABLE');
                        }
                    } finally { $stmt->close(); }
                });
                $url = NewsletterSubmissionRequest::confirmationUrl($token);
                $newsletter = '<p>Si vols rebre el nostre butlletí electrònic, confirma la subscripció <a href="'.self::esc($url).'">fent clic aquí</a>. L’enllaç és vàlid durant 24 hores. Pots donar-te de baixa en qualsevol moment.</p>';
            }
        } catch (Throwable $e) { error_log('UC108_NEWSLETTER_REQUEST_UNAVAILABLE id='.$id); }

        $name = $c['nom'].' '.$c['cognoms'];
        $title = str_replace(["\r","\n"],' ',$result['title']);
        $subject = 'Inscripció al tastet '.$title;
        $shortSubject = 'Inscripció tastet '.$result['course'].($c['comentaris'] !== '' ? ' + O' : '');
        $details = '<p><strong>Nom:</strong> '.self::esc($name).'</p><p><strong>NIF/NIE/passaport:</strong> '.self::esc($c['document']).'</p><p><strong>Correu electrònic:</strong> '.self::esc($c['email']).'</p><p><strong>Població:</strong> '.self::esc($c['poblacio']).'</p>';
        $short = $details.'<p><strong>Tastet:</strong> '.self::esc($title).'</p><p><strong>Com has conegut aquest curs?:</strong> '.self::esc($c['conegut']).'</p><p><strong>Preu:</strong> Gratuït</p><p><strong>Comentaris:</strong> '.self::esc($c['comentaris']).'</p>';
        $body = '<p>Benvolgut/da '.self::esc($c['nom']).',</p><p>Et comuniquem que ja hem rebut la teva sol·licitud d’inscripció per al tastet en línia <strong>'.self::esc($title).'</strong> amb les dades personals següents:</p>'.
            '<div style="background-color:#e8ecf5;border:1px solid #d7deee;padding:5px 25px">'.$details.'</div>'.
            '<p><strong>En un període de 24/48 hores laborals podràs accedir al tastet amb les teves claus.</strong> En cas que no disposis de claus, rebràs un correu electrònic amb les teves dades d’accés al campus virtual de PrisMa.</p>'.
            '<p>Fer aquest tastet és completament <strong>gratuït</strong>.</p><p>Un cop t’hàgim donat d’alta al tastet, <strong>només hi tindràs accés durant una setmana</strong>. Completar-lo no et portarà més de dues o tres hores!</p><p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>';
        $jobs = [
            ['short','autentificacioInscripcioCopiaInscripcionsFormacio','inscripcions@formacio.prisma.cat','Secretaria PrisMa','inscripcions@formacio.prisma.cat',$shortSubject,$short],
            ['resguard','autentificacioInscripcio','secretaria@prisma.cat','PrisMa Secretaria','resguard.secretaria@formacio.prisma.cat',$subject.' '.(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('d-m-Y H:i'),$body],
            ['secretaria','autentificacioInscripcio','secretaria@prisma.cat','Secretaria PrisMa','inscripcions@formacio.prisma.cat',$subject,$body],
            ['copia','autentificacioInscripcio',null,'PrisMa Secretaria','inscripcions.prisma@gmail.com',$shortSubject,$short],
            ['alumne','autentificacioInscripcio',null,$name,$c['email'],$subject,$body.$newsletter],
        ];
        $profiles=[];
        foreach ($jobs as [$role,$param,$from,$toName,$to,$sub,$html]) {
            try {
                $profile = $profiles[$param] ??= \Prisma\Mail\MailConfig::readWebProfile($db,$param);
                [$user,$password,$display] = $profile;
                $mail = new MailSMTPComvive($user,$password,$from === null ? $display : 'Secretaria PrisMa',$from ?? $user,$name,$c['email'],$toName,$to,$sub,$html);
                if (!$mail->enviat()) error_log('UC108_NOTICE_NOT_CONFIRMED id='.$id.' role='.$role);
            } catch (Throwable $e) { error_log('UC108_NOTICE_NOT_CONFIRMED id='.$id.' role='.$role); }
        }
    }
}
