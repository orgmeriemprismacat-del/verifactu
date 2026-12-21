<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

final class CourseTermsTicket
{
    public function __construct(private string $secret)
    {
        if (strlen($secret)<32) throw new \LogicException('Missing preview secret');
    }

    public function issue(string $key, int $idpag, array $snapshot, int $now): string
    {
        $prefix=$key.'.'.$idpag.'.'.($now+300);
        return $prefix.'.'.hash_hmac('sha256',$prefix.json_encode($snapshot,JSON_THROW_ON_ERROR),$this->secret);
    }

    public static function parse(string $ticket): array
    {
        if (!preg_match('/^([a-f0-9]{32})\.([1-9][0-9]{0,17})\.([0-9]{10})\.[a-f0-9]{64}$/D',$ticket,$m)) {
            throw new \DomainException('Invalid preview');
        }
        return [$m[1],(int)$m[2],(int)$m[3]];
    }

    public function verify(string $ticket, array $snapshot, int $now): void
    {
        [$key,$idpag,$expires]=self::parse($ticket);
        if ($expires<=$now || $expires>$now+300 ||
            !hash_equals($this->issue($key,$idpag,$snapshot,$expires-300),$ticket)) {
            throw new \DomainException('Stale preview');
        }
    }
}
