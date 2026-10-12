# UC-001 — Proves, evidències i pendents de la represa

**Commit de codi/proves:** `eb31ba9804db62ef35e5de63661990aadf6f529a`, sobre `main@5807760c1d8b930f1bf8fa421011253541f7258d`. PHP **8.4.26**, MySQL **8.4.10**, Windows local. BD sintètica `sif_test_uc001_hourly` en `127.0.0.1:3331`; cap hosting ni BD real. Les sortides versionades inclouen dates UTC, noms de tests i resultats; el manifest registra blobs i límits.

## Execucions i límits

| Ordre | Resultat | Evidència i què demostra |
|---|---|---|
| `php sif/tests/run-uc001-reviewed-tests.php --unit` | **53/53 PASS** | [JSON](evidencies/2026-10-12/sif-unit.json): validator, any, scope/policy, idempotència, prevalidació PDF, contracte estàtic d'API/preflight. El test amb nom HttpEndpoint és estàtic, no un HTTP real |
| `php sif/tests/run-uc001-reviewed-tests.php --mysql` | **38/38 PASS** | [JSON](evidencies/2026-10-12/sif-mysql.json): graf/rollback/replay/any/cobertura, fraccions, PDF job/recuperació, verificador, HMAC, dues connexions conteses i HTTP loopback signat |
| `bash intranet/tests/run-uc001-boundary.sh` | **324 assertions PASS**, 26 lints i **9 camins CLI PASS** | [Log](evidencies/2026-10-12/intranet-suite.log): 11 grups d'assertions; 3 camins pàgina 503 i 6 tombstones 410. Simula REQUEST_METHOD i includes PHP; no Apache/navegador |
| `node --check intranet/js/alumnes-factura.js` | PASS | Només sintaxi JS; no DOM/AJAX, CDN ni sessions |
| Lint runner, contention test, signed HTTP test, API, servei i repositori | 6/6 PASS | PHP CLI; no prova funcional de totes les funcions |
| Runner amb `--invalid` | Exit 2 esperat | No selecciona suite ni modifica BD |
| `check-uc001-staged-invoice-js.php` | Exit **3** esperat, 0 bloquejos de diff | [JSON](evidencies/2026-10-12/gate-staged-invoice-js.json): font exacta i només 100 línies de cancel·lació retirades; continua NO-GO E2E |
| `check-uc001-invoice-page-cutover.php` | Exit **2** esperat | [JSON](evidencies/2026-10-12/gate-invoice-page-cutover.json): **23/33 fitxers absents**, flags apagats, pins de sessió/context no aprovats |
| `check-uc001-legacy-writer-gate.php` | Exit **2** esperat, 7 bloquejos | [JSON](evidencies/2026-10-12/gate-legacy-writer-gate.json): transaccions/connexions, seqüència, replay i CSRF de writers de referència; no s'incorporen |
| `check-uc001-consumer-cutover.php` | Exit **2** esperat, 3 bloquejos | [JSON](evidencies/2026-10-12/gate-consumer-cutover.json): residus al JS de referència, no al JS staged ja contrastat |

Els exits 2/3 dels diagnòstics són decisions NO-GO, no errors d'assertions del runner. La suite intranet es va executar a les 07:53 UTC; la represa posterior afegeix HTTP loopback i reexecuta les dues subsuites SIF. Les dates exactes consten als JSON. El commit posterior incorpora el mateix contingut provat i documentació. Consulteu el manifest per dates i hashes exactes. Els recomptes correctes són **91 tests SIF**, **324 assertions intranet** i **9 camins CLI**, categories diferents que no s'han de sumar com si fossin E2E.

**HTTP real local:** `InvoiceIssueSignedHttpTest` inicia PHP en un port loopback disponible i usa una configuració sintètica explícita, sense carregar secrets d'un entorn real. Comprova vuit peticions: GET 405, POST sense signatura 401, rol de lectura 403, emissió 200, mateix request_id 409, request_id nou/comanda equivalent 200 amb el mateix UUID/número, comanda modificada 409 i AEAT natiu injectat 422. Persisteix una sola factura/ALTA/cua/job i l'actor signat preval sobre `created_by` aportat. Aquest servidor temporal no representa Apache, hosting ni sessió d'intranet.

**Contenció nova:** la primera connexió ha escrit el graf però encara no ha fet commit; la segona intenta la mateixa clau sota `innodb_lock_wait_timeout=1` i ha de bloquejar-se. Després del commit, el retry igual obté el mateix UUID/número; canvi de receptor sintètic dóna 409. Es comprova una sola factura, ALTA, cua i PDF job i una sola seqüència/cadena. No és una prova de càrrega ni de tots els orígens comercials.

**Correcció de bytes:** el checkout Windows amb CRLF alterava els pins; les entrades LF explícites conserven JS staged `38787edc91fa63657fc6f551d97f86b452448188`, tombstones `20548601e3e226e056567daea0d6f6125ac2d7e2`/`291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6` i referència `967395873d063b2b6564c331878c4b9e6a7a02bf`. Checkout sintètic amb `core.autocrlf=true` verificat; cap canvi semàntic a la referència ni substitució dels pins per hashes observats.

## Estat separat per element

| Element | DOCUMENTAT | IMPLEMENTAT | PROVAT | VERIFICAT | DESPLEGAT | PENDENT |
|---|---|---|---|---|---|---|
| Emissió/replay/graf central | Fitxa/matriu/UML | Present a la base | Subsuite local i HTTP loopback PASS | Local sintètic, commit/blobs identificats | NO ACREDITAT | Callers/HTTP hosting/PRE i cobertura universal |
| Packaging LF i tests | Fitxa i manifest | Commits f8b1cce7c i emissió HTTP posterior | PASS locals | Bytes i casos de contenció locals | NO | CI/proteccions i integració de #770 |
| Pàgina staged i tombstones | A01/A09/A10 | Present però apagada/incompleta | Helpers/mocks/CLI PASS | Només bloqueig local | NO ACREDITAT | Dependències, sessió/ACL i navegador |
| Consulta/descàrrega UC-007 | A02–A08 | Parcial; candidats externs | No circuit íntegre | NO | NO ACREDITAT | #645, session bootstrap, AJAX/client documental |
| Fraccions i PDF job | Decisions/fitxa | Core present | Subsuite MySQL PASS | Local sintètic | NO ACREDITAT | Fluxos remots, fiscalitat, renderer/QR/custòdia |
| AEAT i producció | Límit explícit | Cua/snapshots existents | Part central local | NO remot | NO ACREDITAT | Traça d'entorn real i acceptació |

## Pendents de tancament amb acció concreta

| ID | Pendent | Entorn / següent evidència |
|---|---|---|
| P01 | Reconciliar/validar sessió i `LegacyInvoiceReadContext`; deserialització actual sense allowlist, buffers/cleanup i IV legacy | Branca UC-007 #645; proves amb classes reals, MySQL sintètic, sessió HTTP, revocació de rols i credencials. No aprovar pins abans |
| P02 | Les 23 dependències absents, amb justificació i contracte per fitxer | Completar via propietari de UC-007/004; manifest 23 i proves SQL/ACL/escaping, no copiar en bloc |
| P03 | Cerca/fallback/detall/paginació/descàrrega/rectificació per rol | Navegador i HTTP DEV aïllat; FULL/MINIMAL, sense permís, revocació, CSRF, IDs erronis, dobles clics i respostes fora d'ordre |
| P04 | Callers autoritatius i cobertura quan falta `uuid_operation`, variants curs/packs/grups/USOC/manuals | Proves específiques de les UC propietàries; preservar `issueCourseInstallmentInvoice` i `settleSharedConfirmedReceipt`, no merge massiu de #501 |
| P05 | Fiscalitat explícita del snapshot/EXEMPT i obligació d'emissió per destinatari | Delta #501 reconciliat + aprovació fiscal documentada; **PENDENT VALIDACIÓ FISCAL** |
| P06 | PDF durable real, crash/recovery, bytes/QR, custòdia/ACL | #696; primer inventari/configuració/migracions DEV/TEST acreditats. Cap emissió sintètica al hosting incomplet ni dades reals |
| P07 | HMAC API per HTTP, callbacks/retorns Redsys, AEAT TEST i estats independents | Entorn aïllat amb release/config/permisos/worker acreditats; les proves locals no ho substitueixen |
| P08 | ACTUAL PRODUCCIÓ | Manifest real datat de WEB/INTRA/PAY, configuració redactada, flux/versions/proves de lectura autoritzades; continua PENDENT sense accés suficient |
| P09 | CI/review i integració #770 | Inspeccionar el head exacte i controls; no forçar merge ni tractar els PASS locals com PASS de CI |
| P10 | Render visual UML i paritat completa de pantalla/assets | Mermaid i navegador del candidat real; font Mermaid no equival a acceptació visual |

No s'ha executat deploy, canvi de flags ni modificació de dades reals. La revisió continua oberta: la falta d'accés extern no justifica donar per desenvolupats els fitxers absents. En una represa sense deltes, consultar aquesta evidència abans de repetir proves; avançar els pendents que disposin de fonts/decisions suficients.

## Integració de la PR #770

El lot està publicat i marcat revisable, amb etiquetes `codex` i `codex-automation`. Base revalidada `5807760c1d8b930f1bf8fa421011253541f7258d`; head de comprovació `5443d6c82f3e7b92cb6950940db535e18e049bdb`. **NO FUSIONADA:** els controls estan en failure. El [job SIF](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38283883863/job/114927476111) informa que no ha arrencat per pagaments del compte fallits o límit de despesa. [Evidència del connector](evidencies/2026-10-12/ci-blocker.json). És bloqueig del servei CI, no resultat d'assertions; no inferir PASS remot dels PASS locals. El propietari del compte ha de resoldre `Billing & plans` i obtenir controls reals sobre el head vigent abans de fusionar. No s'ha forçat cap push ni eludit cap control. Un commit posterior només registra aquest bloqueig; tornar a validar-ne el head abans de merge.
