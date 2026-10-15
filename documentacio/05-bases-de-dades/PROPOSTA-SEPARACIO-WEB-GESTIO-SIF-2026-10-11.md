> **CONTROL DE VIGÈNCIA (14/10/2026) — declaracions del tall de migració inicial de `WEB.fact_rels` SUPERADES PER [Matriu canònica P1 WEB–PAY–SIF](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).** La responsable informa que la migració d'aquesta taula ja és feta; no repetir DDL ni backfill a cegues. Aquest document es manté íntegre com a antecedent de l'arquitectura, del candidat 66/14 i del contracte grup↔UUID; no afirmar que el trasllat total WEB/GESTIO ni les dades de totes les BDs estiguin completats.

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

## 3. Contracte vigent de `fact_rels`: grup → factura emesa SIF

**Decisió més recent de la responsable** (11/10/2026): la nova taula `web.fact_rels` **no vincula directament cada inscripció**. Una fila correspon a **`FACTURA_RELACIONADA` × `SIF_UUID_FACTURA` emesa**. Les inscripcions ja indiquen la seva pertinença al grup a `web.inscripcions.FACTURA_RELACIONADA`. En una mateixa agrupació poden existir diverses factures i rectificatives. No es crea cap `fact_rels` a `gestio_dev`.

| Taula | Responsabilitat |
| --- | --- |
| `web.fact_rels` | Pont de consulta del **grup de factura relacionada** a cada UUID emès, tipus de document, forma prevista opcional i estat/traça de sincronització |
| `sif.fact_rels` | Relació **fiscal canònica i granular** de UUID, `SOURCE_TYPE`, `SOURCE_ID` i eventualment línia concreta |
| `sif.factura` / `factura_rectificacio` | Document fiscal, imports, estats i relació entre rectificativa i rectificada |
| `gestio.factures` | Històric anterior al tall, conservat i pendent d'inventari i ETL |
| `gestio.facts_rels` | Taula antiga **que no s'importa** a `gestio_dev`; no esborrar de producció sense reconciliació de dades històriques |

**No guardar** `SOURCE_ID`, `SIF_RELATION_ID`, `IDPAG`, `DS_ORDER`, `IMPORT_EFECTE_NET`, `SIGNE_EFECTE`, estats fiscals/AEAT/cobrament, mode de rectificació, `SUPERSEDES_ID`, `CORRECTION_REASON` ni `ACTOR_ID` a la nova `web.fact_rels`. La mateixa factura agrupada pot correspondre a diverses inscripcions; un sol `SIF_RELATION_ID` a WEB seria incorrecte perquè al SIF poden haver-hi diverses relacions d'inscripcions per UUID. La forma de pagament és només informativa, no un registre de diners.

**Limitació explícita:** per a una matrícula, una cerca WEB per número relacionat retorna les **factures del grup**, no prova que cada factura sigui pròpia d'aquella matrícula. Si un document cobreix només algunes inscripcions, la pantalla i l'autorització de descàrrega necessiten consultar el SIF per `SOURCE_ID` i línia. L'estat `SYNC_STATE` correspon **al vincle WEB-SIF**, no a l'estat fiscal del document.

**UC-004, factura abans de pagar:** `InvoiceBeforePaymentServerPayloadAssembler` avui genera relacions SIF amb `source_type='INSCRIPCIO'` i `source_id=ID`, però no assigna/propaga automàticament `FACTURA_RELACIONADA`. El SIF pot trobar la factura per matrícula sense aquest grup. WEB **no pot fer la unió per grup** fins que es disposi d'un número de grup real, assignat de manera idempotent per un servei dissenyat i validat. No inventar l'agrupador després de l'emissió.

**Imports:** eliminats expressament del pont WEB. Les rectificatives per diferències i per substitució tenen semàntiques distintes, i una rectificativa no és necessàriament negativa. El SIF és la font de veritat dels imports fiscals i dels cobraments/devolucions efectius.

**Camps temporals i sincronització:** `CREATED_AT` i `UPDATED_AT` es mantenen; `SYNC_STATE` només pot ser `PENDING`, `VERIFIED` o `REVIEW_REQUIRED`. Les rectificacions i motius fiscals són al SIF. Les reparacions manuals del vincle WEB han de quedar bloquejades fins a disposar d'auditoria immutable separada amb actor, motiu, valors abans/després i aprovació/conciliació SIF.

**Migració històrica (PENDENT de conciliació):** el SIF ja incorpora la UC-011 d'importació amb `ESTAT_FACTURA='HISTORICAL'` i `ESTAT_AEAT='NO_VERIFACTU'`, sense crear cua fiscal per la mera càrrega. Cal correlacionar `gestio.factures`, `gestio.facts_rels` i inscripcions amb `sif.fact_rels`, i posteriorment projectar l'UUID a `web.fact_rels`. **Bloquejos:** `E_FACT`, estats llegats i multientitat. No crear nou camp `LEGACY_NO_VERIFACTU`; [pla vigent](PENDENT-MIGRACIO-FACTURES-HISTORIQUES-NO-VERIFACTU-2026-10-11.md).

Document únic i complet que preval per al pont: [**CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md**](CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md). Els dissenys anteriors per inscripció/efecte signat són històrics del procés de decisió i **no són els SQL vigents**.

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
2. Implementar i provar el flux **WEB fact_rels ↔ SIF fact_rels**, autorització de correcció amb auditoria externa immutable, consulta de factures des d'INTRA, i estratègia clara d'enllaços fiscals.
3. **PENDENT separat ([issue #561](https://github.com/orgmeriemprismacat-del/verifactu/issues/561)):** completar el mapa de dades d'històric de `gestio.factures`/`gestio.facts_rels` utilitzant l'importador SIF UC-011 existent sense nova emissió, registres AEAT ni cua fiscal.
4. Tancar catàleg WEB, camp de `IDPAG`, charset, historial `mailing` i credencials per a connexions opcionals `gestio_dev`.
5. Importar esquemes només a `web_dev` buida **quan la PR estigui aprovada**; el postflight ha de trobar 66 taules, `mailing`, `fact_rels` i els dos bridges i **cap** `facts_rels` ni `factures` legacy.
6. A PRE repetir proves E2E i d'integritat. Copiar a futura `web` només DDL **efectivament validat a `web_pre`**, mai les seves dades; migrar dades reals després per ETL selectiu de `gestio`.

**No executar DDL a producció ni donar per validada una correcció directa de relacions fiscals.**
