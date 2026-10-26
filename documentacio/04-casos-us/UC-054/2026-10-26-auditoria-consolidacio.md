# UC-054 · Auditoria nova i consolidació verificable · 26/10/2026

Estat: **desenvolupament global pendent; NO-GO PRE/PROD**. Aquesta auditoria parteix del codi i executa les proves offline; no dóna per feta l'auditoria anterior ni substitueix les decisions pendents.

## Fonts congelades i propietat

- `main`: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- Integradora activa [#1297](https://github.com/orgmeriemprismacat-del/verifactu/pull/1297): `1e4fb98122bf6eb7a30c267d7eb4e96aa3d02a6b`, OPEN/DRAFT, **no merged**.
- Font UC054 [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924): `c034f93a19641e6efd4a215a75f6943739363d84`, OPEN/DRAFT, no merged. No fusionar en paral·lel amb la integradora.
- [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147): `bd4e4aa7b4813abb16577efe1ce318e6eca958a7`, CLOSED sense merge, **SUPERADA PER #1297** com a destí de consolidació.
- Front UC077 [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922): `c0b0b9353e3ea1a88b2dc05b97514030f313ab56`, OPEN, no merged.
- Incidències [#864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864): `8cece654a141f8e97e16058d1a5f2ffa2ae80e6d`, OPEN, no merged.

Consultats AGENTS, README arrel/documentació/SIF, registre i protocol de decisions, ENVIRONMENTS, plantilla PR, dossier candidat UC054 i proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01`. La proposta segueix **PENDENT DE RATIFICACIÓ**; no s'inventa aprovació del tractament de DEAD_LETTER posterior al capçal. DEC-GOV-UC-DEV-2026-10-16-01 separa desenvolupament, proves i desplegament. La fitxa històrica UC054 és un esborrany, no una certificació de funcionalitat.

## Recorregut comprovat per lectura de les fonts

1. **Entrada fiscal:** els emissors SIF creen factura/registre immutable i `InvoiceRepository::insertFiscalQueue` insereix `fiscal_queue` en la transacció d'emissió. UC054 no crea un nou cobrament, número o factura per resoldre una resposta. La generació documental PDF/QR és un circuit separat; l'XML AEAT es genera del snapshot fiscal.
2. **Diagnòstic:** `sif/scripts/preflight-aeat-worker.php` llegeix configuració, preflight, esquema via `MigrationRunner::inspect`, exclusió F3 i mètriques. A main només hi ha comptadors/llindars: pot quedar verd amb REVIEW i sense due. La candidata afegeix política comuna, capçal/HOLD, comptadors estrictes, intents i validació de configuració. No fa SOAP ni claims.
3. **Execució explícita:** `sif/scripts/run-aeat-worker.php` exigeix mode/env i opció d'enviament; `SerialWorker` és la via de transport real, amb GET_LOCK per BD. Llegeix primer `STATUS <> SENT ORDER BY ID`, comprova intents, estat, termini i HOLD. `FiscalQueueRepository::claimNext` fa FOR UPDATE i claim token; un capçal bloquejat no s'ha de saltar.
4. **Abans de xarxa:** `FiscalQueueProcessor` valida payload immutable/hash i guard de factura origen rectificativa; persisteix intent abans del transport. `SoapTransport`, certificat, `XmlCodec`, `EvidenceStore`, `ResponseParser` i `FlowControlledTransport` gestionen mTLS/XML, correlació i custòdia privada. PRODUCCIÓ requereix `AeatReleaseGate`; la seva existència no autoritza l'enviament.
5. **Retorn:** intent terminal persistent i `FiscalQueueRepository::complete` actualitzen cua amb token, registre identificat per factura/ordre i resum AEAT. `SENT` **no és ACCEPTED**: també cal llegir ACCEPTED_WITH_ERRORS/REJECTED. Una fallada del commit local després de retorn remot acaba en REVIEW, sense segon SOAP.
6. **Error i recuperació:** error tècnic reintentable → RETRY/backoff o DEAD_LETTER; integritat incorrecta → quarantena DEAD_LETTER/incidència; resultat incert → REVIEW/UNCERTAIN i journal. `recoverStaleLocks` transforma PROCESSING obsolet en REVIEW i STARTED en UNCERTAIN quan hi ha ledger. No es restaura PROCESSING→RETRY. Persisteix el defecte horari descrit més avall.
7. **Operador:** POST `sif/public/api/aeat/operations.php`: HMAC, anti-replay i rols READ/RECONCILE; summary/list/detail/preflight i conciliació separada. `AeatReviewReconciliationService` usa resultat terminal, últim intent, integritat i registre; `AeatEvidenceReconciliationService` exigeix UNCERTAIN i evidència privada verificable. Main té aquests serveis però els guards reforçats són a #1297. Cap existència de classe acredita l'E2E.
8. **Consumidor Intranet:** `SifInternalAeatClient.php` signa la petició i fixa frontera d'entorn/TLS. Pàgina `intranet/sif-registres-aeat.php` i bridge `intranet/ajax/sif/sifAeat.php` continuen **503 incondicional**. JS preparat a #1297 separa SENT/ACCEPTED i permet conciliació només quan els guards ho permeten. No és pantalla activa.
9. **Notificacions:** el processador/worker genera incidències persistents i journal, no envia correu directament. `IncidentRepository::syncPage` ofereix projecció d'incidències; UI/sincronització/notificació pertanyen a UC008/077/081. No s'ha acreditat SMTP ni una notificació outbox UC054 després de cada resposta; la regla genèrica de la fitxa històrica no prova aquesta integració. No s'importa un mailer legacy.

Persistència rellevant: `fiscal_queue`, `factura`, `factura_registres`, cadena fiscal, `aeat_submission_attempt`, `aeat_worker_state`, `errors_verifactu`, `sif_incident_action`, `operational_event`, autenticació interna i evidència privada. Esquema físic, permisos, locks i transaccions reals **no verificats** aquí.

## Contrast i acció de consolidació

L'[inventari per fitxer i blob](../../05-proves-i-evidencies/UC-054/2026-10-26-source-inventory.json) fixa 68 fitxers (36 ja consolidats i 32 pendents de promoció), main, #1297 i #924, amb candidats històrics sota codi-drive/original. És un perímetre explícit del recorregut i dependències, no una declaració de clausura de tota l'aplicació. Les coincidències per basename són descobriment, no equivalència semàntica.

- **Ja consolidat:** serialització, processador, claim/token, transport/evidència/ledger i dependències comunes que tenen el mateix blob a main/candidata. Això no vol dir sense defectes.
- **Adaptat en candidata / pendent de promoció a main:** política nova, repositori de mètriques, CLI, API, configuració, bootstrap de worker, guards de conciliació, read-model i UI. El propietari de consolidació és #1297; no es copien els mateixos fitxers en una nova implementació competidora.
- **Substituït:** `codi-drive/intranet-actual/SifInternalAeatClient.php` per la versió canònica endurida: secret mínim, ruta signada exacta, TLS verificat, host per entorn i HTTP local restringit. La diferència és una millora que es preserva. Pàgina/JS/CSS històrics són fonts de comparació, no una autorització per retirar 503.
- **Pendent de determinar:** qualsevol altra dependència legacy no demostrada pel recorregut; no hi ha worker fiscal homònim promocionable a original/codi-drive en la cerca d'aquest perímetre. No es restaura codi fiscal antic ni es promou documentació històrica en bloc.

**Consolidat en aquest canvi:** prova executable de regressió sobre el mètode real de recuperació, inventari de procedència, evidència de proves natives del checkout complet candidat i aquest dossier revisat. **Cap runtime funcional promocionat:** els deltes necessaris identificats ja són propietat de #1297/#922. No s'ha actualitzat una branca aliena ni el manifest compartit. Aquest lliurament complementari no substitueix la integradora.

## FAIL reproduït: rellotge de recuperació, dependència UC077

Fitxer `sif/src/Service/FiscalQueueProcessor.php::recoverStaleLocks`, idèntic a main i candidata: calcula `lockedBefore` amb `DateTimeImmutable` PHP i l'envia com DATETIME sense zona; claim escriu `LOCKED_AT=NOW()` en MySQL. El lector de mètriques candidat ja usa NOW()/DATE_SUB però això **no corregeix el writer de recuperació**.

Nova prova: `php sif/tests/run-uc054-recovery-clock-no-db.php`. Executa el processador real i intercepta el primer bind SELECT amb PDO doble abans d'executar SQL. Per al mateix instant `2026-10-26T12:00:00Z`, llindar 900s: UTC → `2026-10-26 11:45:00`; Honolulu → `2026-10-26 01:45:00`. **FAIL, exit 1** de la invariant «mateix instant, mateix tall». Pot detectar locks massa aviat o massa tard si PHP i sessió BD discrepen. No és prova d'un incident operatiu ni d'una BD real.

La regressió queda expressament vermella i **no s'afegeix al workflow** com si fos verda. Propietari #922 / dependència #1297; cal corregir el càlcul en aquell front i provar MySQL amb zones diferents i recuperació segura REVIEW/UNCERTAIN. No es crea una segona implementació del processador. El defecte ja s'havia notificat al front UC077; aquí s'afegeix prova executable nova, no es dóna per resolt.

## Proves executades i ajornades

[Evidència completa, ordres, versions, stdout/stderr i exits](../../05-proves-i-evidencies/UC-054/2026-10-26-checkout-offline.json).

Executats els vuit runners PHP UC054 ja existents a #1297 i els dos modes del gate Node de manifest, en checkout complet i immutable de la candidata, sense autoload simulat ni shim d'excepcions. PHP natiu dins la imatge local `verifactu-php:8.4`, xarxa desactivada i volum read-only; Node CLI real. PDO dels runners és doble, no MySQL. Lint del perímetre: **63/63 PHP PASS**, més lint PASS de la regressió nova. **163 assercions PHP PASS**, 5 fixtures Node PASS i gate del manifest real PASS (10 ordres, exit 0).

**PASS** dels runners de política, mètriques, capçal/HOLD, intents, configuració retry, bootstrap CLI/worker, contractes de font CLI/API i manifest. Els contractes de font són proves executades d'assercions estàtiques, no peticions HTTP.

**FAIL** de la nova invariant horària del processador real, descrit més amunt. No s'atribueix a Actions ni a AEAT.

**NO EXECUTAT / AJORNAT:** gate global UC009 i suite MySQL #1309, concurrència real, HTTP/HMAC/CSRF/RBAC, certificat/mTLS AEAT TEST, navegador, SMTP, PDF/QR, hosting/PRE/PROD. No es reprenen aquestes verificacions ajornades. Cap consulta SQL, migració, configuració efectiva, flag, FTP, enviament, merge o desplegament executat. No s'han reexecutat ni requalificat els checks d'Actions: els seus resultats antics no són prova d'aquest tall.

## Configuració, dades i acceptació posterior

El front propietari ha de reconciliar el HEAD amb main abans d'una integració autoritzada i preservar el manifest PAY/503/PROD OFF. Cal ratificar la proposta operativa, corregir el rellotge de recuperació i conservar els límits fiscals de #723/#732. Després, #1309/#712: BD TEST efímera autoritzada i esquema adequat, zones PHP/MySQL documentades, fixtures sintètiques de cua/ledger, dues sessions, crashes i locks; secrets/certificat per entorn fora de Git; HMAC/rols/CSRF; evidències privades i verificació sense segon SOAP. Validar explícitament llindars DEAD_LETTER/DUE, stale≥60, max_attempts i backoff, sense activar-los aquí.

La fitxa i UML històrics es conserven. Les afirmacions antigues «stale torna a RETRY», «només existeix endpoint TEST» i «no hi ha historial per intent» estan **SUPERADES PER** el codi de main revisat (REVIEW, release gate productiu i ledger persistent). La fotografia documental de #1147 com a candidata activa queda **SUPERADA PER #1297**; els seus PASS antics continuen limitats als seus SHA. El dossier no ratifica la proposta ni declara acabada la UC.
