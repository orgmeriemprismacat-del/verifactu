> **Vigència 16/10/2026:** [reauditoria independent](01-reauditoria-i-proves-2026-10-16.md). **SUPERADA PER aquest tall** la presentació de l'AJAX Intranet com a consumidor executable (té 503 abans dels includes), la manca de proves PHP locals i l'agrupació antiga del diagnòstic. Es preserven aquest text i els SHA com a antecedent; els PASS nous no acrediten MySQL/E2E ni desplegament.

# UC-086 — Registrar accions sobre pagaments: auditoria de recorregut i consolidació

**Tall comprovat:** 2026-10-15 · `main` `6f72def5b5b638e0582733a174190da7717bd9c6`.
**Abast:** traçabilitat de les accions sobre pagaments i dependències estrictes UC-002 (registre), UC-023 (fraccions), UC-042 (consulta), UC-025 (conciliació) i callbacks/worker per cobertura. No és auditoria de la funcionalitat econòmica completa d'aquestes UC.
**Estat:** IMPLEMENTACIÓ PARCIAL A MAIN; enduriment i diagnòstic EN AQUESTA BRANCA, NO INTEGRATS; NO-GO PRE/PROD.
**Font de governança:** `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`. Aplicar `DEC-GOV-2026-10-11-01`; el fraccionament conserva `DEC-FRAC-2026-10-11-01..06` i l'atribució de fons aprovada `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01` quan correspongui. No es crea ni es presumeix cap nova decisió de negoci o fiscal.

## 1. Regla comprovada versus abast no cobert

`payment_action_event` és cronologia `append-only` (intent, decisió, resultat); **no** és cap pagament. Els cobraments/devolucions/compensacions reals resideixen a `payment_transaction`, amb `payment_allocation` per factura i `enrollment_fund_movement` per propietat/trasllat intern quan pertoqui. La taula d'auditoria està declarada en `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`. L'existència del DDL no certifica que l'esquema d'un servidor l'hagi aplicat.

`PaymentActionGateway::run()` fa `append(REQUESTED, is_terminal=false)` abans de començar la transacció i escriu `SUCCEEDED`, `REUSED` o resultat terminal tipificat dins la mateixa transacció que el callback. Si una excepció provoca rollback, intenta escriure `FAILED` independentment i rellança l'error original. Si aquest segon append falla, pot quedar un REQUESTED orfe. Aquest fet no autoritza a determinar que els diners s'han cobrat o no. La classe no autentica rols ni cobreix canals que no la invoquen.

`PaymentActionEventRepository` controla els catàlegs d'accions/resultats, els camps obligatoris i el flag terminal. En aquesta branca s'afegeix comprovació prèvia de longitud per camps vinculats als `VARCHAR/CHAR` del DDL, inclosos consumidors directes fora de `PaymentAuditContextFactory`. És enduriment tècnic de persistència, no canvi de política fiscal.

**No confondre una afirmació antiga amb la ruta actual:** la fitxa UML històrica advertia que `PaymentService` no contrastava el payload en un reús; a aquest SHA, `PaymentService::assertSamePayload()` i `assertSameEconomicReceipt()` ja verifiquen hash versionat, import, moviment i assignacions. **SUPERADA PER** la implementació actual en aquest punt concret; continuen pendents proves de concurrència i d'identitat del rebut real. Els documents originals continuen conservats, no promocionats literalment.

## 2. Entrades, consumidors i recorreguts examinats

| Canal / fitxer de main | Efecte d'auditoria acreditat | Límit / dependència |
| --- | --- | --- |
| `POST sif/public/api/payments/register.php` → `InternalApiAuthenticator` → `PaymentAuditContextFactory` → `PaymentActionGateway` → `PaymentService::registerPaymentInTransaction()` | REQUESTED → SUCCEEDED/REUSED; rebuigs explícits `ACCESS_DENIED` i alguns `VALIDATION_REJECTED` escrits directament | No tots els errors previs passen pel mateix writer: la branca que rebutja REFUND genèric no crida `$rejected`; autenticació fallida és anterior a context autoritzat. Revisar amb el front UC-002, sense implementar un altre endpoint. |
| `POST sif/public/api/payments/installment.php` → `InternalInstallmentPaymentGateway` → `InstallmentPaymentAuditTrail` | REQUESTED, resultats i errors; també `sif_audit_event` / `operational_event` en el camí nominal | Implementació pròpia UC-023, no crida `PaymentActionGateway`; l'acció `CREATE_REQUEST` pot acabar com a `CREATE`. Proves MySQL i interrupció pendents. |
| `POST sif/public/api/students/economics.php` → `StudentEconomicReadGateway` → `StudentEconomicReadService` | Lectura autoritzada: `sif_audit_event` i `payment_action_event VIEW` per pagament projectat | La lectura no és mutació econòmica; la denegació prèvia al servei no acredita `VIEW` o `ACCESS_DENIED` per pagament. És UC-042, no garantia de totes les cerques. |
| `POST sif/public/api/payments/reconcile.php` → `TpvReconciliationService` | Conciliació tipificada i persistència pròpia; **no s'ha localitzat writer UC-086 en aquesta ruta** | Cal connectar la traça sense duplicar el front UC-025 ni convertir la previsualització de fitxer en cobrament. |
| `intranet/ajax/alumnes/efectuarPagament.php` → `SifInternalApiClient::registerPayment()` | Consumer de l'API per al cobrament d'una factura preexistent; en la ruta indicada l'API SIF registra events | Autorització intranet i altres vies (factura inicial, alternatives i errors) no queden cobertes per la mera existència d'aquest consumer. |
| Callbacks Redsys, workers, `SEARCH`, `EXPORT`, `VIEW_ALLOCATIONS`, sincronització i CLI | Valors possibles del repositori, no fluxos universals auditats | Requereixen inventari de punts concrets, context servidor, prova de refusos/èxit i PR/UC pròpia; no afirmar cobertura global. |

**Error i recuperació:** amb `REQUESTED` absent la ruta via gateway no comença; si falla el terminal es fa rollback de la transacció de negoci. Amb `FAILED` també fallit queda correlació incompleta: observar cronologia i fets econòmics/bancaris **abans** d'intentar cap reprocessament. Els terminals directes sense REQUESTED poden ser legítims (`VIEW`, `ACCESS_DENIED`): no tractar tots com a anomalia.

**Documents, notificacions i AEAT:** UC-086 no genera per si mateixa factura/PDF, email o XML AEAT. Els efectes corresponents pertanyen als serveis econòmics/fiscals i a `notification_outbox`, `document_job`, `aeat_submission_attempt` quan el seu procés real ho demana. Cap event d'auditoria substitueix un commit de pagament ni una evidència de callback signat.

## 3. Matriu de fonts i procedència

SHA de **blob** a més del SHA de commit: diferència de bytes ≠ regressió funcional.

| Fitxer / parella | Blob revisat | Classificació i criteri |
| --- | --- | --- |
| `sif/src/Service/PaymentActionGateway.php` | `1c3495d4e86a15963a8183597b8bc80c2a467987` | **Ja consolidat** a main: primitiva SIF nova, sense homòleg directe a codi-drive/original. |
| `sif/src/Repository/PaymentActionEventRepository.php` | `b96173bf35977ba7ef5a8ce2e5d02d1a0b90b11e` | **Adaptat en aquesta branca**: camps acotats al DDL; no modificar codi-drive. |
| `sif/src/Repository/PaymentActionEventWriter.php` | `0173ab9f799eb4ec93bf6cc089e2a6959cbff3a9` | **Ja consolidat**: interfície per tests/consumidors. |
| `sif/src/Service/PaymentService.php` | `7688c46987764e4b2bb23aaf5e269755c61aa20e` | **Ja consolidat**: idempotència i comprovació semàntica; no importar escriptures antigues. |
| `intranet/ajax/alumnes/efectuarPagament.php` vs `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php` | `d79af654a4caccc6764b646f9cd3649641b5d4b8` vs `c8494ae641e924352e5cb92b81bfd1278761c659` | **Adaptat** a main, no substituir per font de codi-drive; original `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`. |
| `buscarInfomacioPagament.php` de codi-drive vs original | `45761c1d984aa55f0036b48cdbe95b42cd302026` vs `c5672dfc7b8665ad7459ce32f51a355bc3d7d537` | **Pendent de determinar** correspondència funcional de cerca al canònic; no hi ha aquesta mateixa ruta a main. No promocionar endpoint històric a cegues. |
| `analitzarFitxerTPV.php` de codi-drive vs original | `eb105544b12a77c7d52750dc07b5c8d64a77b3e0` vs `53eec59f457333b8c110ea432d9cc8bc0202cb01` | **Pendent de promoció/adaptació de la frontera d'auditoria**, dependent UC-025; no restaurar el writer/CSV antic. |
| `web/realitzaPagamentAutomatic.php` vs `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` vs `ac472b2073243441d1a74fcc7b7eb26e115da42d` | **Adaptat/substituït parcialment**: el drenatge/cutover i el worker SIF regeixen per altres UC; no reactivar callback legacy. Original `16400aaf2cd450391629a27af55cbbd1011a5bed`. |

`codi-drive/` i `original/` són només fonts de contrast. No es restaura cap fitxer ni es canvia cap ruta de producció en aquest lot.

## 4. Canvis de la branca i no-solapaments

- `sif/src/Repository/PaymentActionEventRepository.php`: validació prèvia de llargada dels identificadors obligatoris i opcionals segons la migració existent.
- `sif/tests/Unit/PaymentActionEventRepositoryTest.php`: regressió de valors llargs per als camps persistits.
- `sif/database/diagnostics/2026_10_15_uc086_payment_action_trace_readonly.sql`: tres consultes de **només lectura** (REQUESTED antics amb menys terminals; invariant `IS_TERMINAL`; resultats CREATE/REUSED sense UUID). La primera és una heurística amb falsos positius possibles si es reutilitzen IDs: **REVIEW, mai reconciliació automàtica**.
- Aquest dossier canònic, mantenint [fitxa](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-086-auditar-accio-pagament.md) com a antecedents no revalidats globalment.

Es consultaren les 49 PR obertes visibles a GitHub al tall i els seus noms de fitxer: **cap no modificava els tres fitxers tècnics anteriors**, però altres PR gestionen UC-002, UC-023, UC-025, Redsys, UC-042 i els consumidors. No s'obre una segona implementació de les seves rutes.

## 5. Proves, límits i gates

| Tipus | Estat en aquest canvi |
| --- | --- |
| Revisió estàtica de gateway, repositori, context, consumidor UC-002, fraccions, lectura UC-042, conciliació i esquema | **REVISAT**, no PASS E2E. |
| Prova PHP `PaymentActionEventRepositoryTest::testPersistedFieldLengthsFailClosedBeforeDatabaseWrite` | **AFEGIDA / NO EXECUTADA**; executar `php sif/tests/run-tests.php` amb fixtures de prova aïllades, o runner equivalent de tests, sense tocar dades reals. |
| Diagnòstic SQL read-only UC-086, esquema real i permisos MySQL | **NO EXECUTAT**; llegir amb compte SIF de consulta i guardar resultat anonimitzat per entorn. |
| Errors reals, fallida de terminal + fallida de FAILED, concurrència i parell REQUESTED/terminal per canal | **NO EXECUTAT**; fixtures de fallada i prova d'integració controlada. |
| E2E WEB/INTRANET/PAY/Redsys/worker/UC-042/UC-025, SMTP, AEAT, hosting | **NO EXECUTAT**. Cap GO, cutover, migració o FTP. |

**Criteris abans de tancar UC-086:** inventari complet de productors de pagaments/lectures i accions, traça de denegació sense exposar dades, causalitat/idempotència, terminal econòmic atòmic, diagnòstic de REQUESTED orfes i recuperació provada, permís de consulta de la traça per auditor, tests de tots els canals actius i verificació de l'esquema/entorn. Separar les decisions funcionals pendents de les correccions tècniques.

**Dependències que no s'han implementat aquí:** afegir auditoria a `sif/public/api/payments/reconcile.php` amb el front UC-025; resoldre branca REFUND rebutjada i origen de `source_channel` de l'API general amb UC-002; provar denegacions/SEARCH/EXPORT/VIEW_ALLOCATIONS; traça per callbacks i workers signats; estratègia per `REQUESTED` sense terminal sense inventar esdeveniments o repetir CHARGE. L'estat PRE/PROD continua **NO-GO**.
