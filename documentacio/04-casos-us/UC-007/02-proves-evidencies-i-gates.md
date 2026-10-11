# UC-007 · Evidències, dependències, reorganització i gates

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


**Auditoria parcial executada:** 09/10/2026. **Base:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. **No és acta d'acceptació de runtime o producció.**

## 1. PR i procedència comprovades

| PR | Estat consultat a GitHub | Decisió |
|---|---|---|
| [#135](https://github.com/orgmeriemprismacat-del/verifactu/pull/135) | closed/merged 04/10/2026 | Conservar a main; no duplicar els canvis |
| [#191](https://github.com/orgmeriemprismacat-del/verifactu/pull/191) | closed/merged 04/10/2026 | Conservar consulta de rectificatives i read model |
| [#219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219) | open/draft, `mergeable=false`; `compare main...head`: **253 ahead / 193 behind** i 59 fitxers canviats | NO MERGE global: ports selectius revisats |
| UC-001 #281/#283 | classes `intranet/` compartides ja presents a main | Reutilitzar-les, no copiar un segon client/guard |

**Col·lisió estructural crítica:** #219 modifica `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/`, rutes de l'estructura vella ara preservades a `documentacio-pendent-validacio/`; la nova documentació contrastada és `documentacio/04-casos-us/UC-007/`. Un merge indiscriminat restauraria rutes inadequades.

## 2. Modificacions realment executades a la branca petita

1. `sif/src/Service/InternalInvoiceScopeResolver.php`: salvada de #219 la defensa de configuracions FULL/MINIMAL solapades i límit de longitud. **Variació conscient respecte #219:** `strlen` limita a **80 bytes**, de forma conservadora i sense necessitat de `mbstring` només per a la validació de rol (la suite global SIF pot continuar requerint l'extensió).
2. `sif/tests/Unit/InternalInvoiceScopeResolverTest.php`: port de dues proves addicionals de #219, sense altres modificacions del runner.
3. `documentacio/04-casos-us/UC-007/`: README, fitxa/inventari, UML/traçabilitat i aquest dossier, **nous**; cap còpia massiva del passat.

**Font identificada per SHA de blob a main:** guard `92736a42062b4a280c207be00d3b67c03f49ef0b`; test `c7adb4a3381044bed6743ba7b7a7d7a5ce7673be`. **Orígens PR #219:** guard `62fe7c967c8fc84c7162066617e98bb84918d90e`; test `879aece6581b21d3a85f2a9f63e293df89d88587`. El guard ajustat a 80 bytes té blob `9b684ed9da47c893265ac65fc1ebaf107f480f27`.

## 3. Prova local executada, límits i incidència d'infraestructura

**Tipus:** prova de lògica PHP **aïllada** del guard modificat i dels cinc mètodes de prova, amb stubs mínims de `SifException` i `Assert`, no execució de la suite completa del checkout GitHub.

**Execució 1:** `php -l` sobre els quatre fitxers de la reproducció: sense errors sintàctics. Els cinc tests no van poder començar la lògica perquè PHP CLI local no tenia `mbstring`: `undefined function Prisma\Sif\Service\mb_strlen()`; **0/5, bloqueig d'entorn detectat**, no PASS.

**Execució 2:** després de substituir només la comprovació del rol per `strlen((string) $role)` al guard:

| Test del guard | Resultat del harness local |
|---|---|
| `testFullRoleResolvesTrustedInternalAllScope` | PASS |
| `testMinimalRoleResolvesMinimalProjection` | PASS |
| `testOverlappingFullAndMinimalRoleConfigurationFailsClosed` | PASS (403) |
| `testOverlongConfiguredRoleFailsClosed` | PASS (403) |
| `testUnknownRoleAndMissingActorFailClosed` | PASS (403) |

**Resultat acotat:** `5 passed, 0 failed`; `php -l` PASS. La prova local s'ha executat sobre una reproducció textual del guard, no sobre un checkout autenticat del repositori. No atorga PASS a `sif/tests/run-tests.php`, tests d'integració, CI, MySQL, navegador ni preproducció.

**CI heretada #219:** reportava workflow `uc007` run `37804928215`, job `113406591220`, 0 steps i logs no recuperables; classificació **CI INFRASTRUCTURE BLOCKED / TESTS NOT STARTED**. És una evidència històrica sobre un altre HEAD. Cal revisar CI del nou PR de manera independent.

## 4. Fitxers candidats que NO es mouen en aquest lot

| Procedència | Acció | Raó/gate |
|---|---|---|
| `original/intranet/` | Conservar immutable | Base històrica (i incompleta quant a pàgines arrel) |
| `codi-drive/intranet-actual/alumnes-factura.php`, `alumnes-mostrar-alumne.php` i `js/*.js` | Mantenir com a còpies de contrast | Migrar només amb asset, ruta, AJAX, flags, rol i tests navegador coordinats |
| `codi-drive/intranet-actual/ajax/alumnes/{sifFactures,sifDocument,consultaUsuarisFacturaRelacionada,mostrarTotesFacturesUsuari_Factures,descarregaFactura}.php` | Candidates a `intranet/ajax/`, NO promogudes | Comparar amb adapters UC-001 i UC-042, POST/origen/CSRF, dependències, resposta binària i fallbacks |
| `codi-drive/intranet-actual/Intranet.php` | NO moure fitxer sencer | Classe gran i compartida amb UC-001/002/005; revisar exclusivament mètodes tocats i consensuar migració |
| `intranet/{SifAuthenticatedActor,SifInternalApiClient,SifLegacyInvoiceMutationGuard}.php` | Reutilitzar, no modificar aquí | Ja integrats com a frontera UC-001; no es pot assumir que els wrappers desenvolupats els carreguin |
| `sif/src/Repository/InvoiceReadRepository.php` (#219) | Pendent portar port mínim | Ancestres i família R1→R2: prova MySQL amb cicles i recurs sense relacions |
| `sif/src/Service/InvoiceQueryService.php` (#219) | Pendent portar port mínim | `limit/has_more` després de filtrar: provar 0/1/N visibles entre ocultes |
| `sif/src/Service/InvoiceDocumentAccessService.php` i `PrivateDocumentStore.php` (#219) | Pendent revalidació | Zero bytes, hash, root privat i audit events UC-080 |
| `documentacio-pendent-validacio/` | Preservar íntegre | Històric; només enllaçar fonts verificades a la nova fitxa |

**No hi ha promoció funcional de `codi-drive/` a `intranet/` en aquesta PR.** `web/`, `intranet-alumne/`, `intranet-tutor/` no reben còpies especulatives.

## 5. Proves pendents com a criteris d'acceptació

- [ ] **G1 CI:** `php -l` del repositori real, extensió i runner disponible, suite unitària del guard sobre el HEAD, cap regressió FULL/MINIMAL; workflows amb passos i logs reals (no 0 steps).
- [ ] **G2 SQL i integracions:** MySQL 8 controlat, test `InvoiceQueryServiceTest` i `InvoiceQueryHttpBoundaryTest`, `InvoiceReadRepository` A→R1→R2 i cicle, cerca per inscripció de múltiples factures, limit/has_more amb files ocultes.
- [ ] **G3 seguretat de sessió:** actors reals, revocació, rol FULL/MINIMAL, HMAC signatura/cos/timestamp/anti-replay, error fora d'abast sense PII, orígens i token CSRF aplicable, cap GET amb DNI/correu.
- [ ] **G4 bytes UC-080:** `READY`, absent, pendent, zero bytes, SHA incorrecte, sortida de root privat, traça `fiscal_document_access`, cap regeneració silenciosa ni efecte fiscal.
- [ ] **G5 navegador:** F01–F07, AL-16/17/18 sobre assets realment carregats; normal, històrica, grup/empresa, rectificada, rectificativa de rectificativa; comprovació de cache-busting i errors sense fallback insegur.
- [ ] **G6 reorganització:** port de cada endpoint/asset amb dependències; migració de guard llegat i de qualsevol mutador per POST/CSRF; cap duplicat de serveis ja integrats a UC-001/042.
- [ ] **G7 preproducció:** executar `sif/scripts/preflight-invoice-query.php` i `codi-drive/intranet-actual/preflight-uc007-invoice-query.php` **quan es portin/reconciliïn**, amb `ready=true`, evidència amb secrets redactats i resultat datat.
- [ ] **G8 governança:** comparació fresca main↔branca abans de merge, revisió de col·lisions amb altres UC i Codex, GO explícit per al cutover; **cap desplegament de producció** aquí.

## 6. Criteris d'estat finals

- **DOCUMENTAT:** aquest paquet és una revalidació limitada de les fonts citades i de la correcció de rols, no la certificació de tots els UML històrics.
- **IMPLEMENTAT:** capa query/bytes SIF en main i guard modificat només en aquesta branca; no afirmar adaptadors promocionats.
- **PROVAT:** **guard 5/5 només en harness aïllat**; fitxers resta: proves localitzades però no executades en aquesta revisió.
- **VERIFICAT:** lectura estàtica de SHA i camins GitHub, comparació PR i prova de lògica aïllada. No verificat MySQL, HTTP, E2E.
- **DESPLEGAT:** **NO VERIFICAT**.
- **ENTREGABLE:** dossier per revisió; **UC-007 NO TANCADA**. Una PR de seguretat petita i documental és revisable sense confondre-la amb acceptació funcional global.
