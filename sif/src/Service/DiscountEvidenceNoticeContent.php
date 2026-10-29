<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Non-diagnostic student notice, independent of the underlying discount category. */
final class DiscountEvidenceNoticeContent
{
    /** @return array{to:string,subject:string,html:string,text:string,attachments:array} */
    public static function build(string $email,?array $reviewResult=null):array
    {
        $recipient=strtolower(trim($email));
        if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strpbrk($recipient,"\r\n")!==false){
            throw SifException::validation('UC116 private notification recipient is invalid.');
        }
        if($reviewResult!==null){
            $decision=$reviewResult['decision']??null;
            if($decision==='APPROVED'&&($reviewResult['reason']??null)===null){
                $text='La documentació aportada s’ha validat i s’ha aplicat el descompte a la teva matrícula.';
            }elseif($decision==='REJECTED'&&($reviewResult['reason']??null)==='NOT_CONFIRMED'){
                // Same explanation as the original validation mail, without
                // disclosing a sensitive category or copying proof contents.
                $text='No hem pogut validar el descompte amb la documentació aportada. La inscripció es manté amb la tarifa que correspon. '
                    .'Si tens cap dubte o no vols continuar el curs, respon aquest correu i Secretaria ho tramitarà.';
            }else{throw SifException::conflict('Documentary notification result is unavailable.');}
            $text.=' Aquest avís no confirma cap cobrament.';
            return ['to'=>$recipient,'subject'=>'Resultat de la validació del descompte',
                'html'=>'<p>'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>',
                'text'=>$text,'attachments'=>[]];
        }
        return [
            'to'=>$recipient,
            'subject'=>'Actualitzacio de la revisio de la teva matricula',
            'html'=>'<p>La revisio de la teva sol·licitud de descompte ha finalitzat.</p>'
                .'<p>Consulta l estat amb l acces privat a la teva matricula o contacta amb Secretaria. '
                .'Aquest avis no confirma cap cobrament.</p>',
            'text'=>'La revisio de la teva sol·licitud de descompte ha finalitzat. '
                .'Consulta la matricula amb acces privat o contacta amb Secretaria. '
                .'Aquest avis no confirma cap cobrament.',
            'attachments'=>[],
        ];
    }
}
