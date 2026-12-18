# UC-023 — Revisió de coherència de la candidata UML #1285

**29/10/2026.** Verificació de les fonts PlantUML de [PR #1285](https://github.com/orgmeriemprismacat-del/verifactu/pull/1285), **DRAFT/no fusionada**, `head@d8782bae9139640ec08e47796f307fea16cfe59b`, respecte del codi de `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquesta revisió **no copia ni modifica** els fitxers de la PR propietària; no hi ha render PlantUML natiu ni PNG/SVG verificat. Els diagrames indiquen el **flux objectiu** amb 503 actual.

## Inventari sense duplicar els originals

| Tipus | Font candidata #1285 | Valor per a UC-023 | Estat |
| --- | --- | --- | --- |
| Casos d'ús / actors | `uml/01-casos-us.puml` | Actors de WEB, Secretaria i TPV; límit conjunt UC002/023/047/058 | NOMÉS EN PR |
| Components / canals | `uml/02-components.puml` | Intranet–SIF–WEB, revisió/aprovació/emissor/assignacions | NOMÉS EN PR |
| Seqüència primera F1 | `uml/03-sequencia-primera-f1.puml` | Revisió bancària, aprovació fiscal, transacció i postcommit | NOMÉS EN PR |
| Seqüència factura existent | `uml/04-sequencia-fraccio-existent.puml` | CHARGE i imputacions sense nova F1 | NOMÉS EN PR |
| Activitats per pàgina | `uml/05-activitats-per-pagina.puml` | 503, TPV separat, transferència i alternatives | NOMÉS EN PR |
| Estats i recuperació | `uml/06-estats-recuperacio.puml` | Incertesa d'ACK, WEB pendent, outbox | NOMÉS EN PR |
| Classes / responsabilitats | `uml/07-classes.puml` | Classes econòmiques i postcommit | NOMÉS EN PR |

Hi ha 7 fitxers PlantUML per **6 perspectives** (la seqüència és doble). El [model de dades Mermaid propi](2026-10-29-model-relacions-dades.md) és només una vista **lògica** de les tres migracions i el ledger; no duplica l'UML de comportament de #1285. El desplegament és transversal, no necessita un vuitè diagrama UC-023 si el mapa d'entorns del SIF està actualitzat.

## Contradiccions i ajustos necessaris abans d'integrar UML

1. **Diagrama de classes (`07-classes.puml`):** la fletxa `ManualFirstFractionApprovedSettlement ..> Uc023WebPaymentProjectionRuntime` atribueix el postcommit al servei de settlement. El codi **real** situa la projecció al `Uc023FirstManualSettlementDispatcher::execute()` **després** del retorn de l'emissor canònic. Representar `ApprovedSettlement → AtomicHandoff → CanonicalIssuer`, després `Dispatcher → Uc023WebPaymentProjectionRuntime`.
2. **Diagrama de classes (`07-classes.puml`):** `ManualInstallmentPaymentService ..> Uc023WebPaymentProjectionRuntime` és una simplificació enganyosa: la projecció opcional posterior a `register` està al **controlador** `sif/public/api/payments/installment.php`, no com a dependència invocada pel servei d'instalments. Canviar la responsabilitat al controlador/adaptador.
3. **Diagrames `02-components.puml` i `07-classes.puml`:** la cadena `PROJ → NOTICE` o `Uc023WebPaymentProjectionRuntime → Uc023PostcommitManualNoticeRuntime` omet el guard i productor **UC-047** (resum fiscal **VERIFIED**). En primera F1, el dispatcher obté primer projecció, després `Uc047PostcommitInvoiceSummaryRuntime::afterCommit` i finalment `Uc023PostcommitManualNoticeRuntime::afterCommit`; aquest últim comprova **PROJECTED i VERIFIED** abans d'encuar.
4. **Seqüència existent (`04-sequencia-fraccio-existent.puml`):** suggereix `Gateway → UC058` dins el mateix endpoint. El codi de `sif/public/api/payments/installment.php` llegit al SHA auditat només invoca directament el projector `Uc023WebPaymentProjectionRuntime` després del COMMIT; no conté crida directa a `Uc023PostcommitManualNoticeRuntime`. Representar notificació com a *consumer/recuperació dependent* si el front corresponent ho integra separadament; no afirmar el cablejat com a directe en aquest endpoint.
5. **Casos d'ús (`01-casos-us.puml`) i components (`02-components.puml`):** el flux de compra WEB ordinària/Redsys no és equivalent a `CHARGE` manual sobre F1 existent. Distingeix les UC-014/015/016/025 i el processador asíncron del SIF de la UC-023 manual; evita un únic actor que sembli utilitzar la verificació humana per TPV.
6. **Activitat (`05-activitats-per-pagina.puml`):** conservar el 503 vigent, però explicitar dues decisions de destí: `factura fiscal existent vàlida` versus `primera F1 amb font fiscal signada`, i una tercera branca `cobertura històrica/mixta amb múltiples factures → REVIEW` sense emetre ni assignar a cegues.
7. **Estats (`06-estats-recuperacio.puml`):** indicar que aquests estats són *conceptuals* i no provenen d'un únic ENUM/taula. Separar `PENDING_OR_REVIEW` de WEB, `VERIFIED/PENDING_OR_REVIEW` d'UC047 i `QUEUED_OR_REUSED/PENDING` d'UC058. Un resultat `SENT` d'outbox mai autoritza reemissió monetària.
8. **Estat visual dels 7 diagrames:** cap acreditació de `plantuml -checkonly`, SVG, inspecció humana de noms/alternatives o comparació amb les versions actuals de PHP. El README de la PR #1285 també està ancorat a un `main` del 24/10, que s'ha d'actualitzar explícitament per al tall 29/10.

## Criteri per integrar sense conflictes

1. **No crear duplicats** `01-07*.puml` a la PR #1417. Les fonts originals continuen sent les de la PR #1285 mentre estigui oberta; les correccions s'han de fer en aquesta branca amb el seu propietari.
2. Revisar amb la base actual `main`, corregir dependències classe→controlador i el gate UC047→UC058; afegir avís visible «503 vigent / flux futur» a totes les seqüències susceptibles de confusió.
3. Executar localment el script versionat `documentacio/04-casos-us/UC-023/uml/render-uc023-local.sh` **només després** d'inspeccionar-lo i en entorn segur sense dades privades; `-checkonly` i SVG, revisar visualment cada fitxer.
4. Integrar #1285 en una PR específica o reconciliar-la selectivament després de l'autorització, i llavors **enllaçar** les fonts/versions integrades des del [README de la UC](README.md). No fer merge a main automàticament.
5. Actualitzar la matriu `requisit → diagrama → codi → prova` amb l'SHA de cada font PlantUML final i estat de render.

**Veredicte:** COBERTURA UML PREPARADA en #1285, **pendent de correccions materials i validació**, encara no integrada a `main`. Aquest informe identifica què s'ha d'ajustar i evita considerar 7 fitxers per se com 7 diagrames correctes.

## Actualització de les correccions (29/10, PR #1285)

Els desajustos enumerats s'han **corregit directament en els set fitxers de la branca propietària `docs/uc023-plantuml-evidencia-20261024`**: el dispatcher és el cridador del projector després de la primera F1; `installment.php` ho és després de la fracció sobre factura existent; el resum UC-047 precedeix l'outbox UC-058; els fluxos amb cobertura històrica ambigua queden en REVIEW. [Evidència de 36/36 controls estructurals i blobs](https://github.com/orgmeriemprismacat-del/verifactu/blob/docs/uc023-plantuml-evidencia-20261024/documentacio/05-proves-i-evidencies/UC-023/2026-10-29-revalidacio-diagrames-plantuml.md).

**L'estat UML global continua NOMÉS EN PR** fins a fusió: aquests controls no són `plantuml -checkonly`, render SVG, inspecció visual ni prova E2E. Les observacions anteriors resten com a traça dels defectes identificats abans de la correcció.

## Consolidació selectiva posterior, sense fusió d'història

La PR [#1417](https://github.com/orgmeriemprismacat-del/verifactu/pull/1417) ha incorporat els 15 fitxers `uml/` i d'evidències de la PR #1285 **exactament per SHA de blob**, amb el commit [`728913b658c015951dd0550c0c73320c2390327e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/728913b658c015951dd0550c0c73320c2390327e). Aquesta és la **candidata documental preferent**: evita fusionar una branca antiga amb 1.500+ commits de divergència. Els originals de #1285 continuen com a procedència, **no** han de fusionar-se de nou sobre #1417. El render PlantUML continua no verificat; la correspondència de blobs no és equivalència a PASS de sintaxi.
