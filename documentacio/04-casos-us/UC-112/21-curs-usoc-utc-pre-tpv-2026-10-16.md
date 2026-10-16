# UC-112 · Validació exacta UTC dels reintents CURS i USOC (16/10/2026)

**Base:** `main@f3fb5bfca3583fc6964a29643a91b7830b34b5c3` després del merge de #938. **Implementació en aquesta branca, pendent de merge.** La UC global no té E2E acreditat.

## Abast executiu

`sif/src/Service/RedsysCoursePaymentIntentService.php` gestiona tres vies que no sempre passen pel guard genèric #875 durant un reús:

1. `createForPayCheckout()`: després de cercar `CURS` i `USOC_ALUMNE` sense notificació i recuperar l'ordre, valida que l'intent és `PENDING`, que `DS_ORDER` és bancàriament compatible i que el termini **és present i futur**. Aquesta via PAY té TTL explícit; per això una intenció existent `EXPIRES_AT=NULL` requereix conciliació, sense generar un altre DS_ORDER.
2. `existingIntentResult()`: reutilització especialitzada CURS lligada a una operació; conserva els guards de `IDPAG`, inscripció, import, terminal, notificació i `PENDING`. **Conserva compatibilitat explícita amb NULL històric.**
3. `reuseUsocIntent()`: reutilització especialitzada `USOC_ALUMNE`, amb comparació exacta d'import i snapshot immutable, notificació i `PENDING`; **NULL històric sense caducitat inventada**.

El defecte de les tres vies era `DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', ... UTC)` sense comparar de nou `format('Y-m-d H:i:s')` amb la cadena original. PHP normalitza dates impossibles com `2099-02-31`. Ara les tres rutes criden un únic predicat `futureUtcExpiry()` **amb UTC explícit, calendari exacte, format estricte i instant futur**. Aquest predicat és executable i s'ha integrat únicament en la classe CURS. No es modifica cap política comercial, fiscal, TTL nou, matrícula o identificador de pagament.

## Convivència amb decisions i fronts

- **#938 integrada a main:** preservats el lector PAY/SIF, classificació i finançament USOC i comparació monetària exacta (no s'han restaurat floats ni llegat).
- **#960 encara PR independent a l'origen:** aquest lot reconcilia sobre main el contracte del nou `DS_ORDER` del productor; veure [dossier UC-063](../UC-063/16-reconciliacio-producer-redsys-main-2026-10-16.md).
- **#981/#982 integrades a main:** GRUP/PACK UTC queden intactes, així com les 108 unitàries antigues i els seus documents.
- **UC-106:** la matrícula, `IDPAG` i dret acadèmic NO caduquen automàticament pel venciment de la intenció Redsys. Preservar inscripció i fer conciliació de cobrament per reintent.
- **UC-115:** aforament limitat ajornat; no confondre reserva de número de pagament amb plaça garantida. Cursos ordinaris sense aforament no en depenen.
- **UC-017/018 REGAL:** aparcat; el canvi genèric d'identitat bancària no activa cap circuit REGAL ni desplegament.

## Proves i criteris

El test `sif/tests/Unit/Uc112CourseUsocExpiryTest.php` i el runner `sif/tests/run-uc112-course-usoc-expiry-offline.php` defineixen **19 escenaris**: dates impossibles, venciments, `NULL` diferenciat per via, `REVIEW`, `DS_ORDER` invàlid, host no UTC, snapshot adulterat i notificació existent. Utilitza Reflection i PDO simulat; les dependències comercials de `create()` no s'executen en aquesta suite. El workflow UC-112 les incorpora a PHP 8.2/8.4.

**Execució demostrable en aquest tall:** reproducció autònoma PHP 8.4.24 del predicat temporal i de la validació de `DS_ORDER`/`EUR`/terminal amb **25 PASS / 0 FAIL**, sintaxi PHP PASS. **No confondre-ho** amb l'execució dels 19 tests versionats, de la classe íntegra, de MySQL o d'Actions; aquests no tenen PASS acreditat en aquest tall. Les suites històriques d'UC-112 (108 PASS a PHP local d'un SHA anterior) no certifiquen aquest canvi nou.

**NO-GO d'entorn:** encara falten MySQL 8 (locks/repeticions), callbacks Redsys signats (duplicat/tardà), recuperació de REVIEW, cobrament/factura/outbox/PDF/AEAT i proves WEB/PAY DEV/PRE. Cap FTP, secrets, DDL, migra­ció, feature flag ni activació.
