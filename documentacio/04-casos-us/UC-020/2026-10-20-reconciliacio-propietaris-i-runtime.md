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

## Addenda d'implementació 20/10/2026 — tarifes amb ID desbordat i preflight de denegació USOC

**Dues correccions de codi efectivament publicades en fonts canòniques de branques propietàries, no en main:**

1. **#1162, commit `d5b69ca43da0b811dbde1f782b1ddfef212c30f2`:** `LegacyPrismaStudentPriceSnapshotResolver.php` blob `2eda2cef8e9e93d2de567f2accf1e2140abb29f1` impedeix el cast de `ID_PREU` desbordat a `PHP_INT_MAX`, i comparteix la comprovació validada amb la ruta USOC denegada. Sobre **la classe PHP completa i byte-idèntica**, prova `run-uc020a-historical-tariff-id-bounds-offline.php@6d198f6880269ec91d3975798ad36cbe1d9c85cd`: **22/22 PASS**; abans, **16 PASS / 6 FAIL**. També s'ha **reexecutat** la regressió PDO prèvia `run-uc020a-pdo-modes-offline.php` amb el codi nou: **32/32 PASS**. Sintaxi PHP correcta, sense MySQL ni consulta real. [Dossier](2026-10-20-historical-tariff-id-bounds.md) · [evidència](../../05-proves-i-evidencies/UC-020/2026-10-20-ap-price-id-boundary-22-pass.md).
2. **#1052, commit `195431c7c433442b6708bc9390d4bc23d2a57830`:** `UsocSecretaryDenialOffer.php@e82eb4c77330805218d1727547414aab7e90f7bf` exigeix èxit de les quatre lectures SIF d'efectes financers abans de denegar USOC, i de les lectures de tarifa, antecedents AP, oferta i INSERT de Secretaria. **64/64 PASS** PHP local executant el fitxer complet i les dependències reals `SifException`/`DecimalAmount`, amb PDO sintètic; `php -l` dels quatre fitxers PASS. [Dossier del front #1052](https://github.com/orgmeriemprismacat-del/verifactu/blob/195431c7c433442b6708bc9390d4bc23d2a57830/documentacio/04-casos-us/UC-020/2026-10-20-usoc-denial-offer-pdo-failclosed.md). El fitxer és també present a #976 però **continua amb el blob anterior**; [avís per a reconciliació selectiva](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6285924939). No s'ha duplicat el fix a #976.

**Separar els estats:** PROVAT OFFLINE dels dos canvis, sense certificació de `UsocSecretaryLegacyWriter` transaccional, MySQL, Redsys, WEB/PAY HTTP, factura SIF/PDF/QR/AEAT ni DEV/PRE. El P05/UC-020b conserva decisions documentals, de permisos, retenció i fiscalitat pendents. `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` es manté sense aquests commits. **PARCIAL / NO-GO, no merge ni flags/DDL/FTP/deploy.**


## Addenda 20/10/2026 — writer WEB de Secretaria (UC-020a/UC-019)

**SUPERADA PARCIALMENT** la indicació del tall anterior que deixava `UsocSecretaryLegacyWriter` sense cobertura tècnica pròpia: s'ha endurit **en la PR propietària #1052**, commit [`b51375a7dee77edff0757233b4bdc56238abca36`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b51375a7dee77edff0757233b4bdc56238abca36), encara **no integrat a main**. El nou `sif/src/Service/UsocSecretaryLegacyWriter.php@0aa9425ef9620ea679d814adf886f943f18aab47` exigeix els resultats reals PDO de `pending/sourceRow`, motor InnoDB, `begin/commit/rollback` i dos UPDATE CAS abans de confirmar una aprovació o denegació. Una fallada tècnica és **503**; un 0 o més d'una fila afectada continua **409**. Un commit de resultat desconegut exigeix conciliació abans de notificar.

**Evidència executada a PHP 8.4.24:** **47/47 PASS** sobre el fitxer PHP de producció complet i excepcions SIF reals; test `sif/tests/run-uc020-usoc-writer-pdo-offline.php@73579bdce75b289fc12db0a7f99fd57f00a6acdf`, sintaxi 3/3 PASS, hashes byte-idèntics. El test utilitza un **doble de l'oferta** per provar el writer, mentre la classe `UsocSecretaryDenialOffer` real ja té una regressió 64/64 independent en el mateix front #1052. [Dossier del writer](https://github.com/orgmeriemprismacat-del/verifactu/blob/b51375a7dee77edff0757233b4bdc56238abca36/documentacio/04-casos-us/UC-020/2026-10-20-usoc-secretaria-writer-pdo-failclosed.md).

**Dependència de merge explícita:** #976 encara conté el writer antic `67194b5ee63187416bc172cad8b4fd7e90a2aa0c`. [Avisat #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6287671118); **no s'ha duplicat** el canvi ni s'ha fet cap cherry-pick indiscriminat. `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` continua sense integrar el lot. Prova composta real WEB↔SIF, MySQL transaccional/dues connexions, Redsys, AEAT i decisió documental UC-020b encara **PENDENTS**. NO-GO, sense merge, DDL, flags o desplegament.
