<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Build a plain-text message only after fresh authorization and revalidation by the consumer. */
final class CourseTermsReminder
{
    public static function digest(int $id, string $recipient, string $agreement, int $pending, bool $remind): string
    {
        return hash('sha256',json_encode([$id,$recipient,$agreement,$pending,$remind],JSON_THROW_ON_ERROR));
    }

    public static function message(array $job, string $title, string $recipient, string $agreement,
        int $pending, bool $activePartial, bool $legacy = false): array
    {
        $command=json_decode($job['command_json'],true,8,JSON_THROW_ON_ERROR);
        $remind=$command['reminder']??null;
        if (!$activePartial || ($job['mail_state']??null)!=='PENDING' || ($command['send']??null)!==true
            || !is_bool($remind) || $pending<=0 || $pending>999999999999 || trim($title)==='' || trim($agreement)===''
            || strlen($title)>500 || preg_match('/[[:cntrl:]]/',$title) || str_contains($agreement,"\0")
            || !is_string($job['mail_digest']??null)
            || !filter_var($recipient,FILTER_VALIDATE_EMAIL)
            || !hash_equals($job['mail_digest'],self::digest((int)$job['enrollment_id'],$recipient,$agreement,$pending,$remind))) {
            throw new \DomainException('REVIEW');
        }
        $parts=['Benvolgut/da,','Et confirmem que hem anotat a la teva inscripció al curs '.$title
            .' la forma de fraccionar el pagament que ens has comentat.', '«'.trim($agreement).'»',
            $legacy ? 'Quan rebem cada pagament t’enviarem un missatge de confirmació al teu correu electrònic.'
                : 'Quan rebem cada pagament, t’enviarem el missatge de confirmació a '.$recipient.'.'];
        if ($remind) {
            $amount=sprintf('%d,%02d €',intdiv($pending,100),$pending%100);
            $parts[]='Et recordem que cal efectuar un primer pagament abans de l’inici del curs i que després de la finalització encara disposaràs d’uns dies per acabar de pagar els '.$amount.'.';
        }
        $parts[]='Atentament,';
        $parts[]='Secretaria de PrisMa';
        return ['key'=>$job['mail_digest'],'to'=>$recipient,'subject'=>'Pagament fraccionat del curs '.$title,
            'text'=>implode("\n\n",$parts)];
    }
}

