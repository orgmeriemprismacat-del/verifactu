<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Non-diagnostic student notice, independent of the underlying discount category. */
final class DiscountEvidenceNoticeContent
{
    /** @return array{to:string,subject:string,html:string,text:string,attachments:array} */
    public static function build(string $email):array
    {
        $recipient=strtolower(trim($email));
        if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strpbrk($recipient,"\r\n")!==false){
            throw SifException::validation('UC116 private notification recipient is invalid.');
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
