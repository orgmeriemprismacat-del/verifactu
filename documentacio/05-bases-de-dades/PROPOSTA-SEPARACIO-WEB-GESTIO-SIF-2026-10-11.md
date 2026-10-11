# Separació de BDs WEB / gestio / SIF — decisió revisada (11/10/2026)

**ESTAT: DISSENY I SQL CANDIDAT, NO-GO PER DESPLEGAMENT FINS PROVES DE CODI.**
Aquesta versió preval sobre el candidat anterior de 68 taules. `web_dev` és buida segons la responsable; cap SQL de la branca no s'ha executat al seu MySQL.

## 1. Regles de propietat acordades

- **WEB DEV `web_dev` i WEB PRE `web_pre`**: dades pròpies del negoci WEB, inscripcions, catàleg, packs, descomptes, mailing, relació operativa vers factures del SIF.
- **WEB PROD futura `web`**: només estructura aprovada i validada de `web_pre`, **sense dades de PRE**; ETL de les dades necessàries de `gestio` després, com a pas separat. `gestio` PROD segueix intacta durant proves.
- **`gestio` antiga**: taules administratives que no viatgen a `web`, i `factures` / `facts_rels` **legacy** per a l'històric fins a reconciliació. No emetre documents fiscals nous via `gestio.factures` després del cutover SIF.
- **DEV per a processos legacy opcionals**: per provar codi que usa taules que romanen a `gestio`, utilitzar la **base de dades germana** (`gestio_dev`, ja creada per la responsable) al servidor de desenvolupament, amb DDL/fixtures sintètics seleccionats. **No és una taula dins de `web_dev`**; ja existeix com a BD, però està pendent d'importar l'esquema. **No apuntar DEV a `gestio` de producció**, ni importar dades personals reals sense tractament i autorització.
- **PAY/SIF**: factura emesa, rectificatives, documents, registre tributari, cobraments/devolucions i llibre econòmic autoritatius. Sense FK física entre servidors.

## 2. Taules conservades a `gestio` però no migrades a WEB

| Taula | Grup / propietat |
| --- | --- |
| `aobservacions` | Observacions internes |
| `bestretes` | Bestretes de col·laboradors |
| `calendaris` | Calendari administratiu |
| `calendari_moduls` | Ja exclosa del greenfield anterior |
| `cobraments` | Control de remuneració/liquidació de col·laboradors; **no** llibre d'ingressos dels alumnes |
| `dates_cobraments` | Dates de liquidacions |
| `estat` | Històric d'estat laboral de col·laboradors |
| `informe_tutor` | Informes de tutories |
| `intranet` | Dades de l'antiga intranet |
| `mailing_centres` | Mailing centres |
| `mailing_trobades` | Mailing trobades |
| `mesos` | Taula auxiliar |
| `revisio_tutor` | Seguiment i revisió de tutors |
| `suspesos` | Gestió d'estats d'alumnat |

La taula **`mailing` sí que es queda a WEB**. El codi de matriculació ja la consulta/escriu; evitarem refactoritzar-la innecessàriament per aquesta separació física. Al cutover cal traspassar amb cura el consentiment, les altes/baixes i evitar **dos mestres** escrivint alhora (WEB nova versus `gestio.mailing` antiga).

## 3. Les tres taules diferents de relació/factura

| BD i nom | Funció | Política |
| --- | --- | --- |
| `gestio.factures` i `gestio.facts_rels` (plural antiga) | Històric fiscal/administratiu legacy | **NO copiar** a la nova WEB. Consultar temporalment les dades històriques per un servei autoritzat durant transició. |
| **`web_dev.fact_rels` (nova)** | **Projecció operativa de vincle** WEB inscripció / grup `FACTURA_RELACIONADA` / UUID factura SIF; traça de propostes de correcció i conciliació | Modificable només via flux controlat de correcció, amb actor, motiu, idempotència, nova versió i comprovació SIF. No és llibre tributari ni pot reassignar unilateralment un UUID fiscal. |
| **`sif_dev.fact_rels` (ja existent)** | **Enllaç canònic** de `UUID_FACTURA` amb `FACTURA_RELACIONADA`, `SOURCE_TYPE`, `SOURCE_ID`, línia, `IDPAG`, `DS_ORDER` | Es crea i valida en el context transaccional del SIF; no reparar mitjançant SQL manual silenciós. |

La nova `web.fact_rels` és una projecció específica. No dupliquem l'estructura `facts_rels` legacy: els camps `ANY`, `ORDRE`, `ENTITAT`, `ESTAT` d'aquesta taula antiga NO descriuen l'identificador UUID fiscal canònic. La `web_sif_resource_link` segueix per a relacions **genèriques** d'altres recursos; cal evitar doble escriptura del mateix enllaç de factura en les dues taules WEB.

Per a una factura pendent d'emetre, `web.fact_rels.SIF_UUID_FACTURA` pot ser `NULL`. En rebre ACK autenticat del SIF es completa la projecció. Una rectificació no és una devolució monetària: `sif.factura_rectificacio` registra el vincle entre factures i `payment_transaction`/`payment_allocation` i les altres taules de moviment de fons registren els diners realment moguts. `FACTURA_RELACIONADA` pot agrupar diverses inscripcions i relacionar-se amb múltiples factures o rectificatives; **no imposar unicitat sobre el grup**.

**Reparacions de relacions**: una incidència WEB pot enregistrar una nova fila a `web.fact_rels` amb `SUPERSEDES_ID`, `ACTOR_ID`, `CORRECTION_REASON`, `IDEMPOTENCY_KEY` i estat `PENDING` o `REVIEW_REQUIRED`. El SIF comprova i accepta/rebutja el canvi que afecti el registre fiscal, mitjançant servei autoritzat; només després WEB marca `VERIFIED`. **No modificar a mà `UUID_FACTURA` ni una factura ja emesa** per corregir una incidència. Aquest flux de reparació i sincronització encara s'ha d'implementar i provar; avui només hi ha DDL candidat.

### Contracte del pont WEB/SIF (`fact_rels`)

**Identificadors i cardinalitat**
- `web.inscripcions.ID` es projecta com `web.fact_rels.SOURCE_TYPE='INSCRIPCIO'` i `SOURCE_ID=ID` quan la font és una inscripció. Per a altres fonts, especificar `SOURCE_TYPE` de forma explícita. `SOURCE_ID` no és un número de factura.
- `FACTURA_RELACIONADA` **és opcional** en el pont WEB i en `sif.fact_rels`; és el grup comercial legacy quan existeix, no una clau fiscal única. No fer `UNIQUE` sobre aquest camp: una agrupació pot contenir diverses inscripcions, factures, rectificatives o versions.
- `IDPAG` i `DS_ORDER` es conserven com a **referències tècniques opcionals de conciliació**, no com a anotacions de diners. No assumir `IDPAG = UUID_FACTURA` ni que un IDPAG té una sola factura.
- `SIF_UUID_FACTURA` és el UUID que el SIF confirma; `SIF_RELATION_ID` és la referència a la relació canònica de `sif.fact_rels`. Cap FK creuada de MySQL entre bases/hosts.
- `RELATION_TYPE` distingeix el paper de la relació; original, rectificació, canvi de curs, etc. han d'encaixar amb un catàleg compartit de valors validats pel SIF. `sif.factura_rectificacio` conserva el vincle legal entre rectificativa i rectificada; no inferir rectificació automàticament de la presència de dues relacions.

**Flux futur (no implementat):** WEB crea intenció i `PENDING` amb clau idempotent → SIF, via API autenticada, resol/valida factura i vinculació canònica → resposta amb UUID factura i, si escau, ID relació → WEB verifica i marca `VERIFIED`. Un error porta a `REVIEW_REQUIRED`; els reintents no creen duplicats ni factures.

**Correcció futura:** una incidència de relació a WEB és una **nova fila que referencia `SUPERSEDES_ID`**, amb `ACTOR_ID` i `CORRECTION_REASON`, sense eliminar la història. El SIF ha d'aprovar/registrar qualsevol actualització rellevant de la relació fiscal abans de considerar-la `VERIFIED`. No exposar `UPDATE fact_rels SET SIF_UUID_FACTURA=...` manual ni editar una factura emesa amb SQL. Cal una API de consulta i reconciliació que detecti discrepàncies WEB/SIF, permisos i traça.

**Distinció fonamental:** una relació incorrecta WEB/SIF, una factura errònia que necessita rectificativa i una devolució de diners són tres incidències diferents. Ni la reparació del pont ni la rectificativa acrediten per si mateixes un reemborsament.

### Aclariment de `FACTURA_RELACIONADA` i UC-004 «factura abans de pagar» (11/10/2026)

**No confondre els tres eixos de relació:**

1. **Inscripció concreta:** `SOURCE_TYPE='INSCRIPCIO'`, `SOURCE_ID=web.inscripcions.ID`. Aquest camp indica la inscripció a què correspon la relació, **no per defecte la inscripció d'origen d'un canvi de curs**. En un canvi UC-071, cada enllaç ha d'indicar si apunta a la matrícula d'origen o a la destinació; el flux d'esdeveniments UC-071 conserva el vincle d'origen/destinació separat.
2. **Agrupació antiga:** `FACTURA_RELACIONADA` és l'identificador de correlació legacy que ja figura a `web.inscripcions.FACTURA_RELACIONADA`, `gestio.factures.factura_relacionada` i a l'antiga `gestio.facts_rels.FACTURA_RELACIONADA`. Pot unir diverses inscripcions/factures d'una agrupació, però **no és la numeració fiscal ni un UUID i no se'n pot suposar unicitat global**. Anomenar-lo "grup relacionat" només és un terme explicatiu, no un camp addicional.
3. **Factura efectiva:** `SIF_UUID_FACTURA` és una factura concreta de SIF, confirmada via API. Una mateixa inscripció pot correspondre a més d'una factura, incloent-hi rectificatives. Una factura pot tenir diverses relacions amb inscripcions, segons les línies incloses. **Una fila del pont representa una associació**, no tot el grup ni tota la història de la inscripció.

**Exemples d'identificadors ficticis (només il·lustratius):**

| `SOURCE_ID` WEB | `FACTURA_RELACIONADA` | `SIF_UUID_FACTURA` | `RELATION_TYPE` | Lectura |
| ---: | ---: | --- | --- | --- |
| 120 | 4500 | UUID-A | ORIGIN | Inscripció 120 vinculada a factura A |
| 120 | 4500 | UUID-B | RECTIFICATION (valor pendent de catàleg) | Una segona factura relacionada amb la inscripció 120 |
| 121 | 4500 | UUID-A | ORIGIN | Inscripció 121 també vinculada a la factura A |
| 122 | NULL | UUID-C | ORIGIN | Factura abans de pagar sense número legacy d'agrupació |

`UUID-A`, `UUID-B` i `UUID-C` són marcadors explicatius, no valors UUID vàlids per inserir a MySQL. **El valor `RECTIFICATION` és només conceptual i ha de ser verificat contra el catàleg funcional abans d'implementar-lo.** El vincle fiscal jurídic de les rectificatives segueix a `sif.factura_rectificacio`.

**Comportament real verificat al codi UC-004**:

- `sif/src/Repository/InvoiceBeforePaymentSelectionRepository.php` carrega `inscripcions.ID`, `IDPAG`, `FACTURA_RELACIONADA` i altres camps de les matrícules seleccionades.
- `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` **rebutja** les inscripcions que ja tenen `FACTURA_RELACIONADA` i també les que tenen pagament registrat. Crea una relació de tipus `INSCRIPCIO` amb `source_id=ID`, `relation_type='ORIGIN'` i `idpag` si n'hi ha, **però no hi posa `factura_relacionada`**.
- `sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php` exigeix una o més relacions `INSCRIPCIO` amb `source_id` positiu. La `idempotency_key` pot venir d'una referència externa, fins i tot d'un camp d'entrada `factura_relacionada`, però això **no vol dir que es guardi automàticament `fact_rels.FACTURA_RELACIONADA`**.
- `sif/src/Repository/InvoiceRepository.php::insertRelations()` crea al SIF `fact_rels` usant `$rel['factura_relacionada'] ?? null`; per al payload assemblejat de la selecció UC-004, el valor de `FACTURA_RELACIONADA` queda normalment **NULL**, tot i que la relació matrícula→UUID és present.

**Conseqüència i decisió de disseny**: `FACTURA_RELACIONADA` continua sent un **camp útil i preservat**, però no és imprescindible per consultar les factures d'una matrícula amb el model nou: la cerca per `SOURCE_TYPE+SOURCE_ID` al SIF funciona sense número legacy. Si PrisMa necessita continuar creant i propagant un *identificador d'agrupació de negoci* per a les factures abans de pagar, és una **funcionalitat pendent**: cal definir-ne l'assignador central, quan es crea, si s'actualitza la inscripció, com es propaga als dos `fact_rels`, idempotència i la política de no inventar-ne una referència després de l'emissió. No atribuir aquesta propagació al codi actual.

**Acceptació E2E pendent**: consulta d'una matrícula amb 0, 1 i 2+ factures; factura abans del pagament amb `FACTURA_RELACIONADA=NULL`; facturació grupal que cobreix dues inscripcions; rectificativa i factura original; canvi UC-071 amb matrícula d'origen i de destinació; verificació que cap modificació WEB altera una factura fiscal; diferència entre correcció de relació, rectificació i devolució de diners.

### Model de factura positiva/negativa en `web.fact_rels` (11/10/2026)

**Decisió de negoci:** conservar una fila per **inscripció concreta × factura concreta**; les files poden compartir `FACTURA_RELACIONADA`. `SOURCE_TYPE='INSCRIPCIO'` i `SOURCE_ID` identifiquen la matrícula, mentre `SIF_UUID_FACTURA` identifica el document fiscal. **Ni el número d'agrupació ni l'ID d'inscripció s'han de confondre amb un número de factura.**

| Columna del pont WEB | Valor i responsabilitat |
| --- | --- |
| `FACTURA_RELACIONADA` | Referència/grup legacy opcional, repetible en múltiples factures i inscripcions |
| `TIPUS_DOCUMENT` | `INVOICE` o `RECTIFICATIVA`: família de document, **no signe** |
| `TIPUS_FACTURA_AEAT` | Codi fiscal real informat pel SIF (`F1`, `R1`, `R4`, etc.), sense imposar codis no desplegats |
| `MODE_RECTIFICACIO` | `DIFERENCIES`, `SUBSTITUCIO` o `NULL`; només per a rectificatives |
| `ESTAT_FACTURA_SIF` | Estat de la factura al SIF, diferent de l'estat de relació WEB |
| `ESTAT_COBRAMENT_SIF` | Estat del cobrament fiscal/econòmic resumit pel SIF, només informatiu |
| `ESTAT_AEAT_SIF` | Estat de tramitació AEAT informat pel SIF, només informatiu |
| `FORMA_PAGAMENT` | Forma prevista/declarada a efectes de pantalla (pot ser NULL o haver-hi mètodes mixtos); els moviments reals **no** van aquí |
| `SIGNE_EFECTE` | `POSITIU`, `NEGATIU`, `NEUTRE` o `PENDENT`. **No es dedueix del tipus** |
| `IMPORT_EFECTE_NET` | Valor amb signe atribuït **a aquesta inscripció**; pot ser `NULL` mentre no estigui reconciliat |
| `SIF_UUID_FACTURA` | UUID de factura (origen fiscal real), `NULL` fins confirmació |
| `SIF_RELATION_ID` | Referència a `sif.fact_rels.ID`, quan el SIF l'ha confirmada |
| `SYNC_STATE` | `PENDING`, `VERIFIED`, `REVIEW_REQUIRED` o `SUPERSEDED` en la sincronització WEB/SIF; **no és l'estat de factura** |

**Exemple didàctic, valors ficticis:** la inscripció 120, `FACTURA_RELACIONADA=4500`, té factura inicial `UUID-A` de 150 EUR amb efecte `+150` i una rectificativa per **diferències** `UUID-B` de `-50`: hi ha **dues files** amb mateix grup i mateixa matrícula, però UUID diferents. L'efecte net és `+100` EUR per aquella matrícula. Una altra matrícula 121 pot compartir `UUID-A` si la factura original agrupa dues persones, **però llavors cal atribuir imports per línia/persona** i **no replicar +150 íntegre a cada matrícula**.

**Regles crucials per la rectificació i els imports:**
1. Una rectificativa **no sempre és negativa**; pot augmentar (+), reduir (-) o corregir dades sense variació (0). Per tant, no activar `SIGNE_EFECTE='NEGATIU'` automàticament per `TIPUS_DOCUMENT='RECTIFICATIVA'`.
2. En rectificació **per diferències**, el SIF aporta l'ajust; en rectificació **per substitució**, la factura pot expressar l'import final correcte, no l'ajust net. Cal calcular l'efecte sobre la inscripció a partir de la factura original i la nova, amb els justificants fiscals. **Mai copiar `sif.factura.TOTAL` directament a `IMPORT_EFECTE_NET` per un mode de substitució**.
3. Si falta import atribuïble verificat, posar `SIGNE_EFECTE='PENDENT'` i `IMPORT_EFECTE_NET=NULL`; no mostrar saldo acumulat com a definitiu. El DDL té `CHECK` perquè `POSITIU` exigeixi >0, `NEGATIU` <0 i `NEUTRE` =0.
4. Una factura agrupada pot tenir diversos `fact_rels` cap a matrícules diferents i una rectificació pot afectar diverses factures originals. El SIF conserva la descomposició i els vincles canònics a `factura_linia`, `fact_rels` i `factura_rectificacio`. La WEB presenta una **projecció** i no pot inferir automàticament el seu efecte d'un total fiscal genèric.
5. `FORMA_PAGAMENT` no és el mateix que **moviment de diners**: un pagament amb targeta, transferència, fraccionament, devolució o saldo s'ha de consultar des de `sif.payment_transaction`, `payment_allocation` i la resta de taules de procedència dels fons. Rectificació d'una factura i devolució de diners són esdeveniments diferents.
6. `ESTAT_FACTURA_SIF`, `ESTAT_COBRAMENT_SIF` i `ESTAT_AEAT_SIF` són instantànies del SIF; mai el mecanisme per canviar el seu estat fiscal des de WEB. La correcció WEB segueix `SYNC_STATE` + API validada per SIF, usuari i motiu, amb idempotència.

**Estat de la implementació**: aquestes columnes, índexs i `CHECK` ja formen part dels **dos SQL candidats** de WEB DEV/PRE de la PR #558. **Encara NO existeix un servei PHP que empleni/sincronitzi aquests camps ni un test MySQL o E2E acreditat**. Abans d'activar-ho: (a) definir una atribució fiable per matrícula/línia, (b) propagar tipus, mode i estats reals del SIF, (c) sincronitzar del SIF cap a WEB sense doble autoritat, (d) revisar rectificatives per diferència/substitució i (e) detectar duplicats i desacords d'UUID.

### Nova decisió: `estat` i `model_calendaris`

- `estat` passa a `gestio_dev`: el PHP real `codi-drive/intranet-collaboradors/cobraments/estat-laboral.php` fa `INSERT INTO estat (DNI,SITUACIO,DATA,OBSERVACIONS)`. Té **dependència de `personal`**: abans de l'INSERT fa `SELECT NOM,COGNOMS,MAIL_PRISMA,DNI FROM personal` amb el mateix `$connexio`.
- `personal` continua a WEB perquè `codi-drive/web-actual/Tutor.php`, `Docent.php`, `Curs.php` i `Pack.php` la consulten; `honoraris` també s'usa a les fitxes de cursos/docents. La separació no funciona simplement movent `estat`: modificar el formulari per llegir WEB i escriure en GESTIO via credencials limitades o API, sense assumir host únic ni fer consultes SQL interpolades.
- `model_calendaris` s'elimina dels candidats de nova WEB i INTRA, per no ús confirmat; cap `DROP` a producció.
- El recompte es redueix respecte dels 68 anteriors: WEB **66** i GESTIO DEV **14**, sense `facts_rels` legacy.

## 4. Recompte d'esquema

- Greenfield original WEB: **81** taules.
- Es deixen fora **13** taules administratives presents al greenfield (més `calendari_moduls` que ja era absent).
- S'exclou completament `model_calendaris` per no ús (**1**).
- Es deixen fora `factures` i `facts_rels` antics (**2**).
- Es conserva `mailing` i s'afegeix una taula **nova** `fact_rels` WEB (**+1**, diferent de `facts_rels`).
- **Total candidat: 81 − 13 − 1 − 2 + 1 = 66 taules WEB**, més 14 a GESTIO DEV.
- Candidats: `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` i `web_pre_separated_candidate_2026-10-11.sql`.
- Postflight adaptat: `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql`.

Aquests dos SQL són **candidats NO-GO**, malgrat que els noms, engines i exclusions s'han comprovat estàticament contra GitHub.

## 5. Dependències de codi confirmades i adaptacions necessàries

**Mailing es manté, per això aquests quatre writers segueixen tenint taula local:**
`codi-drive/web-actual/ajax/enviarInscripcio.php` (~754/762),
`enviarInscripcioPack.php` (~785/793),
`enviarInscripcioTaller.php` (~473/481),
`enviarInscripcioBescanvia.php` (~766/774). La consulta de `ajax/inscripcio_mailing.php` (~16) construeix SQL per concatenació: cal parametrizar i revisar el control de consentiment, independentment del canvi de BD.

**SIF/INTRA:** `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` consulta `factures` legacy i les mutacions estan condicionades per `SifLegacyInvoiceMutationGuard`. Cal adaptar **igualment** les lectures i les accions de facturació a l'API SIF, distingir el recuperable històric `gestio` i prohibir mutacions fiscals duplicades. `sif/src/Repository/InvoiceRepository.php` (`insertRelations`) escriu `sif.fact_rels` des de payloads; manca E2E dels fluxos de consulta/correcció des de WEB i INTRA.

**WEB**: `ConnexioBBDD_PreparedStatment.php` encara `set_charset("utf8")` (~46); canviar-lo/testar-lo amb `utf8mb4`. La mateixa classe reserva `IDPAG` per `MAX(IDPAG)+1` sobre `inscripcions`: un cutover sense ETL/allocator/reconciliació pot col·lisionar amb històric. No assumir que `IDPAG` equival a identificador fiscal SIF.

**Altres exclusions**: escaneig estàtic `scripts/audit-web-domain-split-references.py` disponible però no executat exhaustivament al checkout complet; SQL dinàmic i `include` requereixen revisió manual. Encara poden haver-hi taules administratives com `honoraris`/`personal` dins les 68 a reclassificar.

### Reutilitzar consulta de factures ja existent (UC-007)

**No cal crear tota la lectura SIF des de zero**: `codi-drive/intranet-actual/SifInternalApiClient.php` ja exposa `viewInvoice(uuid)` i `searchInvoices(criteria)`. El controlador `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` ja implementa accions `view`, `view_by_enrollment` (per `source_type=INSCRIPCIO`) i `search` amb actor autenticat i rols. La consulta està protegida per `SIF_UC007_QUERY_ENABLED` i pot respondre `FEATURE_DISABLED`, `NO_SIF`, `VIEW` o `MULTIPLE`; cap d'aquestes respostes no permet deduir automàticament que hi ha una única factura relacionada.

La `SifLegacyInvoiceMutationGuard` ja interroga el SIF per `factura_relacionada` i **falla tancada** si no pot verificar-ne la cobertura. Però també usa una consulta local a la taula antiga `factures`; després de separar físicament la BD de WEB, cal que la lectura històrica apunti a un adaptador/control explícit de `gestio` i que les accions sobre factures SIF facin servir la API pertinent, **sense fallback** a una factura nova en `gestio`.

Inventari mínim de superfícies a migrar i provar:
- Lectura/visualització/descàrrega: `sifFactures.php`, `mostraModalConsultaFactura.php`, `mostrarTotesFacturesUsuari_Factures.php`, `descarregaFactura.php`, `mostraPrevFactura_Factures.php`, `mostraDadesFacturaElectronica_Factures.php`.
- Escriptures i comprovacions: `guardarDadesFactura_Factures.php`, `anularFactura_Factures.php`, `SifLegacyInvoiceMutationGuard.php`, `SifRectificationAccess.php` i mètodes legacy que invoquen.
- Orígens acadèmics i comercials: `inscripcions.FACTURA_RELACIONADA`, canvi de curs UC-071, baixes, packs i grups, amb comparació de relacions `web.fact_rels` contra SIF.
- Tests: 0 factures, 1 factura, múltiples originals/rectificatives, errades SIF, timeout, reintents/idempotència, incoherències entre WEB i SIF, consulta històrica durant cutover i permisos.

Aquesta secció **no certifica** que totes les pantalles ja estiguin adaptades; hi ha una base d'API disponible sobre la qual fer el refactor.

## 6. Gates de publicació / NO-GO

1. Auditar en el codi tots els readers/writers de les taules excloses i de `factures`/`facts_rels` legacy, inclosos INTRA tutors/alumne/col·laboradors i tasques programades.
2. Implementar i provar el flux **WEB fact_rels ↔ SIF fact_rels**, autorització de correcció amb evidència, consulta de factures des d'INTRA, i estratègia clara d'enllaços fiscals.
3. Tancar catàleg WEB, camp de `IDPAG`, charset, historial `mailing` i credencials per a connexions opcionals `gestio_dev`.
4. Importar esquemes només a `web_dev` buida **quan la PR estigui aprovada**; el postflight ha de trobar 66 taules, `mailing`, `fact_rels` i els dos bridges i **cap** `facts_rels` ni `factures` legacy.
5. A PRE repetir proves E2E i d'integritat. Copiar a futura `web` només DDL **efectivament validat a `web_pre`**, mai les seves dades; migrar dades reals després per ETL selectiu de `gestio`.

**No executar DDL a producció ni donar per validada una correcció directa de relacions fiscals.**
