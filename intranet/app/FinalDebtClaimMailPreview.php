<?php
declare(strict_types=1);

require_once __DIR__.'/Template.php';
require_once __DIR__.'/IntranetCancellationModal.php';

/** Read-only preview of original FINAL templates. No mail transport, link
 * issuance, outbox claim or commercial decision. #2219 remains the sender. */
final class FinalDebtClaimMailPreview
{
    public static function render(array $candidate,?array $responsible): array
    {
        $plan=$candidate['legacy_plan'];
        if($plan['target']===null) return [];
        $template=new Template();
        $title=(string)$candidate['title']; $name=(string)$candidate['name']; $surname=(string)$candidate['surname'];
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',substr((string)$candidate['end'],0,10));
        if(!$date) return [];
        $contact=$responsible['contact']??null;
        $tutorDue=IntranetCancellationModal::tutorDue('1',(string)$candidate['end'],new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')));
        $escape=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $fields=[
            '[DATAF]'=>$date->format('d/m/Y'),'[TITOL]'=>$title,'[NOM_ALUMNE]'=>$name,'[COG_ALUMNE]'=>$surname,
            '[CORREU_ALUMNE]'=>'(correu a verificar al lliurament)','[NOM_TUTOR]'=>'(tutor a verificar)',
            '[AULA]'=>'(aula a verificar)','[NOM_RESPONSABLE]'=>is_array($contact)?($contact['NOM']??''):'(responsable a verificar)',
            '[DESPESES_GESTIO]'=>'(import vigent a verificar)','[PAGAMENT]'=>'(reserva pendent de decisió UC006)',
            '[URL_PAGAMENT]'=>'(enllaç de deute autoritzat pendent)',
        ];
        $fields=array_map($escape,$fields);
        $drafts=[];
        $add=static function(string $recipient,string $subject,string $body)use(&$drafts,$fields):void {
            $text=html_entity_decode(strip_tags(strtr($body,$fields)),ENT_QUOTES|ENT_HTML5,'UTF-8');
            $drafts[]=['recipient'=>$recipient,'subject'=>$subject,'text'=>trim($text),'sendable'=>false];
        };
        if(!$plan['withdraw_campus']) {
            $add('Responsable','Pagament pendent del curs '.$title,$template->getTemplate_LastClaimPay_Responsable());
        } elseif($plan['target']==='M') {
            $add('Alumne','Pagament pendent per a la tramitació del certificat del curs '.$title,$template->getTemplate_LastClaimPayApproveAlumn());
            if($tutorDue) $add('Tutor',"Suspensió de l’accés de l'alumne ".$name.' '.$surname.' al curs '.$title,$template->getTemplate_LastClaimPayApproveTut());
        } else {
            $partial=$plan['paid_notice_variant']==='RESERVATION';
            $add('Alumne','Baixa del curs '.$title.($partial?' i reserva de l’import':''),$partial
                ?$template->getTemplate_LastClaimPayNoApproveAlumnPay():$template->getTemplate_LastClaimPayNoApproveAlumnPayNothing());
            if($tutorDue) $add('Tutor',"Baixa de l'alumne: ".$name.' '.$surname.' al curs '.$title,$template->getTemplate_LastClaimPayNoApproveTut());
        }
        // Original resguard is an independent delivery, not a second primary.
        return $drafts;
    }
}
