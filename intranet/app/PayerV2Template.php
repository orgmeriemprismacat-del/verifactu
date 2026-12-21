<?php
declare(strict_types=1);
require_once __DIR__.'/Template.php';

// Extend the original loader without modifying the class shared by #2112 and #2113.
final class PayerV2Template extends Template
{
    public function message(string $nom,string $curs,int $cents,string $enllac): array
    {
        if ($cents<=0 || $cents>999999999999 || trim($nom)==='' || trim($curs)===''
            || strlen($nom)>300 || strlen($curs)>500 || preg_match('/[[:cntrl:]]/',$nom.$curs.$enllac)
            || str_contains($nom.$curs,'[ENLLAC_PAY]')
            || ($enllac!=='[ENLLAC_PAY]' && !preg_match('!^https://pay-dev[.]prisma[.]cat/pagament/#[A-Za-z0-9._~%+/=-]+$!D',$enllac))) {
            throw new InvalidArgumentException('Dades de la invitació no vàlides');
        }
        $pendent=sprintf('%d,%02d €',intdiv($cents,100),$cents%100);
        include IntranetPrivateTemplatePath::resolve('templates/secretaria/pagador/assumpte.php');
        include IntranetPrivateTemplatePath::resolve('templates/secretaria/pagador/responsable.php');
        return ['subject'=>$assumpte,'text'=>$missatge];
    }
}
