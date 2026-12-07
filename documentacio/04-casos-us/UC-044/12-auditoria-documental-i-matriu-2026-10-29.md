# UC-044 — Auditoria documental, fitxa funcional vigent i traçabilitat (29/10/2026)

> **Tipus:** auditoria documental i consolidació **sense canvis funcionals**. **Tall de lectura:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquest annex és una proposta en branca documental; NO és documentació integrada a main mentre no es fusioni la PR. L'evidència local de PRs anteriors no s'ha reexecutat en aquesta auditoria.

## 1. Identitat, fonts i estats independents

- **UC:** UC-044, «Consulta i manteniment de relacions d'origen WEB↔SIF». Objectiu: consulta d'orígens fiscals i manteniment exclusiu de l'enllaç documental `WEB.fact_rels`, sense alterar factura, pagaments, fiscalitat, drets individuals o informes econòmics.
- **Actors:** operador autenticat d'Intranet amb ACL de consulta, operador amb ACL d'edició i rol UC044 d'escriptura, Intranet com a proxy, API SIF autenticada, BD SIF, BD WEB. AEAT i Redsys no participen directament.
- **Fonts:** [AGENTS](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [contracte WEB↔SIF](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md), [dossier base](01-manteniment-mapping-web-2026-10-16.md), [fusió i evidència](11-autoritzacio-fusio-main-2026-10-26.md), [UML complementari](13-uml-complementari-main-2026-10-29.md).
- **GitHub verificat:** [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329) **merged** amb `76261957de7c39f780273b360e017fcf69965779`, 26/10; [PR #930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930) **open/draft**, historial NO fusionat com a PR; [#1293](https://github.com/orgmeriemprismacat-del/verifactu/issues/1293) **closed** i corregit a `WebSifInvoiceBridgePlanner`; [#838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) **merged** (writer); [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) **merged** (UC047); [#997](https://github.com/orgmeriemprismacat-del/verifactu/pull/997) **open**, no atribuir-ne funcionalitat integrada.
- **Estat independent:** DOCUMENTAT preexistent (amb llacunes de traçabilitat/UML actual); IMPLEMENTAT i INTEGRAT A MAIN; PROVAT LOCALMENT segons evidències versionades a #1329; CI global no verda; VERIFICACIÓ AL HOSTING no acreditada; MIGRACIONS APLICADES no acreditades; DESPLEGAT/ACTIVAT NO acreditat.

## 2. Contracte funcional actual

**Precondicions:** UC044 activada expressament al canal i al SIF; sesió i rols refrescats; permisos objectius d'Intranet; POST intern autentificat mitjançant HMAC amb anti-replay, Same Origin/CSRF; parella de bases de dades autoritzada; esquemes InnoDB; compte WEB de privilegis mínims. Per a confirmació cal UUID fiscal vàlid, link existent, acció, motiu, fingerprint del preview, clau idempotent, correlació i `confirmed === true`. L'actor i els rols es deriven del servidor, no del JSON d'usuari.

**Flux principal:** GET `intranet/facturacio-relacions.php` → navegador consulta UUID → proxy `intranet/ajax/sif/sifFactRelations.php` → POST signat `sif/public/api/fact-relations/manage.php` (`action=view`) → snapshot de factura i relacions SIF directes/resoltes, línies i vincles WEB → `preview` amb política i fingerprint → operador confirma motiu i canvi → intent `PREPARED` i auditoria SIF → locks i revalidació del mateix snapshot → eventual UPDATE exclusiu de `WEB.fact_rels.FACTURA_RELACIONADA/SYNC_STATE` i rebut immutable WEB en una mateixa transacció → terminal SIF `APPLIED` o `NO_CHANGE` → reconsulta i `history`.

**Operacions:**
1. `MARK_REVIEW`: marca el link `REVIEW_REQUIRED` sense alterar grup, UUID, document, clau ni origen fiscal; també serveix per posar en quarantena vincles històrics.
2. `VERIFY_LINK`: només passa a `VERIFIED` si origen, tipus fiscal/document, grup explícit, línia quan existeix i àmbit ANY/ENTITAT són congruents.
3. `REPAIR_GROUP`: exigeix grup candidat avalat per SIF i WEB; evita duplicar el mateix parell grup–document.
4. `history`: retorna historial persistent, paginat per 50 elements i cursor de la mateixa factura, sense mutar.

**Alternatives i excepcions:** rol denegat, CSRF/HMAC/JSON invàlid, UUID o link absent, fiscal històric/no VERI*FACTU, tipus incompatible, rectificativa sense origen propi, línia aliena, font o grup NULL/inconsistent, evidència SIF mixta NULL/coneguda, membres de grup amb ANY/ENTITAT conflictius, conflicte de preview, duplicat o col·lisió d'idempotència, connexió/DDL no disponible, error de lock, HTTP/commit incert. Fallar tancat; no «autocorregir» orígens SIF ni crear factures. Comandes terminals `REVIEW_REQUIRED` deixen traça i no certifiquen reparació.

**Recuperació:** SIF persisteix primer l'intent; WEB conserva un rebut immutable per `UUID_ITEM` en el mateix commit que la modificació. Si WEB confirma però SIF/HTTP fallen, reenviar exactament la mateixa ordre i clau: es recupera el rebut abans de llegir orígens actualitzats i es finalitza SIF. Un replay terminal és un **resultat històric**, no equival a una nova verificació de l'estat actual. No existeix transacció distribuïda WEB–SIF.

**Postcondicions:** factura i relacions d'origen SIF intactes; import, pagament, AEAT, PDF/QR i autorització individual intactes; link WEB modificat només si s'aplica una operació admesa; terminal SIF/auditoria, rebut WEB i correlació persistents quan l'operació és completada. Cap accés fiscal individual es dedueix de `VISIBLE_ALUMNE`, `FACTURA_RELACIONADA` o el grup.

## 3. Contractes tècnics verificats al codi

| Entrada o capa | Contracte / sortida | Implementació |
|---|---|---|
| Vista d'operador | GET; sessió/ACL/flag UI, render segura amb textContent, persistència del reintent en sessionStorage scoped per actor i destí | [pantalla](../../../intranet/facturacio-relacions.php), [JS](../../../intranet/js/facturacio-relacions.js), [ACL](../../../intranet/SifFactRelationAccess.php) |
| Proxy | POST JSON ≤16 KiB; Same Origin, CSRF i actor autenticat; transport signat, sense exposar secrets | [proxy](../../../intranet/ajax/sif/sifFactRelations.php) |
| API privada SIF | POST JSON ≤16 KiB; autenticació HMAC/anti-replay, `SIF_UC044_ENABLED`, rols READ/WRITE, BD WEB dedicada; `view/preview/confirm/history` | [endpoint](../../../sif/public/api/fact-relations/manage.php), [service](../../../sif/src/Service/FactRelationMaintenanceService.php) |
| Intenció de confirmació | `uuid_factura, link_id, operation, target_group?`, `confirmed:true`, `reason, expected_fingerprint, idempotency_key, correlation_id`; actor servidor | [service](../../../sif/src/Service/FactRelationMaintenanceService.php), [policy V2](../../../sif/src/Service/FactRelationMaintenancePolicy.php) |
| Resposta | `ok`, `snapshot/preview/history` o terminal amb `status, uuid_run, uuid_item, before, after`; errors `reason_code`, `retry_same_command`; HTTP 403/404/405/409/415/422/503 segons camí | [endpoint](../../../sif/public/api/fact-relations/manage.php), [store](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php) |
| Persistència i concurrència | SIF `fact_relation_maintenance_command`, `sif_audit_event`, `operational_event`; WEB `fact_rels`, `fact_relation_maintenance_event`; `FOR UPDATE`/`FOR SHARE`, postcondició, ordenació de locks, triggers WEB no UPDATE/DELETE | [store](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php), [DDL SIF](../../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql), [DDL WEB](../../../web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql) |

**Entorns:** `development: sif_dev/web_dev`, `preproduction: sif_pre/web_pre`, `production: factures/gestio` al codi actual. Aquesta parella PROD exigeix revisió de configuració quan es faci cutover de WEB cap a una BD `web`. **No es declara TEST independent compatible UC044**, perquè `assertPair()` no el defineix. Els flags i rols no s'activen per aquest annex. Les migracions són preparades/versionades, no verificades al hosting.

## 4. Avaluació dels quinze requisits funcionals

| # | Requisit | Cobertura abans d'aquest annex | Font comprovada |
|---:|---|---|---|
| 1 | Identitat i abast | COMPLET I ACTUALITZAT | README + 01 |
| 2 | Actors i sistemes | COMPLET I ACTUALITZAT | 01 + SifFactRelationAccess |
| 3 | Precondicions/postcondicions | PARCIAL (disperses) | 01 + API |
| 4 | Flux principal | COMPLET I ACTUALITZAT | 01 |
| 5 | Fluxos alternatius | COMPLET I ACTUALITZAT | 01 + 09 |
| 6 | Errors i excepcions | COMPLET I ACTUALITZAT | 01 + policy/store |
| 7 | Regles de negoci | COMPLET I ACTUALITZAT | 01 + policy |
| 8 | Entrada/sortida | PARCIAL (sense taula unificada vigent) | 01 + endpoint/service |
| 9 | Estats/transicions | PARCIAL (sense UML canònic actualitzat) | store + DDL |
| 10 | Dependències UC | COMPLET I ACTUALITZAT | README + 11 |
| 11 | Criteris d'acceptació | PARCIAL (dispersos i sense sign-off d'entorn) | 01/11 + proves |
| 12 | Casos límit | COMPLET I ACTUALITZAT | 09 + proves |
| 13 | Matriu de proves | PARCIAL (evidència repartida en runners/logs) | 11 + tests |
| 14 | Estat de desenvolupament/validació | DESACTUALITZAT (README remet a PR; històric premerge) | README, 11, #1329 |
| 15 | Referències a codi real | COMPLET I ACTUALITZAT | 01 + 11 |

## 5. Matriu de traçabilitat de requisits, codi i prova

| ID | Requisit → document | UML | Codi | Prova/evidència | Estat |
|---|---|---|---|---|---|
| UC044-R01 | Consulta d'origen → 01 §Accions | 01 seqüència | FactRelationMaintenanceStore::snapshot | run-uc044-fact-rels-no-db.php | Codi main; prova local documentada |
| R02 | ACL i rol + CSRF/HMAC → 01 §Pàgina | 01 activitat | SifFactRelationAccess, proxy i API | intranet/tests/uc044-access.php, run-uc044-entry-gates-no-db.php | Codi main; hosting pendent |
| R03 | Quarantena MARK_REVIEW → 01 §Accions | 13 estats | FactRelationMaintenancePolicy | run-uc044-maintenance-no-db.php | Codi main; prova local documentada |
| R04 | VERIFY_LINK amb evidència SIF/WEB → 01 §Accions | 01 activitat | FactRelationMaintenancePolicy, WebSifInvoiceBridgePlanner | run-uc044-policy-smoke-no-db.php | Codi main; prova local documentada |
| R05 | REPAIR_GROUP sense tocar SIF fiscal → 01 §Accions | 01 seqüència + 13 ER | Policy + PdoFactRelationMaintenanceStore | run-uc044-mysql.php | Codi main; prova local documentada |
| R06 | Protecció de rectificativa i línies → 01, 03 | 01 activitat | Policy::plan; InvoiceReadRepository::findResolvedRelations | run-uc044-maintenance-no-db.php | Codi main; prova local documentada |
| R07 | Grup mixt NULL/conegut → issue #1293, 09 | 13 casos d'ús | WebSifInvoiceBridgePlanner | WebSifInvoiceBridgePlannerTest, run-uc044-mysql.php | Corregit a main; tests versionats |
| R08 | Idempotència i recuperació de rebut WEB → 01 §Persistència | 01 seqüència + 13 estats | PdoFactRelationMaintenanceStore::prepare/execute | run-uc044-mysql.php, run-uc044-maintenance-no-db.php | Codi main; prova local documentada |
| R09 | Historial i audit immutable → 01 §Persistència | 13 ER | PdoFactRelationMaintenanceStore; migracions UC044 | run-uc044-mysql.php | Codi main; DDL hosting pendent |
| R10 | No mutació fiscal/monetària, ni accés individual → 01 + contracte compartit | 13 casos d'ús | Policy + Store, GRANT per columna | run-uc044-mysql.php, run-uc044-fact-rels-no-db.php | Codi main; comprovar GRANT real |
| R11 | No-GO sense QA d'entorn → 11 | N/A | flags + assertPair | evidències de #1329 | PENDENT: PRE/hosting, desplegament |
| R12 | Diferenciar SIF normatiu i mapping documental → §6 i [16](16-vinculacio-sif-legal-versio-2026-10-29.md) | 13 ER | no INSERT/UPDATE a fiscal_queue, factura_registres | regressions i inspecció estàtica | VINCULACIÓ DOCUMENTAL PREPARADA; versió/signatura SIF globals PENDENTS |

Les evidències de 26/10/2026 inclouen **138 PASS focals + 12 del carregador**, però la comparació global de #1329 és **3.053 PASS/383 FAIL en candidata vs 3.050 PASS/383 FAIL en main instrumentat**, sense fallades noves; **no és una suite global verda**. Vegeu [comparació i logs](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/comparison.json), [logs natius](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/native.log) i [acta](11-autoritzacio-fusio-main-2026-10-26.md). No s'ha reexecutat aquí PHP/MySQL ni desplegat res.

## 6. Requisits SIF / VERI*FACTU: distinció legal i d'enginyeria

**Classificació de la UC: impacte fiscal indirecte (manteniment d'un índex documental WEB referit a factures SIF).** No és emissió, anul·lació, rectificació, cobrament, remissió AEAT, generació de registre fiscal, PDF o QR. Per tant els fluxos específics d'aquests processos són **NO APLICABLES com a funció pròpia d'UC044**, i són dependències del SIF global.

| Font/obligació | Aplicació UC044 | Evidència i límit |
|---|---|---|
| RD 1007/2023 art. 8 (integritat, inalterabilitat, traçabilitat), arts. 9–12 (registres fiscals) | Indirecta: preservar la frontera fiscal | Store només UPDATE de dues columnes WEB; intents i auditories independents; prohibició de mutar SIF fiscal. Provar privilegis reals abans d'activar |
| RD 1007/2023 art. 13 (declaració responsable per versió del SIF) | Responsabilitat del producte SIF global, **no una declaració per UC** | Enllaç formal a la versió/declaració responsable global: **PENDENT DE VERIFICAR**; aquest annex no substitueix la declaració |
| Orden HAC/1177/2024 (especificacions SIF i modalitat aplicable) | Indirecta, no altera XML/hashes ni remissió | UC044 no té transport AEAT ni calcula registres; evidència per absència de mutacions en el codi inspeccionat |
| AEAT: registre d'esdeveniments de SIF no VERI*FACTU | Obligació del sistema segons modalitat, **no equivalent** al log intern UC044 | `sif_audit_event` i `operational_event` són traçabilitat interna: no afirmar automàticament que equivalen al registre reglamentari |
| Política documental i fiscal del projecte | Interna, no exigència de dossier per UC per la llei | Dossier UC, Mermaid, tests, hash de commit, PR i matrius: instruments d'enginyeria i auditoria |

**Fonts oficials contrastades el 29/10/2026:** [RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Orden HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [AEAT: modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html), [AEAT: registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html). La vigència temporal general del Reglament no és una autorització operativa d'aquesta UC.

## 7. Incoherències, dependències i riscos concrets

1. **README i document 11 premerge:** parlen de fusió autoritzada i deriven a PR; GitHub certifica que #1329 és merged. **Resolució documental preparada:** README i notes de vigència als dossiers 00/01 incorporades a aquesta PR; es preserven els textos històrics i el commit real. El document 11 segueix com a prova prèvia de fusió, no s'ha reescrit.
2. **Fitxa i UML a `documentacio-pendent-validacio/`:** diuen que `InvoiceRepository::insertRelations()` mai omple `ID_FACTURA_LINIA`, que el mantenidor encara no existeix i que un alumne intervé en la UC. Són històrics i NO canònics; el codi ha evolucionat i l'operador UC044 és intern.
3. **UML existent 01:** 3 diagrames (activitat, seqüència, components/classes) útils, però el text contextual encara els atribueix a PR #930 «no main»; s'han de llegir amb la integració #1329. Completar casos d'ús, estat i ER amb [annex 13](13-uml-complementari-main-2026-10-29.md).
4. **Parella PROD:** `assertPair()` fixa `factures/gestio` mentre el runbook general preveu futur cutover `gestio→web`; aquesta UC requerirà revisió de codi/configuració abans del canvi. No alterar-ho en aquesta PR documental.
5. **DDL i GRANT al hosting:** migracions versionades, triggers i comptes restringits acreditats només en proves locals; no consta una verificació independent de l'host destinatari.
6. **Suite global:** 383 FAIL en tots dos arbres de la comparació; no confondre «sense regressió nova» amb acceptació global. CI Actions tampoc és un PASS acreditat.
7. **Dependències fora d'UC044:** writer/outbox de #838, UC047 de #946, conciliació UC053/082 i #997 obert, classificació fiscal UC074, consulta/document UC007/080, origen/rectificatives i històric UC011. No donar per implementades aquí les funcions d'aquests fronts.
8. **AEAT/declaració responsable:** existeix [esborrany global històric 1.0.0](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md), explícitament NO SIGNABLE. La dependència i la separació legal/tècnica s'han detallat a [16 — vinculació SIF global](16-vinculacio-sif-legal-versio-2026-10-29.md); continuen sense verificació la versió instal·lada, la declaració subscrita i la seva disponibilitat en el SIF.

## 8. Matriu d'acceptació i feina encara pendent

| ID | Prova necessària | Evidència existent | Validació encara exigida |
|---|---|---|---|
| T01 | Consulta UUID, relacions, línies i origen real | run-uc044-fact-rels-no-db.php i 01 | HTTP al hosting |
| T02 | ACL denegada, CSRF, HMAC i rol de confirmació | intranet/tests/uc044-access.php i 138 focals | sessions/credencials reals per entorn |
| T03 | MARK_REVIEW / VERIFY_LINK / REPAIR_GROUP | run-uc044-maintenance-no-db.php | dades de prova desplegades en PRE controlat |
| T04 | Origen mixt NULL/conegut i els dos ordres | #1293, tests de planner i MySQL | regressió amb worker/outbox al hosting |
| T05 | Duplicat clau, payload canviat i resposta perduda | run-uc044-mysql.php, #1329 | interrupció física, recuperació E2E |
| T06 | Concurrència, FOR SHARE i ordre de locks | run-uc044-mysql.php, #1329 | grants i bloquejos al MySQL destí |
| T07 | Historial immutable/triggers/GRANT mínim | DDL + run-uc044-mysql.php | DBA comprova triggers i privilegis efectius |
| T08 | No tocar factura, registre fiscal, AEAT, diners, PDF | Policy/Store i assertions MySQL | conciliació independent abans/després |
| T09 | Compatibilitat amb WEB/SIF i switch d'entorns | assertPair + ENVIRONMENTS | confirmar hosting, futura BD web PROD |
| T10 | Validació funcional i operativa conjunta | **No acreditada** | aprovació independent, desplegament/flags OFF fins llavors |

### Criteri documental de tancament

**Abans d'aquest annex, al tall de main:** en les 15 caselles funcionals de §4 hi ha **9 COMPLET I ACTUALITZAT**, **5 PARCIAL** i **1 DESACTUALITZAT**, és a dir **9/15 = 60% de cobertura completa estricta** (parcials no comptats). No és un percentatge de codi ni de compliment legal.

**Després d'aquest annex i l'UML complementari:** el contingut per a les 15 caselles queda redactat i vinculat **en una branca documental**; no és integrat a main ni acredita les proves pendents. Cal revisar i fusionar la PR documental i verificar que els enllaços funcionen. La vinculació formal al dossier general de versió/declaració responsable SIF i la validació d'entorn continuen com a pendents de projecte, no com a funció fiscal implementada per UC044.

## 9. Annexos de consolidació de la mateixa PR documental

- [13 — UML canònic complementari](13-uml-complementari-main-2026-10-29.md): casos d'ús, estat del comandament i del vincle, ER lògic; la seqüència, activitat i classes del dossier 01 són reutilitzades, no duplicades.
- [14 — contracte API i seguretat](14-contracte-api-seguretat-2026-10-29.md): quatre accions, paràmetres, sortides, errors, rols/CSRF/HMAC, idempotència i recuperació.
- [15 — matriu de proves i release](15-matriu-proves-release-i-recovery-2026-10-29.md): vint-i-dos escenaris, fonts dels PASS locals i comprovacions pendents a l'entorn, sense executar cap migració o test nou.
- [16 — vinculació de compliment SIF global](16-vinculacio-sif-legal-versio-2026-10-29.md): declaració responsable del sistema per versió, font històrica identificada i límits normatius per modalitat.
- [17 — guia d'operador, recuperació i incidències](17-guia-operador-i-incidencies-2026-10-29.md): ús per rol, decisió entre MARK_REVIEW/VERIFY_LINK/REPAIR_GROUP, resultat històric i escalat segur. **No es considera manual de funció desplegada.**
- [18 — validació sintàctica Mermaid](18-validacio-sintactica-mermaid-2026-11-02.md): 7/7 PASS de parser local amb les fonts exactes de 01/13, reproducció i correcció del defecte de seqüència, SHA-256 de blocs; **render visual pendent**.

La creació d'aquests annexos prepara la **completitud descriptiva**, no modifica el còmput històric d'evidències preexistent, no acredita verificació de hosting, i no classifica la UC com a DOCUMENTACIÓ COMPLETA A MAIN fins al merge de #1412 i la comprovació posterior dels enllaços.

## 10. Control de qualitat documental addicional (29/10/2026)

**Univers comprovat i revisat el 02/11/2026:** README UC044 i annexos 12–17 a la branca documental, fixats contra el codi de `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Les notes additades als dossiers 00/01 preserven l'històric, però el recompte següent **no** és un lint exhaustiu de tots els enllaços antics de 00–11 ni de tot el repositori.

| Control | Mètode i resultat | Límit |
|---|---|---|
| Enllaços Markdown interns | **52/52 rutes relatives úniques existents** (50 verificades anteriorment i 2 noves del manifest contrastades amb els seus blobs GitHub) a la branca, seguint els enllaços relatius de README i annexos 12–17 | No comprova anchors Markdown, contingut semàntic de cada destí, URLs externes ni permisos d'operadors |
| Taules Markdown i codi delimitat | **302 files de taula revisades en 9 fitxers Markdown** (README, 00, 01 i 12–17): **0 files amb nombre de separadors inconsistent**, després de corregir els dos camps d'API i un separador literal en aquest mateix informe. Els 28 delimitadors de codi són equilibrats | Validació estructural estàtica, no previsualització gràfica de GitHub |
| Preflight SQL de lectura | **4 blocs SQL** (SIF estructural/estats, WEB estructural/rebuts) amb **14 instruccions**, totes `SELECT` o `SHOW GRANTS`; sintaxi Markdown validada i cap instrucció de mutació identificada | **NO EXECUTAT** sobre MySQL, esquema ni hosting; les consultes sobre taules de manteniment requereixen que el DDL ja existeixi i un compte de lectura autoritzat |
| UML Mermaid i prova sintàctica | **7/7 fonts amb parseig PASS local a Mermaid 11.12.2**, després de corregir un punt i coma no vàlid al diagrama de seqüència d'01; font i hashes de cada bloc a [18 — acta](18-validacio-sintactica-mermaid-2026-11-02.md) | **Render SVG, layout i visualització GitHub NO VERIFICATS**; DOM de prova simulat, no equiparar parser a navegador o a validació funcional |
| UML d'estats WEB vs writer real | **Contradicció material localitzada i corregida a [13](13-uml-complementari-main-2026-10-29.md):** el writer de #838 fa alta nova directament `VERIFIED`, actualitza `PENDING → VERIFIED` i rebutja `REVIEW_REQUIRED`; el model anterior dibuixava `PENDING` com a entrada universal | Contrastos amb `WebInvoiceRelationWriter.php`, `WebInvoiceRelationWriterNoDbTest.php` i política UC044; no render ni tests nous executats |
| Contracte de resposta i errors | Inspecció de l'endpoint `manage.php` i el proxy; corregit l'apartat 14 perquè `RuntimeException` (405/415) retorna motiu públic genèric `UC044_UNAVAILABLE`, encara que conservi HTTP; el proxy pot anonimitzar-lo més | Contract test específic **T22 PENDENT**; no atribuir-li PASS |
| Link incomplet | Inspecció de `FactRelationMaintenancePolicy::link()`: exigeix grup positiu; `MARK_REVIEW` també rebutja un link amb grup NULL | Regressió negativa explícita **T21 PENDENT**; no presentar quarantena com a universal |
| Diferència legal i interna | BOE RD 1007/2023 arts. 8/13 i Orden HAC/1177/2024 art. 15; FAQ AEAT de registre d'esdeveniments segons modalitat | Cap prova de versió productiva/signatura global o canvi de modalitat |
| Perímetre de PR | Només Markdown sota `documentacio/04-casos-us/UC-044/`; no tocar `php/js/sql` ni `main` | Revalidar el diff si avança la branca abans de fusionar |

**Fonts externes comprovades:** enllaços al BOE (RD 1007/2023, Orden HAC/1177/2024) i tres pàgines oficials de l'AEAT accessibles per lectura; aquesta comprovació no substitueix l'auditoria normativa completa de la versió del SIF.

**Resultat (tall de comprovació 02/11):** el contracte funcional i els annexos preparats no mostren contradiccions materials sense registrar **dins el perímetre estàtic revisat**, però les dues regressions T21/T22, el render UML, la signatura/versió SIF i totes les comprovacions d'entorn encara necessiten evidència independent. **No promocionar a «documentació completa a main» abans de fusionar i verificar la PR.**

**Precisions d'origen normatiu:** [RD 1007/2023, art. 13](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Orden HAC/1177/2024, art. 15.1–4](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) i [FAQ AEAT — registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html), consultats el 29/10/2026. La declaració és per versió del SIF, i l'Orden 15.4 conté una regla específica de components de productors diferents; això no equival a crear-ne una per cada UC interna.

## 11. Reauditoria incremental davant el nou main — 02/11/2026

**Nou SHA de referència:** [`main@dd9fb575890413e0dae155faa0a2c60c76aef890`](https://github.com/orgmeriemprismacat-del/verifactu/commit/dd9fb575890413e0dae155faa0a2c60c76aef890). **Tall original mantingut:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. La branca de la PR documental #1412 tenia **30 commits per davant / 158 per darrere** en iniciar aquest contrast. GitHub informava que era fusionable, però això **no** equival a haver incorporat el nou main ni a una revisió formal dels 158 commits.

### Revisió per hash de blob a GitHub (no simple comparació de textos)

| Àmbit | Fitxers exactes comparats a ambdós commits | Resultat |
|---|---|---|
| Política i coordinador | `sif/src/Service/FactRelationMaintenancePolicy.php`, `sif/src/Service/FactRelationMaintenanceService.php` | **IDÈNTICS** |
| Repositori, concurrència i recuperació | `sif/src/Repository/PdoFactRelationMaintenanceStore.php` | **IDÈNTIC** |
| Planner i writer compartits | `sif/src/Service/WebSifInvoiceBridgePlanner.php`, `sif/src/Service/WebInvoiceRelationWriter.php` | **IDÈNTICS** |
| API i pantalla | `sif/public/api/fact-relations/manage.php`, `intranet/SifFactRelationAccess.php`, `intranet/ajax/sif/sifFactRelations.php`, `intranet/js/facturacio-relacions.js` | **IDÈNTICS** |
| DDL i prova nativa | `sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql`, `web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql`, `sif/tests/run-uc044-mysql.php` | **IDÈNTICS** |
| Dossier històric i governança estructural | `documentacio/04-casos-us/UC-044/README.md`, dossiers `00` i `01`, `AGENTS.md` i `documentacio/README.md` | **IDÈNTICS** a main entre ambdós talls |
| Entorns compartits | `sif/config/ENVIRONMENTS.md` | **MODIFICAT**: nova precisió de domini/prefix Intranet DEV/PRE |

**Conclusió exacta:** els **12 fitxers executables/SQL/tests llistats** no han canviat en bytes entre ambdós talls; no s'afirma que s'hagin inspeccionat totes les altres dependències o els 158 commits. Els annexos 12–17 i les addendes dels dossiers 00/01 continuen sent **només de la branca documental**.

### Manifest de blobs GitHub del tall auditat (font immutable)

Els hashes següents són **Git blob SHA-1** (identificadors de fitxer GitHub, **no** SHA-256 de contingut ni firma de compliment). Comprovats amb el ref immutable `dd9fb575890413e0dae155faa0a2c60c76aef890`, coincidents amb el tall original `6a92f061ab17`; serveixen per detectar canvis materials abans d'una futura revisió documental.

| Fitxer a main | Git blob SHA |
|---|---|
| [`sif/src/Service/FactRelationMaintenancePolicy.php`](../../../sif/src/Service/FactRelationMaintenancePolicy.php) | `8c763127fbf2c5c4d0329ed660aa1adf1e6fe00a` |
| [`sif/src/Service/FactRelationMaintenanceService.php`](../../../sif/src/Service/FactRelationMaintenanceService.php) | `6168e3c5e17093463986317b806c31dc63e7ae74` |
| [`sif/src/Repository/PdoFactRelationMaintenanceStore.php`](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php) | `b01eea0c2c8cdc5f7108023f48f13cbd04c4eda6` |
| [`sif/src/Service/WebSifInvoiceBridgePlanner.php`](../../../sif/src/Service/WebSifInvoiceBridgePlanner.php) | `f60a7fa78344d6527075dab07c352c47f3ec4174` |
| [`sif/src/Service/WebInvoiceRelationWriter.php`](../../../sif/src/Service/WebInvoiceRelationWriter.php) | `a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf` |
| [`sif/public/api/fact-relations/manage.php`](../../../sif/public/api/fact-relations/manage.php) | `b39469ec66a16f84e984e19949c370671dc96de2` |
| [`intranet/SifFactRelationAccess.php`](../../../intranet/SifFactRelationAccess.php) | `3f38fc4a0c25f531ef68694b7d32d1dba3471588` |
| [`intranet/ajax/sif/sifFactRelations.php`](../../../intranet/ajax/sif/sifFactRelations.php) | `3272cb028e10220209a251c4a30a4271cb12f4ea` |
| [`intranet/js/facturacio-relacions.js`](../../../intranet/js/facturacio-relacions.js) | `eaa0038683c644af75d0b0156d31d7ed49615b10` |
| [`sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql`](../../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql) | `ae77ba8453faba5ae76089ae0974c6dfd521d254` |
| [`web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql`](../../../web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql) | `84a29c2bff71de96c26fb13acc94fa1fdbfaeb8f` |
| [`sif/tests/run-uc044-mysql.php`](../../../sif/tests/run-uc044-mysql.php) | `5533d77757cb32698ae99657ef6a6ec090f67957` |

El manifest fixa la **procedència del codi comparat**. No diu res per si mateix de l'estat de desplegament, l'aplicació de SQL, les dades reals, els permisos ni la signatura de la declaració responsable.

### Nova decisió transversal d'entorns

La decisió **[DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md)**, integrada al registre d'entorns general, fixa dues **instal·lacions diferents al mateix host**, no un únic entorn:

| Instància real | URL base | BD Intranet | Destí PAY/SIF |
|---|---|---|---|
| DEV | `https://intranet-pre.prisma.cat/intranet-dev/` | `intra_dev` | `https://pay-dev.prisma.cat` / `sif_dev` |
| PRE | `https://intranet-pre.prisma.cat/intranet-pre/` | `intra_pre` | `https://pay-pre.prisma.cat` / `sif_pre` |
| PROD | `https://intranet.prisma.cat/` | `intranet_prisma` | `https://pay.prisma.cat` / `factures` |

**Aplicació a UC044 (sense codi nou):** la pàgina `facturacio-relacions.php` fa servir ruta JS relativa `js/facturacio-relacions.js` i el navegador crida el proxy relatiu `ajax/sif/sifFactRelations.php`, però s'ha de **comprovar a cada instal·lació** que el servidor, les redireccions, sessions, cookies, CSRF, rols i `SIF_UC044_API_URL` no traspassin l'àmbit DEV/PRE. El hash `sessionStorage` s'aïlla per actor, entorn i destí PAY segons el codi; això **no certifica** l'aïllament de cookies/sessió quan el domini HTTPS és compartit. No existeix `intranet-dev.prisma.cat`. `IncidentIntranetUrl` i el seu retorn de UC008/010 **no** substitueixen ni proven automàticament la configuració d'UC044.

**Proves noves proposades, no executades:** [T23–T24 al dossier de QA](15-matriu-proves-release-i-recovery-2026-10-29.md): prefix/host efectiu i no contaminació de sessions, tokens, rols o URL SIF entre `/intranet-dev/` i `/intranet-pre/`.

### Estat i decisió de tancament després d'aquesta reauditoria

- **IMPLEMENTAT A MAIN:** es manté la conclusió per al nucli UC044 contrastat, sense reatribuir proves locals de 26/10 a la release de 02/11.
- **DOCUMENTACIÓ EN PR #1412:** preparada i actualitzada per la nova topologia, encara no integrada.
- **RECONCILIACIÓ AMB MAIN REALITZADA:** el commit documental de conciliació [`85c43381cd8e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/85c43381cd8ee0a78fee8df1be488b0d43df197c) incorpora com a segon pare el `main@dd9fb575` i preserva les nou rutes Markdown pròpies. Reconsulta GitHub: PR #1412 **35 ahead / 0 behind**, únicament 9 fitxers de `documentacio/04-casos-us/UC-044/`, sense canvi funcional ni merge a main. **PENDENT:** revisió i autorització final per integrar la PR a main.
- **NO VERIFICABLE:** hosting efectiu, DDL/GRANT/triggers, navegador/sessions DEV-PRE, prova de recuperació entre hosts, CI del commit nou i declaració global signada. Els PASS de 26/10 segueixen referits exclusivament als seus fixtures, binaris i SHA.
