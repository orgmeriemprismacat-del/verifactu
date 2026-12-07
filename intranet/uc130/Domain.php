<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;

final class Uc130Error extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, int $status = 422, public readonly array $context = [])
    { parent::__construct($errorCode, $status); }
}

/** Implementations resolve real ACLs, UC107 eligibility, UC091 tariffs and SIF facts.
 * A confirmation fence MUST remain held until the callback has committed. A
 * read-before-write without a shared payment exclusion protocol is insufficient.
 */
interface CommercialSources
{
    public function assertCompanyAccess(string $actor, string $company): void;
    public function companies(string $actor, string $query): array;
    public function enrollments(string $actor, string $company, string $query): array;
    /** @return array{lines:list<array<string,mixed>>,source_hash:string} */
    public function quote(string $actor, string $company, array $enrollmentIds, array $agreements): array;
    public function coverage(string $actor, string $company, array $enrollmentIds, bool $previouslyLocked): array;
    public function withConfirmationFence(string $actor, string $company, array $enrollmentIds, callable $operation): mixed;
}

final class CommercialValue
{
    public static function text(mixed $v, int $max = 128): string
    {
        if (!is_string($v) || trim($v) === '' || strlen($v) > $max || preg_match('/[\x00-\x1f\x7f]/', $v))
            throw new Uc130Error('UC130_INVALID_TEXT');
        return trim($v);
    }
    public static function integer(mixed $v, int $min = 0): int
    {
        if (!is_int($v) || $v < $min || $v > 100000000000) throw new Uc130Error('UC130_INVALID_INTEGER');
        return $v;
    }
    public static function ids(mixed $ids): array
    {
        if (!is_array($ids) || !array_is_list($ids) || count($ids) < 1 || count($ids) > 200)
            throw new Uc130Error('UC130_INVALID_MEMBERS');
        foreach ($ids as $id) self::integer($id, 1);
        if (count(array_unique($ids)) !== count($ids)) throw new Uc130Error('UC130_DUPLICATE_MEMBER', 409);
        sort($ids, SORT_NUMERIC); return $ids;
    }
    public static function json(mixed $value): string
    {
        $normalize = static function (mixed $v) use (&$normalize): mixed {
            if (!is_array($v)) return $v;
            if (!array_is_list($v)) ksort($v, SORT_STRING);
            foreach ($v as $k => $item) $v[$k] = $normalize($item);
            return $v;
        };
        return json_encode($normalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public static function hash(mixed $value): string { return hash('sha256', self::json($value)); }
    public static function uuid(?string $seed = null): string
    {
        $hex = $seed === null ? bin2hex(random_bytes(16)) : substr(hash('sha256', $seed), 0, 32);
        return substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-a'.substr($hex,17,3).'-'.substr($hex,20,12);
    }
    public static function agreement(array $input, string $actor): array
    {
        $from = self::date($input['valid_from'] ?? null);
        $until = self::date($input['valid_until'] ?? null);
        if ($until <= $from) throw new Uc130Error('UC130_AGREEMENT_VALIDITY');
        return ['cents'=>self::integer($input['cents'] ?? null), 'reason'=>self::text($input['reason'] ?? null,500),
            'actor'=>$actor, 'valid_from'=>$from, 'valid_until'=>$until];
    }
    private static function date(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:Z)?)?$/D',$value))
            throw new Uc130Error('UC130_INVALID_DATE');
        try { $date = new \DateTimeImmutable($value, new \DateTimeZone('UTC')); }
        catch (\Throwable) { throw new Uc130Error('UC130_INVALID_DATE'); }
        $errors = \DateTimeImmutable::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) throw new Uc130Error('UC130_INVALID_DATE');
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
