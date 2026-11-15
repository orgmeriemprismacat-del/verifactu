# UC-002 — Traçabilitat fiscal, SIF i VERI*FACTU sense duplicació

**Codi contrastat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Abast legal:** classificació de l'impacte UC-002 i enllaços a les obligacions comunes del SIF, **no una certificació de conformitat, dictamen fiscal ni declaració responsable autònoma**. **Document intern d'enginyeria i control**, no document legalment exigit individualment per UC.

## 1. Classificació exacta per subflux

| Subflux | Fiscalitat | Resultat de codi observat | Titular de la documentació fiscal |
| --- | --- | --- | --- |
| **UC-002: CHARGE manual/transferència assignat a F1/A `ISSUED` existent** | **Impacte fiscal indirecte**; conserva traçabilitat monetària, no genera una altra alta per la mateixa factura | `sif/public/api/payments/register.php` + guarda F1/A + assignacions; pilot OFF, Intranet 503 | SIF, documentació de pagaments, fiscal global |
| **UC-023: primera F1 manual amb CHARGE atòmic** | **Impacte fiscal directe** en emissió i registre d'alta de factura | Ruta i emissor propietari UC-023; 503 de cutover | Dossier UC-023 + emissor `InvoiceService` i SIF fiscal |
| **UC-047: projecció/resum WEB** | Impacte indirecte de relacions i consulta; cap emissió fiscal per simple resum | Postcommit després de COMMIT SIF, amb idempotència i flags | Dossier UC-047 + contracte SIF↔WEB |
| **UC-058: avís/rebut de CHARGE confirmat** | Impacte indirecte documental/comunicació; no substitueix factura/registre | Outbox/reutilització de rebut, cap SMTP inline del cobrament | Dossier UC-058 |
| **Notes `SAVE` / `SAVE_SEND`** | Anotació administrativa; **no** un fet imposable ni cobrament | HTTP 503 i 403; `HOLD_POLICY` | Intranet i decisió #1237 |
| **Devolució/rectificativa/anul·lació** | Poden tenir fiscalitat directa, però **no s'infereixen** del CHARGE; cadascuna requereix criteri i circuit propi | Excloses de `register.php` ordinari | UC-006, UC-005 i serveis fiscals compartits |

**Prohibició de doble cobertura:** un pagament confirmat només s'assigna a factures/inscripcions autoritzades; si la part no coberta requereix una factura nova, la decisió i emissió són d'un **subflux emissor**, no un efecte col·lateral del CHARGE sobre F1/A existent. Vegeu [DEC-FRAC-01/02/05/06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). La qualificació d'IVA/exempció de la formació és específica de l'operació i pot requerir validació fiscal.

## 2. Obligacions del SIF global i relació amb aquesta UC

**Fonts normatives oficials consultades al 29/10/2026:**

- [BOE — RD 1007/2023, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), especialment articles 8–13 (integritat, registres, empremta i declaració).
- [BOE — Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), especificacions tècniques i de formats.
- [AEAT — Modalitats VERI*FACTU i NO VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html).
- [AEAT — Registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html), FAQ actualitzada a **21/10/2026**.
- [AEAT — Declaració responsable del productor](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html).

**Criteri reglamentari important:** VERI*FACTU remet registres d'alta/anul·lació a AEAT conforme a la seva modalitat. NO VERI*FACTU conserva registres en sistema emissor i requereix mesures addicionals de seguretat, **signatura** i registre d'esdeveniments reglamentari. El registre d'esdeveniments reglamentari específic **només és obligatori en NO VERI*FACTU**; els logs d'auditoria de CHARGE de PrisMa són una decisió pròpia de traçabilitat i no equivalen automàticament a aquell registre. Ambdues modalitats requereixen els controls i artefactes fiscals que corresponguin. No suposar que la modalitat activa al hosting ha estat verificada.

| Requisit global | Exigència legal o decisió de projecte | Efecte d'UC-002 ordinària | Font interna i evidència | Estat d'acreditació al tall |
| --- | --- | --- | --- | --- |
| Integritat/inalterabilitat de **registres de facturació** | **Obligació SIF** (RD 1007/2023) | No alterar factura/alta preexistents; preservar identificador fiscal i rastre de cobrament | [Dossier AEAT](../../06-compliment-aeat/README.md); `factura` i `fact_rels` consultats sota lock | Compartit; no verificat E2E en aquesta auditoria |
| Registre fiscal d'alta quan s'emet una nova factura | **Obligació SIF** | **No crear-ne** només per assignar CHARGE a factura ja emesa; remet a UC-023 si cal nova F1 | `InvoiceService`, dossier UC-023 | No aplicable a un simple CHARGE; directa a UC-023 |
| Registre d'anul·lació fiscal quan pertoqui | **Obligació SIF** per cancel·lació fiscal conforme a norma | No confondre amb refund, rectificativa, incidència de rebut o cancel·lació de notificació | Dossiers fiscals UC-005/UC-030 i serveis compartits | No aplicable al CHARGE ordinari |
| Empremta/hash, encadenament i ordenació de registres fiscals | **Obligació SIF** sobre registres generats | Consumeix factura ja emesa sense reiniciar cadena ni numerar nova factura | Mòduls comuns de factura i hash; [SIF AEAT](../../06-compliment-aeat/README.md) | Cobertura global a revalidar contra versió executada |
| PDF/QR, dades de verificació i custòdia documental | **Obligació d'expedició/documentació que pertoqui** | Consulta/referència a factura existent, cap PDF nou per cada rebut si no hi ha nova factura | Serveis PDF/QR SIF, [entorns i custòdia](../../../sif/config/ENVIRONMENTS.md) | E2E i hash documental no acreditats aquí |
| Identitat emissor/receptor, data, impostos i exempció | **Obligació de facturació** quan hi ha factura; regla fiscal aplicable | UC-002 no canvia destinatari ni desglossament d'una F1 immutable; casos especials a contracte propi | DEC-FRAC, factura/línies i serveis d'emissió | Pendent validació fiscal per variants especials |
| Registre d'esdeveniments reglamentari | **Exigible a NO VERI*FACTU** | No substituir-lo per `payment_action_event` ni exigir-lo duplicat a una UC | AEAT FAQ d'esdeveniments, SIF global | Modalitat/versió efectiva no verificades aquí |
| Transmissió AEAT, formats, reintents, rebutjos | **Segons modalitat legal i contracte AEAT** | El CHARGE ordinari no és una nova operació AEAT; el subflux emissor de F1 sí | Dossier AEAT, cua fiscal SIF | No acreditat per UC-002; referenciar prova global |
| Conservació, exportació i accés als registres fiscals | **Obligació global SIF** | L'enllaç de cobrament no ha de destruir ni falsejar registre i factura | Serveis SIF de consulta/exportació + dossier global | Revalidació de la versió efectiva pendent |
| Auditoria `payment_action_event`, referències bancàries i idempotència | **Control intern d'enginyeria** i traçabilitat econòmica | Exigible per la regla funcional aprovada, però no registre d'alta AEAT | `PaymentActionGateway`, `PaymentRepository`, [API](2026-10-29-contractes-api-i-arquitectura.md) | Codi versionat, proves integrades ajornades |
| Declaració responsable del producte per versió | **Obligació del productor del SIF** (RD 1007/2023 art. 13) | **No crear-ne una per UC**; s'ha d'enllaçar la versió SIF que incorpora la UC | [Índex fiscal de declaració](../../00-governanca-documental/02-compliment-fiscal.md), `SifDeclarationRepository.php` | Índex remet a **esborrany**, no aprovació efectiva verificada |

## 3. Matriu de riscos específics i proves

| Risc | Falla a prevenir | Codi/guarda verificats | Prova requerida, no executada aquí |
| --- | --- | --- | --- |
| Una nova factura per un CHARGE ja cobert | Doble facturació/alta fiscal | `Uc002ManualInvoiceScopeGuard`, `PaymentService`, subflux UC-023 separat | F1/A existent→CHARGE sense `issueInvoice` ni registre fiscal nou |
| Assignació a factura aliena/rectificada | Falsificació de traça econòmica/fiscal | Locks `factura/fact_rels/factura_linia`, enrutament de família | Variants d'origen/pagador, dues sessions |
| Import sobreassignat o repetit | Rebut o saldo fals | `PaymentRepository`, claims, `OrderedEnrollmentPaymentPlan` | Idempotència/àlies/moneda exacta MySQL8 |
| Postcommit projectat contra rebut fals | WEB incoherent o correu indegut | `Uc002PostcommitAckGuard`, `Uc002WebPaymentProjectionRuntime`, `Uc002OrdinaryManualReceiptPostcommitRuntime` | ACK contradit, `retry_payment=false`, outbox idempotent |
| Enviar `SAVE_SEND` sense doble destinatari | Comunicació incorrecta/privadesa | HTTP 503 i guard 403/HOLD actual | Revisió de correus `getauthSecretaria()`, plantilla, seguretat, sink i fallades (#1237) |
| Confondre un document de disseny amb certificació | Declaració responsable no justificada | Separació `AGENTS.md`, governança documental | Versió, hash, document aprovat i disponibilitat interna del SIF global |

**Evidència concreta que falta:** el resultat de les 24 suites per SHA, lectura/consistència SQL real SIF i WEB, idempotència/concurrència MySQL, HTTP/CSRF/HMAC, comprovació de versions i configuració real dels entorns i assajos fiscals de l'emissor quan hi ha factura nova. **No es poden suplir** per diagrames o referències a fonts legals.

## 4. Declaració responsable i normatives: llindar documental

L'índex [`documentacio/00-governanca-documental/02-compliment-fiscal.md`](../../00-governanca-documental/02-compliment-fiscal.md) remet a un **esborrany** sota `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`. `sif/src/Repository/SifDeclarationRepository.php` implementa un mecanisme de persistir una declaració **aprovada** amb `UUID_VERSION`, `DOCUMENT_HASH`, `APPROVED_BY`, però **l'existència del codi no acredita** una declaració emesa, signada, disponible al producte ni vinculada al desplegament real. La revisió final és un procés **global del SIF**, no un document UC-002 independent.

Quan la versió del SIF i l'entorn es verifiquin, enllaçar des del dossier d'UC-002 el document global definitiu, identificador/versió, data d'aprovació, hash, modalitat SIF, matriu d'evidències fiscal i excepcions. **No signar ni presentar l'esborrany com a vigent.**

## 5. Estat i tancament

- **Documentació normativa transversal:** existent, reusada amb enllaços, no duplicada.
- **Cobertura fiscal de UC-002 ordinària:** impacte **indirecte**, no escriptor de factura/AEAT.
- **Compliment global SIF:** **NO VERIFICABLE** com a complet en aquesta auditoria, per manca d'evidència de versió efectiva i declaració signada.
- **Pendent validació fiscal:** cas primera F1 amb receptor especial, fraccions abans/després de prestació, excepcions d'obligació d'expedir factura i qualificar IVA, segons el seu subflux propietari.
- **Proves i entorns:** ajornats; no crear un GO documental per haver escrit aquesta matriu.

**Veredicte:** matriu **PREPARADA EN PR**, subjecta a revisió de la versió SIF efectiva. Consulteu [auditoria UC-002](2026-10-29-auditoria-documental-main.md) i [matriu de proves](2026-10-29-matriu-proves-i-evidencies.md).