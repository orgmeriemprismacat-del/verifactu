<?php
declare(strict_types=1);

/** Editable fiscal draft proposal only; never proof of a domicile or a
 * change to a confirmed recipient, existing invoice, or source record.
 * Canonical copy: intranet/app/FiscalProvinceProposal.php. Exact WEB/PAY mirrors. */
final class FiscalProvinceProposal
{
    private const PREFIXES = [
        '10'=>'Càceres','11'=>'Cadis','12'=>'Castelló','13'=>'Ciudad Real','14'=>'Còrdova',
        '15'=>'La Corunya','16'=>'Conca','17'=>'Girona','18'=>'Granada','19'=>'Guadalajara',
        '20'=>'Guipúscoa','21'=>'Huelva','22'=>'Osca','23'=>'Jaén','24'=>'Lleó',
        '25'=>'Lleida','26'=>'La Rioja','27'=>'Lugo','28'=>'Madrid','29'=>'Màlaga',
        '30'=>'Múrcia','31'=>'Navarra','32'=>'Ourense','33'=>'Astúries','34'=>'Palència',
        '35'=>'Las Palmas','36'=>'Pontevedra','37'=>'Salamanca','38'=>'Santa Cruz de Tenerife','39'=>'Cantàbria',
        '40'=>'Segòvia','41'=>'Sevilla','42'=>'Sòria','43'=>'Tarragona','44'=>'Terol',
        '45'=>'Toledo','46'=>'València','47'=>'Valladolid','48'=>'Biscaia','49'=>'Zamora',
        '50'=>'Saragossa','51'=>'Ceuta','52'=>'Melilla','01'=>'Àlaba','02'=>'Albacete',
        '03'=>'Alacant','04'=>'Almeria','05'=>'Àvila','06'=>'Badajoz','07'=>'Illes Balears',
        '08'=>'Barcelona','09'=>'Burgos',
    ];

    public static function suggest(mixed $country, mixed $postal): string
    {
        if (!is_string($country) || !is_string($postal)
            || strtoupper(trim($country, ' ')) !== 'ES'
            || preg_match('/^[0-9]{5}$/D', trim($postal, ' ')) !== 1) return '';
        return self::PREFIXES[substr(trim($postal, ' '), 0, 2)] ?? '';
    }

    /** Return a suggestion only for a genuinely absent province. Never heal malformed input. */
    public static function missing(array $billing): string
    {
        $province = $billing['province'] ?? null;
        if ($province !== null && (!is_string($province) || trim($province, ' ') !== '')) return '';
        return self::suggest($billing['country'] ?? null, $billing['cp'] ?? null);
    }

    public static function editableDraft(array $billing): array
    {
        $suggestion = self::missing($billing);
        if ($suggestion !== '') $billing['province'] = $suggestion;
        return $billing;
    }
}
