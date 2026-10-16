> **Continuació d'implementació:** [increment del nucli i consulta](02-implementacio-nucli-i-consulta-2026-10-16.md). **SUPERADA PER aquest increment** la manca de connector de conciliació, els dos buits concrets de register.php i l'absència de consulta auditada, només en branca #927. La causalitat UC-023 continua dependent de #929; els canals globals continuen parcials. Aquest document conserva el seu tall i evidències.

# UC-086 · Reauditoria independent i consolidació, 16/10/2026

**Main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
**Candidata existent:** #927, HEAD inicial `c3c4d4537b82c900c3634eb07ec1a8623f67c7da`, base històrica `6f72def5b5b638e0582733a174190da7717bd9c6`.
**Estat: UC PARCIAL; codi de consolidació en branca, no integrat ni desplegat.**
No es pressuposa feta l'auditoria: s'han rellegit les fonts dels dos SHA, AGENTS, README arrel/documentació/SIF/Intranet, registre, protocol, DEC-FRAC i fitxes històriques. La comparació al tall és 4 commits ahead / 259 behind; aquest lot continua la mateixa branca sense merge, rebase o canvi de main. Cal reconciliar-la amb el main de la futura integració.

## Regla vigent i separació d'estats

DEC-GOV-2026-10-11-01 obliga a separar DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT. DEC-FRAC-2026-10-11-01..06 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01 regeixen les dependències econòmiques; no es modifica la política fiscal ni comercial. La cronologia d'accions és `payment_action_event`; els diners són `payment_transaction`, les aplicacions `payment_allocation` i la procedència per inscripció `enrollment_fund_movement`.

El repositori d'events ofereix INSERT, catàlegs i validació, no autorització d'actors ni prova dels permisos físics append-only. El DDL de setembre fixa límits de caràcters i FK del pagament; la validació de #927 es correspon amb aquests límits. És codi nou SIF, sense equivalent legacy que s'hagi de copiar. No es crea cap regla funcional nova.

## Recorregut real, errors i recuperació

| Entrada i consumidor | Recorregut acreditat estàticament | Límit concret |
| --- | --- | --- |
| `POST /api/payments/register.php` | Autenticació interna → rol/configuració i validació → `PaymentAuditContextFactory` → `PaymentActionGateway` → `PaymentService::registerPaymentInTransaction`, assignacions i moviments de fons quan pertoquin | REFUND genèric es refusa sense cridar `$rejected`; el canal del context nominal es pot heretar del payload. Denegacions anteriors a autenticació no tenen context fiable. La resta de rebuigs directes només cobreixen les branques explícites. |
| `POST /api/payments/installment.php` | `InternalInstallmentPaymentGateway` → `InstallmentPaymentAuditTrail` → servei manual i callback transaccional | Intenció `CREATE_REQUEST`; terminal `CREATE` o `IDEMPOTENCY_REUSE`; errors `VALIDATION_REJECTED/UC023_REJECTED` o `MARK_ERROR/UC023_FAILED`. No imposar identitat d'ACTION entre intent i terminal. |
| `POST /api/students/economics.php` | Autenticació → `InternalStudentEconomicScopeResolver` → gateway → read model → `sif_audit_event` global i `payment_action_event VIEW` per UUID projectat | Sense REQUESTED per cada VIEW. Si l'auditoria falla, el servei rellança i no retorna una resposta normal. Els rebuigs previs i SEARCH/EXPORT no queden coberts per això. |
| `POST /api/payments/reconcile.php` | Autenticació/rol → `TpvReconciliationService` → `reconciliation_run/item` | Ni endpoint ni servei llegits escriuen `payment_action_event`; falta el connector UC-086. No confondre la conciliació diagnòstica amb un nou CHARGE. Dependència #916. |
| `intranet/ajax/alumnes/efectuarPagament.php` | **503 incondicional abans de sessió/includes** | El client `SifInternalApiClient::registerPayment` és codi preparat després del return, no un consumidor executable des d'aquest AJAX. No retirar el bloqueig. |
| Callback/worker Redsys i settlement CURS | Callback validat → custòdia/cua → worker → handler; el handler CURS pot registrar cobrament sobre factura existent amb `PaymentService` | Als tres fitxers llegits no hi ha writer directe `PaymentActionEventRepository/PaymentActionGateway`. No s'acredita una parella UC-086 universal per la mera existència de journal, cua o auditoria fiscal; cal seguir els dispatchers/handlers restants amb el front Redsys. |

En el gateway general, REQUESTED es persisteix abans de BEGIN. Si falla, no s'invoca l'operació. El callback i el terminal s'executen dins la mateixa transacció; una excepció reverteix l'operació i s'intenta FAILED fora de la transacció. Una fallada d'aquest segon append conserva l'error original i pot deixar només REQUESTED. Les noves proves comproven aquesta doble fallada amb PDO/writer de memòria: **no acrediten durabilitat MySQL, tall de procés o resultat incert de COMMIT**.

Recuperació: cronologia + pagament/assignacions/fons + rebut extern abans de qualsevol reintent; mateixa identitat econòmica i claus, sense repetir CHARGE ni fabricar terminals. `PaymentService` ja compara payload i rebut semàntic a main: **SUPERADA PER aquesta implementació** la frase històrica que negava qualsevol comparació. No es revalida tota la fitxa antiga.

UC-086 no crea per si mateixa PDF, correu, factura o cua AEAT. Aquests efectes són dels serveis de negoci dependents; cap prova d'aquest lot ha enviat notificacions, emès documents o invocat AEAT.

## Procedència i classificació

SHA de blobs i fonts a [manifest](../../05-proves-i-evidencies/UC-086/2026-10-16-reauditoria.json).

| Peça necessària | Classificació | Consolidació |
| --- | --- | --- |
| Gateway, writer, TransactionRunner i PaymentService SIF | JA CONSOLIDATS a main, sense còpia legacy equivalent | Es preserven; gateway provat amb dobles de PDO/writer, servei econòmic només revisat estàticament |
| Repositori d'events | ADAPTAT en #927; PENDENT D'INTEGRACIÓ | Límits del DDL, sense perdre la validació existent; proves de 9 camps excessius i límits exactes, Unicode i trim |
| Context API, fraccions i read model | JA CONSOLIDATS per a les responsabilitats descrites, cobertura parcial | No se substitueixen pel legacy ni s'assumeixen totes les accions cobertes |
| AJAX canònic efectuarPagament vs codi-drive/original | ADAPTAT I BLOQUEJAT | Conserva 503; no promocionar el writer antic. El canvi de bytes respecte a l'origen és intencional |
| `buscarInfomacioPagament.php` de codi-drive/original | PENDENT DE DETERMINAR el consumidor/correspondència canònics | El mateix path no existeix a Intranet canònica al tall; no restaurar consulta antiga sense autorització/traça |
| `analitzarFitxerTPV.php` de codi-drive/original | PENDENT D'ADAPTACIÓ de la frontera, UC-025/#916 | Ruta canònica homònima absent; API SIF de conciliació existent. No copiar CSV/writers antics |
| Cobraments fiscals legacy | SUBSTITUÏTS per frontera SIF en el disseny actual | No es restauren ni es modifiquen original/codi-drive |
| Diagnòstic read-only i proves de #927 | ADAPTATS en aquesta continuació | Família d'acció i actor separats; runners PHP i SQLite sense connexions externes |

## Canvis concrets i no-solapaments

S'han consultat els noms de fitxer de **97 PR obertes**: només #927 modifica repositori, els seus tests i diagnòstic UC-086; cap altra toca els dos fitxers de tests del gateway. S'amplia la mateixa PR, sense segona implementació. No s'han editat els endpoints o serveis econòmics dels fronts dependents.

El diagnòstic A anterior agrupava només petició/correlació/entorn/canal. **Defecte reproduït:** CREATE REQUESTED + VIEW SUCCEEDED amb mateixa correlació = zero candidats, tot i faltar terminal CREATE. La consulta corregida agrupa família d'acció i actor/rol i preserva el canvi d'acció legítim UC-023. **Continua sent heurística**: IDs reutilitzats, terminals previs o famílies futures poden ocultar intents; no és prova de parell causal ni reconciliador automàtic. Cal una identitat inequívoca d'intent i cobertura de productors per certificar la reconstrucció universal.

## Proves executades

| Prova | Resultat i límit |
| --- | --- |
| `php sif/tests/run-uc086-audit-no-db.php` amb PHP 8.3.6 + extensió mbstring real | **19 PASS / 0 FAIL**, classes originals executades i dos casos nous de doble fallada. Repositori: validació i paràmetres sobre PDO fals; no INSERT real |
| `python3 sif/tests/uc086-trace-diagnostic-sqlite-test.py` | **13 PASS / 0 FAIL**, SQL lliurat amb única traducció de l'expressió de temps a cutoff fix; SQLite en memòria, no MySQL |
| Control negatiu de l'agrupació antiga amb el mateix test | **FAIL ESPERAT**, cas VIEW que oculta l'orfe; restaurada la candidata i repetida amb PASS |
| Lint PHP: repositori, els seus tests, tests transaccionals i runner | **4 PASS** |
| Runner PHP sense mbstring (`php -n`) | **BLOQUEIG ESPERAT**, exit 2 i missatge «tests not executed»; no fals PASS ni polyfill |
| Suite global PHP/MySQL, SQL MySQL 8, FKs, permisos, concurrència, crash/COMMIT incert | **NO EXECUTAT** |
| HTTP/session/CSRF/HMAC, WEB/Intranet/PAY, Redsys, SMTP, documents, AEAT i hosting | **NO EXECUTAT**; respectar els ajornaments vigents dels fronts, sense activar entorns |

L'extensió mbstring s'ha extret temporalment d'un paquet Ubuntu, sense modificar el repositori ni simular-ne les funcions. Els PASS són locals, no CI. No s'ha llançat el runner global que inicialitza BD.

## Pendents separats i sortida

- **Codi UC-002:** REFUND rebutjat sense event i origen servidor de source_channel; prova requerida: crida autenticada refusada deixa REJECTED sense CHARGE i el canal no es falsifica des del payload. #903 cobreix workspace/consulta, no assumir que resol aquests punts de l'API.
- **Codi UC-025/#916:** connector d'auditoria de conciliació, amb request/result/reús/refús sense convertir anàlisi en cobrament; els seus 6 paths/SHA estan fixats al manifest.
- **UC-023/#929:** builder manual i identitat exacta; no es dupliquen els quatre paths del seu front. La correlació CREATE_REQUEST→CREATE/IDEMPOTENCY_REUSE i errors queda contemplada al diagnòstic.
- **Canals restants:** inventari complet i traça efectiva SEARCH/EXPORT/VIEW_ALLOCATIONS, denegacions, callbacks/handlers/CLI/sync/migració i consulta autoritzada de cronologia. El catàleg del repositori no els implementa. #917 és documental de callbacks, no prova d'aquesta cobertura.
- **Recuperació:** identitat per intent, orfes, interrupcions, idempotència i rebut real; falta verificació MySQL multiconnexió i crash. El diagnòstic no completa l'estratègia.
- **Configuració/dades finals:** esquema físic/índexs/FK, permisos INSERT/SELECT sense UPDATE/DELETE per al rol d'aplicació segons política aplicable, rol auditor amb abast, clock/timezone de RECORDED_AT/NOW, entorns i retenció/privacitat. Executar SELECT amb compte de consulta i guardar resultats anonimitzats; no reparar files d'auditoria.
- **Decisions:** no falta aprovar el límit dels VARCHAR; la política concreta dels casos no deterministes i el tractament d'identitats no autenticades no es presumeixen resolts per aquesta PR. Validació fiscal externa continua en les UC econòmiques respectives.

**Lliurament:** repositori endurit, diagnòstic corregit, regressions executables i dossier actualitzat en #927. **UC-086 no acabada** perquè hi ha buits de codi/cobertura, a més de proves d'entorn. Sense merge, desplegament, FTP, migracions, flags o dades operatives.
