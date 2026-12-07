# UC054 · Implementació del recorregut de cua, errors i recuperació

**26/10/2026 · Codi implementat en la integradora #1297, no a main.** Base candidata `1e4fb98122bf6eb7a30c267d7eb4e96aa3d02a6b`; main fixat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. L'ordre expressa «IMPLEMENTA EL CAS D'US» autoritza continuar la implementació, no ratifica propostes operatives pendents ni autoritza merge/desplegament/SQL/flags.

## Resultat de codi

El recorregut UC054 de la candidata ja disposa de política comuna CLI/API, mètriques estrictes, capçal/HOLD, control d'intents i configuració, worker serial amb ledger/evidència i reconciliació protegida. S'ha completat la dependència de recuperació/reintent que l'auditoria #1327 deixava amb FAIL: **codi modificat al front propietari #922 i portat selectivament a #1297**, sense nou worker ni implementació competidora.

- `FiscalQueueProcessor::recoverStaleLocks`: únic cutoff DATE_SUB/NOW de la sessió MySQL dins de la transacció, reutilitzat en SELECT/FOR UPDATE i UPDATE. L'instant opcional de prova es converteix amb FROM_UNIXTIME; no s'interpreta com DATETIME PHP sense zona. Clock absent/error → rollback abans de cua.
- `FiscalQueueProcessor::failure`: deadline RETRY calculat amb DATE_ADD/NOW de MySQL, mateix valor persistit i retornat. Backoff equivalent amb enters saturats al màxim configurat, sense floats/overflow. DEAD_LETTER no consulta un deadline innecessari; cap canvi de max_attempts.
- Es preserven PROCESSING→REVIEW, STARTED→UNCERTAIN, locks/token de claim, journal atòmic d'incidència, correlació/idempotència i absència de segon SOAP per resultat incert. No s'han alterat els serveis de conciliació ni la política fiscal.
- Nova invariant de rellotge i dues bateries PDO sense BD; proves MySQL de zones escrites i fixtures antigues de data fixa explicitades. Workflow UC054 incorpora les regressions sense MySQL/secrets.
- Manifest de procedència actualitzat amb blobs exactes del propietari i dels complements. El manifest PAY segueix 1075 SIF / 128 WEB / 678 WEB-runtime, amb runtime físic ja declarat; no es genera paquet ni es canvien flags.

## Procedència i composició

Font UC077 #922: commits `7df805f06817c43c0a867980dcd606c3142b367d` i `f346895b588499f97cc74f8ed74d84512c102a6e`. El canvi s'ha fet **a la mateixa branca propietària** i s'ha aplicat a la candidata amb patch selectiu, sense merge, força ni substitució del codi actual per una còpia legacy. El processador anterior era `4f0e52916def2356de34888830f3bfb5fc8c9263` a main/candidata/propietari.

La regressió inicial prové de #1327@`66c2e69be4d2f672b3d00c4ee0a9b93348569df3`; es preserva el seu FAIL històric. La versió nova de la prova detecta tant el SQL anterior com el corregit. El [dossier del propietari](../UC-077/2026-10-26-recuperacio-rellotge-mysql.md) i les evidències expliquen els controls negatius. Els SHA d'origen previs de #924/#922 es conserven al manifest; la continuació del 26/10 s'hi registra separadament.

## Recorregut desenvolupat i fronteres

Emissor SIF → factura/registre/cua dins de transacció → preflight read-only (schema/F3/config/metrics) → worker serial GET_LOCK i capçal → claim/token → integritat i dependència rectificativa → intent durable → transport/evidència → resultat terminal + registre/resum o REVIEW/UNCERTAIN. Error reintentable → RETRY amb deadline de BD; pressupost esgotat → DEAD_LETTER i incidència. Recuperació de PROCESSING → REVIEW, journal i, quan correspon, UNCERTAIN; conciliació amb últim intent, resultat/evidència, registre i hash, sense segon SOAP.

Consumidor: API POST HMAC i rols READ/RECONCILE → client Intranet → UI preparada. Les dues entrades Intranet continuen HTTP 503 incondicional abans de sessió; el codi preparat no és una pantalla activada. SENT no equival a ACCEPTED. La custòdia XML és per al transport; PDF/QR i notificacions tenen circuits/propietaris propis. No s'afegeix SMTP ni es converteix una incidència en correu enviat.

## Proves noves executades sobre la composició

[Evidència nativa de checkout, versions, ordres, exits i hashes](../../05-proves-i-evidencies/UC-054/2026-10-26-implemented-checkout-offline.json).

- PASS dels 8 runners PHP UC054 previs (163 assercions), de la invariant horària corregida, dels 10 casos de recuperació, dels 11 de retry i dels 8 contractes UC008 de journal. Total: **192 assercions + 1 invariant PASS**. Contractes de font i PDO doble es distingeixen de MySQL real.
- PASS dels 5 fixtures Node i del gate del manifest actual, Node CLI natiu. **68/68 PHP lint PASS** del perímetre i regressions, registrat al JSON.
- Control negatiu: mateixos runners amb el processador anterior retornen exit 1; versió corregida exit 0. Evidència del propietari amb cada stdout/stderr; no s'atribueix el FAIL antic a la composició nova.
- NO EXECUTAT / AJORNAT: gate global UC009 i MySQL #1309, concurrència/locks/journal real, HTTP/HMAC/CSRF/RBAC, navegador, mTLS/AEAT TEST, SMTP, PDF/QR/hosting/PRE/PROD. No s'ha executat TestDatabase::fresh, SQL ni migracions. No es declara Actions PASS ni s'ha sol·licitat rerun.

## Vigència, decisions i estat final

**SUPERADA PER aquesta implementació en #1297** la manca de codi «rellotge de recuperació pendent del front UC077» del dossier #1327 i de les notes UC054 del 21/10, només respecte de la candidata que porta els blobs nous. Main continua amb el defecte fins a un merge expressament autoritzat. Les proves antigues, SHA i fitxes/UML històrics es conserven; no es promouen en bloc.

El criteri `PROP-UC054-QUEUE-HEAD-2026-10-18-01` sobre DEAD_LETTER posterior al capçal segueix **PENDENT DE RATIFICACIÓ**; l'ordre d'implementar no s'interpreta com nova decisió. No s'ha canviat aquesta regla. Els fronts #723/#732 i l'E2E #712/#1309 segueixen independents.

**Desenvolupament del subrecorregut tècnic de diagnòstic, cua, error reintentable i recuperació: implementat i compost en branca**, sense un altre gap de codi identificat en aquesta revisió. **UC054 global no integrada a main ni certificada operativament.** Queden integració autoritzada, decisió operativa i verificació d'entorn; cap merge, FTP, DDL/migració, flag, retirada de 503, SMTP, SOAP real o desplegament.
