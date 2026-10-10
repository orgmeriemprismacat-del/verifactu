# Proposta de separació WEB / gestio / SIF — inventari i bloquejos

11/10/2026. **DISSENY + SQL CANDIDAT A PR (NO-GO PER IMPORTAR).**
La responsable confirma `web_dev` buida. Aquesta proposta modifica únicament una branca de GitHub; `gestio`, `web_dev`, `intra_dev` i SIF real no s'han modificat.

## 1. Objectiu i recompte exacte

- Baseline original `web_dev_greenfield_2026-10-10.sql`: **81** `CREATE TABLE`.
- Taules que la responsable prefereix conservar a `gestio`: **14 noms**; `calendari_moduls` **ja no és** a les 81.
- Per tant, se n'exclouen **13** de les 81; a més, es treuen **2** taules WEB antigues de facturació (`factures` i `facts_rels`).
- Model candidat: **66 taules WEB**, incloent-hi `web_sif_integration_outbox` i `web_sif_resource_link`.
- La taula **SIF `fact_rels`** (sense la segona s) ja existeix a `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`. No és la `facts_rels` legacy WEB; no s'ha de crear una segona versió WEB.
- SQLs generats **sense `DROP`**: `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` i `web_pre_separated_candidate_2026-10-11.sql`. Els originals de 81 taules resten intactes com a referència i per a comparació.

## 2. Matriu de les 14 taules que no es traslladen a la WEB nova

| Taula | Destí provisional | Impacte de codi / punt de verificació |
| --- | --- | --- |
| `aobservacions` | `gestio` — observacions internes | La INTRA accedeix a dades d'alumnes via `ConnexioWeb`; cal inventariar els readers i writers d'observacions abans d'un nou DSN. |
| `bestretes` | `gestio` — bestretes col·laboradors | Distingir pagaments a docents de cobraments d'alumnes SIF; revisar consumidors. |
| `calendaris` | `gestio` — calendari intern | Revisar les consultes a la WEB i INTRA, no només les classes anomenades `Calendari`. |
| `calendari_moduls` | Exclosa abans; no importar | No apareix a les 81 taules de la baseline actual. |
| `cobraments` | `gestio` — cobrament / liquidació de col·laboradors | Els camps `DNI_TUTOR`, `IRPF`, `APAGAR` indiquen una funció diferenciada del llibre d'ingressos d'alumnes SIF. Validar-ho amb consumidors. |
| `dates_cobraments` | `gestio` — planificació dels cobraments/liquidacions | Verificar accessos de la INTRA col·laboradors. |
| `informe_tutor` | `gestio` — seguiment docent | Verificar generació/lectura des de INTRA i pàgines públiques, si n'hi ha. |
| `intranet` | `gestio` — model antic | Revisar si hi ha algun consumidor de la taula i no confondre amb el nom de l'aplicació. |
| `mailing` | `gestio` — subscripcions i consentiment | **BLOQUEIG CONFIRMAT**: WEB escriu la taula en el formulari d'inscripció. Cal establir DSN/servei independent; no perdre altes i baixes. |
| `mailing_centres` | `gestio` | Auditar formularis de centres, baixes, selecció de llistes i campanyes. |
| `mailing_trobades` | `gestio` | Auditar altes/baixes de trobades i formularis associats. |
| `mesos` | `gestio` — catàleg auxiliar | Trobar consultes SQL reals; mencions textuals de «mesos» no són dependència SQL. |
| `revisio_tutor` | `gestio` — revisió docent | Revisar funcionalitat de col·laboradors. |
| `suspesos` | `gestio` — gestió d'alumnes/estat | Verificar usos d'estat per WEB i INTRA abans d'excloure dels drivers nous. |

**Classificació funcional provisional.** Excepte els consumidors concrets citats més avall, no es dona per completada la cerca de tot el codi. Mantenir `gestio` amb escriptures administratives implica que **no és només arxiu històric read-only**; la INTRA i algunes rutes WEB necessitaran accés limitat explícit a `gestio` o un servei extern. No donar a tota la WEB permisos generals sobre les taules legacy.

## 3. Evidències de codi GitHub revisades

### Bloqueig verificat: alta/consulta de mailing

1. `codi-drive/web-actual/ajax/enviarInscripcio.php` ~754-773 fa `SELECT ID FROM mailing WHERE MAIL=?` i `INSERT INTO mailing (mail, nom, usuari)...` sobre **la mateixa connexió actual** que usa per a `inscripcions`.
2. `codi-drive/web-actual/ajax/inscripcio_mailing.php` ~16 fa `SELECT mail FROM mailing` emprant els paràmetres actuals de BD. Té SQL amb email concatenat, no paràmetres preparats; cal corregir la injecció i separar el DSN quan es retorni a `gestio`. No copiar aquest patró al codi nou.
3. Les altres variants de matriculació WEB també escriuen la mateixa taula: `codi-drive/web-actual/ajax/enviarInscripcioPack.php` (~785, ~793), `enviarInscripcioTaller.php` (~473, ~481) i `enviarInscripcioBescanvia.php` (~766, ~774). Per tant, moure `mailing` només requereix refactoritzar **diverses rutes**, no un únic PHP.
4. `codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php` ~46 encara posa charset `utf8`; la BD nova treballa amb `utf8mb4`.
5. La mateixa classe ~169 reserva `IDPAG` mitjançant `MAX(IDPAG)+1` de `inscripcions` amb named lock. **CRÍTIC en cutover**: una `web` nova buida reiniciaria la seqüència; s'ha de garantir no col·lisionar amb valors històrics a `gestio` i amb les referències SIF. Aquest valor no és el UUID fiscal.

### Bloc factures/facts_rels

1. `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` ~108 encara llegeix `factures.factura_relacionada` i invoca el mètode legacy d'edició amb `SifLegacyInvoiceMutationGuard`. Això **no funciona** si la connexió WEB nova elimina `factures` sense adaptar el reader i els fluxos de compatibilitat/històric.
2. `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` ja conté **`fact_rels`**:
   `ID`, `UUID_FACTURA` (FK a `factura`), `FACTURA_RELACIONADA`, `SOURCE_TYPE`, `SOURCE_ID`, `RELATION_TYPE`, `ID_FACTURA_LINIA`, `IDPAG`, `DS_ORDER`, `VISIBLE_ALUMNE`, `CREATED_AT`.
3. `sif/src/Repository/InvoiceRepository.php` (`insertRelations`) ja insereix aquestes relacions del payload original. **Capa estructural i writer presents**, però falta verificar cobertura E2E de totes les fonts i històric.
4. `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` tenia `facts_rels` (legacy) amb `FACTURA_RELACIONADA`, `TIPUS`, `ANY`, `ORDRE`, `ESTAT`, etc., **sense `UUID_FACTURA`**. És un model diferent i no és l'índex canònic que cal duplicar a WEB.

### Contracte correcte de l'enllaç fiscal

- A WEB es manté `inscripcions.FACTURA_RELACIONADA` com a **referència/grup de negoci legacy** mentre sigui utilitzat. També es mantenen `inscripcions.IDPAG`, identificador d'inscripció i les referències WEB necessàries.
- SIF `factura.UUID_FACTURA` és l'identificador intern de la factura emesa.
- SIF `fact_rels` associa UUID de factura amb `FACTURA_RELACIONADA`, `SOURCE_TYPE='INSCRIPCIO'`, `SOURCE_ID=inscripcions.ID` quan correspon i altres referències. **No suposar que `FACTURA_RELACIONADA` és globalment única ni que el grup té una sola factura.**
- Rectificació/sustitució: SIF `factura_rectificacio` relaciona la rectificativa amb la rectificada; `fact_rels` vincula l'objecte de negoci i les factures implicades sense confondre devolució real i rectificació.
- Els diners segueixen `payment_transaction`, `payment_allocation` i els llibres de provenance del SIF; `fact_rels` **no** és el llibre monetari.
- Les factures WEB legacy es mantenen per consulta/migració històrica a `gestio` sota permisos controlats, fins que es pugui acreditar el pas a SIF. **NO** emetre o editar noves factures fiscals a `gestio.factures` un cop SIF sigui l'emissor únic.

## 4. Altres taules encara pendents de classificar

La proposta de la responsable no inclou per defecte `honoraris`, `personal` i altres dades potencialment internes. **No s'han exclòs** de les 66 perquè encara no s'ha auditat l'ús i la propietat. Cal segona passada pel conjunt de les 66 taules; no interpretar aquest candidat com a model definitiu.

## 5. Execució i gates

- `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql`: postflight només lectura esperant **66** taules, exclusions, camps d'enllaç a inscripcions i índexs pont; executar només després de la importació aprovada.
- `scripts/check-web-domain-separated-schema.py`: comprovació estàtica de **66 taules, 0 ALTER de taules excloses**, exclusió de models fiscals legacy, taules pont i `USE` correcte. **No prova execució MySQL**.
- `scripts/audit-web-domain-split-references.py`: escaneig local de PHP/JS/TS per referències a taules en codi WEB/INTRA/SIF. **No executat exhaustivament en el repo en aquesta sessió** (accés via connector sense checkout local). Cal revisar els matches i SQL dinàmic. Un 0 no acredita absència d'ús.
- Rutes bloquejants a adaptar: alta i consulta `mailing` (inclòs control de consentiment/baixa), lectura i edició legacy de factures, resoldre `FACTURA_RELACIONADA` via API SIF, assignació `IDPAG` en canvi de BD, permisos de doble connexió INTRA/WEB/gestio, charset, seguretat i callbacks.
- Fins superar aquests gates, **NO importar cap dels candidats a `web_dev` ni `web_pre`**, i no canviar el DSN actual de producció.
- Un cop resolts: import només a `web_dev` **0 taules**, postflight `66` (NO `81`), tests WEB i INTRA end-to-end, promoció `web_pre`, export **DDL-only** cap a futura `web`, posterior ETL productiva de `gestio` per les taules aprovades.

**Comprovació estàtica del contingut candidat efectuada des de l'API GitHub:** els fitxers DEV i PRE tenen exactament 66 CREATE TABLE en el mateix ordre que les 81 menys les 15 exclusions; 66 motors InnoDB, cap ALTER contra les excloses, una sola USE correcta i les dues taules pont. No s'ha executat el Python del repositori sencer ni cap MySQL.

**Conclusió:** la proposta és coherent com a arquitectura objectiu. Però la separació **no és executable sense impactes de codi** avui: hi ha com a mínim els casos concrets `mailing` i `factures`, a més de l'assignador `IDPAG`. El PR deixa el model alternatiu preparat sense alterar els 81-taules originals ni producció.
