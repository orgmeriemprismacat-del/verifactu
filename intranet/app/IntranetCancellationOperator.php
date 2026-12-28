<?php
declare(strict_types=1);

/** Display metadata only. Never change the session, actor, roles or authorization. */
final class IntranetCancellationOperator
{
    private const SQL='SELECT USUARI,NOM,COGNOMS,DEPARTAMENT FROM usuaris WHERE USUARI=? LIMIT 2';

    private static function verifiedProfile(string $username,array $rows):array
    {
        if (count($rows)!==1 || $rows[0][0]!==$username)
            throw new UnexpectedValueException('Cancellation profile not uniquely matched');
        [, $given, $surname, $department]=$rows[0];
        $profile=self::signature($given,$surname,$department);
        if ($profile['author']==='') throw new UnexpectedValueException('Missing cancellation author');
        return $profile;
    }

    private static function text(mixed $value): string
    {
        if ($value instanceof Text) $value=$value->get();
        if ($value===null) return '';
        if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new UnexpectedValueException('Invalid cancellation signature');
        return $value;
    }

    private static function signature(mixed $given,mixed $surname,mixed $department):array
    {
        return ['author'=>trim(self::text($given).' '.self::text($surname)),
            'department'=>self::text($department)];
    }

    /** DEV login stores only the principal and ACL. Read the same INTRA row as the shell. */
    public static function individual(Usuari $user):array
    {
        $current=self::signature($user->getNom(),$user->getCognom(),$user->getDepart());
        if ($current['author']!=='') return $current;

        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/ConnexioIntranet.php';
        [$username]=SifAuthenticatedActor::fromUser($user);
        $db=new ConnexioIntranet();
        try {
            $db->connectarBD();
            $stmt=$db->prepare(self::SQL);
            if (!$stmt->bind_param('s',$username) || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($login,$given,$surname,$department))
                throw new UnexpectedValueException('Cancellation profile unavailable');
            $rows=[];
            while ($stmt->fetch()) $rows[]=[$login,$given,$surname,$department];
            if (count($rows)!==$stmt->num_rows) throw new UnexpectedValueException('Incomplete cancellation profile');
            return self::verifiedProfile($username,$rows);
        } finally {
            $db->desconectarBD();
        }
    }
}
