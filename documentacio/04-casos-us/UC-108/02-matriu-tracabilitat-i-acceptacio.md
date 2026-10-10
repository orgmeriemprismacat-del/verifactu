# UC-108 — Matriu executable de traçabilitat i portes d'acceptació
**Data:** 09/10/2026 · **Base:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078` · **No equiparar codi versionat amb producció.**

## 1. Matriu d'accions i components
Llegenda: **D** = documentat en fitxa/UML; **I** = implementat al codi desenvolupat; **P** = prova executada; **V** = resultat verificat; **DEP** = desplegament verificat; **?** = pendent/no verificat. **I** no implica correcció ni validesa.

| Acció | Pàgina/apartat | PHP/JS i mètode o endpoint | Taula/integració | UML | D | I | P/V | DEP | Evidència i porta |
|---|---|---|---|---|---|---|---|---|---|
| TAS-01A mostrar gratuïtat | 01.A/B | `Tastets.php::__mostrarSeccio1-3` | contingut web | UML §4/6 | Sí | Sí, blob com original | ? | ? | smoke navegador |
| TAS-01C llistar | 01.C | `Tastets::__mostrarTastets`, JS llistat | `reptes.ESTAT` | UML §4/6 | Sí | Sí, blob com original | ? | ? | tastet actiu/inactiu |
| TAS-01D avisos | 01.D | modal `Tastets` / JS | mailing, UC-125 | UML §4/6 | Sí | Parcial | ? | ? | contracte UC-125 separat |
| TAS-02A fitxa | 02.A–C | `Tastet::__construct`, `retornarPaginaUnTastet` | `reptes`, `Curs` opcional | UML §2/4 | Sí | Sí, hardening #9/#10 | ? | ? | 404 slug/inactiu |
| TAS-02D alta des de fitxa | 02.D | `Tastet::__mostraBotoInscripcio` | `Url` | UML §4/6 | Sí | Sí | ? | ? | ruta exacta |
| TAS-02E curs relacionat | 02.E | `Tastet::__mostrarSeccio5` | `Curs` | UML §4/6 | Sí | Sí | ? | ? | sense curs comercial |
| TAS-03A render formulari | 03.A | `InscripcioTastet::mostrar`, PHP de pàgina | `reptes` | UML §4/6 | Sí | Sí | ? | ? | comprovació estat |
| TAS-03B camps/doc/email | 03.B | `InscripcioTastet::mostrarInput`; `Uc108Validation`; JS | dades d'usuari | UML §2/4/5 | Sí | Parcial amb B01/B02 | **P/V unitat 10/10 només validator** | ? | B01/B02; HTTP contract |
| TAS-03C mailing/comentaris | 03.C | JS + `enviarInscripcioTastet.php` | `mailing`; UC-125 | UML §4/5 | Sí | Parcial B03/B09 | ? | ? | prova baixa A→B |
| TAS-03D missatge duplicat | 03.D | `buscarSiHaRealitzatElTastet.php`; handler final | `inscripcions_reptes.INSC_CURS` | UML §4/5 | Sí | Parcial no atòmic | ? | ? | esquema + 2 workers |
| TAS-03E POST persistir | 03.E | `enviarInscripcioTastet.php:345-355` | `inscripcions_reptes` | UML §4/5/7 | Sí | Codi existent però B01–B04 bloquegen | ? | ? | rollback / unicitat / JSON |
| TAS-03F notificacions | post-commit | `MailSMTPComvive`; handler | SMTP i `mailing` | UML §5/7 | Sí | Parcial; sense outbox | ? | ? | fallada SMTP/replay |
| TAS-04A token/verificació | 04.A | `Uc108ConfirmationToken`, confirm JS, AJAX PHP | `params.keyEncriptar` | UML §2/5/6 | Sí | Helpers però B05/B06 | ? | ? | v2/legacy, URL no-store |
| TAS-04B confirmació textual | 04.B | `PaginaConfirmacioTastet::mostrarPaginaConfirmacio` | `inscripcions_reptes` | UML §2/4 | Sí | Sí, sense prova d'accés | ? | ? | històric i inactiu |
| TAS-04C contacte | 04.C | HTML confirmació | secretaria | UML §4/6 | Sí | Parcial | ? | ? | navegador i accessibilitat |
| TAS-05 activació | fora web | secretaria → Moodle manual | Moodle + venciment | UML §7 | Sí com a procés | No acreditat en repositori | ? | ? | evidència timestamp+7 dies |
| TAS-06 incidència accés | fora web | secretaria → Isa → desenvolupament | Moodle | UML §7 | Sí com a procés | No acreditat | ? | ? | provar pròrroga justificable |
| TAS-07 repetició | web/suport | desbloqueig persona+tastet; nova alta | historial inscripcions | UML §6/7 | Sí com a regla | No acreditat | ? | ? | caducat desbloquejat |

## 2. Candidats de migració a web
| Fitxer | ORIGINAL (SHA blob) | DESENVOLUPAT (SHA blob) | Decisió d'aquesta PR |
|---|---|---|---|
| `Tastets.php` | `a7c7102` | `a7c7102` | NO COPIAR (sense delta) |
| `pagina_tastets.php` | `656d94b` | `656d94b` | NO COPIAR |
| `pagina_tastet.php` | `788125a` | `788125a` | NO COPIAR |
| `js1619773569/mostrarTastets.min.js` | `e620c51` | `e620c51` | NO COPIAR |
| `js1619773569/mostrarTastet.min.js` | `5b63d2a` | `5b63d2a` | NO COPIAR |
| `Tastet.php` | `8fa65e6` | `89372a5` | PENDENT, compartir deps |
| `InscripcioTastet.php` | `6bf6fa6` | `891e967` | PENDENT, contracte formulari |
| `PaginaConfirmacioTastet.php` | `5eeb945` | `31d2f55` | PENDENT, verificar confirmació |
| `MailSMTPComvive.php` | `ebf6ecc` | `8fd9d1f` | PENDENT, política de notificació compartida |
| `ajax/enviarInscripcioTastet.php` | `6c3357c` | `bb36968` | BLOQUEJAT B01–B04 |
| `ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php` | `1dcae17` | `a271900` | BLOQUEJAT B05/B06 |
| `js1619773569/mostrarInscripcionsTastets.min.js` | `4ef0b70` | `71ef7c6` | BLOQUEJAT B02 |
| `js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` | `1663be5` | `b9240f6` | BLOQUEJAT B06 |
| `.htaccess` | `53239f8` | `eafeb7b` | PENDENT, impacte sobre rutes d'altres UC |
| `Uc108Validation.php` | NO EXISTEIX | `cae2313` | **INCORPORAT** a `web/`, copia exacta |
| `tests/uc108_validation_test.php` | NO EXISTEIX | `69415bc` | **INCORPORAT** a `web/tests/`, còpia exacta |
| `Uc108ConfirmationToken.php` | NO EXISTEIX | `588dd6c` | NO PROMOGUT EN AQUEST BLOC; falta contracte v2 end-to-end i DEC-108-01 |

Els SHA complets es poden obtenir fent fetch dels fitxers en el commit de referència. `codi-drive` i `original` es conserven intactes.

## 3. Criteris de tancament i evidències requerides
1. **P0 sintaxi i request:** `php -l` dels endpoints, detectar tots els `Undefined variable` amb `E_ALL`, dades GET antigues tractades només amb compatibilitat documentada i migració de clients; JS i PHP coincideixen en camps requerits.
2. **P1 integritat:** resposta **única** JSON tipificada i cap sortida abans de decidir el resultat; CSRF/same-origin/abús segons política de formulari públic; limitar peticions; no enviar PII a URL/log.
3. **P1 concurrència:** schema real, constraints/índexs, 2+ peticions simultànies, replay amb mateix payload i conflicte amb payload diferent, proves de transaction commit/rollback.
4. **P1 token:** POST únic sense duplicació query; v2 amb emissor/verificador compatible, prova de manipulació IV/ruta, compatibilitat històrica sota termini explícit DEC-108-01.
5. **P1 notificacions:** outbox i prova SMTP fallit, no perdre petició ni duplicar correu; baixa UC-125 respectada; política A→baixa→B decidida.
6. **P2 operació:** confirmació no promet accés immediat, tramitació 24–48 hores laborals, activació i venciment Moodle a set dies exactes, gestió de credencials i repetició per venciment.
7. **Gates de repositori:** comparar PR contra `main`, PHP/JS lint i tests regressió, proves MySQL real o controlat, CI separada de l'evidència local. Cap merge funcional ni desplegament sense gates.

**Evidència actual:** `php -l` i prova `uc108_validation_test.php` **10/10** sobre contingut de blob SHA `cae231363a864650006cea59c40467ddd74269e4` i `69415bcb2efa28fe535a84fa2a664522a028991f`; s'ha repetit localment el 09/10/2026. **No** s'han executat proves de BD/SMTP/Moodle ni s'ha acreditat producció.


## 4. Increment de prova de contracte POST — 09/10/2026

- `TAS-03B`: a la branca `audit/uc-108-contracte-post-2026-10-09`, `web/Uc108Validation::validarContractePost` valida de manera **pura** els 9 camps obligatoris, confirmació d'email, NIF/NIE o document alternatiu. S'amplia la prova de 10 a **20 assercions correctes**, i els dos fitxers passen `php -l`.
- **I/P/V limitats a aquest helper:** implementat, provat i verificat per la unitat; **DEP = ?**. No connectat al handler; `TAS-03E` continua bloquejat per B01–B04, `TAS-04A` per B05–B06. El nou contracte no resol ni idempotència ni el tipus/estat real de la BD.
- Fonts i SHA exactes: `03-validacio-contracte-post-2026-10-09.md`. El bloc anterior de 10/10 és evidència històrica del tall #285, no s'ha d'interpretar com l'única prova vigent.


## 5. Matriu incremental del transport frontend (09/10/2026)

| Acció | Codi promogut a web | Evidència | D / I / P / V / DEP | Gate funcional |
|---|---|---|---|---|
| TAS-03B/E POST form | `web/js1619773569/mostrarInscripcionsTastets.min.js` | SHA `5f8206670714c9fab633bf9debcfcbd092e13177`, V8 + checks | D=Sí, I=Sí, P=estàtic, V=només estàtic, DEP=NO VERIFICAT | PHP B01/B03/B04, HTTP/BD i routing |
| TAS-04A confirmació | `web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` | SHA `ca84b30f57232037c4b277567b7cf2bd61da7755`, V8 + checks | D=Sí, I=Sí, P=estàtic, V=només estàtic, DEP=NO VERIFICAT | PHP B05, token v2/TTL, compatibilitat històrica |
| Frontend test | `web/tests/uc108_frontend_contract_test.js` | 10/10 checks estàtics V8; runner `run_uc108_transport_checks.sh` | D=Sí, I=Sí, P=estàtic, V=limitada, DEP=no aplica | Node runner en checkout i CI del SHA |
| Templates P-TAS-03/04 | `codi-drive/web-actual/pagina_*.php` | encara referencien scripts absoluts externs | D=Sí, I=original/desenvolupat, P=no, V=no, DEP=no verificat | package de cutover preproducció sense prod |

La comparació detallada ORIGINAL / còpia desenvolupada / candidat està a `04-transport-frontend-post-i-token-2026-10-09.md`. No marcar com a resoltes en producció B02/B06.


## 6. Tall backend pur i traçabilitat incremental (09/10/2026)

| Acció | Codi, classe i mètode | Dades i UML | Evidència | Documentat / implementat / provat / verificat / desplegat |
|---|---|---|---|---|
| TAS-03B validació i normalització POST | web/Uc108SubmissionBoundary.php::parse | Entrades de formulari; Uc108Validation; UML §11 + fitxa 05 | Blob e0bf4d1b186233d053764cafd531662031be7437, php-l OK | SÍ / SÍ, desconnectat / 21/21 unitat / SÍ limitat a unitat / NO VERIFICAT |
| TAS-03A resolució ruta/curs | Parser només retorna tastetRoute/claimedCourseCode | amigable, reptes; UML FINAL fitxa 05 | Sense SELECT de prova | SÍ / PARCIAL / NO / NO / NO VERIFICAT |
| TAS-03E persistir/duplicats | codi-drive/web-actual/ajax/enviarInscripcioTastet.php | inscripcions_reptes, params, mailing | B01/B03/B04, schema no verificat | SÍ / CODI LEGACY BLOQUEJAT / NO / NO / NO VERIFICAT |
| TAS-03F notificació | MailSMTPComvive, classe compartida | SMTP + mailing/UC-125, outbox FINAL | sense SMTP ni rollback reals | SÍ / PARCIAL / NO / NO / NO VERIFICAT |

Detall de dependències, SHA i gates a 05-frontera-backend-post-2026-10-09.md. El parser no incorpora HTML, PHP de pàgina, ruta o endpoint a producció.


## 7. Matriu incremental B04 — transacció desenvolupada però desconnectada (09/10/2026)

| Acció | Implementat a web/ | BD i dependències | Provat | Verificat / desplegat |
|---|---|---|---|---|
| TAS-03E serialització persona+tastet | `Uc108AtomicEnrollment::lockName`, `run` | `ConnexioBBDDSTMT` preexistent: GET_LOCK, BEGIN, COMMIT, ROLLBACK, RELEASE_LOCK | 22/22 fake tests, PHP lint OK, SHA font `20ef20a1ddde1070ab98d99ab3a5651b93602fc1` | Només unitat; **MySQL/HTTP/producció NO** |
| TAS-03E dedupe autoritatiu | Callback futur dins de `run` | índex/lock amb altres writers, `inscripcions_reptes` i semàntica `INSC_CURS` | No | PENDENT |
| TAS-03F notificació exactament una vegada | Outbox en TX pendent | `mailing`, `UC-125`, SMTP | No | PENDENT |

Proves dirigides: `web/tests/uc108_atomic_enrollment_test.php` (blob `b222b2b3a45b8e392ebddfca8e153caeeeba0fd0`), runner `web/tests/run_uc108_backend_boundary_checks.sh` actualitzat. Detall: fitxa `06-frontera-transaccional-i-proves-2026-10-09.md`. **No declarar B04 resolt** sense la implementació SQL i prova de concurrència real.


## 8. Correcció P-TAS-03: ruta real del POST (09/10/2026)

| Acció | Font REAL | Incompatibilitat | Canvi verificat | Estat |
|---|---|---|---|---|
| TAS-03B/E enviament del tastet | `web/js1619773569/mostrarInscripcionsTastets.min.js`, `vectUrlPagina[2]/[3]`, `url: urlPagina` | JS envia `/tastets/{slug}`, parser #319 esperava `/inscripcions/tastets/{slug}` | Parser `web/Uc108SubmissionBoundary.php` actualitzat; test PHP 24/24, JS 11/11; SHA a fitxa 07 | DOCUMENTAT+IMPLEMENTAT+PROVAT PUR; HTTP/MYSQL/DEPLOY PENDENT |

No modificar els diagrames ACTUAL del handler que continua desconnectat. Fitxa 07: `07-contracte-ruta-real-post-2026-10-09.md`.


## 9. Gate SQL estructural read-only (09/10/2026)

| Acció | Codi | Metadades | Evidència | Estat |
|---|---|---|---|---|
| TAS-03E preflight DDL abans d'INSERT | `web/Uc108LegacySchemaReadiness.php`, `web/tools/uc108_schema_inventory.php` | INFORMATION_SCHEMA.TABLES/COLUMNS/STATISTICS de amigable, reptes, inscripcions_reptes, mailing i params | SHA font `b93f51a416f1f1831a58aa8de291ef18d4ca7260`, test `166fc86fd3246a80d6aeab1a381b744fc1ba09f1`, 13/13 tests sintètics | IMPLEMENTAT+PROVAT UNITÀRIAMENT; **MySQL real NO** |
| TAS-03E identificació d'índexs i tipus de camp | `Uc108LegacySchemaReadiness::evaluate()` | INSC_CURS, DATA_INSC, USUARI_MDL, índex únic cru i motor de taula | Bloqueja metadades incompletes o inconsistents | Només inspecció; **no acredita unicitat canònica** |

Cap script nou executa INSERT/DDL. L'inventari sempre retorna NO_GO, fins i tot quan `schemaChecksPassed=true`. Fitxa: `08-inventari-esquema-legacy-readonly-2026-10-09.md`.


## 10. Model de lectura SQL: estats i sortides de duplicat (09/10/2026)

| Acció | Font i mètode | Consultes / dades | Evidència | Estat |
|---|---|---|---|---|
| TAS-03E validar tastet autoritatiu | `web/Uc108LegacyRegistrationReadModel::inspect` | `amigable` → `reptes`, `ESTAT=1`; codi client només comparat | SHA `570aa3a5f606f956f6e5158a5914d1f4bc5e5a5c` | Implementat, proves simulades; MySQL pendent |
| TAS-03E comprovar registre previ | Mateix model de lectura | `inscripcions_reptes.CURS,DNI,INSC_CURS` amb normalització NIF, `LIMIT 2` per detectar ambigüitats | Test `b8cee255fa23890f96257fea69e4852e98e3d809`, 34/34; statements tancats en falles | Implementat, SQL mock provat; concurrència/DDL NO |
| TAS-03E inserir si absent | **No implementat** | `CANDIDATE_UNVERIFIED` no és un INSERT ni un GO | Gate documentat, fitxa 09 | PENDENT |
| TAS-03F lliurament i mailing | **No implementat** | Outbox, SMTP, baixa UC-125, tokens | Sense evidència d'entorn | PENDENT |

No traslladar la consulta al handler de `codi-drive/` sense corregir B01/B03 i desplegar gates MySQL/connexió real.


## 11. P-TAS-03 — doble consulta sota lock, sense DML (09/10/2026)

| Acció | Codi desenvolupat | Dependències | Provat | Verificat i desplegat |
|---|---|---|---|---|
| TAS-03E consulta preliminar de duplicat | `Uc108EnrollmentReadCoordinator::inspect` | `Uc108LegacyRegistrationReadModel` | 32/32 amb doble de lectura i Uc108AtomicEnrollment real | Només unitat, producció NO |
| TAS-03E recheck amb GET_LOCK i TX | `Uc108EnrollmentReadCoordinator` → `Uc108AtomicEnrollment::run` → `Uc108LegacyRegistrationReadModel::inspect` | `ConnexioBBDDSTMT` futur caller; DDL no verificat | Ordre preflight/lock/begin/recheck/commit/release i errors provats | MySQL 2 sessions NO, INSERT NO |
| TAS-03E decisió d'alta | **Mai `writeAllowed=true`** | Altres writers/INSC_CURS/únic normalitzat pendents | Tests contra curs canviat, duplicat aparegut, estats inesperats | **PENDENT** |

SHA classe `541fcddf7c0d675daad3b67f2676efbdcdd38890`; test `9250c12645c0ead0a5885d889809a51d58885432`. Fitxa de detalls `10-revalidacio-transaccional-doble-lectura-2026-10-09.md`.


## 12. Prova transversal de composició (09/10/2026)

| Acció | Codi real provat conjuntament | Cobertura | Evidència | Gate encara pendent |
|---|---|---|---|---|
| TAS-03E, preflight/recheck de duplicats | `Uc108LegacyRegistrationReadModel::inspect` + `Uc108EnrollmentReadCoordinator::inspect` + `Uc108AtomicEnrollment::run` + `Uc108Validation` | SELECT parametritzats, clau opaca, relectura sota lock, canvis de curs/estat, rollback/clean-up segons casos | `web/tests/uc108_composed_read_transaction_test.php` SHA `086f55258563cb4a2ee5f2a28d88476286027d28`, **17/17 en PHP 8.4** | MySQL controlat i concurrència real; DDL i altres writers sense prova, **NO-GO** |

Cap INSERT ni endpoint inclòs. El runner backend UC-108 ja ha estat actualitzat.


## 13. Hardening de resultats incerts de TX (10/10/2026)

| Acció | Canvi implementat a web/ | Evidència | Pendent |
|---|---|---|---|
| TAS-03E COMMIT incert | `Uc108AtomicEnrollment::run`, `Uc108AtomicOutcomeException::outcome=COMMIT_OUTCOME_UNKNOWN` | Test 16/16 per false/throw, conserva causa original | MySQL real, replays i reconciliació |
| TAS-03E ROLLBACK incert | `ROLLBACK_UNCERTAIN` tipificat | Regressió 22/22 i nou test 16/16 | Garantia real del rollback legacy i engine |
| TAS-03E unlock després de commit | `COMMITTED_RELEASE_FAILED`, sense retorn d'èxit aparent | Test d'alliberament false/throw | `ConnexioBBDDSTMT::releaseNamedLock` actual encara descarta resultat intern de RELEASE_LOCK |
| TAS-03E errors combinats | `FAILED_RELEASE_FAILED` amb `getPrevious()` | Test nou conserva error principal | Reconciliació externa, auditoria MySQL |

Codi blob `37bb090c854dd3427bda6579e513a9531dae5b83`. Les 38 assercions només proven connexions simulades, no l'endpoint ni cap INSERT. Dossier `11-classificacio-outcome-commit-rollback-release-2026-10-10.md`.


## 14. Sessió MySQL estricta de només lectura (10/10/2026)

| Acció | Component i estat | Evidència | Gate restant |
|---|---|---|---|
| TAS-03E reserva GET_LOCK | `web/Uc108StrictReadSession::reserveNamedLock()` al mateix `mysqli` | 48/48 proves fake i SHA `19f9630840294f4207a86eee29c657c93c060e7e` | MySQL controlat real, dos clients |
| TAS-03E alliberament RELEASE_LOCK | `Uc108StrictReadSession::releaseNamedLock()` exigeix 1, refusa 0/NULL, impedeix double release | Test SHA `fc85ed08eda16f3403fee9551c62f9d3fad3a23c` | Probe opcional `web/tools/uc108_mysql_two_session_lock_probe.php` **NO executat** |
| TAS-03E BEGIN/COMMIT/ROLLBACK | Native mysqli booleà, evita descartar `false` de classe legacy | Proves simulades true/false, lint OK | Errors i cicle de connexió verificats al server |
| TAS-03E garantia no DML | `prepare()` admet només les quatre consultes SELECT exactes del read model | INSERT/UPDATE/DELETE, SELECT INTO OUTFILE i SELECT no reconeguts rebutjats | Revocar permisos DML usuari, validar consulta real; **NO és un gate SQL de seguretat complet** |

No s'ha modificat `ConnexioBBDDSTMT` a `codi-drive/`. Cap consum des de l'endpoint actual, cap DDL, cap INSERT, cap CI verda acreditada. Detall fitxa 12.


## 15. TAS-03E — prova de composició estricta (10/10/2026)

| Acció | Components reals provats | Evidència | Estat |
|---|---|---|---|
| TAS-03E preflight i recheck amb sessió MySQL estricta | `Uc108Validation`, `Uc108LegacyRegistrationReadModel`, `Uc108EnrollmentReadCoordinator`, `Uc108AtomicEnrollment`, `Uc108StrictReadSession` | `web/tests/uc108_strict_composed_transaction_test.php` blob `3814ce811133220f31282219b6301d828988c289`, **25/25 proves PHP 8.4**, cinc SHA reals verificats | DESENVOLUPAT, verificat **amb MySQL simulada**; HTTP/MySQL real/CI remota NO |
| TAS-03E error GET_LOCK, COMMIT, ROLLBACK i RELEASE_LOCK | Mateixa cadena completa, sense dobles de classes de domini | Simulació de 0/false/errors SELECT; classificació d'outcomes i tancament de statements | PROVAT localment; concurrència real NO |
| TAS-03E persistir l'alta | **Cap INSERT** i `writeAllowed=false` per construcció | Consulta completa amb un resultat candidat i duplicitat sobrevinguda | **NO-GO**, falta DDL/índex/writers/outbox |

Fitxa 13 i runner backend actualitzat. No confondre els 25 casos amb una prova end-to-end ni amb MySQL real.


## 16. TAS-03E — evitar falsos positius del probe GET_LOCK (10/10/2026)

| Control | Codi desenvolupat | Evidència | Estat |
|---|---|---|---|
| GET_LOCK del segon client retorna 0 | `Uc108StrictReadSession` emet `Uc108NamedLockAcquisitionException(reason=CONTENDED)` i el probe només accepta aquest resultat | `web/tests/uc108_named_lock_contention_test.php` — 25/25 amb connexió simulada | LOCAL PASS; dos clients MySQL real NO |
| GET_LOCK retorna NULL, SQL error o valor invàlid | `reason=UNKNOWN` o excepció de consulta; el probe falla sense falsejar la contenció | Cobertura fake de bind/prepare/execute/fetch/NULL | IMPLEMENTAT, no executat amb MySQL real |

Detall a la fitxa 14. No autoritza cap INSERT.


## 17. TAS-03E — proveïdor de validació real read-only controlada (10/10/2026)

| Pas | Nou component | Evidència | Estat |
|---|---|---|---|
| Prova controlada de ruta/curs/duplicitat | `web/tools/uc108_mysql_controlled_read_flow_probe.php`; document sintètic aleatori, cinc classes reals | Git blob `5d8deb27912fc586fdce8bd20c6314b9d360ae2a`, PHP 8.4 lint OK, sense ACK exit 2, sense mysqli exit 2 | Eina **PREPARADA**, MySQL real **NO EXECUTAT** |
| Confirmar lock/COMMIT/release sobre mateix mysqli | `Uc108StrictReadSession` i `Uc108EnrollmentReadCoordinator`, timeout 0 | Output futur limitat a `READ_FLOW_VERIFIED`, `writeAllowed=false`, `productionReady=false` | Proves simulades PASS; MySQL real i DDL pendent |
| Cutover d'altes idempotents | **Cap INSERT** | Prova no recull dades d'alumnes ni imprimeix identificadors | **NO-GO** |

Detall i instruccions de seguretat a la fitxa 15. No automatitzar el probe dins de CI.


## 18. TAS-03E — semàntica d'índex únic i nullabilitat (10/10/2026)

| Gate | Auditoria desenvolupada | Evidència | Resultat |
|---|---|---|---|
| Unicitat global de curs+document | `Uc108LegacySchemaReadiness`: `UNIQUE(CURS,DNI)` diferenciat de `UNIQUE(CURS,DNI,INSC_CURS)` | `web/tests/uc108_schema_readiness_test.php`, 26 comprovacions de metadata simulada | `NO_GO` fins DDL i dades reals |
| Columnes d'identitat nullables | Revisa `IS_NULLABLE` de `CURS` i `DNI`; reporta `NULLABLE_IDENTITY_COLUMN` o `UNKNOWN_IDENTITY_NULLABILITY` | Casos YES, NO i metadata absent | `NO_GO` si nullable o desconegut |
| Índex únic cru sense format canònic | `hasRawUniqueIndexCandidate` només per índex global cru complet, no nullable | Distingeix `hasStateScopedUniqueIndex` i `rawCourseDocumentUniqueIndexPresent` | Sempre falta unicitat NIF normalitzat, writers i concurrència |

Fitxa 16. No aplicar DDL ni autoritzar INSERT amb les comprovacions de metadades.
