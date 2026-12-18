# UC-023 — Auditoria documental, UML, fiscal i traçabilitat

**Tall de lectura:** 29/10/2026. **main:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Criteri:** únicament el contingut efectivament llegit de main i metadades reals de PR; cap prova nativa ni MySQL executats durant aquesta auditoria. **Estat:** DOCUMENTACIÓ PARCIAL / codi de recorregut manual preparat però inacessible per 503. Aquest informe és una fotografia; no altera la implementació ni autoritza cap cutover.

## 1. Fonts i convencions contrastades

- `AGENTS.md`: consultat, prohibeix inferir merge, desplegament o compliment d'una PR; decisions a `00-control/`, arquitectura a `documentacio/`, codi als canals.
- `README.md`, `documentacio/README.md`, `documentacio/00-governanca-documental/02-compliment-fiscal.md`, `sif/config/ENVIRONMENTS.md`: consultats.
- `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md` i `DECISIONS-FRACCIONAMENT-2026-10-11.md`: font aprovada, compatible amb emissió per descobert i factura existent.
- 28 documents datats llegits/inventariats dins `documentacio/04-casos-us/UC-023/` a main, **sense README ni PlantUML dins la carpeta** al SHA auditat; la fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md` i UML històrics del 03/10 **no són especificació autoritativa de l'actual primer F1**.
- Migracions `sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql`, `2026_10_23_000002_uc023_human_bank_review.sql` i `2026_10_24_000001_uc023_fiscal_approval.sql`: llegides. `CREATE TABLE IF NOT EXISTS` per a `manual_first_fraction_attested_receipt`, `manual_bank_human_review`, `uc023_fiscal_approval`; índexs/constraints declarats, però no verificats a BD real.
- `sif/public/api/payments/installment.php`, `uc023-frozen-scope.php`, `uc023-fiscal-approval.php`, `uc023-first-manual-settlement.php`; Intranet `alumnes-pagaments.php`, `uc023HumanBankReview.php`, `uc023FiscalApproval.php`, `uc023FirstManualSettlement.php`; serveis SIF d'emissió/assignació/projecció: contrast de codi font, sense execució.

**PR contrastades per estat real:**

| PR | Resultat al 29/10 | Lectura |
| --- | --- | --- |
| [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929), [#1228](https://github.com/orgmeriemprismacat-del/verifactu/pull/1228), [#1235](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235), [#1238](https://github.com/orgmeriemprismacat-del/verifactu/pull/1238) | obertes/DRAFT, no fusionades | Fonts d'origen; **mai** comptar PR sencera com integrada. Algunes rutes apareixen a main per integracions selectives |
| [#1255](https://github.com/orgmeriemprismacat-del/verifactu/pull/1255), [#1258](https://github.com/orgmeriemprismacat-del/verifactu/pull/1258), [#1264](https://github.com/orgmeriemprismacat-del/verifactu/pull/1264), [#1269](https://github.com/orgmeriemprismacat-del/verifactu/pull/1269), [#1272](https://github.com/orgmeriemprismacat-del/verifactu/pull/1272)–[#1276](https://github.com/orgmeriemprismacat-del/verifactu/pull/1276), [#1278](https://github.com/orgmeriemprismacat-del/verifactu/pull/1278), [#1279](https://github.com/orgmeriemprismacat-del/verifactu/pull/1279), [#1282](https://github.com/orgmeriemprismacat-del/verifactu/pull/1282), [#1284](https://github.com/orgmeriemprismacat-del/verifactu/pull/1284), [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) | **merged=true** | Integracions selectives; contrastar cada ruta al SHA de main. No impliquen proves E2E ni activar flags |
| [#1285](https://github.com/orgmeriemprismacat-del/verifactu/pull/1285) | oberta/DRAFT | Set PlantUML i render script **només en PR**, sense prova de render natiu |
| [#1234](https://github.com/orgmeriemprismacat-del/verifactu/pull/1234), [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218) | obertes/DRAFT | Context i feina paral·lela: no substituir rutes main per la branca sencera |
| [#622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622) | closed, **merged=false** | Històric superat per #655; no usar-lo com a evidència d'integració |

## 2. Inventari documental: estats abans d'aquesta PR

| Àrea | Element | Estat | Fitxer/evidència | Acció necessària |
| --- | --- | --- | --- | --- |
| Governança | DEC-FRAC i separació de cobrament/factura | COMPLET I ACTUALITZAT | `00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md` | Enllaçar des d'índex UC |
| Funcional | Fitxa UC-023 exhaustiva i vigent | DESACTUALITZAT | `documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md` | Deixar històric; índex funcional contrastat a nova ruta `README.md` |
| Funcional | Fluxos BBVA/Caixa, primera F1, existent, alternatives | PARCIAL | `2026-10-24-dispatch-primer-f1-manual-atomic.md`, `2026-10-24-shared-installment-postcommit-integrated.md` | Consolidar rutes, pre/post, decisions i casos límit |
| Arquitectura | Emissor, preflight i límit transaccional | PARCIAL | `2026-10-24-barrera-aprovacio-fiscal-persistida.md`, `2026-10-24-pipeline-postcommit-uc047-058.md` | Vincular codis i estats reals, no confondre doc anterior amb estat actual |
| Integració | Contractes HMAC/ACL/CSRF, HTTP i ACK tipats | PARCIAL | `uc023*php`, `2026-10-24-terminal-ack-contract.md` | Contracte consolidat de respostes/estats/error i paràmetres |
| Persistència | Taules i guards SQL | PARCIAL | 3 migracions UC-023, `payment_transaction`, `payment_allocation`, `fact_rels` | ER propi/compartit navegable, comprovació migracions aplicades, grants |
| Fiscal/SIF | Rastre requisit→fitxer→prova de F1/registre/QR/cua | PARCIAL | DEC-FRAC, dossiers d'emissor, documentació general de SIF | Matriu de normativa i de versions sense inventar verificació AEAT |
| UML | Casos, components, seqüències, activitats, estats i classes | NOMÉS EN PR | #1285: `documentacio/04-casos-us/UC-023/uml/01-07*.puml` | Rebasar/revisar amb main, render local i integrar PR específica |
| UML | ER / desplegament | PARCIAL | model SIF i `sif/config/ENVIRONMENTS.md` compartits | Enllaç selectiu; ER UC-023 si no hi ha diagrama compartit suficient |
| Validació | Runners UC-023 PHP/Node | PARCIAL | `sif/tests/run-uc023-*.php`, `intranet/tests/uc023-*.php/.cjs` | Fixar runner+SHA, executar realment i conservar logs |
| Evidències | MySQL8/HTTP/dues sessions/FTP/AEAT/SMTP | NO VERIFICABLE | [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) | Actes de validació quan s'executin; no marcar PASS |
| Operació | Flux de fallada/recuperació | PARCIAL | `sif/scripts/recover-uc023-web-family.php`, dossiers UC047/058 | Runbook basat en resultats observats i identitats originals |
| Estat del sistema | Declaració responsable global | PARCIAL | `documentacio/00-governanca-documental/02-compliment-fiscal.md` → esborrany històric | Validar **la versió global del SIF**, no declaració específica UC-023 |

## 3. Matriu de traçabilitat — requisit → document → UML → codi → prova → estat

| Requisit / criteri d'acceptació | Document | UML | Codi a main | Prova executable / evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| F1 anterior vàlida → registrar CHARGE sense nova F1 | `2026-10-24-shared-installment-postcommit-integrated.md` | seqüència 04 de #1285 | `ManualInstallmentPaymentService.php`, `payments/installment.php` | `run-uc023-installment-fiscal-contract-pure.php` | PARCIAL: sense prova E2E |
| Primera F1 descoberta → F1+CHARGE atòmics | `2026-10-24-dispatch-primer-f1-manual-atomic.md` | seqüència 03 de #1285 | `Uc023FirstManualSettlementDispatcher.php`, `ManualFirstFractionAtomicHandoff.php`, `ManualFirstFractionCanonicalIssuer.php` | `run-uc023-first-manual-atomic-handoff-no-db.php`, `run-uc023-first-manual-settlement-dispatch-pure.php` | PARCIAL: 503 i cap MySQL E2E |
| Sense cobrament inventat per revisió humana | `2026-10-24-handoff-revisio-bancaria-intranet.md` | activitats 05 de #1285 | `uc023HumanBankReview.php`, `ManualFirstFractionTrustedReceiptGate.php` | `uc023-human-bank-review-ack-pure.php` | PARCIAL: font externa i sessió no comprovades en entorn |
| Aprovació fiscal durable / integritat receptor | `2026-10-24-productor-aprovacio-fiscal-sif.md` | seqüència 03 de #1285 | `Uc023FiscalApprovalRecorder.php`, `Uc023FiscalApprovalProposal.php`, `uc023_fiscal_approval` | `run-uc023-durable-fiscal-approval-no-db.php` | PARCIAL: DDL no acreditat |
| Import, classificació i descomptes congelats | `2026-10-24-preflight-aprovacio-comercial-issuable.md` | components 02 de #1285 | `Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation` | `run-uc023-first-manual-settlement-dispatch-pure.php` | PARCIAL: productor fiscal dels snapshots pendent verificació |
| Identitat/duplicats/locks i referències externes | DEC-FRAC, `2026-10-12-atribucio-cobraments-compartits.md` | estats 06 de #1285 | `PaymentRepository.php`, `ManualInstallmentPaymentService.php`, guard SIF | `run-uc023-shared-ledger-directed.php` | PARCIAL: manca E2E/replay real |
| Error de COMMIT/ACK: mai CHARGE nou | `2026-10-24-handoff-terminal-intranet-f1.md` | estats 06 de #1285 | `ManualFirstFractionAtomicHandoff.php`, `uc023FirstManualSettlement.php` | `uc023-first-manual-settlement-session-pure.php` | PARCIAL: timeout real no comprovat |
| Postcommit WEB amb rebut original | `2026-10-24-pipeline-postcommit-uc047-058.md` | seqüència 03 de #1285 | `Uc023WebPaymentProjectionRuntime.php`, `Uc023FamilyPostcommitRecovery.php` | `run-uc023-family-postcommit-recovery-no-db.php` | PARCIAL: flags OFF i falta acceptació |
| UC058: notificació només si WEB i UC047 coherents | mateixa doc | seqüència 03 de #1285 | `Uc023PostcommitManualNoticeRuntime.php` | `run-uc023-postcommit-manual-notice-pure.php` | PARCIAL: cua no és SMTP |
| AEAT, alta/hash/QR/PDF per F1 nova | dossier emissor i SIF compartit | component 02 de #1285 | `ManualFirstFractionCanonicalIssuer.php` i serveis fiscals comuns | regressions fiscals compartides; no hi ha evidència E2E UC023 | PARCIAL: no acredita enviament AEAT |
| Routes HTTP activades i autoritzades | dossiers staged | activitat 05 de #1285 | `intranet/alumnes-pagaments.php`, endpoints `uc023*.php` | tests de release-fence | **NO-GO**: HTTP 503 incondicional |
| Casos PACK/GRUP/rebut mixt | DEC-FRAC i UC-006/015/016/088 | ús 01 de #1285 parcial | repositoris shared/fund allocation | #702 i proves lifecycle | PARCIAL: matriu E2E conjunta oberta |

**No s'hi atribueix cap PASS de PHP o MySQL executat en aquest tall.** Les files de codi estan constatades per lectura estàtica, no per comportament en un sistema desplegat.

## 4. Requisits funcionals, alternatives i casos límit (matriu de prova pendent)

| Cas | Resultat esperat | Validació que falta |
| --- | --- | --- |
| F1 existent, import parcial, referència única | un `UUID_PAYMENT`, assignació a mateixa F1, sense alta nova | MySQL8, HMAC, HTTP |
| Primera F1 amb transferència contrastada i snapshot E1 complet | una F1+CHARGE/assignacions/alta fiscal, tot o res | MySQL8 COMMIT/ROLLBACK, fiscal E1, PDF/QR/AEAT simulats |
| Primera F1, sense aprovació o audit event SIF | rebutjar abans de factura/cobrament | fixture DB real |
| Primera F1, fiscal timing/descomptes incomplets o receptor divergent | REVIEW, no completar amb dades de navegador | fixtures negatives |
| Comanda duplicada mateixa referència/identitat | reutilitzar o revisar moviment original, cap CHARGE nou | curses dues sessions |
| Reutilitzar referència amb import o destinació diferent | conflicte, no reatribuir | concurrència DB real |
| ACK remot perdut després de COMMIT SIF | resultat INCERT, reconciliar per UUID/referència original; no reexecutar | timeout/HTTP injectat |
| WEB caiguda després de COMMIT | projecte PENDING/REVIEW, pagament original intacte | recuperació supervisada |
| SMTP/outbox caigut | no anul·lar ni repetir F1/CHARGE | proveïdor simulat + CLI |
| TPV/Redsys | ruta de proveïdor signada, no impostar BBVA/Caixa humana | UC-025/003 conjuntes |
| PACK/GRUP/rebut compartit | un CHARGE, N assignacions coherents, fiscal per receptor | UC-006/015/016/088, #702 |
| Baixa/canvi/devolució posterior | respectar traça d'origen; rectificativa diferenciada del retorn monetari | UC-026/027/071/072 |
| Ambients DEV/TEST/PRE/PROD | secret/DB/receptors/flags estrictament aïllats | desplegament/hosting |

## 5. UML — necessitat i situació

| Diagrama | Necessari? | Main | PR #1285 | Observació |
| --- | --- | --- | --- | --- |
| Casos d'ús / actors | Sí | només historic dispers | `01-casos-us.puml` | Diferenciar Secretaria, banc i SIF |
| Components / classes | Sí (mínim un component) | historic | `02-components.puml`, `07-classes.puml` | Noms del dispatcher/emissor verificats; cal tornar a comparar amb main del 29/10 |
| Seqüència primera F1 atòmica | Sí | no actual consolidat | `03-sequencia-primera-f1.puml` | Dibuixa 503 actual i flux futur; no representar com executable |
| Seqüència fracció existent | Sí | historic | `04-sequencia-fraccio-existent.puml` | Evitar duplicar F1 |
| Activitat per pàgina i alternatives | Sí | historic 03/10 | `05-activitats-per-pagina.puml` | Incloure 409/503/ACK incert |
| Estats de recuperació | Sí | historic | `06-estats-recuperacio.puml` | Els estats són conceptuals, no un únic ENUM de BD |
| ER de taules afectades | Sí, però **pot ser compartit** | esquema/migracions sense ER dedicat verificat | no hi és | Crear/enllaçar un ER del SIF real contrastat a DDL |
| Desplegament | No cal específic | `sif/config/ENVIRONMENTS.md` compartit | no | Sense infraestructura peculiar nova respecte SIF |

**Cobertura UML integrada a main dels sis tipus propis enumerats (casos, components/classes, 2 seqüències, activitats i estats): 0/6 plenament actuals.** Hi ha **7 fonts en PR #1285**, però no són 7/7 integrades i no s'ha confirmat render/validador PlantUML. El futur ER pot reutilitzar un únic esquema compartit. No copiar PlantUML des de la PR oberta sense revalidar el seu propietari i resoldre conflictes.

## 6. Fiscalitat / SIF i distinció legal

**Impacte:** directe quan es crea la primera F1 (nou registre d'alta i obligacions del SIF), indirecte quan només s'assigna un cobrament a factura prèvia sense modificar-ne els registres fiscals. Un CHARGE per si mateix **no és** un registre d'alta/anul·lació VERI*FACTU. Una devolució posterior no és automàticament una rectificativa.

- **Obligació normativa de sistema i factures, quan aplicable:** integritat/inalterabilitat, traçabilitat i seqüència dels registres fiscals, alta/anul·lació segons supòsit, formats/dades, encadenament de huella, conservació/accessibilitat/exportació, QR i llegenda quan correspongui, comunicacions segons modalitat, identificació de versió i **declaració responsable global del SIF**. Fonts: [RD 1007/2023](https://www.boe.es/eli/es/rd/2023/12/05/1007), [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) i [recursos tècnics AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html). No afirmar compliment a partir de la presència de serveis PHP.
- **Modalitats diferenciades:** en VERI*FACTU la remissió i els seus terminis/condicions depenen de la modalitat; en sistemes de facturació **no verificables** hi ha obligacions addicionals de registre d'esdeveniments i signatura que no s'han d'aplicar indiscriminadament al mode VERI*FACTU. La FAQ AEAT distingeix explícitament el registre d'esdeveniments del SIF no verificable: [FAQ](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html).
- **Controls interns d'enginyeria (no necessàriament obligació legal singular):** journals de sessió, `UUID_REVIEW`, HMAC entre canals, opt-in OFF, SELECT-only previews, check d'ACK tipat, `retry_payment=false`, matriu de proves i diagramació PlantUML; són mesures de robustesa/seguretat del projecte, no documents legals separats per UC.
- **Evidència de compliment pendent:** font i vigència del criteri fiscal E1 anticipament/post-servei, exempció art. 20.Uno.9 si aplicable al curs concret, fidelitat d'alta/hash/cadena/PDF/QR, estat de l'enviament AEAT, versió de SIF/decl. responsable i configuració TEST/PRE/PROD. La documentació global del SIF consta com a esborrany/pendent a `documentacio/00-governanca-documental/02-compliment-fiscal.md`. **No** demanar declaració responsable per UC.
- **Conservació i errors:** el registre fiscal acceptat no es reescriu per una fallada de projecció WEB, correu o banc; cal observar les relacions entre factura, cobrament, `payment_allocation`, fiscal chain/queue, PDF i rectificatives, i reconciliar-les amb proves.

## 7. Incoherències i riscos documentals identificats

1. La fitxa històrica de 03/10 descriu un flux GET llegat i un estat `IMPLEMENTAT_BRANCA`; el codi actual de `intranet/alumnes-pagaments.php` i nous endpoints retorna 503. **No** presentar l'UML ACTUAL/FINAL històric com a recorregut accessible.
2. `2026-10-24-barrera-aprovacio-fiscal-persistida.md` diu que falta productor fiscal; el dossier `2026-10-24-productor-aprovacio-fiscal-sif.md` descriu l'implementació del productor i el codi `Uc023FiscalApprovalRecorder.php` ja és a main. El primer document és un **tall anterior**, no una mancança de codi actual. Segueixen faltant proves i activació.
3. `2026-10-24-composicio-pantalla-intranet-staged.md` diu que manca connexió al registre bancari; `2026-10-24-handoff-revisio-bancaria-intranet.md` i `2026-10-24-handoff-terminal-intranet-f1.md` documenten el cablejat posterior. Tots mantenen 503; marcar-los com a etapes, no versions rivals.
4. `2026-10-24-dispatch-primer-f1-manual-atomic.md` indica postcommit pendent; `2026-10-24-pipeline-postcommit-uc047-058.md` i el codi `Uc023PostcommitManualNoticeRuntime` l'amplien. El *codi* de postcommit és present però el funcionament real segueix sense validació.
5. Les PR antigues #929/#1228/#1235/#1238 continuen obertes malgrat que hi ha integracions selectives fusionades. Una etiqueta `NO-GO` d'una PR font no prova ni desmenteix per si sola cada blob a main; comparar fitxers.
6. #1285 conté els set PlantUML actualitzats, però queda **NOMÉS EN PR** i no té render natiu verificat; els UML històrics no els substitueixen.
7. El contracte de `TAX_SNAPSHOT_JSON` (temps fiscal i descompte desglossat) està validat pel preflight, però **no** s'ha acreditat que tots els productors comercials el puguin generar per operacions reals/històriques. Sense dades autoritzades ha de fallar tancat.
8. La disponibilitat del fitxer de migració **no** prova taula aplicada, `GRANT` restrictiu ni integritat real; tampoc l'existència de tests prova PASS.
9. Les revisions manuals `BANK_NAME=BBVA/CAIXA` no són una signatura del proveïdor; aquesta distinció és crítica per a la confiança en el rebut. TPV per UC-025.

## 8. Cobertura documental i tancament

**Denominador establert per aquesta auditoria: 8 artefactes necessaris**, admetent referència a documentació compartida (no calen 8 fitxers nous): (1) regles/decisions, (2) dossier funcional canònic, (3) arquitectura/API/error i límits transaccionals, (4) matriu fiscal i norma, (5) taules/ER/migracions, (6) UML actual i navegable, (7) proves+evidències de validació, (8) guia d'operació/recuperació. **Numerador estricte a main abans de la PR: 1/8 = 12,5%** (regles/decisions). Els altres set són parcials, històrics, pendents o només PR; no comptar-los com a complets. El nou README i aquesta auditoria **milloren la navegació i la traçabilitat en candidata**, però el numerador **integrat a main continua en 1/8 fins a la fusió**, i encara dependrà de completar UML/ER/contractes i proves per arribar a 8/8.

**UML:** 0/6 grups propis complets i actualitzats a main; 7 fitxers PlantUML en #1285 (no integrats), ER pendent de referència verificada; desplegament cobert per entorns compartits.

**Veredicte documental a main: PARCIAL.** Aquesta branca documental no canvia `DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT` del sistema. No hi ha prova de SQL aplicat, hosting, AEAT, SMTP o cobrament real en aquesta auditoria.

**Consolidació nova a la branca d'auditoria:** [índex UC-023](README.md) i [ER de domini en Mermaid](2026-10-29-model-relacions-dades.md). El Mermaid és un model **lògic** amb límits declarats; no substitueix l'auditoria física MySQL8 ni la font PlantUML pendent en #1285. No altera el recompte estricte de documents ja complets i integrats a main.

## 9. Accions següents per tancar

1. Revisar i integrar separadament la **PR UML #1285** (rebase contra main actual, render local PlantUML/Graphviz, inspecció d'alternatives i noms, enllaços).
2. Consolidar contracte de respostes i errors HTTP entre Intranet/SIF sense tocar el codi; integrar ER real dels tres nous registres amb `factura`, `payment_transaction`, `payment_allocation`, `commercial_operation` i auditoria, preferentment amb esquema SIF compartit.
3. Reconciliar documents datats, marcant explícitament «superat funcionalment per...» quan es confirmi, **sense reescriure documents d'altres fronts**.
4. Completar el mapa dels productors del snapshot fiscal per E1/descomptes, incloent operacions històriques i variants multi-receptor.
5. Executar i registrar proves natives PHP/Node, MySQL8 amb dues sessions/rollback/replay, HTTP HMAC/ACL/CSRF i E2E conjunta UC-002/023/047/058; separar proves locals, PRE i desplegament. Referència [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) i [#702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702).
6. Revisar declaració responsable i controls AEAT al **nivell de versió del SIF**, sense generar un document legal independent per UC-023.
7. Cap merge automàtic ni activació `503/flags`, migracions, FTP, SMTP, Redsys o AEAT des d'aquesta auditoria.

## 10. Continuació de consolidació — contractes, fiscalitat, proves i operació (29/10)

[L'evidència estructural amb blobs exactes](../../05-proves-i-evidencies/UC-023/2026-10-29-contrast-estatic-fonts-main.md) registra 16/16 assercions de lectura de codi i barreres, **no** execució PHP/Node/HTTP/MySQL ni prova fiscal.

S'han creat **sense modificar codi funcional** els documents:

1. [Contractes HTTP/API, errors i ACK](2026-10-29-contractes-api-errors-i-estats.md): routes i `array_keys` estrictes, `installment.php` contra factura existent i hard-503 de les APIs de primera F1; `COMMIT_OUTCOME_UNCERTAIN` diferenciat d'un error predispatch.
2. [Matriu d'acceptació i 26 casos límit](2026-10-29-matriu-acceptacio-i-casos-limit.md): 12 criteris AC-023-01..12 i 26 escenaris, cap test executat en aquesta PR.
3. [Matriu normativa i SIF](2026-10-29-matriu-fiscal-verifactu-sif.md): 16 requisits traçats, dependències compartides, modalitats AEAT diferents, declaració responsable global i riscos E1/IVA.
4. [Runbook i recuperació](2026-10-29-runbook-recuperacio-i-gates.md): símptomes, estat incert, inspecció read-only, CLIs amb sintaxi real, gates i evidència mínima; cap execució ni activació.
5. [ER lògic de dades](2026-10-29-model-relacions-dades.md): associacions de negoci, sense afirmar FK físiques.
6. [Contrast dels UML de #1285 amb main](2026-10-29-revisio-uml-candidat-pr1285.md): identifica **desajustos materials concrets** del propietari del postcommit; només es proposen correccions a la PR UML propietària.

### Contradiccions UML ara documentades amb detall

- La UML #1285 `07-classes.puml` connecta `ManualFirstFractionApprovedSettlement` directament amb el projector WEB. Al codi auditat el projector després del COMMIT el crida **`Uc023FirstManualSettlementDispatcher`**.
- La UML #1285 uneix `ManualInstallmentPaymentService` amb el projector. El codi real el connecta des del **controlador `sif/public/api/payments/installment.php`** després de `gateway->register`.
- La UML #1285 suggereix `PROJECTED → UC058` sense el gate **UC047 `VERIFIED`** en primera F1. `Uc023PostcommitManualNoticeRuntime` requereix ambdós fets.
- La seqüència de fracció existent dibuixa avís UC058 directament després del gateway. L'endpoint `installment.php` contrastat només invoca el projector directament; cal presentar l'avís com a consumidor diferenciat o en una composició on es demostri la crida real.

### Estat de tancament després d'aquesta continuació

L'índex, els contractes, l'acceptació, el mapa fiscal i el runbook han quedat **PREPARATS a la PR #1417**. El **percentatge integrat a main del tall base NO canvia** fins a un merge explícit i una revisió de qualitat. La cobertura documental íntegra encara necessita: (a) corregir/renderitzar/integrar #1285, (b) validar els models de taules físiques, (c) executar proves i conservar evidències i (d) revalidar el paquet global de declaració responsable SIF. La documentació no s'ha de confondre amb el GO funcional del circuit.

## 11. Estat UML després del delta de #1285 (29/10)

La revisió de set PlantUML ha passat de **defectes identificats** a **fonts corregides en la PR propietària #1285**, a la branca `docs/uc023-plantuml-evidencia-20261024`. La revisió estàtica declara **36/36 PASS estructurals**, amb SHA per font, sense cap canvi de PHP, JS ni SQL. [Evidència a GitHub](https://github.com/orgmeriemprismacat-del/verifactu/blob/docs/uc023-plantuml-evidencia-20261024/documentacio/05-proves-i-evidencies/UC-023/2026-10-29-revalidacio-diagrames-plantuml.md).

**No canvia el veredicte a main**: la PR #1285 segueix oberta/DRAFT, els set PlantUML no són integrats, la sintaxi oficial `-checkonly`/SVG no s'ha pogut executar i les proves funcionals continuen pendents. Aquest registre actualitza la situació sense esborrar les incoherències històriques que motivaren el delta.

## 12. Promoció selectiva de la font UML a #1417 (29/10)

**Després de la correcció a #1285**, els 15 paths documentals (`uml/01-07*.puml`, `uml/README.md`, quatre historials, script local de render i dues evidències) s'han promocionat **per SHA de blob idèntic**, sobre l'arbre de la candidata #1417 basada a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. El commit de promoció selectiva és [`728913b658c015951dd0550c0c73320c2390327e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/728913b658c015951dd0550c0c73320c2390327e). La branca #1285 estava molt divergida respecte a main, per la qual cosa **no** s'ha fet merge massiu ni rebase destructiu de la seva història.

**Situació del dossier després del delta:** 24 fitxers documentals/de suport a la PR #1417, inclosos els 7 PlantUML corregits. Ara hi ha **fonts UML en una candidata d'integració actualitzada**, però encara **no integrades a main**. La cobertura estricta a main es manté segons la fotografia original (1/8) fins que es fusioni la candidata i es completin validacions de qualitat. El `-checkonly`, la representació SVG nativa i la inspecció visual continuen pendents. No s'ha activat cap procés del SIF.
