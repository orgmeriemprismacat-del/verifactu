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

    // Population suggestions are optional, local to the current form and Spanish postcode.
    // Never infer or overwrite an address; only an explicit selection changes the field.
    const populationStates = new WeakMap();
    function populationContext() {
        const input = document.getElementById('poble');
        const list = document.getElementById('llistat_poblacions');
        const cp = document.getElementById('cp');
        const countryField = document.getElementById('pais_domicili');
        if (!input || !list || !cp || !countryField || !input.parentElement.contains(list)) return null;
        return {input, list, cp, countryField};
    }
    function populationEligible(state) {
        return usesSpanishCatalog(state.countryField.value, trim(state.cp.value));
    }
    function populationCurrent(state) {
        return state.input.isConnected && state.list.isConnected
            && document.getElementById('poble') === state.input
            && document.getElementById('llistat_poblacions') === state.list
            && document.getElementById('cp') === state.cp
            && document.getElementById('pais_domicili') === state.countryField;
    }
    function populationStatus(state, message) {
        if (state.status.textContent !== message) state.status.textContent = message;
    }
    function populationActive(state, index) {
        state.active = index;
        Array.from(state.list.children).forEach((item, i) => {
            item.setAttribute('aria-selected', String(i === index));
            item.classList.toggle('prisma-option-active', i === index);
        });
        if (index >= 0 && state.list.children[index]) {
            const item = state.list.children[index];
            state.input.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({block: 'nearest', inline: 'nearest'});
        } else state.input.removeAttribute('aria-activedescendant');
    }
    function populationClose(state) {
        populationActive(state, -1);
        state.list.style.display = 'none';
        if (state.input.hasAttribute('aria-expanded')) state.input.setAttribute('aria-expanded', 'false');
    }
    function populationMode(state) {
        const eligible = populationEligible(state);
        if (eligible) {
            state.input.setAttribute('role', 'combobox');
            state.input.setAttribute('aria-autocomplete', 'list');
            state.input.setAttribute('aria-controls', state.list.id);
            state.input.setAttribute('aria-haspopup', 'listbox');
            if (!state.input.hasAttribute('aria-expanded')) state.input.setAttribute('aria-expanded', 'false');
        } else {
            populationClose(state);
            for (const attr of ['role', 'aria-autocomplete', 'aria-controls', 'aria-haspopup', 'aria-expanded', 'aria-activedescendant']) {
                state.input.removeAttribute(attr);
            }
        }
        return eligible;
    }
    function populationReset(state) {
        state.generation++;
        const previous = state.pending;
        state.pending = null;
        state.loaded = null;
        state.values = [];
        state.failed = false;
        state.dismissed = false;
        if (previous) previous.abort();
        populationClose(state);
        state.list.replaceChildren();
        populationStatus(state, '');
        populationMode(state);
    }
    function populationFold(value) {
        return value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('ca').trim();
    }
    function filterPopulation(values, query) {
        const key = populationFold(query);
        return values.filter(value => !key || populationFold(value).includes(key));
    }
    function populationRender(state) {
        populationClose(state);
        state.list.replaceChildren();
        if (!populationCurrent(state) || !populationMode(state) || state.dismissed
            || document.activeElement !== state.input) {
            populationStatus(state, '');
            return;
        }
        if (state.pending) {
            populationStatus(state, 'S’estan consultant les poblacions.');
            return;
        }
        if (state.failed) {
            populationStatus(state, 'No s’han pogut consultar les poblacions. Pots escriure-la manualment.');
            return;
        }
        if (state.loaded !== trim(state.cp.value)) return;
        const values = filterPopulation(state.values, state.input.value);
        values.forEach((value, index) => {
            const item = document.createElement('li');
            item.id = 'prisma-population-option-' + index;
            item.className = 'border-bottom m-0';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');
            const anchor = document.createElement('a');
            anchor.href = '#';
            anchor.tabIndex = -1;
            anchor.textContent = value;
            item.appendChild(anchor);
            state.list.appendChild(item);
        });
        if (values.length) {
            state.list.style.display = '';
            // The original list is hidden via inline style, not via a second widget.
            if (getComputedStyle(state.list).display === 'none') state.list.style.display = 'block';
            state.input.setAttribute('aria-expanded', 'true');
            populationStatus(state, values.length === 1 ? 'Una població disponible.' : values.length + ' poblacions disponibles.');
        } else {
            populationStatus(state, 'No hi ha suggeriments. Pots escriure la població manualment.');
        }
    }
    function populationSelect(state, item) {
        if (!populationCurrent(state) || !populationEligible(state) || state.loaded !== trim(state.cp.value)
            || !item || item.parentElement !== state.list) return;
        state.committing = true;
        try {
            state.input.value = item.textContent.trim();
            const label = state.input.parentElement.querySelector('label');
            if (label) label.classList.add('active');
            state.input.focus();
            state.input.dispatchEvent(new Event('input', {bubbles: true}));
            state.input.dispatchEvent(new Event('change', {bubbles: true}));
        } finally {
            state.committing = false;
            state.dismissed = true;
            populationClose(state);
            populationStatus(state, '');
        }
    }
    function bindPopulation(context) {
        const old = populationStates.get(context.input);
        if (old && old.list === context.list && old.cp === context.cp && old.countryField === context.countryField) return old;
        if (old) { populationReset(old); old.unbind(); }
        const state = Object.assign(context, {generation: 0, pending: null, loaded: null, values: [], active: -1,
            dismissed: false, failed: false, committing: false});
        let status = state.input.parentElement.querySelector('.prisma-population-status');
        if (!status) {
            status = document.createElement('span');
            status.className = 'sr-only prisma-population-status';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            status.setAttribute('aria-atomic', 'true');
            state.input.parentElement.appendChild(status);
        }
        state.status = status;
        state.list.setAttribute('role', 'listbox');
        state.list.setAttribute('aria-label', 'Poblacions del codi postal');
        const listeners = [];
        function on(target, event, handler) {
            target.addEventListener(event, handler);
            listeners.push(() => target.removeEventListener(event, handler));
        }
        state.unbind = () => listeners.forEach(remove => remove());
        on(state.cp, 'input', () => populationReset(state));
        on(state.countryField, 'change', () => populationReset(state));
        on(state.input, 'focus', () => {
            if (state.committing) return;
            state.dismissed = false;
            populationRender(state);
        });
        on(state.input, 'input', () => {
            if (state.committing) return;
            state.dismissed = false;
            populationRender(state);
        });
        on(state.input, 'blur', event => {
            if (event.relatedTarget && state.list.contains(event.relatedTarget)) return;
            state.dismissed = true;
            populationClose(state);
            populationStatus(state, '');
        });
        on(state.input, 'keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing || !populationEligible(state)) return;
            if (event.key === 'Tab' || event.key === 'Escape') {
                const wasOpen = state.input.getAttribute('aria-expanded') === 'true';
                state.dismissed = true;
                populationClose(state);
                populationStatus(state, '');
                if (event.key === 'Escape' && wasOpen) { event.preventDefault(); event.stopPropagation(); }
                return;
            }
            if (event.key === 'Enter' && state.active >= 0 && state.input.getAttribute('aria-expanded') === 'true') {
                event.preventDefault();
                event.stopPropagation();
                populationSelect(state, state.list.children[state.active]);
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            if (state.input.getAttribute('aria-expanded') !== 'true') {
                state.dismissed = false;
                populationRender(state);
            }
            const count = state.list.children.length;
            if (!count || state.input.getAttribute('aria-expanded') !== 'true') return;
            event.preventDefault();
            event.stopPropagation();
            const next = state.active < 0 ? (event.key === 'ArrowUp' ? count - 1 : 0)
                : Math.max(0, Math.min(count - 1, state.active + (event.key === 'ArrowUp' ? -1 : 1)));
            populationActive(state, next);
        });
        on(state.list, 'mousedown', event => {
            if (event.target.closest('li[role="option"]')) event.preventDefault();
        });
        on(state.list, 'click', event => {
            const item = event.target.closest('li[role="option"]');
            if (!item || item.parentElement !== state.list) return;
            event.preventDefault();
            populationSelect(state, item);
        });
        populationStates.set(state.input, state);
        populationMode(state);
        populationClose(state);
        return state;
    }
    function resetPopulation() {
        const context = populationContext();
        if (!context) return;
        const state = populationStates.get(context.input);
        if (state) populationReset(state);
        else bindPopulation(context);
    }
    function parsePopulationResponse(html) {
        const template = document.createElement('template');
        template.innerHTML = html;
        const values = [];
        for (const node of template.content.childNodes) {
            if (node.nodeType === 3 && !node.textContent.trim()) continue;
            if (node.nodeType !== 1 || node.tagName !== 'LI') throw new Error('POPULATION_RESPONSE_INVALID');
            const anchor = node.querySelector('a');
            const value = anchor && anchor.textContent.trim();
            if (!value) throw new Error('POPULATION_RESPONSE_INVALID');
            if (!values.includes(value)) values.push(value);
        }
        return values;
    }
    function loadPopulation(url, stillCurrent = () => true) {
        const context = populationContext();
        if (!context) return;
        const state = bindPopulation(context);
        if (!populationEligible(state)) { populationReset(state); return; }
        const cp = trim(state.cp.value);
        if (state.loaded === cp || (state.pending && state.requestPostal === cp)) {
            populationRender(state);
            return;
        }
        populationReset(state);
        const generation = state.generation;
        state.requestPostal = cp;
        const current = () => generation === state.generation && populationCurrent(state) && stillCurrent()
            && populationEligible(state) && trim(state.cp.value) === cp;
        // The three callers retain their original environment-specific URL.
        const request = root.jQuery.ajax({url, method: 'GET', data: {cp}, cache: false, dataType: 'html'});
        state.pending = request;
        populationRender(state);
        request.done(html => {
            if (!current()) return;
            state.pending = null;
            try {
                state.values = parsePopulationResponse(html);
                state.loaded = cp;
            } catch (_) {
                state.failed = true;
            }
            populationRender(state);
        }).fail(() => {
            if (!current()) return;
            state.pending = null;
            state.failed = true;
            populationRender(state);
        });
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
        resetPopulation();
    }
    function usesSpanishCatalog(country, postal) { return country === 'ES' && typeof postal === 'string' && postal.length === 5 && /^[0-9]{5}$/.test(postal); }
    const api = Object.freeze({
        country, postalError, cityError, sync, loadPopulation, filterPopulation,
        countries: Object.freeze(countries),
        postalMax: 50, cityMax: 150,
        postalRequired: country => !optional.includes(country),
        validate,
        usesSpanishCatalog
    });
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.PrismaPostalAddress = api;
})(typeof globalThis !== 'undefined' ? globalThis : this);
