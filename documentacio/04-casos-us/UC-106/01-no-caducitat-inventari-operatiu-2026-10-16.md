> **Nota de vigència, 16/10/2026:** [reauditoria de main@b33d94f7](02-reauditoria-main-2026-10-16.md). **SUPERADA PER aquest tall** la qualificació de #933/#900/#937/#938 i DEC-UC106 com a no integrades. Aquest document conserva evidències històriques; consultar la reauditoria per a pendents i proves actuals. UC-115 continua PAUSADA; cap GO operatiu ni desplegament.

# UC-106 · Inventari operatiu de caducitat acadèmica (16/10/2026)

**Estat: EN BRANCA #933 · PARCIAL / NO-GO**. Tall de partida `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` i `#933@6c0fd2cb20e66af52e514f2e10b7da163e6cecc5`. La publicació d'aquest annex **no** equival a merge, prova d'entorn, desplegament ni activació.

## Decisió vigent, límits i antecedents

- [DEC-UC106-2026-10-16-01](../../../00-control/01-governanca/registre-decisions.md), registrada a la **PR #933** però **encara no a `main`**: l'alta vàlida conserva `inscripcions.ID` i `IDPAG` després d'abandonar un checkout, de no pagar o de caducar una **intenció Redsys**. No hi ha baixa ni caducitat acadèmica automàtica pel simple impagament.
- **UC-115 PAUSADA**: l'alta no promet plaça reservada ni implica executor d'aforament. La baixa administrativa motivada és diferent d'una purga automàtica de pendents. Qualsevol interpretació antiga que feia dependre la continuïtat de la matrícula de reservar/alliberar una plaça queda **SUPERADA PER DEC-UC106-2026-10-16-01**, sense esborrar la fitxa o UML històrics.
- [DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01](../../../00-control/01-governanca/registre-decisions.md): persistència del **número** `IDPAG`; no és reserva de seient ni càrrec econòmic.

## Recorregut real i errors pendents

1. `web/ajax/enviarInscripcio.php` reserva el número, envia recuperació/secretaria per SMTP abans de l'INSERT i persisteix `inscripcions`. Una fallada d'SMTP pot consumir IDPAG; un resultat SQL incert s'ha de reconciliar **sense repetir cegament** l'alta. El writer és responsabilitat de [#900](https://github.com/orgmeriemprismacat-del/verifactu/pull/900); el mutex i els dos POST concurrents, de [#937](https://github.com/orgmeriemprismacat-del/verifactu/pull/937) / UC-107.
2. Els lectors de pagament WEB `ajax/mostrar_pagina_pagament_automatic.php`, `PagamentCursAutomatic.php` i `inc/JasomNovicePaymentGate.php` són endurits per #933: un `IDPAG` de CURS amb una segona inscripció —també inactiva— falla tancat. Els lectors CURS no poden admetre `TIPUS_INSC='T'`; el selector manté M només per a CURS. No crear una segona matrícula per salvar el 409.
3. PAY/SIF reconsulta la mateixa matrícula a `LegacyCourseSnapshotRepository.php` abans de `RedsysCoursePaymentIntentService.php`. **Pendent #933 + #938:** el lector SIF té el `NOT EXISTS`, però encara no exclou explícitament TALLER. Preservar precision monetària de `main` i USOC de [#938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938), sense copiar-ne cap fitxer complet a cegues.
4. **Dos rellotges diferents:** `sif/src/Service/RedsysPaymentIntentService.php` de `main` ja crida `assertUnexpiredExistingIntent()` en reús PENDING i recuperació de duplicate-key. `RedsysCoursePaymentIntentService.php` exigeix intenció pendent vigent o deriva a reconciliació. En canvi `RedsysCoursePaymentStatusService.php` retorna en alguns casos `PENDING` sense rellegir `EXPIRES_AT`. És una incoherència de *presentació/estat d'intenció*, no una autorització per anul·lar la matrícula. Coordinar amb [#935](https://github.com/orgmeriemprismacat-del/verifactu/pull/935) (UC-112) i UC-014, sense una implementació competidora.
5. Callback signat, worker, `payment_transaction`, assignació, factura, PDF/QR, AEAT i outbox de cobrament són posteriors. La seva existència no demostra que el pagament després d'un abandonament haja arribat a bon terme ni que haja reservat plaça.

## Nou artefacte de diagnòstic (sense executar sobre cap BD)

- [`web/database/diagnostics/UC106_ACADEMIC_EXPIRY_INVENTORY_READ_ONLY.sql`](../../../web/database/diagnostics/UC106_ACADEMIC_EXPIRY_INVENTORY_READ_ONLY.sql): cinc consultes `SELECT` sobre `DATABASE()`, `@@GLOBAL.event_scheduler` i els inventaris `information_schema.TRIGGERS`, `EVENTS`, `ROUTINES` del **schema WEB actual**. Mostra noms i classificació de coincidència textual, **no** cossos ni cap dada d'alumnes.
- [`web/tests/uc106_academic_expiry_inventory_readonly_test.cjs`](../../../web/tests/uc106_academic_expiry_inventory_readonly_test.cjs): contracte estructural que exigeix cinc `SELECT`, cap DML/DDL, tres fonts de metadades i filtres de schema. **Executat en V8 amb adaptadors de lectura sobre els blobs exactes de GitHub: 18/18 assercions PASS**, 0 canvis a BD. No és parser SQL, prova MySQL ni `node` CLI sobre checkout complet.
- Procedència: tots dos fitxers són nous i **sense contrapartida funcional a `original/` ni `codi-drive/` identificada en el contrast UC-106**; no s'ha editat cap dels orígens. El diagnòstic `UC106_SHARED_IDPAG_READ_ONLY.sql` existent a #933 és complementari (identitat/duplicats), no substituït.

## Ús futur i què NO pot certificar

**NO EXECUTAT.** Quan hi haja autorització operativa, obrir una connexió **exclusivament de lectura** a la BD WEB de l'entorn designat (no assumir que és la de PAY), comprovar que `DATABASE()` correspon a `web_dev`, `web_pre` o, només quan s'autoritze, la BD productiva efectiva; llançar les cinc consultes per separat, arxivar resultats sense secrets i revisar cada element classificat com `DIRECT_TEXT_MATCH`, `REVIEW_INDIRECT_EFFECTS` o `DEFINITION_NOT_VISIBLE`. L'absència de resultats pot derivar de permisos o d'un schema incorrecte.

Aquest inventari **no detecta crons de panell d'hosting, Task Scheduler, scripts PHP/CLI, workers en altres hosts, esdeveniments de BD diferents, SQL dinàmic ni baixes executades manualment**. S'han de contrastar configuració real, codi d'escriptors, logs i dues sessions de prova; mai concloure que «no hi ha expiració» perquè les vistes d'Information Schema retornen zero files. Tampoc autoritza una migració, un flag, una baixa de matrícula o l'execució de proves ajornades.

## Proves i criteris de sortida

| Verificació | Estat |
| --- | --- |
| WEB/PAY #933, regressió estructural `uc106_course_idpag_uniqueness_test.cjs` | **PASS 39/39** en V8 sobre els 4 blobs exactes obtinguts de GitHub (no Node CLI ni PHP real) |
| Nou inventari SELECT-only i referències de schema | **PASS 18/18** en V8; cinc sentències SELECT (no MySQL) |
| PHP pur de lector SIF i pagament diferit | **PASS històric 8/8 + 8/8** publicat a #933, no reexecutat sobre el HEAD posterior de la vista/selector |
| Sis integracions MySQL, cas TALLER al lector SIF i índexs físics | **NO EXECUTAT**; coordinació #938 |
| Dos POST concurrents, SMTP, recuperació postcommit, `ID_INSC/IDPAG` original | **NO EXECUTAT**; #900/#937 |
| Caducitat i reconciliació de `DS_ORDER`, callback, worker, factura única/cobertura | **NO EXECUTAT**; #935/UC-014 |
| Inventari a hosting, crons externs, dades WEB/DEV/PRE, Redsys sandbox i E2E | **NO EXECUTAT**; autorització futura separada |

**Conclusió:** aquesta contribució acredita un inventari *preparat* i un contracte estructural **provat**, però no acredita la inexistència de caducitat operativa ni el pagament E2E d'una matrícula antiga. **UC-106 PARCIAL / NO-GO**. Preservar la [revalidació principal](00-auditoria-i-consolidacio-2026-10-15.md), la [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) i la [prova offline](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). Sense merge, desplegament, FTP, migració o flags.
