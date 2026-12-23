<?php
declare(strict_types=1);

/** Academic/contact address only; not fiscal recipient validation or proof of address. */
final class IntranetConsultaInformacioPostalPolicy
{
    public const POSTAL_MAX = 50;
    public const CITY_MAX = 150;
    private const COUNTRIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';
    // Conservative initial allowlist; country-specific policy can be extended.
    private const OPTIONAL_POSTAL = ['AE', 'HK', 'MO'];
    private const PATTERNS = [
        'ES' => '[0-9]{5}',
        'PT' => '[0-9]{4}-[0-9]{3}',
        'FR' => '[0-9]{5}', 'DE' => '[0-9]{5}', 'IT' => '[0-9]{5}',
        'BE' => '[0-9]{4}', 'CH' => '[0-9]{4}', 'AD' => 'AD[0-9]{3}',
        'US' => '[0-9]{5}(?:-[0-9]{4})?',
        'CA' => '[ABCEGHJ-NPRSTVXY][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]',
        // Shape only: does not prove that a postcode exists.
        'GB' => '(?:GIR ?0AA|[A-Z]{1,2}[0-9][A-Z0-9]? ?[0-9][A-Z]{2})',
    ];

    public static function countries(): array
    {
        return explode(' ', self::COUNTRIES);
    }

    /** @return array{country:string,postal:string,city:string} */
    public static function validate(mixed $country, mixed $postal, mixed $city): array
    {
        if (!is_string($country) || !is_string($postal) || !is_string($city)) {
            throw new InvalidArgumentException('ADDRESS_FIELDS_INVALID');
        }
        // Reject controls and malformed Unicode before trimming.
        foreach ([$country, $postal, $city] as $value) {
            if (preg_match('//u', $value) !== 1 || preg_match('/\p{C}/u', $value) !== 0) {
                throw new InvalidArgumentException('ADDRESS_FIELDS_INVALID');
            }
        }
        $country = strtoupper(trim($country, ' '));
        $postal = strtoupper(trim($postal, ' '));
        $city = trim($city, ' ');
        if (!in_array($country, self::countries(), true)) {
            throw new InvalidArgumentException('ADDRESS_COUNTRY_INVALID');
        }
        if ($postal === '') {
            if (!in_array($country, self::OPTIONAL_POSTAL, true)) {
                throw new InvalidArgumentException('ADDRESS_POSTAL_REQUIRED');
            }
        } else {
            $pattern = self::PATTERNS[$country] ?? '[A-Z0-9]+(?:[ -][A-Z0-9]+)*';
            if (strlen($postal) > self::POSTAL_MAX || preg_match('~\A(?:'.$pattern.')\z~D', $postal) !== 1) {
                throw new InvalidArgumentException('ADDRESS_POSTAL_INVALID');
            }
            if ($country === 'CA' || $country === 'GB') {
                $postal = str_replace(' ', '', $postal);
                $postal = substr($postal, 0, -3).' '.substr($postal, -3);
            }
        }
        if (preg_match_all('/./us', $city) > self::CITY_MAX
            || preg_match('/\p{L}/u', $city) !== 1
            || preg_match("~\A[\p{L}\p{M}\p{N}\p{Zs}.'’·,()/&\-]+\z~u", $city) !== 1) {
            throw new InvalidArgumentException('ADDRESS_CITY_INVALID');
        }
        return ['country' => $country, 'postal' => $postal, 'city' => $city];
    }

    /** Exact legacy normalization; callers may use this ONLY to recover an existing row. */
    public static function legacyReplay(mixed $postal, mixed $city, int $postalMax, int $cityMax): array
    {
        if (!is_string($postal) || !is_string($city)) throw new InvalidArgumentException('ADDRESS_FIELDS_INVALID');
        foreach ([$postal,$city] as $value) {
            if (preg_match('//u',$value)!==1 || preg_match('/[\p{C}<>]/u',$value)!==0) throw new InvalidArgumentException('ADDRESS_FIELDS_INVALID');
        }
        $normalize = static fn(string $value): string => ucfirst(trim(str_replace("’","'",$value),' '));
        $postal=$normalize($postal);
        $city=$normalize($city);
        if ($postal==='' || $city==='' || preg_match_all('/./us',$postal)>$postalMax || preg_match_all('/./us',$city)>$cityMax) throw new InvalidArgumentException('ADDRESS_FIELDS_INVALID');
        return ['country'=>null,'postal'=>$postal,'city'=>$city];
    }

    /** UI country independent from documentary or fiscal country. */
    public static function countrySelect(): string
    {
        $html = "<div class='col-12 px-0 mb-2'><label for='pais_domicili'>País de domicili *</label>"
              . "<select class='form-control' id='pais_domicili' name='pais_domicili' required autocomplete='off'>";
        foreach (self::countries() as $code) {
            $html .= "<option value='".$code."'".($code === 'ES' ? " selected" : "").">".$code."</option>";
        }
        return $html."</select></div>";
    }

    /** Fail before writes when migration is missing or incompatible. */
    public static function assertSchema(mysqli $db, string $table): void
    {
        $fields = match ($table) {
            'regal' => ['CPC' => 50, 'POBLEC' => 150],
            'inscripcions' => ['CODI_POSTAL' => 50, 'POBLACIO' => 150],
            default => throw new InvalidArgumentException('ADDRESS_SCHEMA_TABLE_INVALID'),
        };
        $stmt = $db->prepare("SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, IS_NULLABLE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
        if (!$stmt) throw new RuntimeException('ADDRESS_SCHEMA_UNAVAILABLE', 503);
        try {
            $stmt->bind_param('s', $table);
            if (!$stmt->execute() || !$stmt->bind_result($name,$type,$length,$charset,$nullable,$extra)) throw new RuntimeException('ADDRESS_SCHEMA_UNAVAILABLE', 503);
            $found = [];
            while (($ok = $stmt->fetch()) === true) {
                $name = strtoupper($name);
                if (isset($fields[$name]) && $type === 'varchar' && (int)$length >= $fields[$name]
                    && ($fields[$name] !== 150 || $charset === 'utf8mb4') && stripos($extra,'GENERATED') === false) $found[$name] = true;
                if ($name === 'PAIS_DOMICILI' && $type === 'char' && (int)$length === 2 && $nullable === 'YES' && stripos($extra,'GENERATED') === false) $found[$name] = true;
            }
            if ($ok !== null || $stmt->errno || count($found) !== 3) throw new RuntimeException('ADDRESS_SCHEMA_MIGRATION_REQUIRED',503);
        } finally { $stmt->close(); }
    }

    public static function usesSpanishCatalog(?string $country, string $postal): bool
    {
        return $country === 'ES' && preg_match('/\A[0-9]{5}\z/D', $postal) === 1;
    }
}
