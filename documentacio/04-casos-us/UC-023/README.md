# UC-023 — Registrar fracció / cobrament fraccionat

> **Índex de consolidació documental, 29/10/2026.** Tall de codi contrastat: `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquest document és **documentació en candidata**, no activació d'UC-023 ni prova de funcionament. Vegeu l'[auditoria i matriu de traçabilitat](2026-10-29-auditoria-documental-tracabilitat.md). No substituir l'històric sense mantenir-ne la procedència.

## Objectiu, abast i frontera

Registrar cobraments reals fraccionats d'una matrícula, traçar l'origen i l'assignació a la cobertura fiscal existent i, quan cal una **primera factura F1 manual encara no emesa**, impedir que el pagament quedi separat de la seva emissió fiscal canònica. No crear una segona factura per un import ja facturat, ni un segon CHARGE per replay o ACK incert. Una fracció sense font bancària o comercial/fiscal suficient no s'ha de considerar cobrada.

**Actors i sistemes:** Secretaria/operador amb rol i permisos; alumne/pagador i destinatari fiscal quan són diferents; Intranet (UI, sessió, ACL, CSRF), WEB (matrícula/IDPAG i projecció), PAY/SIF (font autoritativa fiscal i monetària), BBVA/Caixa com a origen que es revisa humanament o TPV/Redsys quan correspon la ruta externa **UC-025**; AEAT i gestor documental mitjançant els serveis **compartits** del SIF. La revisió humana no és una certificació bancària ni autoritza per si sola CHARGE/F1.

## Tres recorreguts diferents

1. **Hi ha F1/A vàlida:** el pagament es registra/assigna sobre una factura existent amb el servei `ManualInstallmentPaymentService`, el gateway i `/api/payments/installment.php` (POST signat), comprovant factura, matrícula, saldo, rebut extern, idempotència i assignacions. **No** invocar un emissor F1 nou. La projecció WEB posterior al COMMIT és independent, opt-in i no és motiu per repetir CHARGE.
2. **Primera F1 manual no coberta (CURS):** Secretaria verifica una referència real BBVA/Caixa → un registre SIF de revisió humana (`manual_bank_human_review`) **sense efecte monetari** → una vista prèvia fiscal vinculada a `UUID_OPERATION` i confirmació explícita de receptor/dades/temps fiscal → aprovació `uc023_fiscal_approval` i auditoria SIF → despatx canònic `Uc023FirstManualSettlementDispatcher` → `ManualFirstFractionApprovedSettlement` → `ManualFirstFractionAtomicHandoff` → `ManualFirstFractionCanonicalIssuer` (F1, CHARGE, assignacions i persistència fiscal dins una transacció SIF). Després del COMMIT: UC-047 projecta WEB i UC-058 pot encolar avís tipificat; no s'envia SMTP com a part de l'emissió. **Actualment les entrades HTTP d'aquest recorregut són hard-503 i flags OFF**; és codi preparat, no operatiu.
3. **TPV/Redsys, PACK o GRUP, rebut compartit/mixte, baixa o canvi:** no reutilitzar la validació humana BBVA/Caixa per acreditar un TPV. Derivar a les UC propietàries (UC-025, UC-015/016/088, UC-006, UC-026/027/071/072) i al ledger SIF; una única operació econòmica pot necessitar múltiples `payment_allocation`, sense multiplicar CHARGE. La classificació fiscal i el repartiment per receptor no es dedueixen del navegador.

## Precondicions i postcondicions

- Identitat i autorització de servidor; matrícula i `IDPAG` originals comprovats a WEB/SIF; operació `CURS_PAYMENT` única i congelada; import decimal exacte; factura/receptor i classificació fiscal admissibles; referència de cobrament conciliada, sense duplicació; esquema SIF i permisos efectius. Per a primera F1: revisió humana real, aprovació fiscal **persistida i bloquejada** amb hash/actor/auditoria coincidents, i snapshot SIF de preu, descomptes i temps fiscal suficient. Els `503` actuals impedeixen satisfer la precondició d'execució HTTP.
- En èxit econòmic verificat: UUID_PAYMENT original i assignacions coherents; si és primera F1, **també** UUID_FACTURA, registre fiscal/encadenament i emissions/queues segons el servei canònic; resultat monetari durable abans de cap projecció WEB o notificació. Si una segona fase falla, marcar `PENDING_OR_REVIEW` i `retry_payment=false`; **mai** reemetre els diners.
- Error/replay/ACK incert: conservar el resultat original o exigir conciliació de SIF, sense inferir fracàs monetari d'un timeout. `COMMIT_OUTCOME_UNCERTAIN` no autoritza resubmissió.

## Regles de negoci i fiscals aprovades

- [DEC-FRAC-2026-10-11](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): una factura per import **encara no cobert fiscalment** quan s'ha d'emetre, no per cada pulsació de pagament; la factura prèvia s'utilitza abans de qualsevol nova emissió; data acadèmica no inventa diners; descompte comercial i fracció són imports diferents; devolució i rectificativa fiscal són operacions diferents; USOC finançament i descompte afiliat no són equivalents.
- [Decisió d'integració conjunta](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md): UC-002/023/047/058 s'han de comprovar com un circuit coherent; codi integrat no equival a GO, ni a desplegament.
- [Registre canònic de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md). Abans d'activar, validar individualment l'exigibilitat de factura, classificació E1, exempció 20.Uno.9 LIVA i els casos especials. La declaració responsable pertany al **SIF/versionat global**, no a cada UC.

## Mapes de codi i contractes

| Frontera | Fitxers canònics a main (no exhaustiu) |
| --- | --- |
| Intranet UI i validacions | `intranet/alumnes-pagaments.php`, `intranet/Uc023PassarPagamentsPageIntegration.php`, `intranet/PassarPagamentsUc023FormPolicy.php`, `intranet/PassarPagamentsUc023ConsumerAdapter.php`, `intranet/js/uc023-first-manual-settlement.js` |
| Accions Intranet: consultes/aprovació/terminal | `intranet/ajax/alumnes/uc023ScopePreview.php`, `uc023HumanBankReview.php`, `uc023FiscalApproval.php`, `uc023FirstManualSettlement.php`; totes amb 503 de tall |
| APIs PAY/SIF | `sif/public/api/payments/installment.php` (fracció sobre factura), `uc023-frozen-scope.php`, `uc023-fiscal-approval.php`, `uc023-first-manual-settlement.php` (les tres darreres amb 503) |
| SIF F1 nova | `sif/src/Service/Uc023FirstManualSettlementDispatcher.php`, `ManualFirstFractionApprovedSettlement.php`, `ManualFirstFractionAtomicHandoff.php`, `ManualFirstFractionCanonicalIssuer.php`, `ManualFirstFractionTrustedReceiptGate.php` |
| SIF F1 existent | `sif/src/Service/ManualInstallmentPaymentService.php`, `ManualInstallmentPaymentPayloadBuilder.php`, `PaymentService.php`, `PaymentRepository.php` |
| Postcommit | `sif/src/Service/Uc023WebPaymentProjectionRuntime.php`, `Uc023PostcommitManualNoticeRuntime.php`, `Uc023FamilyPostcommitRecovery.php`, `sif/scripts/recover-uc023-web-family.php` |
| Dades de suport versionades | `sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql`, `2026_10_23_000002_uc023_human_bank_review.sql`, `2026_10_24_000001_uc023_fiscal_approval.sql` |

No considerar noms de fitxers aïllats un contracte complet: comprovar `HMAC`, `ACL/CSRF`, flags, els errors 409/422/503, idempotència i POST confirmats als consumidors. Els endpoints darrere 503 no han passat acceptació HTTP de negoci.

## Consolidació documental 29/10 (PR #1417, no integrada)

| Document nou | Abast | Límit |
| --- | --- | --- |
| [Contractes API, errors i estats](2026-10-29-contractes-api-errors-i-estats.md) | Rutes HTTP reals, HMAC, entrada estricta, ACK i absència de reintents | Els endpoints de primera F1 romanen 503 |
| [Criteris d'acceptació i 26 escenaris](2026-10-29-matriu-acceptacio-i-casos-limit.md) | 12 criteris AC, casos funcionals/negatius i evidència requerida | Matriu escrita, no executada |
| [Matriu fiscal SIF/VERI*FACTU](2026-10-29-matriu-fiscal-verifactu-sif.md) | Impacte directe/indirecte, normes, codi, proves i declaració global | Validació fiscal/AEAT pendent |
| [Runbook i gates](2026-10-29-runbook-recuperacio-i-gates.md) | Incidències, ACK incert, CLI selectiva, flags, control de recuperació | No executar ni activar en PROD |
| [ER lògic de dades](2026-10-29-model-relacions-dades.md) | Relacions amb ledger, revisió bancària, aprovació fiscal | No acredita FK/grants físics |
| [Auditoria UML de #1285](2026-10-29-revisio-uml-candidat-pr1285.md) | Fonts PlantUML candidates i contradiccions concretes amb el codi | No substitueix ni modifica #1285 |
| [Acta de promoció UML #1285 → #1417](2026-10-29-acta-promocio-uml-1285-1417.md) | 15/15 blobs i modes exactes, procedència i prohibició de duplicats | No és un merge ni un render UML |
| [Evidència estructural amb SHA](../../05-proves-i-evidencies/UC-023/2026-10-29-contrast-estatic-fonts-main.md) | 16/16 comprovacions estàtiques de codi i gates de 503 | No són proves natives ni E2E |
| [Auditoria documental i traçabilitat](2026-10-29-auditoria-documental-tracabilitat.md) | Inventari, PR, matriu, estat i punts oberts | Veredicte a main: PARCIAL |

La documentació anteriors és històric o especificació per etapes; la matriu i els contractes anteriors defineixen l'estat **observat** al SHA auditat, sense substituir decisions canòniques. PlantUML i l'evidència E2E encara no estan complets.

## Dossiers vigents a main i històric

- [Emissor F1+CHARGE i frontera atòmica](2026-10-24-dispatch-primer-f1-manual-atomic.md); [aprovació fiscal persistent](2026-10-24-barrera-aprovacio-fiscal-persistida.md); [productor de preview fiscal](2026-10-24-productor-aprovacio-fiscal-sif.md); [preflight fiscal i comercial](2026-10-24-preflight-aprovacio-comercial-issuable.md).
- [Lectura SIF de cobertura](2026-10-24-lector-sif-operacio-fraccio-readonly.md); [pont matrícula WEB/SIF](2026-10-24-pont-matricula-web-sif-observacio.md); [revisió bancària](2026-10-24-handoff-revisio-bancaria-intranet.md); [terminal Intranet](2026-10-24-handoff-terminal-intranet-f1.md).
- [Fracció sobre F1 existent i postcommit](2026-10-24-shared-installment-postcommit-integrated.md); [UC-047/058 després de COMMIT](2026-10-24-pipeline-postcommit-uc047-058.md); [guard UC-002](2026-10-24-guard-issue-and-pay-uc002-selectiu.md).
- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md) i [UML ACTUAL/FINAL del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-023-sequencies-actual-final.md): **antecedents, no representació exacta d'aquest HEAD**.
- **UML corregit i preparat en aquesta mateixa candidata #1417 (encara NO a main):** [dossier UML](uml/README.md) i [set fonts PlantUML](uml/) promocionades selectivament per blob des de [#1285](https://github.com/orgmeriemprismacat-del/verifactu/pull/1285). La font propietària històrica es conserva; **no** fusionar totes dues PR. PlantUML natiu i inspecció SVG pendents.

[Model de dades UC-023 (Mermaid, associacions lògiques)](2026-10-29-model-relacions-dades.md). Les relacions no s'han de confondre amb FKs físiques aplicades.

## Desenvolupament, proves i documentació (separats)

- **Codi:** serveis i guards principals presents en `main` al SHA de capçalera, però el recorregut manual complet roman **tancat per 503/flags OFF**; no afirmar-lo operatiu ni desplegat.
- **Migracions:** SQL versionat; **no s'ha constatat cap aplicació a MySQL**.
- **Proves:** runners a `sif/tests/` i `intranet/tests/`; no hi ha acta d'acceptació E2E/HTTP/MySQL8/SMTP/AEAT per a aquest tall. [Issue #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) és el punt de seguiment.
- **Documentació:** aquest índex i la matriu estan en candidata fins que s'integrin. La integració documental no altera els 503 ni l'estat funcional del SIF.

### Fonts reguladores i límits
[RD 1007/2023 (BOE)](https://www.boe.es/eli/es/rd/2023/12/05/1007), [Ordre HAC/1177/2024 (BOE)](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [informació tècnica AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html), [FAQ AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/sistemas-verifactu.html). No confondre requisits legals de la factura/SIF amb controls d'enginyeria addicionals de l'organització.

**Avanç posterior (29/10):** els set diagrames de #1285 s'han **corregit i promocionat a #1417 amb els blobs exactes**; [revalidació estructural 36/36](../../05-proves-i-evidencies/UC-023/2026-10-29-revalidacio-diagrames-plantuml.md). La candidata #1417 reuneix tot el dossier documental; continuen pendents render PlantUML natiu, revisió visual i fusió autoritzada a `main`.
