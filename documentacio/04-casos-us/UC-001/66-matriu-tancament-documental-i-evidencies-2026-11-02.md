# UC-001 · Matriu de tancament documental i de validació — estat de treball

**Data de contrast:** 02/11/2026. **Codi consultat:** `main@dd9fb575890413e0dae155faa0a2c60c76aef890`. **PR documental:** [#1414](https://github.com/orgmeriemprismacat-del/verifactu/pull/1414) (DRAFT, no integrada en aquesta consulta), iniciada sobre `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Objectiu:** distingir inequívocament els blocs que es poden tancar per *revisió documental* dels que exigeixen **evidència executable, aprovació fiscal o desplegament real**. Aquest és l'índex de tancament de la passada documental, no un GO funcional.

## 1. Jerarquia de fonts i decisions abans d'acceptar la PR

1. [AGENTS.md](../../../AGENTS.md), [registre de decisions](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/registre-decisions.md) i [protocol DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) governen el control documental; els estats de desenvolupament, prova, verificació i desplegament són diferents.
2. Decisions expressament aprovades i versionades: [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md) i [DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).
3. [`main` vigent](https://github.com/orgmeriemprismacat-del/verifactu/tree/main), no una PR pendent, determina el **codi integrat**. [62](62-revalidacio-main-2026-11-02.md) compara les fonts de UC-001 entre baselines i registra les decisions de topologia. L'informe inicial [51](51-auditoria-documental-main-2026-10-29.md) conserva la foto estricta anterior a la PR: **2/10** blocs de documentació completa al tall inicial, **no** un percentatge actualitzat de la branca.
4. Declaració responsable, versió SIF, model AEAT, fiscalitat de productes i mode VERI*FACTU/NO VERI*FACTU són autoritat **global i jurídica**, no decisions que s'inventin en aquest dossier. [Índex de compliment](../../00-governanca-documental/02-compliment-fiscal.md).

## 2. Recompte de blocs documentals — correspondència completa, sense percentatges enganyosos

La regla inicial de [51, apartat 4](51-auditoria-documental-main-2026-10-29.md) defineix **deu blocs**. En aquesta branca tots tenen font/punt de seguiment; però una font escrita no és prova executada. Els estats següents són d'aquest **paquet documental PR #1414**, no de `main` ni de l'host.

| Bloc de 51 | Documents / font contrastada | Estat de l'artefacte a la PR | Què falta per declarar-lo tancat o validat |
|---|---|---|---|
| 1. Governança/decisions | `AGENTS.md`, decisions aprovades, [51](51-auditoria-documental-main-2026-10-29.md), aquest 66 | **LOCALITZAT / DECISIONS VIGENTS** | Revisar que qualsevol nou canvi de criteri quedi aprovat; no hi ha decisió fiscal nova en aquesta PR |
| 2. Model central | `issue.php`, `InvoiceService`, `InvoiceRepository`, [53](53-fitxa-funcional-vigent-2026-10-29.md), [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md) | **DESCRIT I CONTRASTAT AMB BLOBS** | Aprovar formalment la coherència dels adaptadors productors, sense atribuir E2E |
| 3. Fitxa funcional | [53](53-fitxa-funcional-vigent-2026-10-29.md) | **PREPARADA PER REVISIÓ** | Revisió funcional dels casos límit amb UC-002/003/004/023/088 |
| 4. Contracte API | [54](54-contracte-api-issue-2026-10-29.md), HMAC/roles/idempotència/errors, [62](62-revalidacio-main-2026-11-02.md) | **PREPARAT I CONTRASTAT AMB CODI** | Aprovar la versió de contracte i confirmar-lo amb POST HTTP signat; **422 JSON invàlid, 400 error de lectura del cos** |
| 5. BD/DDL i procedència | [56](56-uml-estats-i-dades-2026-10-29.md), [59](59-bd-migracions-i-traçabilitat-2026-10-29.md), [61](61-ordre-migracions-i-gates-outbox-2026-10-29.md) | **PARCIAL**, esquema focal SQL revisat | Revisar **totes** les migracions aplicables, índex/FK, ledger SHA i dades migrades realment; #1410 és un altre front |
| 6. Matriu normativa | [55](55-matriu-fiscal-traçabilitat-2026-10-29.md), dossier de compliment global | **MATRIU REDACTADA**, conformitat NO CERTIFICADA | Revisió fiscal sobre text normatiu vigent, modalitat i declaració responsable de la **versió global** |
| 7. UML | [52](52-uml-delta-main-2026-10-29.md), [56](56-uml-estats-i-dades-2026-10-29.md), [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md), [63](63-evidencia-render-mermaid-2026-11-02.md) | **9/9 blocs parsejats als blobs respectius; 8/9 renders SVG vigents**, perquè s'ha corregit el nou diagrama 58 després del PASS original (63) | Revalidar el **render SVG del nou blob 58**, el render GitHub/CI i la **semàntica** amb l'esquema definitiu |
| 8. Matriu de proves | [57](57-matriu-proves-i-acceptacio-2026-10-29.md), [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md) | **PREPARADA**; 89 mètodes escrits en 11 fitxers inicials, i **19 tests unitaris dirigits executats PASS** (11 TransactionRunner + 5 idempotència + 3 rols; 8 dels 89 mètodes inicials, veure 65) | Assignar responsable i registrar el resultat d'execució exacta amb SHA; buits de 400/422 i commit incert a reconciliar |
| 9. Evidència d'execució del codi / host | [63](63-evidencia-render-mermaid-2026-11-02.md) només acredita Mermaid; [64](64-protocol-acceptacio-sense-ssh-i-evidencies-2026-11-02.md) prescriu gates | **PARCIAL LOCAL**: Mermaid 8 SVG vigents + 1 nou parser PASS, i transaccions/idempotència/rols 19/19 PASS; **cap evidència de facturació MySQL/HTTP/PRE** | Executar suites segures i fluxos HTTP/MySQL/AEAT/QR en entorn autoritzat; guardar logs sense secrets; no obrir CLI públic |
| 10. Índex i estat vigent | [README](README.md), [60](60-validacio-estatica-i-gates-documentals-2026-10-29.md), [62](62-revalidacio-main-2026-11-02.md), [63](63-evidencia-render-mermaid-2026-11-02.md), aquest document | **PREPARAT EN BRANCA** | Peer review, conciliació de main i **merge autoritzat**; les notes 00–50 romanen històriques i no se n'esborra el contingut |

**No s'ofereix un nou percentatge 10/10**: cal distingir **cobertura de referències** (les deu àrees ara tenen artefacte o gate documentat) de **completitud estricta** (la BD real, proves de facturació i conformitat jurídica no estan certificades). No transformar un NO VERIFICAT en PARCIAL de codi ni en un defecte hipotètic.

## 3. Llista finita de tasques pendents, per propietari i evidència exigida

| ID tancament | Pendència precisa | Propietari natural | Evidència mínima per donar-la per resolta |
|---|---|---|---|
| DOC-001 | Revisar el text de 53/54/55 i els contrastos amb `main` del moment de fusionar | Revisió funcional + propietari SIF | Acta o comentari de revisió amb SHA; sense conflictes amb decisions |
| DOC-002 | Contrastar ER focal 52/56 amb totes les migracions finals i l'esquema resultant | Front migracions #1410 / UC-010 | Manifest de migracions/DDL, índexs/FK, schema revision i discrepàncies resoltes |
| DOC-003 | Revisar cardinalitats i topologia després del canvi WEB/INTRA | Arquitectura/UC-007, UC-014/088 | Prova del model font, doc de decisions i resolució d'incompatibilitats |
| DOC-004 | Integrar la PR #1414 en `main` **només després d'una revisió i autorització expressa** | Mantenidora/revisora del repo | ACK GitHub `merged=true` i SHA del merge; revalida les referències abans |
| QA-001 | Execució de tests no-BD i unit a SHA fixat; **subconjunt unitari de 4 suites 19/19 PASS** | QA local | Resten el runner canònic UC-001 i l'evidència de conjunt; preservar la prova dirigida amb SHA i exit code |
| QA-002 | Execució MySQL/concurrència **només en `sif_test*` local** | QA/dev | Tests, checks de seqüència/cadena, DB local i logs; no usar DEV/PRE |
| QA-003 | Verificar POST HTTP HMAC, rol, anti-replay, error 400/422, retry divergent i commit ACK incert | QA seguretat/integració | Resultats per request sintètica, sense secrets; diferenciar precommit de commit ambigu |
| QA-004 | Verificar preflight i readback CLI amb factura de prova existent | Operador hosting autoritzat | JSON sanejat + exit status + registre de condicions; si no hi ha CLI, BLOCKED i no exposar diagnòstic per HTTP |
| QA-005 | Workers AEAT/PDF/QR i projecció WEB postcommit sense reemissió | UC-008/009/080 + WEB | Evidències de cues i custòdia/retries; ACK oficial quan pertoqui |
| QA-006 | Relacions legacy i cutover d'Intranet al servidor | UC-001/007; issues #294/#444 | Diagnosi SQL read-only, navegador, sessió, rols i flags reals; no confondre decisió acordada amb prova |
| FISC-001 | Qualificació de l'exempció i modalitat de compliment / declaració de versió | Fiscalitat i governança SIF global | Text oficial vigent, assessorament/validació fiscal aplicable i documentació de versió signada quan correspongui |
| OPS-001 | Reconciliació definitiva dels entorns i permisos | Responsable del desplegament i hosting | Manifest servidor, SIF_ENV, BD efectiva, host/path DEV/PRE, aïllament de cookies i TLS |

**Seguiment preexistent:** [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294) conserva el gate HTTP/CSRF/concurrència/PRE; [#444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444) conserva la verificació dels camps `FACTURA_RELACIONADA` i no reobre la decisió ja acordada; [PR #1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410) és el front estructural migratori, **no integrat en aquesta auditoria**. No crear issues duplicades sense llegir l'estat actual dels seguiments.

### Evidència addicional i atribució dels tests (mateix tall)

La consulta de GitHub Actions ha localitzat [el run 41404049642 de la PR #1414](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/41404049642) amb estat **`failure`**, job `isolated-php-checks` sense passos `[]`, logs inexistents (`404 BlobNotFound`) i cap artefacte. **No** convertir aquest resultat ni en PASS ni en «regressió PHP»; el diagnòstic és **CI fallida, causa no determinable amb evidència accessible**.

A [65 — proves compartides i execució del nucli](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md) consten proves d'ACK en UC-020b, protecció postcommit en UC-002 i conciliació UC-086. A més, les suites **TransactionRunnerFailureTest, TransactionRunnerTest, PayloadIdempotencyValidatorTest i InternalInvoiceIssueScopeResolverTest s'han executat realment: 19/19 PASS amb PHP 8.4.24 i deu blobs Git idèntics**. Per tant, **QA-003 és PARCIAL**, no un buit de prova del nucli de transaccions. Encara requereix test integrat de `InvoiceService + HTTP HMAC + ACK incert + replay` sobre un entorn sintètic i després PRE autoritzat. Les suites globals i l'entorn real segueixen **no executats** en aquesta auditoria.

**Criteri de tancament de CI:** obtenir job amb runner/pasos i logs o artefactes verificables per SHA, i només després atribuir el resultat a test, infraestructura o configuració. El merge documental, per si mateix, no pot declarar CI verda.

### Distinció normativa revalidada el 02/11/2026

El [dossier fiscal 55](55-matriu-fiscal-traçabilitat-2026-10-29.md) identifica **dues obligacions diferents** que no es poden fusionar en un sol cronograma: (1) el **RRSIF/VERI*FACTU** del RD 1007/2023, amb terminis publicats al BOE abans de **01/01/2027** o **01/07/2027** segons el subjecte obligat i amb una **previsió** d'ampliació publicada a l'AEAT el 05/10/2026, que encara no equival a modificació normativa publicada; (2) la **factura electrònica B2B** desenvolupada pel RD 238/2026 i l'Ordre HAC/1028/2026, amb obligacions escalonades que inclouen el **06/10/2028** per al grup que correspongui. [BOE RRSIF](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840#df-4) · [AEAT SIF](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html) · [AEAT calendari B2B del 29/10](https://sede.agenciatributaria.gob.es/Sede/informacion-institucional/puede-interesar/analisis/2026/octubre/29/facturacion-electronica-solucion-publica-facturacion-atras.html).

**FISC-001 no està tancat**: cal verificar aplicabilitat jurídica exacta, versió del SIF i formalització global de la declaració responsable. No es pot donar per implementada la interoperabilitat B2B amb un PDF/QR o registre ALTA del SIF, ni ajornar tècnicament tot el SIF basant-se en la data de 2028 d'un règim diferent.

## 4. Criteri formal de tancament — dues decisions diferents

### A. Tancar la **PR documental**

Requisits: (i) tots els documents nous són enllaçables i coherents amb el `main` revisat; (ii) Mermaid parse dels blocs actuals, amb render SVG del nou 58 com a gate explícit; (iii) no s'han introduït canvis de negoci o fiscals sense DEC; (iv) propietaris dels gates externs identificats; (v) els documents 00–50 continuen com a història datada; (vi) el diff final afecta exclusivament `documentacio/04-casos-us/UC-001/`; (vii) hi ha aprovació explícita de la fusió. **L'execució de MySQL/PRE no és una condició per redactar la matriu ni per guardar un protocol documental**, però si el projecte exigeix evidència final per qualificar el dossier de COMPLET, cal conservar-lo com a estat pendent i no amagar-lo amb el merge.

### B. Tancar **UC-001 com a funcionalment validada/desplegable**

Requisits addicionals: gates QA-001..QA-006 i OPS-001 amb evidència reproduïble, comprovació normativa global FISC-001, dependències crítiques d'altres UCs resoltes i GO/NO-GO per entorn. **No s'assoleix automàticament per la PR #1414, pel merge de codi anterior #939 ni pel render Mermaid.**

## 5. Estat i límits d'aquesta passada

- **DOCUMENTAT:** 10 blocs rastrejats a documents/decisions i 12 pendents atòmics identificats; el **paquet 51–66 és candidat de revisió**, no main.
- **IMPLEMENTAT:** codi central d'emissió, rols, mapper, transaccions i replays identificat a `main`; els subfluxos i operació de workers tenen propietaris compartits i no es reclassifiquen automàticament.
- **PROVAT LOCALMENT:** parser Mermaid **9 blocs** sobre els blobs respectius, **8/9 renders SVG vigents** després de la correcció del diagrama 58, segons [63](63-evidencia-render-mermaid-2026-11-02.md) i **19/19 tests unitaris de transaccions, idempotència i rols PASS** sobre deu blobs Git exactes segons [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md). **NO** executats el runner canònic UC-001, MySQL, HTTP, PRE, workers ni proves E2E de facturació.
- **VERIFICAT EN HOSTING / DESPLEGAT:** **NO ACREDITAT** a la UC-001 per aquesta feina documental.

**Veredicte:** el *treball estrictament redaccional i de cartografia* de la UC-001 pot entrar a revisió amb els seus límits; la **validació funcional/fiscal i l'esquema instal·lat continuen oberts**. El dossier no ha de créixer indefinidament afegint nous informes si el proper requisit és una prova o aprovació externa.
