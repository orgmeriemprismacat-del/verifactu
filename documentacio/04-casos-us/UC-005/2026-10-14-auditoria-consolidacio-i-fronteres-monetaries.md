# UC-005 · Auditoria nova, consolidació i fronteres monetàries

Data: 14/10/2026. Base: `78e6878c15b86092f80fc294c69df74a97a77d6c`.
Branca del lot: `fix/uc005-audit-exact-money-20261014`.

## 1. Abast, fonts i estat real

Recorregut manual UC-005: pàgina/JS d'intranet, proxy, client intern, aprovació UC-074, preview/confirm, builder i emissió; cues documentals i preflight AEAT; entrades CLI heretades. UC-001/007 són dependències d'accés/consulta. UC-013/USOC és un consumidor relacionat, no un segon lot de devolució bancària. No es reaudita el negoci complet d'altres UC.

Llegits AGENTS, protocol DEC-GOV-2026-10-11-01, blocs pertinents del registre de decisions, README de repositori/SIF/intranet/documentació, índex UC-005, reconciliació del 10/10, consolidació #824 i decisió DEC-SIF-2026-10-12. Les lectures parcials de fitxers llargs i els límits transitius es declaren aquí; no és una certificació exhaustiva del repositori.

**DOCUMENTAT:** aquest dossier, índex reconciliat, manifest i evidència. **IMPLEMENTAT:** quatre executables corregits a la branca, NO a main. **PROVAT:** 92 comprovacions pures locals i 5 lint. **VERIFICAT:** blobs font i perímetre declarat; no equival a E2E. **DESPLEGAT:** NO.

La #824 està realment fusionada: head `66e60fd347dc8190dc18315b6b5cf505e39357f4`, merge `d619fc2798acc1c7f5d3587a9f06c7b6df1bb61f`, 13/10/2026. El seu text històric «sense merge» no descriu l'estat actual. El codi vigent s'ha contrastat directament, no s'ha donat per provat perquè la PR existeixi.

## 2. Regla aplicada; cap decisió fiscal nova

DEC-SIF-2026-10-12 exigeix imports com a strings decimals o enters, màxim dos decimals, sense floats, notació científica ni arrodoniment previ. `120.000` també es rebutja. Es reutilitza `DecimalAmount`, però aquest helper compartit admet floats per altres callers: UC-005 ha d'aplicar el control de tipus abans d'invocar-lo.

`iva_pct` és un percentatge, no diner: es conserva el seu contracte anterior. No es canvia elegibilitat E1, política de tipus ni autoritat de la classificació humana. R1/R3/R4 són els tipus expressos del guard CLI vigent; les mencions R1–R5/F3 en antecedents no aproven F3/R2/R5. F2 i els supòsits fiscals per caller no es resolen amb aquest pegat.

Una rectificativa crea una nova identitat fiscal R i conserva l'original. DIFERENCIES és delta fiscal; SUBSTITUCIO és import final corregit. Cap dels dos acredita cobrament o refund. No es copia IDPAG/DS_ORDER com si la rectificativa fos el mateix pagament.

## 3. Recorregut real i errors

1. `intranet/alumnes-factura.php` és GET-only i passa per `Uc001InvoicePageCutoverGate`. La configuració JS de UC-005 només s'habilita després de sessió, permisos i CSRF. `js/alumnes-factura.js` exposa preview/confirm i envia JSON; la presència d'aquestes funcions no prova que tota la interacció humana estigui acabada.
2. `ajax/alumnes/sifRectificarFactura.php`: només POST i flag explícit; context de sessió, same-origin, actor/rols i CSRF; Content-Type JSON, UUID factura i UUID decisió. Normalitza la correcció i crida `SifInternalApiClient::previewRectification/confirmRectification`. Un upstream 401, 0 o >=500 es tradueix a 502 sense exposar detalls interns. No s'ha executat aquesta frontera HMAC/HTTP/sessió real.
3. `sif/public/api/factures/rectify.php`: autentica HMAC i actor. `approve_classification` ja crida `FiscalCorrectionApprovalService` sota flag i rol fiscal separats, amb evidència i source fingerprint. Preview/confirm exigeixen decisió registrada, política/entorn i fingerprint de font. El client intern ja conté `approveFiscalCorrection`; no es crea un productor rival.
4. `RectificationCommandService::prepare` rellegeix la factura SIF, resol la decisió, construeix payload normalitzat i fingerprint. SUBSTITUCIO negativa es rebutja. El preview retorna efecte fiscal amb `refund_amount=null`; la confirmació comprova fingerprint abans d'emetre.
5. `ManualRectificationService` passa el payload a `InvoiceService`; el callback bloqueja l'original, verifica snapshot, escriu `factura_rectificacio`, marca l'original `RECTIFIED` i executa el callback de confirmació. Aquest revalida font immutable i fingerprint sota lock, captura **totes** les originals amb `RectificationConfirmationSourceEvidence`, afegeix auditoria/esdeveniment operacional i jobs PDF/XML/QR. No es toca aquest nucli compartit en aquest lot. Les garanties transaccionals són lectura de codi, NO prova de rollback/concurrència executada aquí.
6. El builder no accepta arbres AEAT del caller. El recorregut canònic referenciat és snapshot normalitzat → `FiscalSnapshotFactory` → `RegistrationSnapshot` → `FiscalMapper` → `RecordFactory`. `AeatRectificationMapper` s'injecta però no és invocat per `RectificationCommandService`: no es presenta com a generador real de l'XML. Els interiors complets de mapper/repository/emissor no s'han reexecutat en aquest lot.
7. `FiscalQueueProcessor` executa integritat i `RectificationSourceAeatSendGuard` **abans** del ledger d'intent i d'HTTP. El guard consulta totes les originals, exigeix evidència per UUID quan n'hi ha diverses, estat admès i fingerprint coincident. Els conflictes fiscals i els errors tècnics de preflight van a holds diferents. Transport incert va a revisió, no a reintent cec. La lectura del worker s'ha centrat en aquest tram; no es certifica aquí tot el lifecycle de conciliació AEAT.
8. Els jobs de documents no equivalen a PDF/XML/QR generats. No s'ha acreditat un consumer SMTP específic de rectificatives ni un correu lliurat. #841 és un front de notificacions de pagament: no se n'infereix cobertura automàtica de UC-005. La seva fallada no autoritza una segona emissió fiscal.
9. Els CLI `preview-manual-rectification.php` i `process-manual-rectification.php` són heretats i no substitueixen UC-074. `RectificationCliExecutionPolicy` limita LOCAL/DEV/TEST i exigeix opt-in addicional per emetre; PRE/PROD continuen bloquejats. El lot només prova arguments invàlids, sense configuració ni connexió BD.

En un 409 de fingerprint cal obtenir nova classificació/preview segons l'origen del canvi; no reutilitzar cegament una decisió antiga. Davant resposta perduda cal consultar l'UUID i estat abans de repetir l'operació. El replay/idempotència transaccional continua sent prova d'integració pendent; el test local només demostra estabilitat del payload per imports exactes equivalents.

## 4. Defecte reproduït i consolidació de codi

**UC005-MONEY-01:** `number_format((float) ...)` al proxy i al builder transformava entrades prohibides abans dels validadors centrals. Exemples: `-40.001`, `-40.000` i `-4e1` es convertien en `-40.00`. Una validació posterior només veia el valor ja arrodonit. No és evidència de factures o cobraments reals incorrectes.

**UC005-CLI-01:** els dos CLI feien el mateix arrodoniment i carregaven configuració abans de validar els arguments; el parser era fora del `try`. Ara es rebutja diner invàlid amb JSON/code 422 abans de configuració, política i BD. No es canvia cap gate d'execució.

Canvis limitats a:
- `intranet/ajax/alumnes/sifRectificarFactura.php`: parser decimal estricte local al host intranet; no depèn del filesystem PAY. Amount/import i els quatre imports del bloc fiscal; percentatge separat. Manté origen/CSRF/rols/flags/UUID i resposta d'errors.
- `sif/src/Service/ManualRectificationPayloadBuilder.php`: control de tipus abans de DecimalAmount, operació en cèntims, fonts monetàries estrictes i zero exacte; percentatges amb contracte anterior. Preserva fiscal_lines, identitat immutable, billing, referències i relacions.
- Els dos CLI: parsing exacte i dins de la captura d'errors abans de config. Mateixos arguments, política d'entorn i serveis posteriors.

Els callers que encara lliurin floats obtindran 422; no es restaura l'arrodoniment per compatibilitat. Cal adaptar-los a imports exactes i validar-los. No s'ha comprovat aquí tot consumidor transitiu de UC-013/USOC ni tota la família de línies normalitzades.

## 5. Procedència i classificació de fitxers necessaris

| Peça contrastada | Classificació | Evidència / acció |
| --- | --- | --- |
| Proxy canònic UC-005 | Ja consolidat al tall; adaptat en aquest lot | Canònic i codi-drive tenen el mateix blob `f285aec...`; el defecte no justifica tornar a copiar-lo. |
| `SifRectificationAccess.php` | Ja consolidat | Blob canònic i codi-drive `cf6b4c0...`; es preserva. |
| `LegacyInvoiceReadContext.php` | Adaptat correctament | Canònic `d9454df...`, font `9aa7ac2...`: límits de sessió, allowed_classes i control d'errors millorats. No restaurar unserialize sense restriccions. |
| Pàgina GET/gate i JS canònics | Adaptats; consumidor humà pendent de verificació | Blobs `97ce489...` i `38787ed...`; no es promociona HTML antic ni es canvia el pin JS. Comparació completa de tots els assets/transitius pendent. |
| `SifInternalApiClient.php` | Canònic amb evolució compartida; no modificar | Blob `fbca765...`; mètodes d'aprovació/preview/confirm llegits. Comparació transitiva amb codi-drive pendent; fitxer ocupat per #852. |
| Builder, serveis UC-005 i productor/guards UC-074 | Ja canònics; builder adaptat aquí | No provenen d'una còpia de l'antic mutador intranet. Preservar bloquejos, origen immutable, auditoria i política fiscal. |
| `anularFactura_Factures.php` | Substituït, no pendent de promoció | Original `3b61909...` muta des de GET; canònic `291830a...` és tombstone 410 sense mutació. No restaurar-lo. |
| `intranet/Intranet.php` i tancament de sessió/assets | Pendent de promoció/adaptació segura i de determinar tancament | La dependència directa és exigida pel context però `intranet/Intranet.php` dona 404 al tall. No es copia la classe legacy en bloc. Coordinar UC-001/007 i el front de canal complet #843/#860. |
| Els dos CLI | Ja canònics; adaptats aquí | Es conserva la procedència i el guard de desenvolupament, no es converteixen en via productiva alternativa. |

No es modifica `original/` ni `codi-drive/`. L'índex anterior queda conservat com `README-historic-78e6878c.md` reutilitzant **el mateix blob**. No es promouen fitxes/UML sense revalidar-les.

## 6. Fronteres d'altres fronts i dependències

- #835, head `c777c30b60cd96d2d0750f12d8b59c47ff38102a`: FiscalMapper i precisió CURS/JORNADA. Fitxer compartit i workflow de precisió intactes. Qualsevol defecte posterior al mapper s'ha de resoldre en aquest front, amb payload/linia i prova exacta, no amb un mapper rival.
- #838, head `a34ace7af463409bf9fb43616672c80bd8edb37b`: `InvoiceRepository`, outbox i writer WEB.fact_rels, inclòs RECTIFICATION → RECTIFICATIVA. No es duplica el writer. Cal provar una R real, caiguda WEB després de commit, dos workers i recuperació amb el mateix UUID, sense reemissió. La migració històrica poblada no es reobre com si fos la sincronització nova.
- #852, head `14a38ecf90262b98bfeb741b242d854d535b1302`: `InvoiceService` i `SifInternalApiClient` compartits amb assumpció escolar. No es modifiquen. Aquell flux excepcional no invalida per si mateix UC-005 ordinària.
- #841: consumer SMTP de pagaments encara en branca (head reconsultat `44a1080dcbdb0238cd1023fb88e239b68007f40c`). Falta acreditar contracte/productor/recipient/consumer de rectificativa; no afirmar que l'outbox o un PDF disponible signifiquen correu enviat.
- #823: deltes fiscals E1 per caller preservats pel dossier #824. No aprovació fiscal nova aquí.
- #863 (UC-003) i #862 (GRUP) són altres lots oberts sobre la mateixa base, no integrats; els seus CLI/productors no es copien. REGAL #837 continua aparcat; no se'n reprenen verificacions ajornades.

Les llistes de fitxers contrastades de #835/#838/#852 no ocupen els quatre executables d'aquest lot. Les metadades dels altres fronts es consulten per coordinació, no com a evidència d'execució. Reconsultar abans d'integrar si les branques avancen.

## 7. Proves executades i límits

Snapshot selectiu de **8 blobs exactes**, verificats amb SHA Git; no checkout complet. PHP 8.4.24, sense pdo_mysql ni mbstring. Cap shim de mbstring. Comandes, hashes i resultats a [l'evidència](../../05-proves-i-evidencies/2026-10-14-uc005-money-boundaries.log) i [manifest](2026-10-14-money-boundaries-manifest.json).

| Prova | Resultat |
| --- | --- |
| Mateix runner sobre baseline exacte | 24 PASS, 39 FAIL esperats, 2 blocs NO EXECUTAT; exit 1 |
| Desglossament dels FAIL del baseline | 25 acceptacions monetàries indegudes; 14 entrades CLI que accedeixen a config abans de poder donar el rebuig 422 esperat en fixture sense config |
| Runner sobre canvi | 92 PASS, 0 FAIL, 1 bloc NO EXECUTAT; exit 0 |
| Sintaxi de 4 executables i runner | 5 PASS |
| YAML del workflow nou i JSON d'evidència/manifest | Parseig local PASS |
| Proxy normalizers complets | NO EXECUTAT localment: manca mbstring; helper exacte i GET 405 sí executats |
| Suite existent `run-uc005-tests.php` | NO EXECUTAT: requereix pdo_mysql/mbstring i inicialització de BD; no s'ha llançat ni migrat cap BD |
| Altres runners purs existents / fiscal_lines complet | NO EXECUTAT en aquest lot; no atribuir-ho a MySQL |
| MySQL, concurrència, HTTP/HMAC/CSRF real, PDF/XML/XSD/QR, SMTP, AEAT | NO EXECUTAT; no confondre amb revisions estàtiques |

El runner copia les entrades CLI exactes a una fixture temporal **sense directori config**, només hi executa arguments invàlids i n'exigeix JSON 422 sense stderr. No simula un processador fiscal ni una connexió PDO. No prova emissió CLI amb arguments vàlids.

El workflow nou és independent, sense secrets, flags ni servei BD; exigeix mbstring real perquè en CI no es pugui ometre silenciosament el bloc complet del proxy. El fet d'afegir-lo no és CI PASS: cal comprovar els checks del head publicat.

## 8. Pendents i criteri de tancament

**Codi:** tancar dependències reals de sessió/pàgina i assets d'intranet; verificar la interacció humana UC-074 → UC-005; revisar el contracte del proxy per correccions amb `fiscal_lines` (el whitelist actual no el transmet), sense donar per suportada una UI multilínia només perquè el builder existeixi. Validar callers transitius amb diners exactes. Coordinar projecció WEB i eventual notificació amb els fronts propietaris.

**Decisions:** classificació fiscal autoritzada per supòsit/caller, sense reobrir tipus exclosos; concreció del recorregut humà i del destinatari/notificació quan correspongui. No convertir aquests pendents en exclusió comercial aprovada.

**Configuració i dades posteriors:** parella intranet/SIF correcta, rols i revocació, sessió, paths signats, política/entorn de decisió, original fiscal immutable i AEAT admès, custòdia privada/document jobs, esquema i dades de prova adequats. Només inspeccionar/configurar/migrar en l'entorn autoritzat. No copiar secrets ni activar flags en aquest lot.

**Proves autoritzades posteriors:** arguments monetaris exactes fins al payload signat, permisos/CSRF, preview caducat, doble confirmació/replay, rollback després de vinculació, múltiples originals amb un segon rebutjat/alterat, concurrència, fallada del worker documental/WEB després de commit, correlació de documents i resposta AEAT de l'UUID correcte. Casos de devolució bancària es proven al seu flux, no s'infereixen del signe de R.

**Conclusió:** correcció independent de codi i documentació preparada per revisió; UC-005 continua PARCIAL i sense GO PRE/PROD. Cap merge, deploy, FTP, migració, moviment econòmic, correu real ni activació de flags.
