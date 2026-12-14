<?php
declare(strict_types=1);
// Compatibility adapter: the only implementation lives in Intranet.php.
require_once __DIR__ . '/Intranet.php';
final class StudentCountReader
{
    public static function filters(mixed $year, mixed $month, array $options): array { return Intranet::studentCountFilters($year,$month,$options); }
    public static function options(): array { return Intranet::studentCountOptions(); }
    public static function index(array $rows): array { return Intranet::studentCountIndex($rows); }
    public static function difference(array $expected,array $actual,bool $both=true): array { return Intranet::studentCountDifference($expected,$actual,$both); }
    public static function compare(string $year,string $month): array { return Intranet::studentCountCompare($year,$month); }
}
