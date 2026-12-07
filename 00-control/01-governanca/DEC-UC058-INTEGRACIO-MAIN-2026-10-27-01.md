# DEC-UC058-INTEGRACIO-MAIN-2026-10-27-01 — Integració condicionada a completitud del codi

**Data:** 27/10/2026  
**Estat:** ACORDADA expressament per la responsable per a integració **si el codi de la UC-058 està implementat complet**.  
**Origen literal:** «REVISA SI EL CODI ESTÀ IMPLEMENTAT COMPLET. SI HO ESTÀ INTEGRA-HO AMB EL MAIN».  
**Àmbit:** UC-058 i les dependències postcommit estrictes UC-002/023/047 de la PR #1331.

## Criteri i comprovacions de completitud de codi

La candidata #1331 ja cobreix CURS/PACK/GRUP/compra REGAL/USOC i el rebut manual original després del COMMIT; el productor fiscal i el consumidor SMTP romanen separats. Les dues rutes noves `Uc002OrdinaryManualReceiptPostcommitRuntime` i `Uc023FamilyPostcommitRecovery` es connecten sense duplicar CHARGE, F1, journal fiscal ni encolament. El gating d'entrada i els `503/410` existents continuen intactes; les variables de notificació i escriptura WEB són OFF per defecte. El manifest declara les fonts requerides, les 21 suites offline estan versionades i els workers no reenvien `SENDING` ambigu.

Revisió de 27/10: el worker privat rebutja SQLSTATE d'error en `fetch()/fetchAll()`; la consolidació amb UC-111 manté el control de 2+ files per clau idempotent al `NotificationOutboxRepository`, sense confondre una lectura PDO fallida amb absència. El manifest PAY conserva les rutes UC-111 de main i les dues rutes UC-002/023 de #1331; el registre de decisions integra les dues decisions UC-058 sense duplicar entrades d'altres fronts.

La revisió de **completitud de codi** és de fonts, cobertura i integració de dependències. **No acredita qualitat funcional E2E**: les 21 suites offline completes sobre el nou HEAD, MySQL8, concurrència, HTTP, SMTP, builder PAY i entorns continuen sense execució valida del conjunt. Els checks remots GitHub de 27/10 són FAIL sense passos de test visibles; **mai comptar-los com a PASS ni com a regressions demostrades**. Conserva la planificació de #1239.

## Regla de lliurament

Amb la comprovació del codi i la reconciliació selectiva respecte de main, l'encàrrec autoritza **només la fusió de codi/documentació per PR** de la unitat UC-002/023/047/058, condicionada a absència de pèrdues de fitxers, cap duplicat de decisions o manifest i conservació dels fences. Les validacions d'entorn segueixen ajornades. **No autoritza** DDL, FTP, SMTP, activació de flags, retirada del hard-503/410, nous cobraments ni declaració PROVAT/VERIFICAT/DESPLEGAT. Cap nou criteri fiscal.

**Alternatives descartades:** merge cec de #1218/#1221/#969/#1020 amb executors duplicats; sobreescriure el manifest o les decisions de main; repetir F1/CHARGE per una fallada postcommit; tractar checks estructurals com a proves PHP E2E.

**Traçabilitat:** [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), [decisió conjunta 24/10](DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md), [dossier de tall del codi](../../documentacio/04-casos-us/UC-058/2026-10-27-tall-final-implementacio-i-gates.md), [validació ajornada #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Estats:** DOCUMENTAT / CODI IMPLEMENTAT EN CANDIDATA; proves del nou HEAD no executades íntegrament; VALIDAT EN DEV NO; DESPLEGAT NO. La incorporació a main només es podrà declarar després de consultar el SHA de merge i el resultat real.
