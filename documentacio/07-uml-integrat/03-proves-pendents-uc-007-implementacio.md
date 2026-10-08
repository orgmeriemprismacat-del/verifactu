# UC-007 · Proves pendents d'implementació

**Decisió 2026-09-29:** les proves runtime/E2E queden documentades per executar-se en una fase posterior. La implementació pot continuar, però cap element d'aquesta llista es marca com a verificat fins disposar d'un entorn de prova/preproducció i evidència.

## 1. Autenticació i autorització

- [ ] Sessió intranet vàlida → actor/rol refrescat des de BD.
- [ ] Rol revocat durant sessió → nova petició denegada.
- [ ] Rol no inclòs a `SIF_INVOICE_FULL_READ_ROLES`/`SIF_INVOICE_MINIMAL_READ_ROLES` → 403.
- [ ] Capçalera HMAC modificada → 401.
- [ ] Body modificat després de signar → 401.
- [ ] Timestamp caducat → 401.
- [ ] `request_id` repetit → bloqueig anti-replay.
- [ ] UUID fora d'abast → denegació sense dades fiscals.
- [ ] Projecció MINIMAL → sense billing, totals, moviments ni documents.

## 2. Cerca

- [ ] NIF/CIF exacte.
- [ ] Email exacte.
- [ ] NUM_VISIBLE exacte.
- [ ] UUID exacte.
- [ ] FACTURA_RELACIONADA llegada.
- [ ] `SOURCE_TYPE=INSCRIPCIO` + `source_ids` resol una o diverses factures SIF.
- [ ] `source_ids` sense `source_type` o amb IDs invàlids → 422.
- [ ] Combinació de criteris = AND.
- [ ] `%` i `_` no actuen com wildcard.
- [ ] Criteri desconegut → 422.
- [ ] Límit server-side.
- [ ] 0 resultats SIF → fallback llegat.
- [ ] Error/403 SIF → no fallback insegur al llegat.

## 3. Consulta read-only

- [ ] Mateix UUID de principi a fi.
- [ ] Línies ordenades.
- [ ] Moviments econòmics separats.
- [ ] Original i rectificativa separats.
- [ ] Últim registre fiscal i estat AEAT coherents.
- [ ] Metadata documental sense `PATH_FITXER` ni `HASH_FITXER` al read model UC-007.
- [ ] N consultes → cap INSERT/UPDATE a factura, línies, registre fiscal, cua, pagaments o documents.
- [ ] Només es permet l'escriptura tècnica del guard anti-replay/auditoria.

## 4. UI intranet

- [ ] `SIF_UC007_QUERY_ENABLED=0` → fallback llegat només per rollout explícit.
- [ ] `SIF_UC007_QUERY_ENABLED=1` + error HMAC/403/5xx → **no** fallback al llegat.
- [ ] `SIF_UC080_DOCUMENT_ENABLED=0` → cap lliurament de bytes.
- [ ] `SIF_UC080_DOCUMENT_ENABLED=1` → descàrrega només per UC-080, no per `descarregaFactura.php`.

- [ ] Resultat SIF mostra badge SIF i estats separats.
- [ ] Detall SIF és només lectura.
- [ ] No apareixen editar/anul·lar/regenerar en el bloc SIF.
- [ ] Valors HTML es renderitzen amb `.text()`, no com markup.
- [ ] Factura SIF amb 0 resultats no impedeix consultar històric llegat.
- [ ] Errors de configuració del pont no exposen secrets al navegador.

## 5. Documents — UC-080

- [x] READY/CREATED + bytes/hash correctes → stream exacte en test d'integració amb storage temporal.
- [x] Metadata amb fitxer absent → unavailable (503) + audit `STORAGE_UNAVAILABLE` en test d'integració.
- [x] Hash incorrecte → conflicte fail-closed (409) + audit `HASH_MISMATCH` en test d'integració.
- [x] Scope `MINIMAL`/sense `FULL` → denegació 403 + audit `INVOICE_SCOPE` en test d'integració. Revocació runtime de rol/token continua pendent.
- [ ] Original i rectificativa → dos documents independents.
- [ ] Històric original vs reconstruït correctament etiquetat.
- [ ] Cap document fiscal immutable passa per `eliminarArxiu.php`.
- [ ] PDF/XML/QR mantenen MIME i extensió correctes.
- [ ] Proxy intranet sense `X-Requested-With`/origen vàlid → denegació.
- [x] `fiscal_document_access` registra ALLOWED/DENIED/FAILED en test d'integració; validació runtime amb identitats/rols reals continua pendent.

## 6. Llegat pendent de regressió

Conservar les proves LEG-UC007 documentades a l'[auditoria detallada](02-auditoria-detallada-uc-007-consultar-factura-estat-document-2026-09-29.md): F01 rols pare/fill, F02 warnings/wildcards/volum/concurrència, F03 CIF/delimitadors, F04 JOIN/ordenació, F05 agrupació/escaping/affectedRows, F06 original+R, F07 doble GET/fitxer/nom, AL-17 multipàgina i AL-18 cleanup.

**Estat:** PENDENT / AJORNAT. No bloqueja continuar desenvolupant, però sí bloqueja marcar UC-007 com a IMPLEMENTAT I PROVAT.


## 7. Revalidació d'asset executable — afegit 2026-10-03

### Verificació estàtica incorporada al runner

- [x] La pàgina `alumnes-factura.php` queda amb una sola implementació UC-007 carregada.
- [x] La pàgina `alumnes-mostrar-alumne.php` deixa d'executar el minificat 1.6 obsolet.
- [x] El JS canònic de factura resol `#/uuid/<UUID>` i compatibilitat `?uuid_factura=<UUID>`.
- [x] El fallback del modal no torna a substituir el DOM després de registrar les fletxes.
- [x] El font canònic no usa `resD.toLowerCase()` al fallback de factura.
- [x] Existeix `sif/tests/Integration/Uc007IntranetBoundaryTest.php`.
- [x] Existeix `sif/tests/Integration/InvoiceDocumentAccessServiceTest.php` per integritat/hash/storage/auditoria UC-080.

Aquests checks són **estàtics**. La marca `[x]` no acredita navegador, BD, storage ni servidor desplegat.

### Runtime/E2E que s'ha d'afegir a la passada de preproducció

- [ ] AL-16: clic al número de factura SIF → `#/uuid/<UUID>` → detall correcte.
- [ ] AL-17: modal SIF amb 1 factura.
- [ ] AL-17: selector amb múltiples factures per una inscripció.
- [ ] AL-17 llegat: 2+ pàgines, fletxes esquerra/dreta funcionals.
- [ ] AL-18 llegat: download POST inicia un únic PDF sense `ReferenceError`.
- [ ] Confirmar que no es carrega cap `alumnes-*-sif.js` duplicat a Network/DevTools.
- [ ] Confirmar cache-busting dels assets 1.9/2.3 en preproducció.

### Evidència CI del PR #135

Històricament hi ha evidència de suites UC-007 executades en heads anteriors, però **no s'utilitzen per acreditar el head actual**. Al head actual de PR #219, el workflow dedicat acaba abans del primer step (`steps=[]`), de manera que tots els tests/regressions es classifiquen com **PRESENTS EN CODI / EXECUCIÓ CI ACTUAL PENDENT D'INFRAESTRUCTURA**.


## 8. F07 — zero mutació en descàrrega llegada

- [x] `generaFactura(..., true)` ja no executa `updGeneratFactura`.
- [x] La descàrrega llegada continua generant només el PDF temporal necessari per al fallback.
- [x] El navegador no exigeix `tePermisEdicio` per una acció de lectura; el backend conserva autorització de consulta.
- [x] Existeix regressió automatitzada `testLegacyPdfReconstructionDoesNotMutateGeneratedBusinessState`.
- [ ] Executar aquesta regressió al CI del head final.
- [ ] Verificar en preproducció que N previsualitzacions/descàrregues no alteren `generada` ni cap altre camp de negoci.


## 8. Regressió F07-L — marcador `generada`

- [x] El wrapper UC-007 crida `generaFactura(..., true, false)`.
- [x] La signatura manté `$marcaGenerada = true` per compatibilitat amb altres fluxos.
- [x] L'UPDATE `updGeneratFactura` queda condicionat per `$marcaGenerada`.
- [ ] En preproducció: descarregar una factura llegada amb `generada IS NULL` i comprovar abans/després que el camp continua `NULL`.


## 8. Contracte binari de descàrrega llegada — 2026-10-04

- [x] Backend respon `Content-Type: application/pdf`.
- [x] Backend respon `Content-Disposition: attachment` i elimina el temporal abans de finalitzar.
- [x] `alumnes-factura.js` consumeix la resposta com a `Blob`, no com a HTML/filename.
- [x] `alumnes-mostrar-alumne.js` consumeix la resposta com a `Blob`, no com a HTML/filename.
- [x] El navegador crea una URL temporal amb `URL.createObjectURL()` i la revoca.
- [x] La prova de frontera impedeix reintroduir `dataType: "html"` en aquest contracte.
- [ ] E2E navegador real: confirmar que el PDF s'obre/descarrega amb nom correcte a preproducció.


## 9. Aïllament dev/pre/prod — 2026-10-04

- [x] JS UC-007 usa `window.location.origin + "/ajax/"`.
- [x] La pàgina de factures carrega `/js/alumnes-factura.js?ver=1.9`.
- [x] La fitxa alumne carrega `/js/alumnes-mostrar-alumne.js?ver=2.3`.
- [x] Boundary test impedeix hardcode de `https://intranet.prisma.cat/ajax/`.
- [ ] A `intranet-pre.prisma.cat`, Network ha de mostrar totes les crides UC-007 contra `intranet-pre.prisma.cat`, mai contra producció.
- [ ] Confirmar que els assets 1.9/2.3 existeixen realment al document root de preproducció abans d'activar flags.

## 10. F02 · comodins de cerca llegada — 2026-10-04

- [x] `%` introduït per l'usuari s'escapa com a literal.
- [x] `_` introduït per l'usuari s'escapa com a literal.
- [x] SQL declara `ESCAPE '='` a les consultes UC-007 amb `LIKE`.
- [x] El `%` exterior afegit pel sistema continua permetent cerca parcial.
- [ ] Regressió amb dades reals que continguin `%`, `_` i `=` en camps històrics.

## 11. F07 · concurrència de PDF temporal — 2026-10-04

- [x] Cada petició crea un subdirectori privat aleatori.
- [x] El PDF ha de resoldre dins del subdirectori de la mateixa petició.
- [x] Cleanup d'èxit elimina PDF i subdirectori abans de respondre.
- [x] `finally` intenta cleanup també quan hi ha excepció.
- [ ] Preproducció: dues descàrregues simultànies de la mateixa factura han de retornar dos PDFs correctes sense 404/500 ni temporals residuals.

## 12. Consolidació de pendents — 2026-10-08

### 12.1. Ja cobert en codi/test i que no s'ha de continuar tractant com a «sense prova»

- [x] Relacions resoltes de rectificatives via original amb `RECTIFIED_ORIGIN` tenen cobertura a `InvoiceQueryServiceTest`.
- [x] Flags `is_before_payment`, `is_rectificative`, `is_rectified_original` i `is_historical` tenen cobertura de read model.
- [x] `invoice_scope_role` queda resolt i provat a `InternalInvoiceScopeResolverTest` i utilitzat per UC-080.
- [x] La UI econòmica UC-042 no intercepta `.cns-factura`; `StudentEconomicMostrarAlumneBoundaryTest` protegeix la frontera.
- [x] `js/alumnes-factura-sif.js` ha estat retirat; `/alumnes/factura/` carrega només el mòdul canònic.
- [x] Assets executables actuals: `alumnes-factura.js?ver=1.9` i `alumnes-mostrar-alumne.js?ver=2.3`.

### 12.2. CI específic introduït per al tancament

- [x] El runner `sif/tests/run-tests.php` admet `SIF_TEST_CLASSES` de forma optativa; sense filtre conserva el comportament complet anterior.
- [x] Existeix `.github/workflows/uc007-sif-checks.yml` amb lint PHP/JS, MySQL i execució dirigida de:
  - `Uc007IntranetBoundaryTest`;
  - `InvoiceQueryServiceTest`;
  - `ResolvedInvoiceVisibilityPolicyTest`;
  - `InternalInvoiceScopeResolverTest`;
  - `InternalApiAuthenticatorTest`;
  - `InvoiceDocumentAccessServiceTest`;
  - `StudentEconomicMostrarAlumneBoundaryTest`;
  - `LegacyInvoiceMutationGuardTest`;
  - `InvoiceQueryPreflightScriptTest`;
  - `InvoiceQueryIntranetPreflightScriptTest`.
- [ ] Conservar el primer run PASS d'aquest workflow sobre el head d'entrega i enllaçar-lo a l'evidència final.

### 12.3. Pendents estrictament runtime/preproducció

- [ ] E2E AL-16: número factura → `#/uuid/<UUID>` → detall correcte.
- [ ] E2E AL-17 amb una factura i amb múltiples factures.
- [ ] E2E AL-18 SIF → UC-080 i fallback legacy → PDF binari.
- [ ] FULL/MINIMAL amb rols reals i revocació de rol durant sessió.
- [ ] HMAC amb secret/clock/configuració reals.
- [ ] `SIF_DOCUMENT_ROOT` real, permisos, PDF/QR/XML, hash correcte, hash incorrecte i fitxer absent.
- [ ] Comprovar `fiscal_document_access` real per ALLOWED/DENIED/FAILED i rol efectiu.
- [ ] Regressió empresa/grup, històriques i original/rectificativa amb dades reals.
- [ ] Verificar `generada IS NULL` abans/després de descàrrega legacy.
- [ ] Dues descàrregues legacy concurrents sense col·lisió ni temporals residuals.
- [ ] Retirada definitiva del fallback quan totes les factures consultables quedin governades pel model SIF.

### 12.4. Criteri de tancament

Els `[x]` d'aquesta secció acrediten codi/contracte/test present, no producció. UC-007 només passa a **IMPLEMENTAT I PROVAT / TANCAT** quan el workflow dirigit queda verd sobre el head d'entrega i la matriu runtime/preproducció disposa d'evidència conservada.

### 12.5. Descàrrega UC-080 des de panell UC-042

- [x] El `fetch` de `alumnes-mostrar-alumne-economica-sif.js` envia el header XHR requerit per `sifDocument.php`.
- [x] Asset actualitzat a `?ver=1.2`.
- [x] `StudentEconomicMostrarAlumneBoundaryTest` fixa el contracte.
- [ ] E2E preproducció: descarregar PDF/QR/XML des del panell econòmic amb resposta 200 i nom/MIME correctes.

### 12.6. Estat del primer run del workflow dirigit

- [x] El workflow UC-007 s'ha creat i GitHub l'ha programat al PR #219.
- [ ] **No hi ha encara resultat de tests:** el job acaba abans del primer step i GitHub retorna 0 passos executats.
- [ ] Reexecutar quan la infraestructura d'Actions permeti iniciar runners.

Aquesta incidència no es marca com a regressió UC-007 perquè afecta simultàniament els altres workflows del repositori i no existeix cap assertion executada.

### 12.7. Preflight UC-007/080

- [x] Creat `sif/scripts/preflight-invoice-query.php` read-only.
- [x] Creat `codi-drive/intranet-actual/preflight-uc007-invoice-query.php` read-only.
- [x] Creats `InvoiceQueryPreflightScriptTest` i `InvoiceQueryIntranetPreflightScriptTest`.
- [x] Tots dos retornen `ok` i `ready`.
- [x] SIF exigeix `SIF_ENV` explícit, rols disjunts, HMAC, esquema, replay i storage privat.
- [x] Intranet exigeix entorn explícit, flags, URL/host/HTTPS, signed-path coherent, allowlist, assets i bridges.
- [x] Existeix `codi-drive/intranet-actual/uc007-runtime.example.env` sense secrets reals.
- [x] Afegits al workflow UC-007 dirigit.
- [ ] Executar-los als dos hosts de preproducció i conservar els JSON com a evidència.

### 12.8. Guard de mutacions legacy

- [x] `SIF_UC007_QUERY_ENABLED=1` activa automàticament el guard de mutacions legacy.
- [x] `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` continua activant el guard explícit.
- [x] Amb bloqueig explícit però query UC-007 desactivada, el guard falla tancat amb 503.
- [x] Amb tots dos flags desactivats es conserva la compatibilitat legacy.
- [x] `LegacyInvoiceMutationGuardTest` fixa aquest contracte.

### 12.9. Cerca autoritzada i rols

- [x] El `limit` s'aplica després del filtratge de visibilitat, no sobre candidats crus.
- [x] `has_more` continua sent correcte quan hi ha factures no autoritzades entre dues autoritzades.
- [x] `InvoiceReadRepository::search()` suporta `OFFSET` enter controlat.
- [x] FULL/MINIMAL solapats fallen tancat.
- [x] El preflight detecta rols FULL/MINIMAL no disjunts.

### 12.10. Read-only server-side i PII

- [x] Llistat legacy UC-007 renderitzat amb `readOnly=true`.
- [x] Detall legacy UC-007 renderitzat amb `readOnly=true`.
- [x] El servidor no emet anul·lació ni edició al circuit UC-007.
- [x] Els wrappers de cerca legacy són POST-only.
- [x] `$_GET` queda fora dels tres wrappers amb DNI/correu/selector.
- [x] Same-origin és obligatori per totes aquestes consultes.

### 12.11. Cadena rectificativa i readiness per host

- [x] A → R1 → R2 conserva relacions funcionals de l'original arrel.
- [x] `RECTIFIES` no s'hereta com a relació de participant.
- [x] El recorregut té protecció de cicles.
- [x] Preflight SIF separat de preflight intranet.
- [x] Preflight SIF valida índex únic anti-replay i columnes crítiques.
- [x] Preflight intranet valida entorn explícit, flags declarats, URLs HTTPS, host d'entorn, coherència URL/signed-path, allowlist, assets i bridges.
- [x] Totes les crides query UC-007 declaren `X-Requested-With: XMLHttpRequest` explícitament.
- [x] Assets canònics després de l'enduriment: factura `1.9`, fitxa alumne `2.3`.
- [x] Document de zero bytes falla tancat.
- [ ] Executar els dos preflights als hosts reals i conservar els JSON.


### 12.12. Passada exacta de preproducció i evidència

Ordre recomanat:

1. [ ] Desplegar el head candidat del PR #219 amb flags UC-007/080 encara a `0`.
2. [ ] Executar al SIF `php sif/scripts/preflight-invoice-query.php`; conservar JSON amb `ready=true`.
3. [ ] Executar a intranet `php preflight-uc007-invoice-query.php`; conservar JSON amb `ready=true`.
4. [ ] Confirmar a Network que es carreguen `alumnes-factura.js?ver=1.9` i `alumnes-mostrar-alumne.js?ver=2.3`.
5. [ ] Activar només `SIF_UC007_QUERY_ENABLED=1`.
6. [ ] Cerca SIF per UUID, número, DNI/CIF, correu i inscripció; conservar captures/respostes sense dades sensibles innecessàries.
7. [ ] Comprovar que cada POST a `sifFactures.php` envia `X-Requested-With: XMLHttpRequest`.
8. [ ] Provar A → R1 → R2: cercar per inscripció de l'original i verificar que R2 apareix i obre correctament.
9. [ ] Provar rol FULL i rol MINIMAL; verificar projecció i denegacions.
10. [ ] Revocar un rol en BD, refrescar sessió i verificar que no es conserva accés antic.
11. [ ] Fallback legacy: GET als tres wrappers de cerca ha de retornar 405; POST same-origin ha de continuar funcionant.
12. [ ] Verificar que el fallback no emet control d'anul·lació ni llapis d'edició.
13. [ ] Activar UC-080 només després de preparar storage/hash.
14. [ ] Descarregar PDF/QR/XML vàlids; comprovar MIME, nom, mida i ledger ALLOWED.
15. [ ] Provar hash incorrecte, fitxer absent/path fora de root i document de zero bytes; comprovar DENIED/FAILED esperat.
16. [ ] Repetir els dos preflights amb flags finals i conservar JSON.
17. [ ] Conservar URL del workflow UC-007 verd sobre el mateix head.

Evidència mínima a conservar al dossier d'entrega:

- SHA del head desplegat;
- JSON preflight SIF;
- JSON preflight intranet;
- run id del workflow UC-007;
- captures Network dels assets i de les crides UC-007/080;
- consulta SQL/registre de `fiscal_document_access` sense exposar secrets;
- abans/després de `generada` per fallback legacy;
- resultat A/R1/R2 i FULL/MINIMAL;
- incidències obertes si algun gate no és verd.


### 12.13. Retenció del ledger anti-replay

- [x] `SIF_INTERNAL_API_REPLAY_RETENTION_SECONDS` té default 86400.
- [x] El preflight exigeix retenció >= `max(3600, 4 × clock-skew)`.
- [x] Existeix `sif/scripts/cleanup-internal-api-requests.php`.
- [x] El cleanup és dry-run per defecte.
- [x] El `DELETE` només s'executa amb `--apply`.
- [x] `InternalApiReplayRetentionScriptTest` protegeix el contracte.
- [ ] Preproducció: executar dry-run i conservar JSON.
- [ ] Preproducció: inserir/identificar files prou antigues en un entorn controlat, executar `--apply` i verificar que només s'eliminen les anteriors al cutoff.
- [ ] Programar execució periòdica (recomanat: diària) i conservar la configuració operativa.
- [ ] Verificar que una petició dins la finestra HMAC continua protegida contra replay després del cleanup.

### 12.13. Família rectificativa completa

- [x] `resolved_relations` d'una rectificativa nested hereta la relació funcional de l'original arrel.
- [x] La cerca per inscripció troba R2.
- [x] El detall de R2 projecta tota la família A → R1 → R2 completa, no només l'aresta immediata.
- [x] La resolució talla cicles mitjançant UUIDs ja coneguts.

### 12.14. Fail-closed de frontera intranet

- [x] HTTP 2xx SIF malformat no autoritza mutació legacy.
- [x] UC-007/080 exigeixen `assertSameOrigin(true)`.
- [x] Mode estricte exigeix `INTRANET_ALLOWED_ORIGINS` explícit.
- [x] Mode estricte exigeix `Origin` o `Referer`.
- [x] Es manté l'exigència `X-Requested-With: XMLHttpRequest`.
