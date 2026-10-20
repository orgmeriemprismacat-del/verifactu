<?php

declare(strict_types=1);

/** Strict JSON text boundary for optional UC-002 payment receipt metadata. */
final class Uc002PaymentInputFields
{
    /** @param array<int,string> $keys @return array<string,string> */
    public static function extract(array $input, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $input)) {
                continue;
            }
            if (!is_string($input[$key])) {
                throw new InvalidArgumentException('Camp de cobrament no textual: ' . $key, 422);
            }
            $value = trim($input[$key]);
            if ($value !== '') {
                $result[$key] = $value;
            }
        }
        return $result;
    }
}
