# UC-007 — defectes compartits de proxy/UI, revisió estàtica (28/10/2026)

> **POSTMERGE VIGENT · 28/10/2026:** [DESENVOLUPAMENT COMPLET a main del recorregut intern F01–F07/AL16–AL18 DEV/TEST](2026-10-28-integracio-main.md), integrat per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` i verificat després de la fusió. **SUPERADA PARCIALMENT PER aquesta addenda** la fotografia anterior de candidata o main pendent. Es conserven els SHA, fragments, procedència i resultats següents; no s'han reexecutat proves en la integració. #444/#1376/#696 i els límits d'entorn/desplegament continuen vigents.

> **SUPERADA PARCIALMENT PER [la compleció del mateix dia](2026-10-28-desenvolupament-complet.md):** els defectes descrits s'han reproduït/corregit als fronts propietaris #945/#1363 i consolidat a la candidata #1395. Els fragments inferiors fixen la prova del baseline i es conserven íntegres. No són pendents de codi al nou conjunt candidat ni s'han integrat a main per aquest lliurament.

## Tall i límits

Base GitHub: `ebc252d5fbe687741405b14262c1feddb821b272`.

Les fonts locals s'han contrastat amb SHA de blob Git. No s'ha executat PHP, JavaScript, navegador, HTTP, MySQL ni cap suite de #444/#1376. Els casos següents són evidència per lectura de codi i condicions de reproducció proposades; no s'etiqueten com a proves runtime PASS/FAIL.

Segons la distribució de fronts comprovada per l'auditoria principal, els fitxers afectats estan coberts per #945/#1363. No s'ha fet cap edició productiva ni implementació competidora. La propietat/estat de les PR s'ha de mantenir al dossier principal.

| Fitxer | SHA de blob llegit |
| --- | --- |
| `intranet/ajax/alumnes/sifFactures.php` | `fa0a317449b1de00a159991e89f029825be6790e` |
| `intranet/js/alumnes-factura.js` | `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710` |
| `intranet/Uc001LegacyInvoiceLookup.php` | `2411ff84d58ed14f181e40ff15896c36662c96be` |
| `intranet/Uc001LegacyLookupEndpoint.php` | `22e5fadc043d913b1f138fa7d8bd1d9d84b99e6b` |
| `intranet/SifInternalApiClient.php` | `c44d612947c1da2a45a62d1dc71bf9495098c352` |
| `sif/src/Service/ResolvedInvoiceVisibilityPolicy.php` | `098b5158b83ffb254cdd45699db47836c5dc7a08` |
| `sif/src/Service/InvoiceQueryService.php` | `0d681c99857e864a2f65644c710461189232d31a` |

## D1 · `view_by_enrollment` perd l'ID original abans de consultar el SIF

**Confirmat per lectura de codi; execució NO REALITZADA.**

En `sifFactures.php`, línies 67–79:

```php
$idInsc = (string) ($payload['id_insc'] ?? '');
if (!ctype_digit($idInsc) || (int) $idInsc <= 0) { /* 422 */ }
$matches = $client->searchInvoices(
    $actorId, $roles,
    ['source_ids' => [(int) $idInsc], 'source_type' => 'INSCRIPCIO'],
    20
);
```

La validació prèvia (55–59) permet string o int. No hi ha comprovació de longitud/rang del decimal abans del cast. Un decimal positiu en text fora de rang pot passar el guard i perdre valor abans de formar el payload signat. Exemple proposat sobre PHP de 64 bits: `id_insc="9223372036854775808"`; el consumidor rep el límit enter convertit en lloc del text demanat. El canvi de criteris SIF no pot reconstruir l'original un cop el proxy l'ha convertit.

**Impacte acotat:** consulta amb identitat alterada o fals resultat d'absència; només es retorna una altra factura si existeix una relació amb l'ID convertit i les autoritzacions la permeten. No prova salt d'ACL ni cap escriptura fiscal.

**Condició de reproducció proposada:** canal habilitat i sessió/ACL/origen vàlids; enviar el decimal fora de rang a `action=view_by_enrollment` i observar el criteri rebut pel client doble. La resposta esperada és 422 abans de consultar el client. Incloure ID positiu vàlid, límit vigent, màxim+1, decimal molt llarg i tipus no admesos.

**Correcció al front propietari:** validar format i rang exactes abans del cast. No solucionar-ho només al servei SIF, ni inventar un ID substitut.

## D2 · El primer llistat de múltiples candidats legacy envia una ordenació invàlida

**Incompatibilitat directa productor/consumidor, confirmada estàticament.**

En `cercarFacturesLlegat`, JS línies 378–384:

```javascript
if (vectDnies2.length === 1)
    cercarUSuari(vectDnies2[0]);
else
    mostraLlistatUsuaris(vectDnies2.join('|'), 'cog', 'asc');
```

`mostraLlistatUsuaris` envia el valor sense convertir-lo a `mostrarTaulaUsuaris2.php` (869–882):

```javascript
data: { dnies: dnies, orderBy: orderby, asc: asc }
```

El wrapper canònic executa `Uc001LegacyLookupEndpoint::serve('candidates')`, que crida `Uc001LegacyInvoiceLookup::renderCandidates`. Aquest lector fa (94–100):

```php
$direction = self::text($input, 'asc', 1);
if (!in_array($order, ['dni', 'nom', 'cog'], true)
    || !in_array($direction, ['0', '1'], true)) {
    throw new InvalidArgumentException('Ordre no valid', 422);
}
```

**Precisió:** amb literal `asc`, el rebuig ja es produeix a `text(..., 1)`, perquè són tres caràcters, amb `Criteri no valid`/422, abans de la llista de valors i abans de qualsevol SELECT del renderer. El wrapper retorna error genèric amb status 422.

**Condició:** cerca legacy amb almenys dos identificadors vàlids, canal/ACL/origen FULL operatius. El cas d'un únic candidat no passa per aquesta branca. Els clics posteriors d'ordenació ja passen `0` o `1` (JS 902/904), però no solucionen el primer llistat que ha fallat.

**Correcció al propietari:** emetre el valor ascendent del contracte vigent (`1`) des de la primera crida i mantenir la validació estricta del servidor. Prova proposada de flux de dos candidats fins al primer render; no executada.

## D3 · MINIMAL descarta flags que el renderer tracta com a falsos

**Incompatibilitat de projecció/presentació confirmada estàticament.**

`InvoiceQueryService::invoiceProjection` (360–392) crea els booleans:

- `is_before_payment`
- `is_rectificative`
- `is_rectified_original`
- `is_historical`

La projecció MINIMAL de `ResolvedInvoiceVisibilityPolicy::project` (64–85) retorna una nova llista de camps que **no conté aquests quatre flags**. Conserva, entre altres, `emesa_abans_cobrament`, `tipus_factura`, `estat_factura` i `estat_aeat`. La política s'aplica tant a `view` com als resultats de `search` en `InvoiceQueryService`.

El renderer no transforma la projecció rebuda:

```javascript
// uc007RenderFacturaSif, línia 499
uc007Dl('Emesa abans de cobrament',
    invoice.is_before_payment === true ? 'Sí' : 'No');

// uc007InvoiceKindHtml, línies 835–844
if (invoice && invoice.is_historical === true) { /* Històrica */ }
if (invoice && invoice.is_rectificative === true) { /* Rectificativa */ }
else if (invoice && invoice.is_rectified_original === true) { /* Original rectificada */ }
else if (invoice && invoice.is_before_payment === true) { /* Abans de cobrament */ }
else if (!invoice || invoice.is_historical !== true) { /* Normal */ }
```

**Conseqüència per un actor MINIMAL:** una factura amb `emesa_abans_cobrament=1` es presenta com «Emesa abans de cobrament: No»; històriques, rectificatives i originals rectificades poden rebre el distintiu «Normal». Això afecta el distintiu de resultats i detall. Els camps textuals de tipus/estat conservats poden seguir mostrant el valor correcte: no és pèrdua completa de l'estat.

**Falsos positius descartats:** no és un bypass de permisos; el servidor continua retirant imports, receptor, línies, pagaments i documents. Tampoc s'afirma defecte per FULL, on aquests booleans sí que sobreviuen.

**Prova proposada:** comparar la presentació de fixtures FULL/MINIMAL d'anticipada, històrica, rectificativa i original rectificada. Cal decidir al front propietari com consumir els camps ja autoritzats o presentar «no disponible», sense deduir silenciosament fals d'absent. No ampliar el scope MINIMAL ni afegir dades exposades sense revisar el contracte.

## D4a · La generació cobreix la primera cerca, però no els AJAX secundaris ni el detall

**Risc concret d'ordre de respostes; identificat estàticament, sense execució de navegador.**

Hi ha protecció correcta a la cerca principal:

- `window.uc007SifSearch` (245–251, 285–287, 316–318) incrementa generació i avorta les primeres peticions.
- `cercarFacturesLlegat` (328–350, 388–390) conserva generació i descarta la primera resposta obsoleta.

La generació **no es propaga** des d'aquesta primera resposta a:

- `mostraLlistatUsuaris` (869–911), que guarda el request només en variable local i escriu `#resultats-cerca` sense comprovar generació;
- `cercarUSuari` (915–963), amb el mateix patró;
- `mostrarModalConsultaInformacio` (966–994), que reemplaça el mateix modal que el detall SIF;
- `mostrarModalPrevisualitzaFactura` (1041 i següents), també sense comprovació;
- `uc007MostrarFacturaSif` (441–485), que reemplaça el modal i hi enllaça documents/relacions de la resposta que arribi.

**Seqüència suficient per al llistat:** la cerca A arriba al callback autoritzat i engega la petició secundària d'històric A; comença i acaba una cerca nova B; arriba la petició secundària A i sobreescriu els resultats B. La nova cerca només avorta `uc007SifSearchRequest` i `uc007LegacySearchRequest`, no la petició secundària.

**Seqüència suficient per al detall:** dues invocacions solapades de `uc007MostrarFacturaSif(A)` i `uc007MostrarFacturaSif(B)`; si B completa abans que A, A pot quedar al modal tot i que B és l'última selecció. Les fallades tardanes també poden mostrar un error aliè a la selecció actual.

**Límit:** no s'ha reproduït una seqüència amb clics reals ni s'afirma que els modals permetin tots els interleavings d'usuari. El defecte és que els callbacks no tenen cap vinculació amb la selecció/generació vigent quan es produeixen peticions solapades.

**Falsos positius descartats:** no dir «tot el legacy manca de generació». La primera cerca sí que està protegida. El circuit separat `js/uc001-historical-documents.js` té el seu propi control de generació i no queda inclòs en aquesta incidència.

**Correcció/prova proposada al propietari:** propagar el context vigent als callbacks secundaris i usar identitat/generació pròpia de detall, amb peticions fora d'ordre controlades. No executada.

## D4b · `view` no valida el contracte de la resposta ni la vinculació amb l'UUID sol·licitat

**Defensa de contracte absent, confirmada per lectura; no es pressuposa resposta incorrecta del productor normal.**

`SifInternalApiClient::viewInvoice` (305–310) delega al transport; `requestTo` (1095–1103) només exigeix que el JSON es converteixi en array PHP:

```php
$decoded = json_decode($response, true);
if (!is_array($decoded)) throw new RuntimeException(...);
$decoded['_http_status'] = $status;
return $decoded;
```

El proxy `sifFactures.php`:

- en `action=view` (61–66), envia directament la resposta del client a la sortida comuna;
- en la branca d'una única coincidència d'inscripció (105–107), afegeix `resolution=VIEW` sense validar el detall;
- aplica `assertUc007InvoiceSearchResponse` a les cerques, però no hi ha una validació equivalent de detall;
- a la sortida (183–196), mapeja els errors de status, però no comprova `invoice.uuid_factura`, estructura ni completitud.

El navegador, `uc007MostrarFacturaSif` (455–462), només requereix `res.ok === true`. `uc007RenderFacturaSif` inicia amb `var invoice = res.invoice || {}`.

**Casos de resposta upstream proposats (HTTP 200):**

1. `{"ok":true}`: supera els dos consumidors i renderitza un detall buit amb valors per defecte («Normal» / «No»).
2. `{"ok":true,"invoice":{"uuid_factura":"<UUID B>","num_visible":"B"}}` per una petició de l'UUID A: no hi ha comprovació de correspondència al proxy ni al detall JS.
3. `{"ok":false,...}`: el proxy la pot reenviar com HTTP 200, però el JS la rebutja. **Aquest tercer cas no és èxit fals de la UI.**

**Falsos positius descartats:** el productor `InvoiceQueryService::view` normal valida l'UUID, localitza factura, aplica política i retorna la seva projecció. No s'ha demostrat que en condicions normals retorni els casos 1/2, ni s'ha trobat accés a dades sense ACL. És un contracte consumidor incomplet davant resposta malformada/discordant o regressió d'upstream. `FEATURE_DISABLED` retorna una resposta específica sense invoice abans de consultar SIF; la validació futura ha de distingir aquesta resolució legítima, sense convertir-la en detall.

**Correcció/prova proposada al propietari:** validar `ok`, estat HTTP, camps mínims segons projecció i igualtat de UUID esperat en les dues vies de detall; rebutjar dades inconsistents amb error controlat abans de renderitzar/bindar accions. Conservar mapatge 403/404/422 i errors d'upstream. No executada.

## Estat de la subauditoria

- Revisió de fonts: REALITZADA, SHA fixats.
- Reproduccions PHP/JS/HTTP/navegador: NO EXECUTADES, respectant #444/#1376.
- Edicions productives: CAP.
- Publicació, merge, entorns i activació: CAP.

