> **ADDENDA POSTERIOR · 02/11/2026:** el bloqueig de renderitzador d'aquesta fotografia del 29/10 **ha quedat resolt** amb un mètode local de càrrega del runtime Mermaid dins de Chromium: [63 · evidència real de parser i render](63-evidencia-render-mermaid-2026-11-02.md), **9/9 PASS** sobre els blobs de fonts indicats. Aquest document es manté intacte quant a la situació històrica del 29/10; qualsevol afirmació «NO RENDERITZAT» queda **SUPERADA només quant al parser/render local**. La semàntica BD i la UI GitHub segueixen pendents.

# UC-001 · Verificació estàtica de la documentació i gates de tancament

**Data de verificació:** 29/10/2026 (Europe/Madrid). **Baseline de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Branca de documentació:** `docs/uc-001-auditoria-2026-10-29`; **PR #1414 DRAFT / NO MERGED** en aquesta observació. Aquest informe és una **evidència de revisió estàtica de GitHub**: no s'ha compilat/renderitzat Mermaid, ni s'han executat les suites PHP/MySQL/HTTP o comprovat el hosting. No substituir [51 · auditoria de fons](51-auditoria-documental-main-2026-10-29.md), [57 · matriu de proves](57-matriu-proves-i-acceptacio-2026-10-29.md) o les evidències funcionals compartides.

## 1. Abast de la comprovació

La comprovació s'ha fet sobre els documents **51–59**, respectant els README, ADR/decisions i dossiers històrics. Els scripts, endpoints, SQL i classes s'han llegit per determinar la procedència de les afirmacions i no s'han modificat.

| Control | Resultat verificat | Naturalesa i límit |
|---|---|---|
| SHA base / estat de PR | `main` amb SHA base indicat; PR #1414 oberta DRAFT, sense merge, fusionable en la consulta | GitHub metadata, no significa deploy ni criteri de GO |
| Arbre dels 9 nous dossiers 51–59 | Fitxers consultables des de la branca documental | Integració a main **pendent** |
| Enllaços relatius dels 9 dossiers | **144 ocurrències, 71 destins de ruta únics, agrupats en 26 directoris**; els destins s'han contrastat contra l'arbre de la branca i **no s'hi ha identificat una ruta absent** | Comprovació de **rutes GitHub**, no prova que el document de destí sigui vigent, complet o del mateix SHA a l'host |
| Índex `README.md` UC-001 | Capçaleres 51–59 presents, preservant l'històric; aclariment explícit sobre #939 MERGED | El README històric llarg encara conté fotografies datades que no són declaracions del HEAD |
| Blocs Mermaid 51–59 | **9** blocs: 4 al dossier 52, 4 al 56 i 1 al 58; directives inicials `flowchart`, `sequenceDiagram`, `erDiagram`, `stateDiagram-v2` reconegudes; delimitadors de codi aparellats | **NO RENDERITZATS** amb Mermaid/GitHub en aquesta revisió. Cal render visual/semàntic per certificar sintaxi, orientacions, FK i noms |
| Blocs JSON | **3/3** fragments documentals analitzats com a JSON sintàcticament vàlid; 2 a 54 i 1 a 57 | Un JSON sintàcticament vàlid no és un contracte HTTP executat ni un output de prova |
| Diagrames de BD | PK físic `factura.ID` distingit de `UUID_FACTURA` UNIQUE, fonts SQL citades | ER **focal**, no esquema desplegat ni total de migracions |
| Talls normatius | Reconsulta de BOE/AEAT el 29/10/2026, separació modalitats i calendari comunicat/previsió | Revalidar en release; no declarar pròrroga sense disposició BOE |
| Execució i evidències | **NO EXECUTADES** suites/entorn en aquesta passada | No imputar `PASS` als tests que només consten escrits |

**Mètode per als links:** extracció dels destins Markdown amb ruta relativa dels fitxers 51–59, normalització de `../` i comparació de cada nom amb el contingut del seu directori GitHub al ref documental. `documentacio/05-bases-de-dades/` és un destí **directori** vàlid i no s'ha afirmat que tingui un `README.md`. No s'ha fet comprovació d'enllaços externs de tercers ni d'ancoratges; els documents 51–59 no contenen enllaços relatius amb fragment `#` que necessitin comprovació d'àncora. Les referències històriques del README **no formen part dels 71 destins d'aquesta comprovació**.

**No dir «Mermaid VALIDAT»**: s'han comprovat les directives i el tancament dels blocs, però falta un parser/render efectiu. En particular l'ER de 56 fa ús de la marca composta `PK,FK`, que cal sotmetre al renderer de la versió de Mermaid emprada a GitHub, i revisar la coherència de les cardinalitats amb SQL. El `STALE` del processador de documents no s'ha dibuixat com si fos un estat SQL persistent confirmat.

### Revalidació focal SQL/API i sintaxi documentada de Mermaid (29/10)

- **Correcció demostrable de dades:** el DDL `2026_09_15_000003_add_functional_audit_control.sql` declara `FACTURA_REGISTRE_ID BIGINT NOT NULL UNIQUE` a `factura_registre_control`. La cardinalitat anterior de [56](56-uml-estats-i-dades-2026-10-29.md) (`||--o{`) permetia molts controls per un mateix registre i era incorrecta: s'ha corregit a **`||--o|`** i s'ha marcat el camp com a FK i UK. La mateixa revisió ha ajustat [52](52-uml-delta-main-2026-10-29.md) perquè la projecció WEB sigui 0..1 per factura i perquè `ID_FACTURA_LINIA` sigui opcional.
- **Comprovació de sintaxi per documentació del llenguatge, no render:** l'especificació oficial [Mermaid ER](https://mermaid.js.org/syntax/entityRelationshipDiagram) defineix `||--o|` com 1 a zero/un, `||--o{` com 1 a zero/molts, i permet claus compostes escrites com `PK, FK`; la [documentació de stateDiagram](https://mermaid.js.org/syntax/stateDiagram) permet notes `note right of ... end note`. S'han comparat els patrons utilitzats amb aquesta gramàtica publicada, però **no** s'ha executat el parser/render de Mermaid ni inspeccionat la vista efectiva a GitHub. Per tant el gate de render continua pendent.
- **Contracte API completat:** [PayloadIdempotencyValidator](../../../sif/src/Service/PayloadIdempotencyValidator.php) exclou del hash només `request_id`, `correlation_id`, `actor_role` i `actor_type`. L'actor creador i el negoci queden dins del fingerprint. [PaymentActionAttempt](../../../sif/src/Service/PaymentActionAttempt.php) manté `REQUESTED` durable separat del terminal del commit. Contracte ampliat a [54](54-contracte-api-issue-2026-10-29.md) i [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md).
- **Límit de la prova:** tots aquests resultats són **lectura de codi/DDL i documentació Mermaid**, sense MySQL ni HTTP. Les versions reals desplegades i totes les migracions finals no s'han comprovat.

## 2. Fonts i propietaris documentals: no duplicar

| Àrea | Document UC-001 a revisar | Font comuna o propietari funcional que preval |
|---|---|---|
| Emissió/reús | 53 funcional, 54 API, 58 tècnic | `sif/public/api/factures/issue.php`, `InvoiceService` i `InvoiceRepository` |
| Taxes, snapshot, hash, mode AEAT | 55 fiscal, 56 dades/estats | [Índex global de compliment](../../00-governanca-documental/02-compliment-fiscal.md), [dossier AEAT](../../06-compliment-aeat/README.md), UC-008/009/054 |
| PDF, QR, custòdia | 55/56/58 (referències només) | [UC-080](../UC-080/README.md) i contracte documental global |
| Cobraments/manual, recepció de fons | 53/54/58 (fronteres) | UC-002/023/086, UC-003/014, UC-004 i UC-015/016/088 |
| Lectura/rectificativa històrica | 52/53/56 | UC-007 i UC-005/074, decisions [DEC-UC001-FACTREL](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md) |
| Migracions/esquema | 56 ER focal, 59 catàleg | `sif/database/migrations/` i front transversal de migracions WEB/SIF/INTRA |
| Declaració responsable | 55 traçabilitat | [Dossier global](../../00-governanca-documental/02-compliment-fiscal.md); esborrany compartit, **no crear-ne una per UC** |
| Plans i evidències QA | 57 matriu i aquesta nota | `sif/tests/`, `documentacio/05-proves-i-evidencies/` i issues de validació |

### Verificació nova de migracions i límit del render

S'ha inspeccionat [MigrationRunner](../../../sif/src/Database/MigrationRunner.php) i [WebInvoiceRelationOutboxMigrationGuard](../../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php): el runner ordena **els noms complets** dels SQL, verifica hashes del ledger abans de DDL i utilitza lock per esquema; els tres fitxers de projecció WEB s'han inventariat a [61](61-ordre-migracions-i-gates-outbox-2026-10-29.md). Dades i estructura instal·lada: **NO VERIFICADES**. La compatibilitat entre `UUID_FACTURA` i les dues taules outbox és un control d'execució, no un camp que es pugui donar per correcte llegint GitHub.

**Render Mermaid:** s'ha identificat un parser empaquetat i un Chromium locals per intentar validar la documentació en aquesta sessió, però la navegació cap a fitxers o serveis HTTP locals ha estat bloquejada per la política de l'entorn (`ERR_BLOCKED_BY_ADMINISTRATOR`). No s'ha obtingut cap SVG/render ni una execució del parser sobre els nou blocs exactes de GitHub. **Gate Mermaid continua PENDENT**, malgrat la revisió estructural i la correcció dels diagrames de dades. No atribuir PASS a un intent bloquejat.

## 3. Pendents reconsultats, amb propietari i tipus de bloqueig

| Ref | Estat comprovat | Classificació correcta | Criteri de resolució |
|---|---|---|---|
| [Issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294) | OPEN (29/10); text de seguiment antic de gates AJAX/CSRF, concurrència i PRE | **Verificació funcional/entorn pendent**; reavaluar quins defectes de codi ja s'han superat a main | Proves HTTP/MySQL i manifest de release; no restaurar el codi legacy |
| [Issue #444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444) | OPEN (29/10); decisions de `FACTURA_RELACIONADA` aprovades el 18/10 | **Verificació MySQL/HTTP/diagnosi pendent**, no decisió funcional oberta | Select/diagnosi agregada a DEV/TEST, proves guard fail-closed i primer SIF |
| [PR #1337](https://github.com/orgmeriemprismacat-del/verifactu/pull/1337) | OPEN/DRAFT, no fusionada en la consulta; canvis de fixtures i regressions UC compartides | **Candidata de codi/proves**: no atribuir a `main` PASS o correccions de PR abans de comprovar el diff i eventual merge | Reconsultar estat del PR, revisar solapaments i executar suites en SHA final |
| [PR #939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939) | MERGED a main 18/10 (merge `185da4b8fea1d680ebc603ff665e6b5c47ddecc5`) | Històric d'integració **completada**, no PR pendent | Preservar com a font i corregir només índex vigent, no reescriure fonts antigues |
| PR #1414 | DRAFT / sense merge, documents 51–60 | **DOCUMENTACIÓ PREPARADA**, no integrada | Revisió dels nous documents i diagrames + merge autoritzat posterior, mai automàtic |

## 4. Checklist de revisió del paquet documental abans d'integrar

- [x] Branca documental exclusiva derivada del SHA fixat.
- [x] Inventari i fonts de codi inspeccionades, sense atribuir desplegament.
- [x] Fitxa funcional 53 i contracte API 54 separats i enllaçats.
- [x] Matriu fiscal 55 i proves/acceptació 57, amb `NO EXECUTAT` explícit.
- [x] Arquitectura 58 i migracions 59 referenciades als propietaris.
- [x] Comprovació de **rutes relatives** dels nou documents 51–59, 71 destins, sense absències identificades.
- [x] Fonts JSON 3/3 sintàcticament vàlides; nou contingut sense secrets o dades reals aparents.
- [ ] **Revalidar el render SVG del HEAD actual de la PR**: 8 diagrames no modificats conserven el PASS de render original; el nou diagrama 58 ha passat **parse** amb el motor Mermaid local, però el **render SVG d'aquest nou blob** no s'ha executat. Vegeu [63, addenda actualitzada](63-evidencia-render-mermaid-2026-11-02.md). Continua pendent la verificació semàntica amb l'esquema instal·lat i el render GitHub/CI.
- [ ] Reconciliar diagrames físics amb totes les migracions finals / schéma instal·lat.
- [ ] Revalidar els enllaços externs de normativa i versions AEAT immediatament abans del release.
- [ ] Reconciliar estat actual d'issues i PR dependents abans de tancar afirmacions de validació.
- [ ] Executar proves sobre SHA de `main` i registrar resultats reproduïbles (només quan es vulgui certificar funcionalitat i entorn).
- [ ] Revisió de PR #1414 i integració expressament autoritzada (no fer merge en aquest front).

### Addenda posterior al tall de 29/10 — 02/11/2026

Aquesta verificació dels documents 51–59 és una **fotografia històrica de 29/10**. El repositori ha avançat fins a `main@70b0a5a558ba578db980a7b6a59277e11cfc337d`, i la PR #1414 es troba 141 commits per darrere del seu nou main. L'[addenda 62](62-revalidacio-main-2026-11-02.md) compara directament els blobs de les fonts del nucli i registra els canvis confirmats d'Intranet, de WEB i l'estat de #1410/#1439. **No actualitzar automàticament el veredicte de proves amb aquests SHA**: no hi ha MySQL/HTTP/AEAT executats en aquesta passada. La revisió de 29/10 no substitueix una revisió d'integració de la PR sobre el HEAD de main en el moment del merge.

### Addenda de QA i restriccions de hosting (02/11/2026)

La revisió posterior incorpora [64 — protocol d'acceptació sense SSH](64-protocol-acceptacio-sense-ssh-i-evidencies-2026-11-02.md) i [65 — cobertura concreta per mètodes de test](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md). S'han localitzat **89 mètodes públics `test*` en 11 fitxers**, sense executar-los en aquesta auditoria. L'absència d'un canal CLI autoritzat al hosting és un **bloqueig d'evidència**, no un permís implícit per convertir scripts fiscals en rutes web públiques. L'SQL sintètic de tests es manté estrictament fora de DEV/PRE/PROD. El gate sintàctic/render de Mermaid continua superat segons [63](63-evidencia-render-mermaid-2026-11-02.md).

### Revisió d'enllaços de la continuació 60–66 (02/11)

Després d'incorporar les decisions noves de 30/10 per **URLs a `main`** (i no pas enllaços relatius inexistents a la base antiga de la PR), s'han extret **116 ocurrències i 55 destins relatius únics** dels documents **60–66**. Els destins s'han agrupat en **14 directoris** i confrontat per nom amb el llistat de fitxers GitHub de la branca; **cap fitxer absent** entre els destins relatius verificats. Això se suma a la verificació del 29/10 de 51–59 (71 destins). Les URLs absolutes a `main` no formen part dels 55 destins i són deliberades per consultar decisions canòniques posteriors a la base. La navegació correcta no certifica la vigència del contingut extern, cap BD ni cap desplegament.

**Evidència executable incorporada posteriorment:** [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md) registra **19/19 proves unitàries PASS** (11 transaccions, 5 idempotència i 3 rols), amb PHP 8.4.24 i blobs Git verificats. Els gates de MySQL/HTTP/PRE es mantenen pendents; el bloc de validació executable inicial d'aquest informe continua com a foto del 29/10.

### Revisió de consistència i navegació del paquet (02/11/2026)

En una nova extracció dels enllaços Markdown dels **16 documents 51–66 i el README**, la branca conté **366 ocurrències relatives i 150 destins únics** classificats en **32 directoris**. Els 32 directoris s'han consultat per nom a l'arbre de GitHub i no s'han detectat rutes absents en els conjunts de destins comprovats. **Limitació de l'auditoria:** l'API de GitHub ha retornat intermitentment un JSON incomplet per al directori històric de UC-001 quan es consulta conjuntament amb altres fitxers; per això **no** s'afirma una validació exhaustiva i automàtica del 100% de tots els destins de l'històric. La presència d'un fitxer tampoc no valida que el seu contingut continuï vigent.

La [matriu fiscal 55](55-matriu-fiscal-traçabilitat-2026-10-29.md) inclou una precisió normativa important revalidada el 02/11: els terminis **SIF/VERI*FACTU del RD 1007/2023** i el calendari de **factura electrònica B2B del RD 238/2026 / Ordre HAC/1028/2026** no són intercanviables. La data B2B de 2028 no prova un ajornament del SIF; no es fa cap interpretació fiscal no aprovada.

## 5. Veredicte i no-conformitats restants

**Estat del paquet:** **DOCUMENTACIÓ PREPARADA EN PR**, amb revisions estàtiques de navegació i coherència; **DOCUMENTACIÓ COMPLETA: encara NO**. La cobertura estricta inicial 2/10 = 20% del [document 51](51-auditoria-documental-main-2026-10-29.md) és la fotografia *abans* de la PR i **no es reemplaça amb un percentatge inventat**. Les evidències dirigides vàlides són Mermaid **8 SVG vigents + 1 bloc nou parsejat** (el 9/9 SVG era del conjunt anterior) i PHP pur **19/19**, cadascuna en el seu àmbit; **no** assignar PASS a MySQL/HTTP/PRE/AEAT, ni a la modalitat reglamentària, sense execució i versió verificades.

**Pendents materials actualitzats el 02/11:** **nou render SVG local/GitHub del diagrama 58 corregit** (8/9 SVG vigents, 9/9 blocs amb parse acreditat per les revisions respectives), i la **semàntica** de les relacions amb esquema instal·lat; conciliació completa de migracions i dades; execució de les suites globals i proves HTTP/MySQL/PRE/AEAT/PDF; tancament verificable de #294/#444; declaració responsable global de la versió del SIF. Hi ha **19 proves unitàries dirigides PASS** a [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md), sense convertir-ho en un GO funcional. En aquest front no es modifica codi, SQL, secrets, flags, hosting, factures reals ni remissions AEAT.
