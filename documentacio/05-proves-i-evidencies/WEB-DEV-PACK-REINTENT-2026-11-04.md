# WEB-DEV · Alta PACK: ReferenceError, GET repetits i reintent amb resultat incert (04/11/2026)

## Evidència i abast
Incidència observada al formulari `/inscripcions/packs/competencia-digital-ia` de WEB-DEV:
- `Uncaught ReferenceError: codiPostal is not defined` en `mostrarLlistatPoblacions` després de perdre el focus al CP.
- GET duplicats de `enviamentPubli.php` i `comHasConegutPrisma.php` en validar correu, canviar el focus i prémer «Enviar dades».
- Modal «No s'ha pogut confirmar el resultat de la inscripció» que deixava novament habilitat el botó. El modal és compatible amb un HTTP 200 que no conté el token PACK `v2.`, un 503, un conflicte 409 o un error de transport: **no acredita per si sol cap alta duplicada**.

## Correcció acotada al client
- Declarar correctament la memòria `codiPostal` abans de llegir-la.
- Coalescència d'una sola consulta per valor exacte de correu; cancel·lació de consultes obsoletes, sense canviar-ne el valor enviat al servidor, i ignorar respostes tardanes.
- Gestors delegats amb espais de noms i substitució prèvia per no acumular esdeveniments quan es recarrega la UI.
- Evitar submit natiu del botó quan el JavaScript gestiona el POST.
- Després de resposta invàlida, 409, 503, 5xx o error de xarxa: no permetre un altre POST automàtic/manual des de la mateixa vista. Conservar `requestId` a `sessionStorage`. Un 422 de validació de dades d'entrada abans de l'alta permet corregir.
- Conservar el `requestId` després del token d'èxit, també si l'usuari torna amb «Enrere», per evitar una altra alta amb identificador nou.
- Canviar versió del recurs a `pagina_inscripcio_pack.php` per invalidar la memòria cau.

## Garanties existents del servidor
`web/public/ajax/enviarInscripcioPack.php` ja ofereix mutex de `requestId` i comparació de fingerprint `RH1`. Un replay del mateix `requestId`, amb idèntiques dades i alta íntegra, retorna el token anterior abans de tornar a reservar `IDPAG`; un payload diferent causa 409. Aquesta correcció no altera el codi fiscal, l'ordre de persistència, els correus de recuperació aprovats ni els tractaments postcommit. Els GET repetits de les captures no acrediten dobles INSERT.

## Proves
- `web/tests/uc015_pack_submit_retry_guard_no_db.cjs`: parseig del JS, regles del botó/retry, coalescència AJAX, gestors, resposta obsoleta i bloqueig.
- Verificació del JavaScript i 16 comprovacions amb funcions reals aïllades en V8: 16 PASS / 0 FAIL. La suite Node versionada s'ha preparat però **no s'ha executat al repositori**, i les proves HTTP/BD/SMTP reals no estan acreditades.

## Diagnòstic pendent de l'alerta al hosting
No s'ha fet cap POST de prova real. Abans de repetir una inscripció existent, inspeccionar **en dades anonimitzades** a DevTools > Network la petició `ajax/enviarInscripcioPack.php`, el seu `Status` i el cos de la resposta, sense compartir document, email o token `v2`.
- 422: validació acadèmica de document.
- 403: `PublicWebMutationAuthorization::assertSameOriginAjax()` (origin o X-Requested-With).
- 503: consultar logs `UC087_PACK_SCHEMA_PREFLIGHT_REFUSED`, `UC087_PACK_REPLAY_LOOKUP_REFUSED` i `UC087_PACK_COMPOSITION_REFUSED`.
- 409: comparar `RID`, `RH1`, `PACK_ORDINAL`, `IDPAG` i rebuts UC107 amb accés administratiu, sense nova alta.
- 200 sense token `v2.`: consultar warnings/sortida HTML del PHP de resposta, que pot enmascarar el token (no modificar HTTP a cegues).

Només lectura al WEB-DEV, si es registra una alerta de schema:

```sql
SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inscripcions'
  AND COLUMN_NAME IN ('DNI', 'TIPUS_DOCUMENT', 'PAIS_EMISSOR_DOCUMENT');
```

`DNI` requereix `varchar(30)` o més i NO NULL; `TIPUS_DOCUMENT` `varchar(24)` o més i NULL; `PAIS_EMISSOR_DOCUMENT` `char/varchar(2)` o més i NULL. Qualsevol canvi de schema és independent i exigeix revisió.

## Lliurament i desplegament
Canvis **només** a `web/public/js1619773569/mostrarInscripcioPack.min.js` i `web/public/pagina_inscripcio_pack.php`; test i aquest dossier no s'han de publicar. **No s'ha desplegat ni verificat al hosting.** No tocar secrets, `sif/`, Redsys, correus ni base de dades.

QA necessari amb dades de prova controlades, un cop reconciliada qualsevol inscripció anterior: un únic `POST` en fer clic, un GET per correu no canviat, cap `ReferenceError`, no es permet segon POST després d'incertesa, i recovery del mateix `RID` sense crear un segon `IDPAG`.

## Correcció definitiva de l'URL de confirmació (05/11/2026)

**Instrucció explícita de la responsable i contrast amb `original/web`:** el HASH va com a part de la ruta, **no** com a fragment `#` ni com a `confirmationToken` POST amb URL neta.

- La font històrica `original/web/js1619773569/mostrarInscripcioPack.min.js` concatenava la resposta al final de `/packs/confirmacio/` i feia `window.location.replace(urlConf)`.
- Client corregit: `PrismaPay.url('/packs/confirmacio/') + encodeURIComponent(msg.trim())`, amb resposta `v2.` segura per path; la cookie de PAY continua sent interna, i la ruta pública no perd l'identificador.
- Correu de pagament independent: `PrismaPayUrls::url('/pagaments/') . $hashIdPag` (sense `#`), que el PAY resolveix cap a `IDPAG` després de validar el token. La URL original d'un PACK ja matriculat es pot tornar a obrir sense crear una nova alta.
- **Limitació vigent:** `PackConfirmationToken::TTL_SECONDS = 86400` (24 h) en el v2 actual; això no es modifica en recuperar el format URL. L'enllaç persistent de pagament es genera separat amb el token d'IDPAG legacy mentre s'accepti, o gp2 subjecte a límit de 30 dies després de cutover.
- Per conservar la URL literal a PAY sense la redirecció 303 actual, el gateway i les pàgines PAY s'han preparat a la PR dedicada del 05/11/2026. És una dependència de publicació conjunta.
- La ruta amb HASH és un bearer d'accés: apareix en l'adreça HTTP, i per tant en logs/proxies/historial. Cal mantenir HTTPS, `Referrer-Policy:no-referrer`, noindex i no-store, sense carregar recursos de tercers que el puguin exposar. No compartir hashes reals a tickets o captures.
- Evidència: contracte JS estàtic revisat per URL directa; HTTP i PAY-DEV reals pendents de validació.

