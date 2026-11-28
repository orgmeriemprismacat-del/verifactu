/* Academic/contact address only. Keep parity with PostalAddressValidation.php. */
(function (root) {
    'use strict';
    const countries = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(' ');
    const optional = ['AE', 'HK', 'MO'];
    const patterns = {
        ES: '[0-9]{5}', PT: '[0-9]{4}-[0-9]{3}',
        FR: '[0-9]{5}', DE: '[0-9]{5}', IT: '[0-9]{5}',
        BE: '[0-9]{4}', CH: '[0-9]{4}', AD: 'AD[0-9]{3}',
        US: '[0-9]{5}(?:-[0-9]{4})?',
        CA: '[ABCEGHJ-NPRSTVXY][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]',
        GB: '(?:GIR ?0AA|[A-Z]{1,2}[0-9][A-Z0-9]? ?[0-9][A-Z]{2})'
    };
    const trim = value => value.replace(/^ +| +$/g, '');
    const upperAscii = value => value.replace(/[a-z]/g, c => c.toUpperCase());
    const fail = code => { throw new Error(code); };
    function validate(country, postal, city) {
        if ([country, postal, city].some(v => typeof v !== 'string' || /\p{C}/u.test(v))) fail('ADDRESS_FIELDS_INVALID');
        country = upperAscii(trim(country));
        postal = upperAscii(trim(postal));
        city = trim(city);
        if (!countries.includes(country)) fail('ADDRESS_COUNTRY_INVALID');
        if (postal === '') {
            if (!optional.includes(country)) fail('ADDRESS_POSTAL_REQUIRED');
        } else {
            const pattern = patterns[country] || '[A-Z0-9]+(?:[ -][A-Z0-9]+)*';
            if (Array.from(postal).length > 50 || !new RegExp('^(?:' + pattern + ')$(?![\\s\\S])').test(postal)) fail('ADDRESS_POSTAL_INVALID');
            if (country === 'GB' || country === 'CA') {
                postal = postal.replace(/ /g, '');
                postal = postal.slice(0, -3) + ' ' + postal.slice(-3);
            }
        }
        if (Array.from(city).length > 150 || !/\p{L}/u.test(city) || !/^[\p{L}\p{M}\p{N}\p{Zs}.'’·,()/&-]+$/u.test(city)) fail('ADDRESS_CITY_INVALID');
        return { country, postal, city };
    }
    function country() { return document.getElementById('pais_domicili')?.value || ''; }
    function postalError(value) {
        try { validate(country(), value, 'Barcelona'); return ''; }
        catch (_) { return 'Revisa el codi postal i el país de domicili'; }
    }
    function cityError(value) {
        if (typeof value !== 'string' || /\p{C}/u.test(value)) return 'Població incorrecta';
        value = trim(value);
        return Array.from(value).length <= 150 && /\p{L}/u.test(value) && /^[\p{L}\p{M}\p{N}\p{Zs}.'’·,()/&-]+$/u.test(value) ? '' : 'Població incorrecta';
    }
    function sync() {
        const select = document.getElementById('pais_domicili'), cp = document.getElementById('cp');
        if (!select || !cp) return;
        try {
            const names = new Intl.DisplayNames(['ca'], {type: 'region'});
            for (const option of select.options) option.textContent = names.of(option.value) || option.value;
        } catch (_) { /* ISO codes remain available */ }
        cp.required = !optional.includes(select.value);
        cp.setAttribute('aria-required', String(cp.required));
        const marker = document.querySelector('#cp_box label .req');
        if (marker) marker.hidden = !cp.required;
        const list = document.getElementById('llistat_poblacions');
        if (list) { list.replaceChildren(); list.style.display = 'none'; }
    }
    const api = Object.freeze({
        country, postalError, cityError, sync,
        countries: Object.freeze(countries),
        postalMax: 50, cityMax: 150,
        postalRequired: country => !optional.includes(country),
        validate,
        usesSpanishCatalog: (country, postal) => country === 'ES' && /^[0-9]{5}$(?![\s\S])/.test(postal)
    });
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.PrismaPostalAddress = api;
})(typeof globalThis !== 'undefined' ? globalThis : this);
