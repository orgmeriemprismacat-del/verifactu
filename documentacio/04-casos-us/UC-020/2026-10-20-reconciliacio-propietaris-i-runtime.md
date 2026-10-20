# UC-020 — Consolidació selectiva dels fronts executables sense fer merge

**Tall verificat:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`; **`main`** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Aquest dossier és d'enllaç entre PR, no una integració feta a `main`**. S'ha treballat directament sobre les branques propietàries amb commits de codi i regressions, evitant dues implementacions concurrents del mateix servei.

## Codi implementat i procedència

| Domini / font canònica | Estado verificat | SHA i prova |
| --- | --- | --- |
| UC-020a fallback Carnet Jove → AP → ordinària | **INTEGRAT `main`** | #1013, amb fallada SOAP separada de denegació; cap canvi en aquest tall |
| UC-020c/d claim i promocions, snapshots WEB→SIF | **INTEGRACIÓ PRINCIPAL `main`** | #1097; l'E2E amb Redsys i comprovació fiscal segueix pendent |
| Readers AP SIF, política V2, validador comercial, mutex, pagador escolar, revocacions, saldo | **EN BRANCA #1162, NO INTEGRAT** | HEAD `5716017cce2b689e3511aad011b1548f71de4bdc`; regresions PDO/propietats prèviament documentades al seu dossier, sense alterar el checkout |
| Checkout AP / reconeixement d'intencions i transaccions PDO | **ADAPTAT A LA BRANCA PROPIETÀRIA #1060, NO INTEGRAT** | Commit `f379225153f9910ee9ce2072eb60619ed57b07e5`, blob `c7b014599d7465ffe49d60736737a1280c901029`; [dossier de la branca propietària](https://github.com/orgmeriemprismacat-del/verifactu/blob/f379225153f9910ee9ce2072eb60619ed57b07e5/documentacio/04-casos-us/UC-020/2026-10-20-checkout-owner-pdo-contract.md) i runner `e0c9ac34946aff5c018e06161e4dd4ab1bb93050` |
| Repositori d'intencions Redsys compartit | **ADAPTAT A LA BRANCA PROPIETÀRIA #976, NO INTEGRAT** | Commit `01f2afa79cf1d13ae549eb60b24f9f0794a7417b`, blob `931752d2db5a2b5df756b08d7ee5ea3ce25bf127`; [dossier de la branca propietària](https://github.com/orgmeriemprismacat-del/verifactu/blob/01f2afa79cf1d13ae549eb60b24f9f0794a7417b/documentacio/04-casos-us/UC-020/2026-10-20-redsys-intent-repository-owner-pdo.md), runner `2b830e4094d89124eb6bb6a512e9e7b76a527223` |
| Claims F1 abans de cobrament | **IMPLEMENTAT EN BRANCA #1143, NO INTEGRAT** | HEAD `90573c1a645255cdbd2dfc20cf7bcfd3aa85399d`; `InvoiceBeforePaymentCoverageRepository.php` blob `626465619a99e0cb5bd96f509ee42013b176262a` |
| Historial WEB AP/Jornada, preview, PriceGuard | **PARCIAL EN BRANQUES #1156/#963/#1052** | No s'han duplicat ni fusionat els seus fitxers; cal contrastar-los amb `main` abans d'integrar |
| Descomptes documentals sensibles UC-020b | **PARCIAL EN BRANCA #973 / P05 `main` DESACTIVAT** | No hi ha encara aprovació suficient de categories 5–8, política per expedient, permisos, retenció, textos públics, fiscalitat i compatibilitat comercial. No promoure un executor insegur |

## Evidència real del treball d'aquest tall

- **#1060 — 47/47 PASS**, PHP 8.4.24, sense BD, sobre els sis mètodes de PDO/conciliació/transacció extrets **byte-idènticament** del nou servei complet; checksums/longituds documentats. `php -l` del runner i l'extracte PASS. El **fitxer complet de 769 línies no s'ha executat localment** en aquesta passada; el runner versionat carrega l'original complet via autoload quan tingui un runner GitHub operatiu. `beginTransaction/commit/rollBack` falsos ja no es consideren resultats correctes. Aquesta prova NO acredita cobrament real ni commit físic.
- **#976 — 70/70 PASS**, PHP 8.4.24, sobre el **fitxer PHP de producció complet** SHA `931752d2db5a2b5df756b08d7ee5ea3ce25bf127`, verificat per `git hash-object`; sintaxi del fitxer i test PASS. Proven `prepare/execute/fetch/fetchAll/fetchColumn/rowCount` silenciosos i excepcions, SQLSTATE, clau duplicada que continua propagant-se, `FOR UPDATE` i fallback retirement només amb error conegut. Cap MySQL real.
- **Concurrència de branques #976:** després del nostre commit `01f2afa...`, el HEAD ha avançat a `b8c80221987e671bd1da4263936500a2bb272b51`; la comparació mostra **2 commits descendents només a `LegacyGroupInvoicePayloadBuilder.php` i el runner monetari GRUP**. La nostra correcció del repositori Redsys hi continua present: no s'ha forçat ni reescrit l'HEAD.
- **CI:** no s'ha acreditat cap run amb passos PHP executats per al commit nou; la fallada antiga de GitHub Actions amb `steps=[]` a #1162 és **NO EXECUTAT/NO VERIFICABLE**, no una regressió PHP. No transferir PASS de proves locals a una integració del checkout.

## Recorregut conjunt i recuperació per validar abans de GO

`WEB preview i POST/CJ fallback (#1013 + fronts WEB)` → `PAY/endpoint signat course-intent` → `historial i tarifa AP autoritatius (#1162)` → `mutex matrícula i bloqueig de pagador escolar (#1162)` → `verificació documental UC116 (#1060/#1098) i cobertura F1 (#1143)` → `conciliació de saldo SIF (#1162)` → `validació comercial (#1162)` → `intencions Redsys sota regla idempotent (#1060/#976)` → `commit verificat o 503 + conciliació` → `callback/rebut/factura/AEAT, segons els productors ja propietaris`.

**Errors i recuperació que encara requereixen E2E real:**
- consulta WEB o SIF indisponible: no transformar error en elegibilitat falsa o ordre lliure;
- reintent mateixa DS_ORDER: reutilitzar només l'intent immutable encara apte, mai ocultar una notificació bancària pendent;
- commit incert: no tornar `INTENT_CREATED` sense evidència, ni crear un altre DS_ORDER abans de conciliació;
- claims F1 existents: no fer una segona emissió; revalidar factura i assignacions;
- promocions ACUM0/1 i paquet de línies: imports/conceptes congelats, fiscalitat i QR/AEAT comprovats abans d'obrir els gates;
- categoria documental 5–8: mantenir 503/NO-GO mentre faltin decisions i custòdia/autorització.

## Blocadors no resolubles només amb aquesta implementació offline

**Decisions funcionals/fiscals pendents:** catàleg i elegibilitat UC-020b, fonts d'evidència i retenció, permisos i text públic/PII, compatibilitats amb promocions, cotització exacta i canvi de preu després de factura, validació fiscal i protecció d'outbox. No són defectes que puguem resoldre inventant polítiques o habilitant flags.

**Comprovacions físiques ajornades expressament:** motors i migracions MySQL/InnoDB, dues sessions simultànies, HTTP/HMAC/CSRF, SOAP de Carnet Jove, Redis/worker/outbox, SMTP, Redsys sandbox/callback/replay, factura SIF/PDF/QR/AEAT, permisos/grants, DEV/PRE/PROD, backups i recuperació. Cap test d'aquesta mena s'ha intentat en aquesta passada.

**Estat final d'aquest tall:** codi corregit/provat en fonts propietàries, sense duplicats; **UC-020 GLOBAL PARCIAL / NO-GO** fins a decisions aprovades, reconciliació selectiva i evidència conjunta. **No s'ha fet merge, push a `main`, DDL, migració, FTP, desplegament, SMTP real, cobrament ni activació de flags**.