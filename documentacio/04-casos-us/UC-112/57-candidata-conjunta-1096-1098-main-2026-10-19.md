# UC-112/57 · Candidata selectiva conjunta CURS/USOC · 19/10/2026

> **EVIDÈNCIA FOCALITZADA 19/10/2026 — CANDIDATA `a65ecfde57c9263a34a0c284a087f0f734b94c8c`:** els inspectors JS originals executats sota V8 amb les fonts GitHub al SHA de la candidata donen **11/11 PASS**, **52/52 PASS** i **6/6 fixtures PASS**. Una reproducció PHP 8.4.24 **aïllada** del cos del nou guard, amb PDO sintètic i les cinc consultes de custòdia, dóna **24 PASS / 0 FAIL**, lint PASS; **no és l'execució byte-idèntica de les classes completes ni del runner publicat**. Comparació de fonts: `RedsysCoursePaymentIntentService` és el blob de main amb només les dues crides addicionals; `RedsysPaymentIntentService` és el blob de main més la frontera pública. Cap prova real de concurrència MySQL o Redsys/AEAT/SMTP. [Evidència detallada](../../05-proves-i-evidencies/UC-112/2026-10-19-candidata-conjunta-gates-i-smoke.json).

**Abast:** materialitzar en una única candidata **sense merge a main** els canvis de [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) per a congelació/replay CURS i el guard bancari directe de [PR #1098](https://github.com/orgmeriemprismacat-del/verifactu/pull/1098), amb base `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Aquest és un lot de **composició**, no una nova implementació competidora; els fronts propietaris i els seus commits es conserven.

## Procedència exacta

- Propietari UC-112 #1096 HEAD `bb888f1ad602427516e4ec8df9f362eab66903e2`: 49 rutes revisades (dos serveis productius CURS, proves, decisions i evidència). Només aquests deltes, no la seva branca antiga sencera.
- Propietari runtime CURS #1098 HEAD `e8bec1c9b6cfe0c4e2aadc19bac99bd47ae42c75`: `RedsysPaymentIntentService.php@f7c61ef265e863d51b09a236f702074f43733723` (main modern + frontera pública del guard bancari), nou runner `run-uc112-specialized-bank-reuse-no-db.php@ca0fae394263bc261f30243de22dc8b0fb616f3c` i dossier UC-112/56.
- **Adaptació canònica obligada:** `RedsysCoursePaymentIntentService.php` es deriva expressament del blob de main `f648618e9255a8a7a27aba44d4fe32b8328ff205` afegint-hi només les **dues crides** a `assertNoBankEvidenceForCourseReuse()`, abans dels retorns `idempotency_reused=true` de `existingIntentResult()` i `reuseUsocIntent()`. No es copia sobre main l'antic servei sencer de #1098, que divergiria de les millores recents UC-063/116.

## Traça i errors

WEB/portal/Secretaria amb matrícula/IDPAG existent → PAY signat → snapshot comercial i fiscal en transacció → ordre Redsys i registre immutable → callback signat/journal/cua → CHARGE/factura/assignació/notificació segons UC propietària. En un **reús**: read bloquejat `UUID_INTENT` → concordança d'identitat, import, receptor/confirmació, snapshot i termini → relectura per `DS_ORDER` amb `FOR UPDATE` + comparació d'onze camps → consulta bancària existent de les cinc fonts amb locks → només si no hi ha proves retorna l'ordre original. ERROR SQL, ORDER/UUID/IDPAG divergent, canvi d'estat, callback/claim/payment/job → denegació i conciliació. Mai deduir impagament de caducitat/silenci.

## Límits i proves

**PASS estructural:** mateixa implementació de les cinc fonts de Redsys reutilitzada; dues crides especialitzades; valoracions de `main` preservades; cap nou INSERT/UPDATE fiscal ni segon checkout. Aquesta comprovació no és un PASS de concurrència.

**PENDENT EXECUCIÓ:** PHP `php -l` i `php sif/tests/run-uc112-specialized-bank-reuse-no-db.php` sobre el checkout complet de la candidata; regressions CURS de #1096 sobre els nous blobs; suite multicanal 34/34; dues sessions MySQL8, intercalacions de journal/notificació/cua i reconciliació; Redsys/HMAC real, worker CHARGE/factures/AEAT/PDF/SMTP, DEV/PRE/PROD. El runner propietari nou inclou PDO sintètic per les dues variants amb les cinc fonts, canvi de fila, transacció absent i errors SQL, però **no és una prova executada en aquest tall**.

**Governança:** DEC-UC112-RENEWAL-2026-10-16-01 ACORDADA exigeix prova bancària final de tancament impagat per una ordre nova. DEC-UC106 conserva la matrícula; UC-115 capacitat **PAUSADA**. F-01 multireceptor, F-03 activació i tarifes USOC/GRUP/PACK d'altres UC no s'aproven aquí. Documentació/fitxes històriques es preserven; la manca de guard documentada a UC-112/55 queda **SUPERADA EN AQUESTA CANDIDATA** només com a codi, no a main ni com a prova E2E.

**Tancament:** fins a superar proves i autoritzar integració a main, la UC global roman **IMPLEMENTADA EN CANDIDATA SELECTIVA / NO INTEGRADA / NO VERIFICADA / NO DESPLEGADA**. No fer merge, DDL, FTP, migracions, flags ni deploy sense autorització.
