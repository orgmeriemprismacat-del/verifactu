<?php
declare(strict_types=1);
require_once __DIR__.'/Template.php';

// Extend the original loader without modifying the class shared by #2112 and #2113.
final class PayerV2Template extends Template
{
    public function message(string $nom,string $curs,int $cents,string $enllac): array
    {
        if ($cents<=0 || preg_match('/[\r\n]/',$nom.$curs.$enllac)) throw new InvalidArgumentException();
        $pendent=sprintf('%d,%02d €',intdiv($cents,100),$cents%100);
        include IntranetPrivateTemplatePath::resolve('templates/secretaria/pagador/assumpte.php');
        include IntranetPrivateTemplatePath::resolve('templates/secretaria/pagador/responsable.php');
        return ['subject'=>$assumpte,'text'=>$missatge];
    }
}
