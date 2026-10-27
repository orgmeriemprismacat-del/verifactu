# UC-080 · Estat vigent després de la integració

**La capa externa de la PR #1373 està integrada a main** des del commit
`39901472e3092d98e775ed0377c510d1c5bb7c55`. El circuit intern i la política
PDF/UUID ja hi són per #1362 i #1369.

La continuació del 27/10/2026 corregeix càrrega de flags des del runtime privat,
atribució d'actor i correlació a l'auditoria, replay 409/JSON 422, separació de
credencials i destí PAY del mateix entorn. [Dossier 16: codi i regressions](16-continuacio-postmerge-fronteres-externes-2026-10-27.md).
**DESENVOLUPAMENT COMPLET del recorregut revisat; VALIDACIÓ AJORNADA** a
[#1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376).
Els dos runners nous estan escrits i pendents d'executar; no s'atribueix cap PASS.

## Històric de la consolidació

Les fotografies inferiors conserven la procedència dels lots. Les indicacions
«no a main», «PR pendent» o «no fusionar abans de QA» queden **SUPERADES PER**
les integracions #1369/#1373 i la decisió 03. Flags i desplegament continuen
separats de la completitud del codi.

> **TANCAMENT DE CODI UC-080 I QA AJORNADA · 27/10/2026.** [DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03](../../../00-control/01-governanca/DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03.md) autoritza la fusió del desenvolupament complet sense exigir proves d'entorn prèvies; [issue #1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376) segueix oberta per PHP/MySQL8/HMAC/Moodle/QR postpujada. El circuit intern ja és a main; la PR #1373 lliura portal extern, administració, identitats i grants amb flags OFF. **SUPERADA PER 03:** tota indicació històrica inferior que retenia el merge per validació. No s'afirma cap PASS d'execucions ajornades ni es permet desplegament/DDL/FTP.

> **ESTAT ACTUAL DEL DESENVOLUPAMENT — 27/10/2026.** El circuit intern PDF/HMAC/auditoria és a `main` (#1362 + #1369). A [PR #1373](https://github.com/orgmeriemprismacat-del/verifactu/pull/1373) s'han implementat les integracions externes: verificació fiscal UC-102/126 per vinculació privada SIF, emissió/revocació de grants amb auditoria atòmica, CAS contra revocació de grant i identitat, API staff HMAC, API portal HMAC, autenticació Moodle+sesskey, pàgina de consulta, tokens únicament per POST, manifests i regressions. **Tot OFF per defecte.** [Dossier 15 — recorregut i gates](15-integracio-completa-circuit-extern-i-gates-de-fusio-2026-10-27.md). Les notes inferiors que indiquen «sense endpoint públic ni emissor» o «#1362 no integrat» són fotografies **històriques SUPERADES**; es conserven per procedència. **PENDENT** execució real PHP/MySQL8/HTTP, validació d'identitat/representació i decisió de concessió, sense cap merge/FTP/DDL/flags/deploy. No marcar `DESENVOLUPAMENT COMPLET VERIFICAT` ni tancar PR fins acreditar proves.

---

> **TALL D'IMPLEMENTACIÓ EXTERNA · 27/10/2026 (BRANCA NO ACTIVADA).** El circuit intern de UC-080 PDF/HMAC/auditoria ja és a `main` per #1362 + #1369. Aquesta branca afegeix política/taula/repositori de grants, emissor transaccional **OFF** i composició de descàrrega per a una futura identitat UC-102/126 verificable; la decisió d'issuer/grants continua PENDENT, els PHP tests exactes no executats, sense endpoint públic ni despliegament. **No es pot certificar encara `DESENVOLUPAMENT COMPLET` global.** [Dossier 14](14-capa-grants-externs-prototip-i-bloquejos-2026-10-27.md) · [Decisió proposada](../../../00-control/01-governanca/DEC-UC080-GRANTS-EXTERNS-2026-10-27-02.md). **SUPERADES per main** les afirmacions històriques inferiors que situen #1362 fora de main; se'n conserva la procedència. Cap DDL/FTP/flags/SMTP/AEAT, ni dades reals.

---

> **INCREMENT DE SEGURETAT · 27/10/2026 — PDF verificat també a la frontera Intranet.** El proxy rebutja amb HTTP 502, sense retransmetre bytes, XML/PNG amb headers/ID falsament PDF; només lliura bytes que comencen per `%PDF-`. Implementat `sifDocument.php@92e3b38b57c9db8f62f93b0f42b804b5894e63c6`, regressió ampliada `run-uc080-pdf-proxy-http-no-db.php@cb341ced51beb3aecfab20ff26354bf211a53ec6`. **Comprovat:** SHA Git exacte, `php -l` i **3/3** peticions HTTP PHP locals amb PAY/auth simulats. **No executat en aquest tall:** runner sencer/CI/MySQL/hosting. [Dossier 11](11-pdf-magic-proxy-i-limits-tancament-2026-10-27.md). **UC-080 completa encara NO tancada**: #1362 no integrada, accessos externs amb grants/identitat pendents.

---

> **TALL MÉS RECENT · 27/10/2026 — CODI DEL CANAL INTERN IMPLEMENTAT EN BRANCA, UC COMPLETA NO TANCADA.** En [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) OPEN/DRAFT: [08 — consumidor Intranet PDF únic](08-consumidor-intranet-pdf-unic-2026-10-27.md), [10 — auditoria de formats i matriu d'estats](10-auditoria-causa-denegacio-i-estat-implementacio-2026-10-27.md). La descàrrega interna ofereix i lliura **únicament PDF READY/ARCHIVED**, amb ID de resposta coincident, HMAC, controls FULL/MINIMAL, bytes immutables, hash/signatura PDF i auditories `fiscal_document_access` + `sif_audit_event` segons la decisió aprovada. XML/QR/BIN no són documents lliurables al consumidor. Causa `DOCUMENT_FORMAT_NOT_APPROVED` separada de `INVOICE_SCOPE` quan la política propietària denega. **Proves locals independents: 299/299 SIF + 62/62 Intranet, 0 FAIL**, amb PDO i dependències de PAY sintètiques, Node sobre extracte reproduït, sense MySQL real ni checkout complet. [Evidència consolidada](../../05-proves-i-evidencies/UC-080/2026-10-27-candidat-circuit-intern.json). **No** equival a un E2E complet ni a validació de hosting.
>
> **NO-GO global:** política autoritativa PDF/UUID de [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) encara DRAFT/no main, accessos externs d'alumne/empresa sense servei/grants revocables i identitat individual acreditada, prova conjunta MySQL8/HTTP/DEV pendent, GitHub Actions amb `steps=[]` en runs anteriors. **Ni merge, ni deploy, ni FTP, ni flags, ni DDL, ni SMTP/AEAT.** `SUPERADA PER` aquest tall només la fotografia antiga de 291 comprovacions i que els consumidors Intranet acceptaven XML/PNG; es conserva l'històric inferior sense afirmar-ne executats els gates futurs.

---

> **CONTINUACIÓ VIGENT · 27/10/2026 — consultes documentals i SQL estrictes.** [Dossier 07 — lectures SQL fail-closed](07-consultes-sql-document-i-abast-2026-10-27.md) · [evidència local i SHA](../../05-proves-i-evidencies/UC-080/2026-10-27-silent-document-lookup-and-strict-pdo.json). Dos canvis reals a #1363: `DocumentAccessRepository::findById` retorna **503** quan `prepare/execute=false` en lloc de confondre-ho amb un document absent (404); `InvoiceDocumentAccessService::download` exigeix `PDO::ERRMODE_EXCEPTION` abans de llegir document, factura i relacions. Errors reproduïts amb versions exactes anteriors i PDO sintètic. **23/23** comprovacions documentals i **291/291** de les set suites locals PASS, **25/25 PHP lint PASS** al subconjunt de fonts Git exactes; **no** un checkout complet/MySQL real. `main` no conté aquests commits; #1362 UC-078 continua essent propietària de PDF-only/UUID. 
>
> **SUPERADA PER aquesta nota** únicament la fotografia anterior `285/285 PASS` i l'afirmació que no es tocava `DocumentAccessRepository`. El contracte de permisos no ha canviat; no hi ha cap nova decisió funcional, merge, FTP, migració, activació de flag ni deploy.

---

> **CONTINUACIÓ VIGENT · 27/10/2026 — CORRECCIÓ DE PRODUCCIÓ DEL JOURNAL TRANSVERSAL.** [Dossier 06 — PDO silenciós i auditoria fail-closed](06-auditoria-transversal-pdo-failclosed-2026-10-27.md) · [evidència reproduïble](../../05-proves-i-evidencies/UC-080/2026-10-27-writer-audit-silent-failure.json). El writer compartit `SifAuditEventRepository` ha estat **corregit només en PR #1363** (blob `cca82bdd98446bf54a005ee8e1d1217145fab189`): `PDO::execute=false` ja no retorna un UUID d'auditoria fictici. Defecte reproduït sobre el blob exacte de main `413ec87fa534d139ed7a7ad024f9032e510c7ba2` (FAIL esperat); fix **22/22 PASS**. Set suites UC-080 reexecutades en subconjunt local de fonts Git exactes: **285/285 PASS, 26/26 lints PHP PASS**. Aquest writer és compartit amb altres UC: verificació MySQL/consumidors creuats encara pendent. Cap merge, FTP, DDL, flag o desplegament; #1362 continua DRAFT amb PDF-only/UUID.
>
> **SUPERADA PER aquesta nota** únicament la indicació històrica de més avall que `SifAuditEventRepository` era reutilitzat *sense cap modificació* i el total previ de 263 PASS. El contracte funcional i la decisió aprovada es mantenen, sense inventar UUID fiscal.

---

> **CONTINUACIÓ TEST D'INTEGRACIÓ LOCAL · 27/10/2026 (HEAD de PR #1363, no `main`):** [dossier 05 — HMAC i auditoria compostos per HTTP signat](05-hmac-http-compost-sense-bd-2026-10-27.md) · [evidència 263/263 local](../../05-proves-i-evidencies/UC-080/2026-10-27-signed-http-hmac-composed-no-db.json). Nova regressió `run-uc080-signed-denial-http-no-db.php@76cc3eb182a268f7161803b3db56df5c51006025`: **91/91 PASS**, endpoint, HMAC, resolver, registre de replay i writer d'auditoria **reals** en HTTP `127.0.0.1`; PDO i servei final de document **simulats**. Runner `run-uc080-real-hmac-no-db.php@d842ca727cd3567c14e62a8d83a0657e5721a7de`: **34/34 PASS** del verificador signat real amb PDO sintètic. Regressió anterior de denegacions actualitzada per simular rollback de registres provisionals `@d3d4b1db863a7ddb514441001dcf58628bb19a3d`: **87/87 PASS**. Total **263 comprovacions PASS en 6 scripts locals separats**, sense MySQL real/hosting ni checkout complet. **SUPERADA PER aquest tall** només la xifra històrica de proves de les notes anteriors; no les restriccions de permissions, entorn o publicació. CI, HMAC+MySQL al mateix runtime, portals externs i PDF real encara pendents. **Cap merge, deploy, FTP, DDL ni flags.**

> **CONTINUACIÓ APROVADA · 27/10/2026 — auditar intents sense UUID de factura.** La responsable ha aprovat [DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md): els rebutjos HMAC, JSON/ID invàlids, falta d'abast anterior a lectura i documents inexistents amb PDO disponible es registren a **`sif_audit_event`**, no a una factura inventada. [Dossier 03, recorregut i fronteres](03-auditoria-intents-sense-factura-2026-10-27.md) · [evidència local 87/87](../../05-proves-i-evidencies/UC-080/2026-10-27-unresolved-access-audit-local.json). La implementació **ja és a la PR #1363, NO A MAIN**; usa el writer transversal ja integrat (no modifica DDL ni manifest). PHP 8.4.24: **87/87 PASS** amb endpoint real en HTTP loopback i PDO/HMAC/servei de documents simulats, més 19/19 anti-replay, 17/17 audit documental, 15/15 errors HTTP; **no** és prova MySQL/hosting ni HMAC E2E.
>
> **Punt 2 sense nova decisió ara:** els drets de persona, receptor fiscal d'empresa i representació ja estan delimitats a l'històric UC-080, però **no** s'ha habilitat cap nova via externa ni s'ha inventat un rol; es requereix validar els canals i owners UC-102/126 abans de desplegar-los. Per al circuit intern signat no hi ha una aprovació nova pendent. El guard PDF-only i UUID del document pertany a #1362, **DRAFT, no integrat**. Sense merge, FTP, migracions, activacions de flags, SMTP ni AEAT.
>
> **SUPERADA PER la decisió i la implementació d'aquest lot:** exclusivament l'afirmació inferior que escollir el registre transversal dels intents sense UUID fiscal continua `PENDENT DE DECISIÓ`. Les limitacions materials (405/413 pre-DB i caiguda PDO sense journal SQL, canals externs, E2E) **no** estan superades.

---

> **CONTINUACIÓ VIGENT · 27/10/2026 (PR #1363 DRAFT, NO MAIN):** [02 — Claim HMAC durable, transaccions reversibles i redacció HTTP 5xx](02-revalidacio-transaccions-errors-http-2026-10-27.md) · [evidència 51/51 local + 13 lints](../../05-proves-i-evidencies/UC-080/2026-10-27-transaccions-i-errors-http.json). El claim d'anti-replay comprova `PDO::inTransaction()` abans de preparar i després d'inserir; l'endpoint `POST /api/documents/download.php` ja no exposa els missatges d'excepcions 500/503. **17/17 (document), 19/19 (HMAC) i 15/15 (HTTP) PASS** en reproducció local d'unitats i fitxers exactes (bootstrap mínim; no checkout complet, ni MySQL/hosting). La filtració 500 del blob main anterior es reprodueix com a FAIL esperat. L'esquema de denegacions sense UUID, els portals externs i les proves reals romanen pendents. `main` no incorpora aquests commits; #1362 continua propietària del PDF-only/UUID. Sense merge, FTP, DDL, flags ni deploy.

**SUPERADA PER aquesta continuació només la fotografia d'estat de proves i del claim/document endpoint descrita a les addendes anteriors.** Es conserva l'històric, però no s'ha de comptar una execució antiga com a prova d'aquest HEAD.

---

> **CONTINUACIÓ VIGENT · 27/10/2026 — PR #1363 DRAFT, NO MAIN.** Correccions selectives: `FiscalDocumentAccessRepository::append()` valida `PDO::prepare/execute`; `InvoiceDocumentAccessService::download()` rebutja transaccions obertes i verifica que l'INSERT d'auditoria no hagi iniciat una transacció implícita reversible; `InternalApiRequestRepository::claim()` rebutja retorns `false` i classifica replay `23000` en PDO silenciós. No s'ha modificat ni desplegat la BD, els secrets, les flags ni cap canal extern.
>
> **Coordinació de fronts:** la PR #1362 (UC-078) ja implementa el guard PDF-only al `ResolvedDocumentAuthorizationPolicy`, però és OPEN/DRAFT i **no és a `main` ni a aquesta branca**. El guard duplicat que #1363 havia proposat al servei s'ha retirat expressament. La descàrrega de tipus XML/QR continua com a **risc de main fins a integrar autoritzadament #1362**. Cap prova d'aquesta PR acredita ara el PDF-only a l'entorn.
>
> **Proves d'aquesta continuació:** reproducció pre-fix de bypass del replay sobre el blob **exacte** de main `c83cc6d...` (**FAIL esperat / exit 255**); amb la correcció, PHP 8.4.24 local sobre fonts exactes: **17/17 PASS** (document/ACL/audit/transacció explícita i implícita), **15/15 PASS** (claim HMAC/replay), **8/8 lints PASS**. Aquestes són proves **de subconjunt reproduït**, no checkout GitHub complet. [Evidència JSON del tall](../../05-proves-i-evidencies/UC-080/2026-10-27-continuacio-audit-hmac.json). GitHub Actions [run 40444777420](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40444777420) = **failure amb `steps=[]`**, sense proves PHP començades (mateix bloqueig observat a UC-036); MySQL/HTTP i hosting **NO EXECUTATS**; crash PDF #696 **AJORNAT EXPRESSAMENT**.

> **Compatibilitat puntual amb #1362 sense cap merge:** aïlladament s'ha sobreposat el blob exacte de política PDF+binding `f5d9172e6ea0e3d789aee0f0f338f5c5c199592f` (HEAD observat de #1362 `53e17f82...`) al subconjunt local UC-080. La regressió UC-080 passa **17/17**, i 4 negatius/positius de PDF/XML/QR/UUID passen **4/4**. Es va restaurar després la política exacta de main; cap branca alterada per la prova. Això no acredita composició nativa en checkout complet ni MySQL/HTTP. El head de #1362 és mutable i cal revalidar-lo abans d'integrar.
**Preflight estàtic de packaging:** `sif/config/pay-domain-deployment.json@e94a10e1426968d72205e8238c8a41e80531e54d`, 1.230 fitxers PAY declarats, inclou **9/9** rutes operatives auditades (endpoint, HMAC, política, servei, reader i dos journals). El workflow UC-080 nou en comprova la pertinença; que existeixin al manifest **no acredita** existència física ni configuració al hosting. No s'ha editat el manifest propietari.

**SUPERADA PER aquesta continuació:** les afirmacions inferiors que la branca UC-080 conté un guard PDF-only propi o que els antics **21/21 PASS** són una reexecució del HEAD actual. Es conserven aquestes dades com a històric del primer tall (27/10), no com a validació de la implementació revisada.

---
# UC-080 · Servir document fiscal immutable i registrar-ne l'accés

**Auditoria i consolidació delimitada — 27/10/2026. No és acta de posada en marxa.**

- **Main de partida:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb` (merge UC-036 #1361, 27/10 02:48 UTC).
- **Branca d'aquest lot:** `audit/uc080-access-failclosed-20261027`; els commits de la branca **no són main**.
- **Governança:** `AGENTS.md`, `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md), decisions transversals de custòdia PDF i recuperació. La decisió vigent autoritza **PDF amb QR integrat** per al destinatari; no XML/Facturae destinatari ni PNG QR independent.
- **Fonts històriques conservades, NO promocionades sense revalidació:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-080.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-080-servir-registrar-acces-document-fiscal.md`. Els passos d'emissió, imports, AEAT i pagaments de la fitxa genèrica no són operacions UC-080. **SUPERADA PER aquest dossier només la fotografia antiga que deia que no existeix backend, audit writer o HTTP signat**; no s'han validat tots els seus escenaris previstos de tokens i canals externs.

## Regla i abast real

UC-080 és una **lectura autoritzada, auditable i sense efecte fiscal**. No emet factures, no crea CHARGE/REFUND, no mou saldos, no encola AEAT, no regenera PDFs i no modifica la custòdia. La disponibilitat de metadades o l'ID no són una concessió d'accés. El resultat `ALLOWED` d'auditoria vol dir que el servidor ha autoritzat i preparat els bytes; **no demostra recepció íntegra ni lectura humana**.

Aquesta integració fa servir rols signats d'un canal intern autenticat; no crea permisos externs de receptor, alumne o empresa. `VISIBLE_ALUMNE`, coincidència de correu, participant d'un grup o possessió d'un UUID **no** habiliten el PDF complet. Quan calgui un dret individual extern, cal una política explícita d'identitat, titularitat/representació, caducitat i revocació (UC-102/126 segons arquitectura de portals), amb proves negatives abans de publicar-lo.

## Recorregut executable comprovable per inspecció

1. `intranet/alumnes-factura.php` carrega `intranet/js/alumnes-factura.js`: mostrar «Descarregar» **només** per `READY/ARCHIVED` i ID decimal canònic. Metadades UC-007 no són bytes.
2. `POST intranet/ajax/alumnes/sifDocument.php`: política `no-store`, `SIF_UC080_DOCUMENT_ENABLED` (503 si OFF), mateix origen, sessió d'actor i rols, body màxim 128 KiB, ID decimal positiu i límit 2.147.483.647. El guard i el JS no substitueixen l'ACL del SIF.
3. `intranet/SifInternalDocumentClient.php`: POST només a destí PAY permès HTTPS (HTTP exclusivament loopback autoritzat), HMAC dels bytes exactes més mètode/path/temps/request-id/actor/rols; no redireccions; resposta limitada a 20 MiB.
4. `POST sif/public/api/documents/download.php`: capçalera anti-cache també en errors, 405 si no POST, 413 abans de config/BD/HMAC si body >128 KiB. `InternalApiAuthenticator` valida signatura i timestamp, i reclama request-id a `internal_api_request` (anti-replay). Aquesta branca exigeix `prepare/execute=true` encara que PDO sigui silenciós; SQLSTATE 23000 es tracta com a replay 409. **Només després** `DocumentDownloadId` valida JSON/ID i `InternalInvoiceScopeResolver` deriva `FULL/MINIMAL` dels rols configurats.
5. `InvoiceDocumentAccessService` consulta `DocumentAccessRepository` (`factura_documents`) i `InvoiceReadRepository` (`factura`, `fact_rels`). `ResolvedDocumentAuthorizationPolicy` exigeix `FULL` per a la factura. La política PDF-only és propietat de la PR #1362 (UC-078) encara sense merge; no es duplica en aquest lot. UC-080 impedeix lliurar bytes dins de transacció PDO que pugui revertir l'auditoria. Requereix `ESTAT=READY|ARCHIVED` (mai CREATED/PROCESSING/ERROR).
6. `PrivateDocumentStore` llegeix els bytes originals del storage privat (`SIF_DOCUMENT_ROOT`), comprova root, symlinks, mida efectiva i SHA-256; no aplica renderitzat ni reconstrucció. `FiscalDocumentAccessRepository` insereix a `fiscal_document_access` la decisió `ALLOWED/DENIED/FAILED` amb actor, rol efectiu, request-id, canal i causa **abans** de lliurar bytes. La correcció UC-080 rebutja també `PDO::prepare/execute === false` (ERRMODE_SILENT).
7. El SIF retorna PDF binari amb `no-store`; el proxy INTRANET el retorna al navegador, sense exposar paths ni secrets. `intranet/ajax/alumnes/descarregaFactura.php` es manté en HTTP **410**; no restaurar generació llegat en descarregar.

**Persistència:** lectures `factura_documents`, `factura`, `fact_rels`; escriptura d'anti-replay `internal_api_request` i d'auditoria `fiscal_document_access`; custòdia física privada fora del DocumentRoot. No es modifiquen `factura`, `factura_linia`, `document_job`, ledger de pagaments ni cadena fiscal en consultar.

**Límit honest d'auditoria:** una petició amb HMAC incorrecte, ID sintàctic invàlid o document desconegut no té necessàriament UUID fiscal fiable, i l'esquema `fiscal_document_access.UUID_FACTURA` és NOT NULL amb FK. Per això no s'ha d'afirmar que *totes* aquestes denegacions tenen fila documental; el claim de request intern, logs/telemetria d'accés i errors s'han de distingir d'una auditoria específica per factura. Definir el registre segura d'intents sense UUID és treball pendent, no un nou esquema introduït a cegues.

## Errors, recuperació i comprovacions negatives

| Cas | Efecte segur | Auditoria específica |
| --- | --- | --- |
| INTRANET flag OFF | 503 sense consultar SIF | no se n'afirma una fila fiscal |
| GET/POST sobredimensionat | 405 / 413 abans de HMAC/SQL | no hi ha UUID verificat |
| HMAC/temps/replay incorrecte | 401/409 o error d'autenticació; no bytes | request id sols si claim validat |
| ID invàlid/desconegut | 422/404; cap dada de la factura | no sempre possible per FK |
| Scope absent, MINIMAL, factura aliena | 403 `DENIED/INVOICE_SCOPE` | sí, si document conegut i SQL disponible |
| XML, QR independent o TIPUS desconegut | La prohibició PDF-only depèn de #1362, encara DRAFT; no és un guard d'aquest lot | PENDENT consolidació #1362 |
| CREATED, PROCESSING, ERROR | 503 `FAILED/DOCUMENT_STATUS` | sí |
| Fitxer absent/oversize/symlink/hash alterat | 503/403/409, no bytes; no regenerar | `FAILED` amb raó |
| Auditoria SQL falla (incloent ERRMODE_SILENT) | error, mai lliurament amb `ALLOWED` fictici | guard de persistència d'aquesta branca |
| PDO amb transacció oberta | 503; bytes no lliurats davant possible rollback posterior | guard del servei d'aquesta branca |
| HTTP interromput després del registre | no reemetre ni reutilitzar HMAC/replay; petició nova signada | ALLOWED no prova recepció |

Una incidència de custòdia/worker la gestiona el circuit UC-078/055/036 i el control d'incidències UC-081; **no** recuperar bytes fent una nova factura o PDF des de dades vives. Les proves de crash físic #696 segueixen **AJORNADES EXPRESSAMENT**.

Les comunicacions UC-049 i UC-058 són **consumidors/dependències**, no una conseqüència automàtica del `READY`: cal autoritzar fiscalment el receptor i validar destinatari, correu i política de lliurament abans de notificar o adjuntar. La PR [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) continua oberta en UC-049 i no s'ha copiat ni modificat en aquest lot.

## Inventari de promoció selectiva (fotografia de main de partida)

| Fitxer o conjunt | Classificació | Tractament |
| --- | --- | --- |
| `sif/public/api/documents/download.php`, `PrivateDocumentStore.php` | **ja consolidat** (#1177 i #1360) | Preservat; l'altre front és propietari d'endpoint/custòdia |
| `sif/src/Repository/{DocumentAccessRepository,InvoiceReadRepository}.php`, `ResolvedDocumentAuthorizationPolicy.php`, `InternalApiAuthenticator.php` | **ja consolidat** | Reutilitzar sense duplicacions |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` | **adaptat només en aquesta branca** | Comprovar errors silenciosos SQL; cap modificació de DDL |
| `sif/src/Service/InvoiceDocumentAccessService.php` | **adaptat només en aquesta branca** | prohibir descàrregues sota transacció PDO activa; no duplicar PDF-only #1362 |
| `sif/src/Repository/InternalApiRequestRepository.php` | **adaptat només en aquesta branca** | claim HMAC fail-closed en PDO silenciós i 409 en clau duplicada |
| `.github/workflows/uc080-document-access.yml` i 2 runners | **nous només en branca** | suite dirigida sense BD + regressió SQLite UC-036 |
| `intranet/ajax/alumnes/sifDocument.php` | **adaptat a main** respecte `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php` | ID estricta, gate, sessió, no-store; no copiar versió antiga |
| `intranet/SifInternalDocumentClient.php` | **adaptat a main** respecte `codi-drive/intranet-actual/SifInternalDocumentClient.php` | Preservar HTTPS/HMAC/no redirects/body limit |
| `intranet/alumnes-factura.php` i `intranet/js/alumnes-factura.js` | **adaptat a main** per #1361 vs `codi-drive/intranet-actual/` | JS antic encara oferia CREATED; no regredir ni crear front paral·lel |
| `intranet/ajax/alumnes/descarregaFactura.php` | **substituït/retirat** | Main 410; original i codi-drive no són rutes de servei SIF |
| `original/intranet/` | **referència històrica** | No tocar; no hi havia els adaptadors SIF moderns homònims |
| Accés extern receptor/empresa/alumne, tokens revocables | **absent/no determinat per a UC-080** | Requereix política/decisió i front propietari; no promoure una pantalla per analogia |
| Registre auditable d'errors previs a document conegut | **pendent de determinar** | Definir correlació sense UUID fiscal abans de fer canvis de persistència |

Una diferència respecte de codi-drive **no és un error**. L'arquitectura, els guards i el contracte de formats actuals prevalen; no es copia `original/` ni `codi-drive/` en bloc.

## PR i dependències

- **Main integrat:** [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170) PDF+QR; [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177) lectura/HMAC; [#1289](https://github.com/orgmeriemprismacat-del/verifactu/pull/1289) READY-only projector; [#1360](https://github.com/orgmeriemprismacat-del/verifactu/pull/1360) storage/HMAC/MySQL/PDF; [#1361](https://github.com/orgmeriemprismacat-del/verifactu/pull/1361) UI READY-only.
- **No fusionades globalment:** #876 i #923 tenen ports selectius a #1177; #1183 porta UI selectivament a #1361; #219 és antecedent massa ampli/no canònic. No reimportar-les.
- **Dependència PDF-only:** PR #1362 (UC-078) DRAFT és propietària de la política `ResolvedDocumentAuthorizationPolicy`, encara NO A MAIN i NO duplicada aquí.
- **Branca oberta d'altre front:** #1188 UC-049 toca preview i escriu a `fiscal_document_access`, però no modifica els dos fitxers de producció canviats aquí. Revalidar la compatibilitat en integrar. #1288 (UC-078) només QA/dossiers. #1331 (UC-002/023/047/058) és un altre front: no tocar `sif/tests/README.md` que també modifica.
- **Branca d'aquest lot (continuació):** tres fitxers PHP de producció, dos runners i workflow propi, aquest dossier i evidències. La regressió PDF-only inicial s'ha retirat per evitar competència amb #1362. Sense canvis a `original/`, `codi-drive/`, endpoints compartits, policies de receptor, manifests d'altres PR o dades.

## Evidència, proves i no-go

**Revisió estàtica (PASS sobre els blobs llegits a GitHub):** classes, rutes, repositoris, gates, manifest PAY, fitxers INTRANET i comparació dels SHA de codi-drive/original; s'ha validat que no es necessita un nou servei documental per a la lectura signada. La cobertura de cada branca negativa d'autenticació i del navegador no es certifica amb aquesta inspecció.

**Prova nativa executada sense BD:** PHP 8.4.24 CLI, `php -l` i smoke amb `FakePDO/FakeStatement` sobre el **blob Git exacte** del repositori d'auditoria `cff17f5b7b12e48ee994543d4d757f0a7ad30856` i `UuidGenerator` `7576a02193023ac92b6385964a7a40986fac3d23`: **6 PASS / 0 FAIL** (INSERT correcte, metadades i errors silenciosos prepare/execute). Aquesta execució és de fonts aïllades, **no** el checkout GitHub sencer.

**Runner UC-080 executat en reproducció local acotada, NO en checkout complet:** `sif/tests/run-uc080-document-access-no-db.php` (**blob exacte `8c7e8c096489f6f9900a545b42657b70dc2399ee`**), PHP 8.4.24 **21 PASS / 0 FAIL** i 8/8 `php -l`. Els vuit blobs llistats a [l'evidència JSON](../../05-proves-i-evidencies/UC-080/2026-10-27-qa-native-no-db.json) coincideixen bit a bit amb el seu SHA Git; el bootstrap i la interfície són mínims i `InvoiceReadRepository` només es reprodueix amb els seus dos mètodes necessaris, no amb les 470 línies completes. Cobreix PDF READY/ARCHIVED, denegació auditada d'XML/QR/altres, CREATED, MINIMAL, retorn fals de `prepare`/`execute` i document absent. **No equival a execució nativa del checkout complet o a MySQL/HTTP autenticat.** Les proves locals UC-036 reportades en un altre SHA (SQLite 31, MySQL 41, HTTP 24, òptica de PDF) **no es compten com a reexecució de UC-080**. GitHub Actions amb `steps=[]` no compta com a PASS.

**NO EXECUTAT / entorn posterior:** suite composta en checkout privat complet, MySQL 8 real per a denegacions/consistència d'auditoria, HTTP signat de canal, navegadors/ACL de rols efectius, representació empresa/alumne, document PDF real de PAY-DEV/TEST, permisos de storage, QR òptic host, ruptura/reintents/replay, CI funcional. Les verificacions expressament ajornades (#696) es mantenen ajornades.

**Configuració abans de QA d'entorn (no aplicada):** `SIF_UC080_DOCUMENT_ENABLED` OFF fins a autorització, URL del client cap a PAY del mateix entorn, `SIF_INTERNAL_DOCUMENT_API_URL`, `SIF_INTERNAL_DOCUMENT_SIGNED_PATH`, `SIF_INTERNAL_API_KEY_ID/SECRET`, rols `invoice_query`, `SIF_DOCUMENT_ROOT` fora del DocumentRoot, mida i permisos privats, `internal_api_request` i `fiscal_document_access` amb esquema compatible; manifest selectiu de PAY contrastat. No copiar secrets ni obrir rutes diagnòstiques públiques.

**Estat:** DOCUMENTAT en aquesta branca; CODI parcial ja integrat a main més tres guards nous **només en branca**; PROVAT acotadament com s'ha indicat; VERIFICACIÓ COMPLETA / HOSTING / DESPLEGAMENT = **NO ACREDITATS**. **UC-080 NO TANCADA.** No merge, desplegament, FTP, DDL, migracions, dades reals, SMTP, AEAT o flags.
