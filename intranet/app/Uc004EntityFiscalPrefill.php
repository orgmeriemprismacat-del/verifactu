<?php
declare(strict_types=1);

/** Read-only proposals; the operator confirms the signed SIF preview. */
final class Uc004EntityFiscalPrefill
{
    private const PROVINCES = [
        '01'=>'Álava','02'=>'Albacete','03'=>'Alicante','04'=>'Almería','05'=>'Ávila',
        '06'=>'Badajoz','07'=>'Illes Balears','08'=>'Barcelona','09'=>'Burgos','10'=>'Cáceres',
        '11'=>'Cádiz','12'=>'Castellón','13'=>'Ciudad Real','14'=>'Córdoba','15'=>'A Coruña',
        '16'=>'Cuenca','17'=>'Girona','18'=>'Granada','19'=>'Guadalajara','20'=>'Gipuzkoa',
        '21'=>'Huelva','22'=>'Huesca','23'=>'Jaén','24'=>'León','25'=>'Lleida',
        '26'=>'La Rioja','27'=>'Lugo','28'=>'Madrid','29'=>'Málaga','30'=>'Murcia',
        '31'=>'Navarra','32'=>'Ourense','33'=>'Asturias','34'=>'Palencia','35'=>'Las Palmas',
        '36'=>'Pontevedra','37'=>'Salamanca','38'=>'Santa Cruz de Tenerife','39'=>'Cantabria',
        '40'=>'Segovia','41'=>'Sevilla','42'=>'Soria','43'=>'Tarragona','44'=>'Teruel',
        '45'=>'Toledo','46'=>'Valencia','47'=>'Valladolid','48'=>'Bizkaia','49'=>'Zamora',
        '50'=>'Zaragoza','51'=>'Ceuta','52'=>'Melilla',
    ];

    public static function prepare(array $legacy, ?array $fiscal, bool $available): array
    {
        $out = [];
        foreach (['name','nif','address','cp','city'] as $field) {
            $out[$field] = trim((string)($legacy[$field] ?? ''));
        }
        foreach (['province','country','id_type','id_country'] as $field) {
            $out[$field] = trim((string)($fiscal[$field] ?? ''));
        }
        $out['source'] = !$available ? 'UNAVAILABLE' : ($fiscal === null ? 'LEGACY' : 'ENTITY');
        // A postal prefix and an apparently Spanish ID are only a proposal,
        // never a verified domicile. Do not infer country for foreign IDs or
        // where the dedicated fiscal metadata could not be read.
        if ($available && $fiscal === null
            && preg_match('/^(?:[0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z]|[ABCDEFGHJNPQRSUVW][0-9]{7}[0-9A-Z])$/D', strtoupper($out['nif']))
            && preg_match('/^[0-9]{5}$/D', $out['cp'])
            && isset(self::PROVINCES[substr($out['cp'],0,2)])) {
            $out['country'] = 'ES';
            $out['id_type'] = 'NIF';
        }
        if ($available && $out['country'] === 'ES' && $out['province'] === ''
            && preg_match('/^[0-9]{5}$/D', $out['cp'])
            && isset(self::PROVINCES[substr($out['cp'],0,2)])) {
            $out['province'] = self::PROVINCES[substr($out['cp'],0,2)];
            $out['source'] = 'POSTCODE_PROPOSAL';
        }
        return $out;
    }
}
