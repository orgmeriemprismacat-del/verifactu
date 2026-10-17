# UC-112/38 · Reús GRUP amb journal bancari previ a la notificació

**Data:** 17/10/2026. **Baseline:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. **Owner:** [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), branca `integration/uc016-grup-unificat-20261016` (DRAFT, sense merge). **Regla aprovada:** DEC-UC112-RENEWAL-2026-10-16-01, banc definitivament tancat sense càrrec abans de retirar un intent caducat. El silenci de callback no és impagament verificat.

## Defecte real i recorregut de recuperació

Un `DS_ORDER` pot constar encara `PENDING` i sense `redsys_notifications` mentre que `RedsysSignedCallbackEvidenceRepository::archiveVerified()` ja ha **confirmat el journal signat append-only** en una transacció separada. El reús GRUP abans d'aquest canvi només comprovava la notificació absent, l'estat PENDING, la caducitat UTC i la identitat congelada. Per tant, podia tornar al navegador una ordre amb evidència bancària signada però no processada. El circuit correcte és **REVIEW / conciliació**, no la reutilització automàtica.

**Correcció publicada al servei propietari:** `sif/src/Service/RedsysGroupPaymentIntentService.php@74e7e2d9709b99be9e47fca4be9a15d8fdc29de1` (commit `3a434352334e30246a0f4c93bfd0dde51d2063d1`). Un cop la transacció GRUP té l'operació comercial i els intents candidats sota lock, abans de qualsevol `reuseIntent()`, s'executa `assertNoBankEvidenceForReuse()` que consulta cinc fonts:

1. `redsys_signed_callback_evidence`, per `DS_ORDER` literal.
2. `redsys_notifications`, inclosa notificació encara no liquidada.
3. `payment_transaction`, per no ignorar cap càrrec enregistrat.
4. `payment_external_receipt_claim` amb la clau `DS_ORDER|<ordre>`.
5. `redsys_callback_queue` amb el `UUID_INTENT` immutable.

Les lectures SQL són `SELECT ... LIMIT 1 FOR UPDATE`; per a les tres consultes d'ordre, `BINARY DS_ORDER = BINARY ?` i paràmetres literalment duplicats impedeixen confondre identitats per collation. **Qualsevol fila o error d'esquema bloqueja el reús**, sense excepció silenciosa per migració absent. El control és read-only: no es marca cap pagament, no es cancela cap ordre, no es modifica factura ni assignació. Conserva `IDPAG`, `SOURCE_ID`, `EXPIRES_AT`, `DS_ORDER` i snapshot frozen dels guards previs.

**Límit explícit de concurrència:** no s'ha acreditat que les locking reads i els locks d'operació/ordre es comportin correctament sota tots els aïllaments MySQL i quan ingressa un callback en paral·lel. El test de dues sessions, el diagrama de lock order i la prova de no deadlock continuen **NO EXECUTAT**. Aquest canvi no autoritza reemissions automàtiques després d'un callback tardà: la decisió de banc i la conciliació segueixen sent obligatòries.

## Tests i evidència exacta

**Prova nova versionada:** `sif/tests/run-uc112-grup-bank-evidence-reuse-no-db.php@5e51086ff9c72294e85bab18e93d48dac69d6f20`, connectada a `.github/workflows/uc016-grup-integracio-pura.yml`. El mode complet executa 16 controls (inclou verificació textual de connexió al servei GRUP). Per a l'entorn sense checkout s'ha afegit el mode `--method-only`, que no simula com a PASS l'assert de connexió.

**EXECUTAT amb PHP 8.4.24:** s'ha materialitzat el mètode de producció **literalment extret del blob complet GitHub** `74e7e2d9709b99be9e47fca4be9a15d8fdc29de1` en una classe parcial de prova, i el runner original amb byte hash Git `5e51086ff9c72294e85bab18e93d48dac69d6f20`. Lint de runner i mètode extraït **PASS**; el runner `--method-only` ha donat **15 PASS / 0 FAIL / exit 0**, amb PDO simulat i sense xarxa/BD. Cobreix les cinc fonts, els locks, ordre literal, claim, cua, identitat invàlida, absència de transacció i taula absent. **1 control de cablejat complet NO EXECUTAT en PHP parcial**, encara que la inspecció directa de la classe GitHub confirma estàticament que es crida abans de `reuseIntent()`. No confondre la prova parcial amb sintaxi/executabilitat de tota la classe de 676 línies, ni MySQL.

[Resultats estructurats i SHA](../../05-proves-i-evidencies/UC-112/2026-10-17-owner976-bank-evidence-before-group-reuse.json).

## Dependències, estat i prohibicions

- **GRUP:** correcció implementada en #976; l'altre canvi de la mateixa PR ja havia limitat la cerca a `IDPAG`, exclòs només retirades bancàriament verificades i demanat `FOR UPDATE`.
- **PACK:** el mateix defecte existeix en `RedsysPackPaymentIntentService::existingIntentResult()` de #856 (`032574ecf55c74b2710b76d1ba38ab136421bcb4`). L'he [documentat a la PR propietària](https://github.com/orgmeriemprismacat-del/verifactu/pull/856#issuecomment-6227652808) amb una prova reproduïble esperada, però **no** he creat un patch competidor ni l'he donat per integrat.
- **CURS/USOC:** creador genèric #852, status signat #1019 i motor compartit #976 encara han de superar una promoció selectiva coordinada. Decisions fiscals plurals i UC-115 continuen separades.
- **Configuració i release:** el paquet de #976 ja conté el manifest additiu de **904 fitxers SIF**, amb les quatre classes pures UC-087 procedents de main. L'anterior fotografia de 900 entrades continua vàlida només per al main anterior; no autoritza un paquet P1 sense proves de build.
- **NO EXECUTAT:** MySQL8 i deadlocks, verificació bancària real, webhook HTTP/HMAC Redsys, worker/CHARGE, cobertures F1, correus, PDF/QR, AEAT, DDL/entorns i construcció de release.

**Estat:** IMPLEMENTAT EN BRANCA / PROVAT PARCIALMENT SENSE BD / NO MERGED / NO DEPLOY. **UC-112 GLOBAL PARCIAL**. Aquest dossier no supera els NO-GO d'entorn ni la regla de verificació bancària; no s'ha fet cap merge, FTP, migració, activació de flags o pagament real.
