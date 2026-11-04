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

## Correcció de transport de confirmació (04/11/2026, petició expressa)
- El JS del PACK passa a navegar cap a `/packs/confirmacio/#<token-v2>`, amb fragment codificat, com els clients CURS i TALLER. El fragment no s'envia al servidor en la petició GET i el PHP PAY manté el seu intercanvi intern (cookie HttpOnly, POST i redirect 303); les proteccions de reintent i el `requestId` original segueixen intactes.
- **Limitació decisiva:** `PackConfirmationToken::TTL_SECONDS = 86400` (24 h), per tant aquest comprovant no és un enllaç de pagament permanent. El link que ha d'arribar al correu per a pagaments posteriors és `/pagaments/#<hash-idpag>` (model legacy quan `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0`), que identifica l'IDPAG i que PAY torna a validar en cada visita. Amb el nou format gp2 la durada màxima és 30 dies; la renovació segura d'accés no està implementada en aquest canvi.
- La URL de confirmació pot quedar neta després de l'intercanvi del fragment; no afirmar que és permanent o que queda copiable indefinidament des de la barra del navegador.
- L'error genèric `El servei de pagament no està disponible temporalment` és independent i cal revisar `SIF_PAY_WEB_ROOT` i els fitxers del checkout privat (#1564). No es fan altes ni cobraments de prova per validar la navegació.
- Cobertura afegida al runner `web/tests/uc015_pack_submit_retry_guard_no_db.cjs`: assert de hash fragment i absència de POST de confirmació des del client; test natiu/HTTP pendent.
