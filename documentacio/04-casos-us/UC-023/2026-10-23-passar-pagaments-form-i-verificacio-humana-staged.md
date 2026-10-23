# UC-023 · Passar pagaments: selector contextual i verificació bancària humana (23/10/2026)

**Desenvolupament acotat en branca:** `feat/uc023-passar-pagaments-human-review-form-20261023` apilada damunt de la decisió [#1234](https://github.com/orgmeriemprismacat-del/verifactu/pull/1234), base `cf4a102497c417536f69d527e9811b2da2ccb8d0`. **Main consultat:** `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. **UC-023 global PARCIAL/NO-GO.** Sense merge, desplegament, DDL executat, canvi de flags o proves d'entorn.

## Contracte vigent

Decisió aprovada `DEC-PASSAR-PAGAMENTS-2026-10-23-01`: origen **TPV, BBVA o Caixa**; referència de TPV `DS_ORDER`, transferències `REFERENCIA_BANCARIA`; ajuda contextual amb instruccions de localització; confirmació explícita de comprovació humana als bancs; receptor original, entitat guardada per ID o dades fiscals alternatives; **un sol receptor fiscal per CHARGE**.

**Diferència de naturalesa de prova:** aquesta confirmació és una **declaració atribuïda de l'operador que ha consultat el banc**, NO una atestació electrònica originada al banc. No hi ha cap prova de cobrament acreditada criptogràficament pel banc per marcar `CONFIRMED` a `payment_transaction` pel sol clic. El contracte Ed25519 de #1228 continua sent una altra font **segregada**, no s'ha de falsificar. L'autorització de convertir aquesta revisió humana en prova suficient per a l'emissor F1 requereix un **adaptador SIF explícit i amb rols**, sota locks i comprovació de cobertura, no un reenviament directe de `bank_review_confirmed=true` al gate #929.

## Implementat ara (només fitxers nous, sense escriptors econòmics modificats)

1. `intranet/PassarPagamentsUc023FormPolicy.php`: valida sessió/autorització derivada al servidor, import exacte sense floats, data, origen `TPV|BBVA|CAIXA`, referència, checkbox de banc i declaració fiscal visible. Rebutja `actor_id`, `verified_by`, MAC i timestamps pretesament autoritatius del navegador. TPV retorna **només** `RECONCILE_TPV`; BBVA/Caixa retorna `RECORD_HUMAN_BANK_REVIEW`. Cap `createPayment` o `issueInvoice` ni estats `CONFIRMED`.
2. `intranet/js/passar-pagaments-uc023-form.js` + `intranet/templates/inscripcions/pagaments/uc023-passar-pagaments-form.fragment.html`: fragment **staged** desconnectat de l'endpoint, amb etiqueta i ajuda `?` contextuales, camp netejat en canviar d'origen, checkbox desmarcada i requisit per transferència, canvis de modes fiscals i hook d'entitat guardada. Accesibilitat bàsica `aria-expanded`/labels. La cerca d'entitats necessita un lector de servidor autoritzat i un snapshot real; el callback només passa l'ID, no autoconfirma dades.
3. `sif/src/Service/ManualHumanBankReceiptReviewPolicy.php`: deriva una identitat i un `facts_sha256` canònic, vincula context comercial `ID_INSC/IDPAG/UUID_OPERATION`, número de comanda idempotent i usuari/rol autenticats al servidor, referència bancària i hash de document privat opcional. Marca explícitament `OPERATOR_BANK_VIEWED`, `bank_provider_signed=false`, `creates_invoice=false`, `creates_payment=false`.
4. `sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql` (DDL NOMÉS versionat) + `sif/src/Repository/ManualBankHumanReviewRepository.php`: taula InnoDB append-only amb `UNIQUE(REVIEW_KEY)` i `UNIQUE(COMMAND_ID)`, snapshot JSON+SHA256, data/actor, checks d'entorn i bandera **OFF** `SIF_UC023_HUMAN_BANK_REVIEW_ENABLED`, claus recomputades a partir de banc, compte i referència. Escriptura i auditoria `SifAuditEventRepository` en transacció *del caller*, cap BEGIN/COMMIT propi. Repetició exacta reutilitza la mateixa revisió; canvis de clau/import o comanda → 409/REVIEW.
5. Regressions pures versionades: `intranet/tests/uc023-passar-pagaments-form-policy-test.php` (**28 casos previstos**), `intranet/tests/uc023-passar-pagaments-form-no-browser.test.cjs` (**16 casos previstos**), `sif/tests/run-uc023-human-bank-review-policy-pure.php` (**17 casos previstos**).

## Mapa del procés i límit de comptabilització

- Operador comprova BBVA/Caixa → omple la referència real i reconeix la comprovació → formulari normalitzat → servei de revisió humana append-only (encara pendent de cablejar amb el consumidor real). **Això només registra una revisió, no registra diners.**
- En un segon pas del futur consumidor, el SIF ha de verificar l'evidència humana original, rols, receptor, cobertura i absència de rebut ja registrat. Si hi ha factura existent: via UC-002. Si no hi ha factura i està fiscalment aprovat: emissor F1+CHARGE+assignacions de #929/#1228. **No hi ha avui cablejat executiu entre el nou registre humà i l'emissor #929, que continua exigint atestació externa.**
- TPV → sempre `RECONCILE_TPV`: #916 tracta diagnòstic; Redsys signat/cua i informació SIF decideixen el següent pas, mai el clic humà ni un segon CHARGE.
- Receptor fiscal diferent → entitat guardada per ID (font `intranet.entitats`) o entrada manual; nova previsualització/confirmació UC-069/087. Si la F1 ja existeix → no modificar el receptor original, derivar a rectificativa quan pertoqui. IDPAG amb receptors diferents → separar els pagaments.
- El consumidor real `intranet/ajax/alumnes/efectuarPagament.php` continua a **503 incondicional**. No es toca `intranet/js/alumnes-pagaments.js`, de propietat de la integració #903, ni cap pantalla original/codi-drive.

## Proves i evidències

**Comprovació estàtica remota sobre GitHub (primera iteració):** 18/18 invariants de lectura de fitxers PASS: SQL 18 columnes/18 placeholders i totes declarades, unicitat `REVIEW_KEY/COMMAND_ID`, un únic PDO extern, no `createPayment`/emissió, clau original recomputada, absència de falses signatures bancàries, distinció TPV/banc, permissions i separació de consumidor. **Això no és `php -l` ni prova nativa.**

**PROVES PHP i Node pures:** runners creats però **NO EXECUTATS en aquest torn**. **PROVES D'ENTORN** MySQL8, dues sessions, banc real, SIF HMAC, navegador, TPV, AEAT/PDF/QR, FTP i desplegament **EXPRESSAMENT AJORNADES**. No declarar GO ni marcar els tests com superats sense execució.

## Dependències per tancar UC-023 global

- La integració real de `Passar pagaments` i de la consulta d'entitats, amb sessió/CSRF/HMAC, ha d'absorbir el fragment i els controls en el front propietari; mantenir els 503 fins a l'acceptació global i no reparar l'endpoint legacy de GET.
- El flux #929/#1228 ha de reconèixer una **evidència de revisió humana** mitjançant una política fiscal/econòmica explícita i segura, sense representar-la com a `BANK_RECONCILIATION` signada externament. Aquesta PR no canvia #929 ni #1228.
- Cal harmonitzar deduplicació de referències homònimes entre bancs/comptes, identitat de compte si hi ha més d'un dins de la mateixa entitat i justificants bancaris no sempre únics. Conflictes → REVIEW, no CHARGE.
- #1233 gestiona el treball de pantalla; #903 UC-002 consumidor; #916 diagnòstic TPV; #929/#1228 primer F1; #1022/#1145 diagnòstic; #1139 exclou aquesta adaptació de UC-052. **Fiscalitat de receptor alternatiu: PENDENT VALIDACIÓ FISCAL.**

**Estats:** DECISIÓ DOCUMENTADA EN BRANCA #1234; CANDIDATA D'INTERFÍCIE I REVISIÓ HUMANA IMPLEMENTADA EN BRANCA; consumidor i primer F1 manual amb evidència humana = **PENDENT INTEGRACIÓ**; proves d'entorn ajornades; `main` i runtime intactes.
