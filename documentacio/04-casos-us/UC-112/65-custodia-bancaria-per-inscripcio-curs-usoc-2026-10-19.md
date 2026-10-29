# UC-112/65 · Custòdia bancària per inscripció entre operacions CURS/USOC

**Data:** 19/10/2026. **Candidata:** [PR #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), que reuneix selectivament els codis propietaris #1096, #1098 i #976. Aquesta addenda modifica només la candidata, sense merge a main.

## Escenari funcional que faltava

El guard `assertVerifiedIndividualRetirementStillUnpaid()` implementat als dossiers 62–63 verificava les ordres retirades d'una mateixa `UUID_OPERATION`. Una oferta comercial revalidada o un canvi CURS↔USOC pot construir una **nova** operació després de la retirada verificada de l'anterior. Amb `operation_created=true` no s'activava el guard antic. Si després apareix un callback signat, pagament, claim o cua de l'ordre cancel·lada **d'una altra operació de la mateixa inscripció**, el checkout nou no la podia identificar abans d'emetre una altra `DS_ORDER`.

## Codi implementat en candidata

Afegit `RedsysCoursePaymentIntentService::assertRetiredEnrollmentOrdersStillUnpaid(PDO, idpag, inscriptionId)`, invocat tant en `createUsingTrustedContext()` (CURS) com en `createUsocIntent()` (USOC), **després** del `lockAndAssertUnclaimed()` que bloqueja la matrícula SIF i **abans** del preparador comercial i de qualsevol nova intenció bancària.

- Consulta `redsys_payment_intent i INNER JOIN redsys_verified_intent_retirement r ON r.UUID_INTENT=i.UUID_INTENT`, amb `i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')` i `i.SOURCE_ID=?`, `ORDER BY r.UUID_OPERATION,r.UUID_INTENT FOR UPDATE`.
- La ruta té l'índex ja existent `idx_redsys_intent_source (SOURCE_TYPE,SOURCE_ID)` a `2026_06_19_000002_create_redsys_payment_intent.sql` i el PK `UUID_INTENT` del ledger. **No es prepara DDL ni migració addicional.**
- Contrasta que la procedència guardada coincideixi amb el tipus original i que la identitat de l'operació sigui vàlida. Agrupa per `SOURCE_TYPE|UUID_OPERATION` perquè tots els intents retirats d'aquella operació es comprovin un sol cop.
- Per a cada grup invoca el guard existent `assertVerifiedIndividualRetirementStillUnpaid()`. Aquest exigeix identitat del pagador i inscripció, ordre antiga `CANCELLED`, prova immutables de retirada, verificació final UTC, hash del snapshot i absència d'evidències a les cinc fonts bancàries **de totes les ordres antigues**, fins i tot si corresponen a una altra operació comercial.
- Si no hi ha cap retirada anterior, la primera compra segueix endavant sense exigir una retirada fictícia. La manca de taula/esquema o un error SQL **no** s'interpreta com a absència de pagaments.
- Les barreres addicionals específiques de reús en la mateixa operació es conserven. No s'altera el reús PENDING, la fiscalitat, el worker, els receptors o la matrícula.

## Regressions de codi

Ampliat el PDO sintètic del runner `sif/tests/run-uc112-specialized-bank-reuse-no-db.php` per reproduir el JOIN per inscripció, retirades de CURS i USOC, absència d'històric, aparició de pagament o cua tardans a una altra operació, prova del snapshot falsejada, error de ledger i manca de transacció. Dues comprovacions de fonts obliguen a executar el gate **abans del staging** en els dos canals. Corregida alhora una asserció del runner que encara buscava el nom antic `assertUsocVerifiedRetirementStillUnpaid` ja substituït pel guard compartit.

**Verificació prevista:** PHP runner focalitzat de la candidata, eventuals mutacions PDO, dues sessions MySQL8 i callback signat. **NO EXECUTATS en aquesta addenda:** els PHP complets ni les 12/37 subprocessos, MySQL/Redsys, worker/CHARGE/factura, AEAT, SMTP, DEV/PRE. Les comprovacions estructurals no són proves bancàries executades.

**Estat:** funcionalitat **IMPLEMENTADA EN CODI DE CANDIDATA**, encara no integrada a main ni acreditada en entorn. Política `DEC-UC112-RENEWAL` immutable; UC-115 PAUSADA. Cap merge, DDL, flags, FTP, dades ni desplegament.
