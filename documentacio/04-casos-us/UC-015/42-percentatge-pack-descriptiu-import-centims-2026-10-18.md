# UC-015 · Correcció del gate comercial: percentatge descriptiu, descompte exacte

**Data:** 18/10/2026. **Tipus:** correcció funcional en la PR propietària #1099, sense duplicar la integració de #1006 ni l'alta WEB de #1138. **NO MERGE / NO-GO PRE/PROD.**

## Fonts i baselines

- `main@2e896a69ed75921cf65d157b1264f8590341eec5` manté `web/inc/PackPaymentGate.php@22abf17d149eab8152bfb67a3e8b55691ae915fd` amb una reconstrucció monetària a partir de `PACK_DISCOUNT_PCT`; també hi és a #1006/#1099 previ `@214f58982fca5449396c88231c2847fec802bb42`.
- Candidat dins **#1099**: `web/inc/PackPaymentGate.php@8ad8bd1e8053838226e1301bf948bd2fe5f74296`, `web/tests/uc015_pack_fraction_checkout_test.php@f0146ecfad51f23fd8f50a789200ac5ab5532e17`. Els fitxers poden requerir un nou rebase amb `main` abans de l'autorització de fusió.
- Productor de l'alta: `web/inc/PackEnrollmentMoneyAllocator.php` **només a #1138** (`@0f03cffc5c9f12b969073a84ad841fbc7b1e3b32`), que reparteix els imports de la matrícula en **cèntims enters**. No està integrat a `main`; l'algorisme comprovat és la regla del productor candidat, no certifica la seva promoció.
- `AGENTS.md`, registre i protocol de decisions; **DEC-FRAC-2026-10-11-03**: preu original, descompte i net diferenciats, sense pèrdua de cèntims; **DEC-INT-PACK-GRUP-2026-10-12-01**: cobertura fiscal real, no import al navegador, i un CHARGE per rebut amb atribucions. No es pren cap decisió fiscal nova.

## Defecte observat i prova reproduïble

El productor **ja treballa en cèntims**. Exemple de dues matrícules de preu base `1000.00` + `1000.00`, PACK a `1999.98`: primera línia `1000.00` amb `0.00` de descompte; segona línia `999.98` amb `0.02` de descompte. La segona observació desa `PACK_DISCOUNT_PCT|0.00` perquè el valor real és `0.002%` i s'expressa amb **dos decimals de percentatge**.

La política anterior calculava `intdiv($base * $discountPctCents + 5000, 10000)` per reconstruir el descompte en cèntims i rebutjava discrepàncies de més d'un cèntim. Amb base `100000` cèntims, pct `0` i descompte real `2` cèntims, retornava `0` vs `2` i **denegava una operació legítima**. Per a bases més grans l'error d'inferir diners des de percentatge arrodonit és superior.

**SUPERADA PER aquesta correcció tècnica** la interpretació que `PACK_DISCOUNT_PCT` és font comptable: és una presentació derivada, no pot substituir `PACK_DISCOUNT` ni `PACK_TOTAL`. No supera cap decisió comercial/fiscal existent i no relaxa els guards sobre el total.

## Implementació exacta

`PackPaymentGate::authorizeRows` continua exigint totes les metadades comercials, un `IDPAG` coherent, ordinals únics, identitat fiscal consistent, import `A_PAGAR` igual al net, `PAGAMENT` sense sobrecobrar, saldo en cèntims i opcions de fraccionament restringides. També exigeix `base - discount = total`.

El **canvi puntual** és calcular el *percentatge arrodonit*, des del descompte autoritatiu, amb la mateixa regla `intdiv(discount_cents * 10000 + intdiv(base_cents, 2), base_cents)` que el productor #1138; base zero només permet `0.00%` si les igualtats monetàries són correctes. Es compara aquest percentatge amb el camp congelat. Dades falsejades continuen fallant `PACK_PAYMENT_NOT_AVAILABLE`. Cap float, ni imports d'entrada com a font de preu. El màxim del parser és `999999999999` cèntims per component, de manera que `discount*10000` cap dins un enter PHP 64 bits.

**Efecte esperat:** `1000.00 - 0.02 = 999.98` amb `0.00%` descriptiu s'accepta; un canvi a `0.01%` o la substitució per `0.52` de descompte amb `0.00%` es denega. No es modifica el preu, l'ordre d'atribució per inscripció, el rebut, l'intent o la factura.

## Ruta i dependències

`web/ajax/enviarInscripcioPack.php` (#1138) → `web.inscripcions` (`IDPAG`, `OBSERVACIONS`, preu original/descompte/net) → `PagamentGrupAutomatic` / confirmació PACK → **`PackPaymentGate` corregit (#1099)** → `SifPaymentIntentClient` → PAY/SIF Redsys → worker/CHARGE/assignacions/lot/factura/outbox/projecció. El gate comercial no prova que el saldo WEB coincideixi amb la cobertura fiscal SIF: aquesta revalidació sota bloqueig pertany a `SharedReceipt` i al worker, no s'omet.

**Altres propietaris no tocats:** #1006/#1099 integració checkout/retorn; #1138 alta WEB i postcommit; #1154 precisió fallback `RedsysPackInvoiceService`; #856 F-01 multireceptor; #945 confirmador PAY de dades fiscals; #1161 error clau gp2/V1. En particular **el multireceptor N F1 / un CHARGE continua sense executor productiu** i no es considera resolt.

## Proves i estat

- **Codi publicat en #1099:** modificació acotada del gate i ampliació de `web/tests/uc015_pack_fraction_checkout_test.php` (acceptació dos cèntims + falsificació percentatge + falsificació import). Proves ja existents de fraccions, DEV/TEST, flags, RID/RH1 i salts d'identitat romanen íntegres.
- **PASS LOCAL executat amb PHP 8.4.24 sobre l'algorisme de percentatge aïllat**, *no* sobre el runner íntegre de la branca: `php -l` 1 PASS, **10 casos de frontera PASS + 100000 propietats aleatòries PASS**. El primer fixture negatiu per base enorme s'havia formulat amb una expectativa matemàtica incorrecta; s'ha corregit abans de donar PASS, perquè un descompte de 600000 cèntims en base 999999999999 cèntims encara arrodoneix a 0.00% legítimament. Cap resultat inventat per al runner del repositori.
- **NO EXECUTAT en aquest tall:** `php web/tests/uc015_pack_fraction_checkout_test.php` en checkout complet, el runner general d'UC015 (requereix BD dedicada), MySQL8 amb dues connexions, callback Redsys signat, worker, SMTP, PDF/QR/AEAT, DEV/PRE/PROD. GitHub Actions pot tenir jobs amb `steps=[]`; classificar com infraestructura, no com prova de PHP.
- **Abans de fusió:** revalidar el HEAD de #1099 i comparar amb `main` (especialment el manifest additiu i altres canvis UC016); executar runner PHP en checkout i comprovar que els tests existents no regressen. Flags OFF, sense FTP/DDL/merge/deploy.

**Estat:** defecte monetari corregit **EN BRANCA #1099**, NO integrat a main; el desenvolupament global d'UC015 resta pendent de la integració coherent i del connector fiscal multireceptor.
