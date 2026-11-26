<?php
declare(strict_types=1);

/** Arithmetic and input validation only. Never certifies coverage or makes a fiscal write. */
final class DeveloperInvoiceAssignmentPreview
{
    public static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException('Import invàlid',422);
        if (!preg_match('/^(0|[1-9][0-9]{0,7})(?:[.,]([0-9]{1,2}))?$/D', (string)$value, $m)) {
            throw new InvalidArgumentException('Import invàlid',422);
        }
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '',2,'0');
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100,2,',','.') . ' €';
    }

    public static function uuid(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$value)) {
            throw new InvalidArgumentException('UUID de factura invàlid',422);
        }
        return strtolower($value);
    }

    public static function rows(mixed $ids, mixed $amounts): array
    {
        if (!is_array($ids) || !is_array($amounts) || !array_is_list($ids) || !array_is_list($amounts)
            || count($ids)!==count($amounts) || count($ids)>10) throw new InvalidArgumentException('Selecció invàlida',422);
        $result=[];
        foreach ($ids as $i=>$id) {
            $amount=$amounts[$i];
            if ($id==='' && $amount==='') continue;
            if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D',$id) || (int)$id>2147483647
                || isset($result[(int)$id])) throw new InvalidArgumentException('ID d’inscripció invàlid o duplicat',422);
            $cents=self::cents($amount);
            if ($cents<=0) throw new InvalidArgumentException('L’import ha de ser positiu',422);
            $result[(int)$id]=$cents;
        }
        if ($result===[]) throw new InvalidArgumentException('Selecciona almenys una inscripció',422);
        return $result;
    }

    public static function totals(array $rows, int $invoiceTotal): array
    {
        $sum=array_sum($rows);
        if ($invoiceTotal<=0 || $sum>$invoiceTotal) throw new InvalidArgumentException('La proposta supera el total de la factura',422);
        return ['proposed'=>$sum,'difference'=>$invoiceTotal-$sum,'eligible'=>false,'state'=>'REVIEW_ONLY'];
    }
}
