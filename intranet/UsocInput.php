<?php

declare(strict_types=1);

/** Browser boundary: preserve exact cents and identities before HMAC signing. */
final class UsocInput
{
    public static function requestId(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Invalid USOC request id', 422);
        }
        return $value;
    }

    public static function courseChangeTarget(mixed $value): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['year', 'month', 'course', 'change_number']) !== []) {
            throw new InvalidArgumentException('USOC target accepts edition and change number only', 422);
        }
        foreach (['year', 'month', 'course', 'change_number'] as $key) {
            if (!is_string($value[$key] ?? null) && !is_int($value[$key] ?? null)) {
                throw new InvalidArgumentException('Invalid USOC target field', 422);
            }
        }
        $year = trim((string) $value['year']);
        $month = trim((string) $value['month']);
        $course = trim((string) $value['course']);
        $change = (string) $value['change_number'];
        if (preg_match('/^20[0-9]{2}$/D', $year) !== 1 || $month === '' || strlen($month) > 16
            || $course === '' || strlen($course) > 64 || preg_match('/^[0-4]$/D', $change) !== 1) {
            throw new InvalidArgumentException('Invalid USOC target edition or change number', 422);
        }
        return ['year' => $year, 'month' => $month, 'course' => $course, 'change_number' => (int) $change];
    }

    public static function positiveInt(mixed $value, string $message): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new InvalidArgumentException($message, 422);
        }
        return (int) $value;
    }

    public static function positiveMoney(mixed $value, string $message): string
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', trim((string) $value), $match) !== 1) {
            throw new InvalidArgumentException($message, 422);
        }
        $fraction = str_pad($match[2] ?? '', 2, '0');
        if ((int) $match[1] === 0 && $fraction === '00') {
            throw new InvalidArgumentException($message, 422);
        }
        return (string) ((int) $match[1]) . '.' . $fraction;
    }

    public static function courseChangeExecution(mixed $input): array
    {
        if (!is_array($input) || array_diff(array_keys($input),['effective_at','fiscal_approvals','notification_recipients','entity_billing'])!==[]) {
            throw new InvalidArgumentException('Invalid USOC execution fields',422);
        }
        $time=$input['effective_at'] ?? null;
        if (!is_string($time) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$time)!==1) throw new InvalidArgumentException('Invalid USOC effective date',422);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$time,new DateTimeZone('UTC'));
        $errors=DateTimeImmutable::getLastErrors();
        if ($date===false || $date->format('Y-m-d H:i:s')!==$time || (is_array($errors) && ($errors['warning_count']>0 || $errors['error_count']>0))) throw new InvalidArgumentException('Invalid USOC effective date',422);
        $events=$input['fiscal_approvals'] ?? null;
        if (!is_array($events) || !isset($events['student']) || array_diff(array_keys($events),['student','entity'])!==[]) throw new InvalidArgumentException('Invalid USOC payer approvals',422);
        $seen=[];
        foreach ($events as $uuid) {
            if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1 || isset($seen[strtolower($uuid)])) throw new InvalidArgumentException('Invalid or shared USOC approval reference',422);
            $seen[strtolower($uuid)]=true;
        }
        if (array_key_exists('entity_billing',$input)) {
            $billing=$input['entity_billing'];
            if (!is_array($billing) || array_diff(array_keys($billing),['name','nif','address','cp','city','province','country','email'])!==[]) throw new InvalidArgumentException('Invalid USOC entity billing',422);
            foreach ($billing as $value) if (!is_string($value) || strlen($value)>1000) throw new InvalidArgumentException('Invalid USOC entity billing value',422);
            foreach (['name','nif','address','cp','city','country'] as $key) if (trim($billing[$key] ?? '')==='') throw new InvalidArgumentException('Incomplete USOC entity billing',422);
            if (preg_match('/^[A-Z]{2}$/D',$billing['country'])!==1 || ($billing['country']==='ES' && trim($billing['province'] ?? '')==='')) throw new InvalidArgumentException('Invalid USOC entity postal details',422);
        }
        if (isset($input['notification_recipients'])) {
            if (!is_array($input['notification_recipients']) || count($input['notification_recipients'])>10) throw new InvalidArgumentException('Invalid USOC recipients',422);
            foreach ($input['notification_recipients'] as $recipient) {
                if (!is_array($recipient) || array_diff(array_keys($recipient),['recipient_type','recipient_hash'])!==[]
                    || !is_string($recipient['recipient_hash'] ?? null) || preg_match('/^[a-f0-9]{64}$/Di',$recipient['recipient_hash'])!==1
                    || (isset($recipient['recipient_type']) && (!is_string($recipient['recipient_type']) || strtoupper(trim($recipient['recipient_type']))!=='STUDENT'))) throw new InvalidArgumentException('Invalid USOC recipient',422);
            }
        }
        return $input;
    }

    public static function assertCsrf(mixed $expected, mixed $received): void
    {
        if (!is_string($expected) || !is_string($received)
            || $expected === '' || $received === '' || !hash_equals($expected, $received)) {
            throw new RuntimeException('Token CSRF no vàlid', 403);
        }
    }
}
