# UC-005 — Auditoria documental de consolidació (main del 29/10/2026)

> **Estat d'aquest document: PREPARAT EN PR DOCUMENTAL, NO INTEGRAT A MAIN.** Inspecció estàtica de GitHub; no és una certificació funcional, fiscal o de desplegament. La informació d'execucions de proves és evidència versionada de sessions anteriors, no execució nova d'aquesta auditoria.

## 0. Font de veritat i abast

- **UC:** UC-005 — Crear factura rectificativa.
- **Repositori:** orgmeriemprismacat-del/verifactu.
- **SHA immutable auditat:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (main, 29/10/2026).
- **Mètode:** lectura de l'arbre Git complet (26.186 entrades, `truncated=false`), fonts PHP, SQL, documents i evidències de proves; contrast de PR amb camps remots `merged`/`merged_at`. No s'han fet DDL, transaccions, prova AEAT, FTP, canvis de flags ni proves de hosting.
- **Governança:** [AGENTS.md](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-UC005](../../../00-control/01-governanca/DEC-UC005-CONSOLIDACIO-2026-10-27-01.md). Les decisions d'altres UC no queden modificades per aquest informe.
- **Jerarquia:** codi de `main` fixat → decisions vigents → aquest inventari de contrast → proves amb SHA → talls històrics. La documentació no acredita per si mateixa implementació ni ús productiu.

### PR contrastades

| PR | Estat real al tall | Tractament documental |
|---|---|---|
| [#131](https://github.com/orgmeriemprismacat-del/verifactu/pull/131) | merged; `88018f0a421766d166ea7d51c364b6126f7c5a32` | font històrica de l'auditoria estructural |
| [#218](https://github.com/orgmeriemprismacat-del/verifactu/pull/218) | closed, **not merged** | procedència, mai equival a integració |
| [#677](https://github.com/orgmeriemprismacat-del/verifactu/pull/677) | merged; `ce6fa0706fb942978e7a0e4afe1a6902487429cc` | preflight de totes les originals al worker AEAT |
| [#1172](https://github.com/orgmeriemprismacat-del/verifactu/pull/1172) | merged; `72f26c10384dd79ba25aebb4b1a819aaa8b26ae0` | identitat fiscal immutable original |
| [#1358](https://github.com/orgmeriemprismacat-del/verifactu/pull/1358) | **merged 27/10**; `a1479e8ff1f309ab423f37f13edd19d4c4a82b05` | composició UC005 de 36 paths seleccionats; NO merge de les branques font |
| [#880](https://github.com/orgmeriemprismacat-del/verifactu/pull/880), [#1296](https://github.com/orgmeriemprismacat-del/verifactu/pull/1296), [#1322](https://github.com/orgmeriemprismacat-del/verifactu/pull/1322), [#1333](https://github.com/orgmeriemprismacat-del/verifactu/pull/1333) | open / DRAFT, not merged | **part de codi integrat selectivament per #1358**, resta no certificada com a integrada |
| [#1313](https://github.com/orgmeriemprismacat-del/verifactu/pull/1313) | open / DRAFT, not merged | dependència UC074; no assumir que tot el seu abast és a main |

La PR #1358 va verificar 36/36 blobs seleccionats a la integració. **Nova comparació de les 36 entrades de [selected-sources.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/selected-sources.json) contra el `main@6a92f061` auditat: 35/36 blobs continuen exactes.** L'única divergència és `sif/src/Service/FiscalCorrectionCaseSource.php`: blob de la font `3bf0b6ddc73e58d792ca929a63e88b7def5c7bbb`, blob actual `c792227dd2688ef5881c936403c216b4853925fd`. És un delta posterior de la via compartida UC-076: la derivació de `subsanation_kind` passa a emprar `FiscalSubsanationFrozenInvoiceSource` i `subsanation_state.recommended_kind`. Aquest contrast no acredita regressió ni PASS runtime del blob nou; les proves de la integració segueixen vinculades als seus blobs.

**Evidència de proves de #1358 verificada en aquest seguiment:** [results.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/results.json) registra **43 entrades diferents, 43 amb `exit=0`** (31 PHP, 8 CJS i 4 Python). [README.txt](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/README.txt) declara PHP 8.4.27, SQL modelat/SQLite i transports sintètics, sense MySQL ni hosting reals. El [log de confirmació](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/run-uc005-confirm-path-no-db.php.log) registra 183 PASS i 0 FAIL amb SQL en memòria; el [guard AEAT FakePDO](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/run-uc005-aeat-guard-fakepdo-unit.php.log) en registra 29 PASS. **Aquesta auditoria només llegeix evidència conservada, no reexecuta proves sobre el SHA del 29/10 ni acredita durabilitat/concurrència MySQL.** La CI remota no aporta PASS acreditat; incidències [#235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235) i [#463](https://github.com/orgmeriemprismacat-del/verifactu/issues/463).

## 1. Inventari funcional (15 controls)

El denominador de cobertura és **15 elements funcionals** exigits per la fitxa de la UC. Un punt es compta complet només si té una descripció coherent amb la font de main auditable i un enllaç verificable. Elements descrits únicament en talls obsolets o sense contrast complet es compten PARCIALS. No s'utilitza l'existència física d'un fitxer com a PASS.

| # | Element | Estat | Evidència i motiu |
|---|---|---|---|
| 1 | Identificador, nom, objectiu i abast | COMPLET I ACTUALITZAT | `README.md` + aquest inventari; creació R sense alterar la factura original |
| 2 | Actors i sistemes | COMPLET I ACTUALITZAT | `01-fitxa-auditoria-tracabilitat.md` + `intranet/SifRectificationAccess.php` i scopes SIF; operador UC005 separat d'aprovador UC074 |
| 3 | Precondicions i postcondicions | PARCIAL | repartides entre `13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md` i canvis posteriors, sense versió única al SHA actual |
| 4 | Flux principal | COMPLET I ACTUALITZAT | `2026-10-26-executor-rectificacio-complet.md` + `2026-10-27-integracio-main.md`, contrastats amb Command/InvoiceService de main |
| 5 | Alternatives | PARCIAL | recuperació, reús, múltiples originals i revisió estan dispersos; cobertura funcional global no consolidada |
| 6 | Errors i excepcions | COMPLET I ACTUALITZAT | 400/403/405/413/415/409/502 per fronteres corresponents; REVIEW/HOLD pre-AEAT; no són tots un mateix endpoint |
| 7 | Regles de negoci | COMPLET I ACTUALITZAT | política comuna `documentacio/06-compliment-aeat/` i gates de `FiscalCorrectionClassifier` |
| 8 | Entrades i sortides | COMPLET I ACTUALITZAT | endpoints i `RectificationCommandService::preview/confirm`; JSON i snapshots fiscal/actor |
| 9 | Estats i transicions | PARCIAL | models MAIN/FINAL del `02-uml-actual-final.md` són de 09/10 i no són el runtime actual |
| 10 | Dependències UC | COMPLET I ACTUALITZAT | UC074, UC007, UC009, UC055/078 i UC087 identificades en codi i decisions |
| 11 | Criteris d'acceptació | PARCIAL | presents en dossiers/PR, però no una checklist única post #1358 al SHA fixat |
| 12 | Casos límit | PARCIAL | hi ha proves de font canviada, replay, R òrfena i concurrència; no tots els casos jurídics/negoci validats |
| 13 | Matriu de proves funcionals | PARCIAL | runners i logs sí; manca correspondència exhaustiva de cas → prova real MySQL/TEST |
| 14 | Estat desenvolupament i validació | PARCIAL | merge selectiu acreditat, però documents anteriors el qualifiquen encara de candidata; hosting/AEAT no verificats |
| 15 | Referències a fitxers executables | COMPLET I ACTUALITZAT | secció 2 amb paths comprovats a main |

**Cobertura estricta anterior a aquesta PR: 8/15 = 53,3 %.** Els 7 parcials no es promocionen a «complets» només perquè aquesta PR documenti el risc. La cobertura post-PR només serà reavaluable després de revisió i integració.

## 2. Mapa del codi efectiu a main

| Tram | Implementació real | Contracte / invariant |
|---|---|---|
| Pantalla i permisos | `intranet/factura-tractament.php`, `intranet/InvoiceTreatmentWorkflow.php`, `intranet/SifRectificationAccess.php` | lectura separada d'execució; CSRF/rol, gestió d'UNKNOWN i no reenviament cec |
| Proxy intranet | `intranet/ajax/alumnes/sifRectificarFactura.php` | POST, normalització/validació de moneda i dades fiscals, pas a API interna |
| Aprovació fiscal UC074 | `sif/public/api/factures/classify-correction.php`, `sif/src/Service/FiscalCorrectionClassifier.php`, `FiscalCorrectionCaseExecutor.php` | HMAC i actor, proposta/aprovació, `expected_source_fingerprint` sota transacció/lock |
| API UC005 | `sif/public/api/factures/rectify.php` | POST signat; flags `rectification` i `fiscal_correction`; rol UC005; preview/confirm; errors no homogenis |
| Decisió aprovada | `sif/src/Service/FiscalCorrectionDecisionResolver.php` | tipus/mode/motiu aprovats, origen i política; no classificar legalment des del navegador |
| Preview i confirm | `sif/src/Service/RectificationCommandService.php` | fingerprint SHA256 del preview; revalidació de font fiscal sota lock; auditoria REQUESTED i terminal |
| Emissió atòmica | `sif/src/Service/ManualRectificationService.php` → `InvoiceService.php` → `RectificationRepository.php` | nova R/sèrie i registre fiscal; vincle R→original, estat RECTIFIED, auditoria terminal dins callback abans de commit |
| Dades originals/imports | `sif/src/Service/ManualRectificationPayloadBuilder.php` | data d'operació original, línies monetàries exactes, receptor/origen immutables, I/S |
| Registre AEAT | `sif/src/Aeat/FiscalMapper.php`, `sif/src/Aeat/RecordFactory.php` | mapper central del snapshot; no presentar `AeatRectificationMapper` com a camí únic actual |
| Cua AEAT | `sif/src/Service/FiscalQueueProcessor.php`, `RectificationSourceAeatSendGuard.php` | guard de TOTES les originals **abans** de l'intent/HTTP; HOLD REVIEW quan font no acceptable |
| PDF/QR | `InvoiceService::withPdfJob`, `RectificationCommandService`, worker documental compartit | es reutilitza el job PDF únic de l'emissor; XML AEAT va al pipeline fiscal, QR al PDF |

Persistència verificada **al codi i SQL**, no aplicada en BD: `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` defineix `factura`, `factura_linia`, `factura_rectificacio`, `factura_registres`, seqüències/estat de cadena i cues. `factura_rectificacio` té clau única per parell R/original i dues claus foranes. Reforç `sif/database/migrations/2026_10_04_000035_harden_rectification_visibility.sql`; altres migracions i esquemes evolucionen transversalment, sense certificar aquí ordre complet o equivalència amb `sif_dev`.

## 3. Contracte funcional verificat i fronteres

**Precondicions:** actor amb accés de lectura a la factura i capacitat específica d'execució UC005; decisió UC074 vàlida quan correspongui; flag/scope de cada capa habilitats; original i registre fiscal local coherents; aprovació, font, política, entorn i snapshot sense drift. En absència de dades fiables, error fail-closed, no nova R.

**Flux:** l'operador selecciona original → revisió/selecció d'aprovació UC074 → preview retornat pel servidor amb fingerprint → confirm explícit → original reconsultat sota lock → revalidació del fingerprint i font immutables → `issueInvoice` crea o reutilitza R i vincle dins el límit transaccional → auditoria terminal, registre/encadenament/cua fiscal i PDF job únic → confirmació/resum al canal. El `REQUESTED` no és prova de R emesa.

**Alternatives/guards:** resposta de confirm perduda → status/reconciliació d'una execució terminal exacta, no segon confirm automàtic; idempotència → mateix resultat R si la clau i font són coherents; drift → 409/repreview; R òrfena, autoenllaç, font AEAT no acceptada o fingerprints incomplets per múltiples originals → HOLD abans de l'HTTP fiscal. La factura rectificativa **no** crea automàticament un REFUND bancari.

**No inferir d'aquestes fonts:** disponibilitat de la UI en hosting (flags/pins), elegibilitat jurídica automàtica per R1/R3/R4, permisos d'usuaris reals, MySQL de producció, resposta AEAT ni PDF/QR visual real.

## 4. Matriu requisit → doc → diagrama → codi → prova → estat

| Requisit / invariant | Documentació | UML | Codi main | Prova en repo / evidència | Estat |
|---|---|---|---|---|---|
| Identificar original immutable i actor | `2026-10-27-integracio-main.md`, UC087 | seqüència nova | `ManualRectificationPayloadBuilder.php`, `SifRectificationAccess.php` | `run-uc087-rectification-identity-no-db.php` | PARCIAL: entorn no provat |
| Proposta aprovada amb font congelada | `2026-10-27-reconciliacio-main159.md`, UC074 | activitat/sequència noves | `FiscalCorrectionClassifier.php`, `FiscalCorrectionCaseExecutor.php` | `run-uc074-case-executor-no-db.php` | PARCIAL: MySQL pendent |
| Preview i confirm no divergent | `2026-10-26-executor-rectificacio-complet.md` | seqüència/estats nous | `RectificationCommandService.php` | `run-uc005-confirm-path-no-db.php`, `RectificationCommandServiceTest.php` | PARCIAL: MySQL |
| R vinculada i estat original | `13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md` | ER nou | `ManualRectificationService.php`, `RectificationRepository.php` | `ManualRectificationAtomicityTest.php` present, no execució actual | PARCIAL |
| Imports I/S i data original | contracte compartit AEAT | seqüència/ER | `ManualRectificationPayloadBuilder.php` | `run-uc005-original-operation-date-no-db.php`, `run-uc005-money-boundaries-no-db.php` | PARCIAL: cas real/fiscal |
| Sèrie/número, registre i hash | arquitectura SIF/AEAT compartida | component/ER | `InvoiceService.php`, `FiscalMapper.php`, `RecordFactory.php` | `run-uc005-confirm-path-no-db.php` | PARCIAL: BD/AEAT |
| Original AEAT acceptada abans de remissió | `14-guard-worker-totes-originals-2026-10-12.md` | seqüència nova | `RectificationSourceAeatSendGuard.php`, `FiscalQueueProcessor.php` | `run-uc005-aeat-guard-fakepdo-unit.php`, `FiscalQueueProcessorTest.php` | PARCIAL: transport |
| PDF únic, QR i custòdia | decisió compartida UC078, `2026-10-26-auditoria-consolidacio.md` | component nou | `InvoiceService::withPdfJob` | `run-uc005-document-handoff-no-db.php` | PARCIAL: PDF final |
| Recuperació/resposta perduda | `2026-10-26-composicio-i-recuperacio.md` | estats nous | `InvoiceTreatmentWorkflow.php` | `invoice-treatment-workflow-browser.test.cjs` | PARCIAL: crash real |
| Rectificativa ≠ devolució | `documentacio/06-compliment-aeat/uc005-efecte-fiscal-no-es-devolucio-2026-10-11.md` | cas d'ús nou | fronteres entre UC005/UC006 i `payment_transaction` | `run-uc005-money-boundaries-no-db.php` | PARCIAL: operació real |
| Autenticació i protecció | API UC005/UC074 i AGENTS | seqüència nova | `rectify.php` / proxy / scopes | `RectificationHttpEndpointTest.php` present | PARCIAL: hosting/RBAC real |
| Declaració responsable SIF global | `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md` | NO APLICABLE diagrama propi | no es genera per cada UC | esborrany, no subscripció acreditada | PARCIAL GLOBAL |

## 5. VeriFactu/SIF: obligacions, recomanacions i decisions internes

**Classificació:** **impacte fiscal directe**. UC005 emet una nova factura rectificativa, amb registre ALTA, numera, genera document i alimenta el SIF. És diferent de corregir un registre de facturació o anul·lar-lo, i diferent de registrar un moviment de cobrament/devolució.

**Obligacions reguladores aplicables al SIF global**, segons [RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [RD 1619/2012](https://www.boe.es/buscar/act.php?id=BOE-A-2012-14696) i [FAQ AEAT de procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html): factura/registre amb identificació i dades correctes, integritat i traçabilitat, empremta/encadenament segons mode/norma, conservació i remissió quan sigui aplicable, i declaració responsable de **cada versió del sistema**, no de cada UC. La FAQ diferencia R1–R5 i els modes I/S, i indica data d'operació de l'original. Cal validar els supòsits jurídics reals i l'elegibilitat fiscal amb la norma aplicable.

**Decisions internes, no prohibicions generals de l'AEAT:** exclusió temporal R2/R5/F3 segons abast de PrisMa, política d'aprovació manual UC074, ús de `source_fingerprint` SHA256, bloqueig de múltiples originals sense evidència per cadascuna, PDF job únic, separació de pagaments bancaris. Tot això s'ha de mantenir coherent i justificat, sense presentar la restricció del programari com una prohibició legal.

**Distinció fiscal explícita — originals en I/S:** la [FAQ oficial AEAT de procediments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html) descriu la identificació de la relació de factures rectificades al **registre fiscal de rectificativa** com a opcional per als exemples I i S que tracta. Això **no elimina** les obligacions aplicables a la factura rectificativa com a document ni les condicions específiques d'altres supòsits. PrisMa exigeix, **com a invariant intern d'integritat i traçabilitat**, relació persistent `factura_rectificacio`, identificació i verificació de l'original fiscal i control de totes les originals abans del transport. No atribuir aquesta restricció interna uniforme a l'AEAT com si fos una regla general de camp XML obligatori. Els supòsits fiscals reals continuen **PENDENT VALIDACIÓ FISCAL**.

**Evidència present:** `FiscalMapper`/`RecordFactory`, `InvoiceService`, `FiscalQueueProcessor`, `factura_registres`, `fiscal_chain_state`, `fiscal_queue`, `sif_audit_event`, `factura_documents`/outbox documental compartit. **No verificat:** contingut físic de `sif_dev`, hashes reals en MySQL, resposta AEAT TEST/PRE/PROD, PDF/QR produït i llegit, custòdia efectiva, exportacions, modalitat SIF real al hosting, compatibilitat amb totes les causes reals.

**Declaració responsable:** existeix en `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`, marcada **BORRADOR 1.0.0 / NO SUSCRIBIR**. No hi ha acreditació en aquesta auditoria d'una declaració signada i visible a la versió desplegada. No cal fer-ne una per UC005; cal vincular la UC a la documentació i als components de **SIF PrisMa** quan es tanqui la versió.

### 5.1. Contrast amb fonts oficials consultades el 29/10/2026

- [BOE — RD 1007/2023, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): el text consultat indica com a darrera actualització publicada **03/12/2025**. Els articles 9–12 regulen els registres d'alta/anul·lació, empremta/encadenament i altres requisits segons el tipus de sistema; l'article **13** exigeix la declaració responsable del **sistema en cada versió**, visible i conservada, **no** una declaració individual de UC005.
- [BOE — Ordre HAC/1177/2024, especificacions tècniques](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): desenvolupament del SIF i codis de factura R1–R5. La identificació del tipus fiscal és una obligació dels registres aplicables; els supòsits concrets s'han de justificar.
- [AEAT — FAQ VERI*FACTU, procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html): diferencia I (diferències, sense emplenar els camps addicionals de base/quota rectificada) i S (substitució, amb imports rectificats quan correspon); explicita l'**opcionalitat d'identificar les factures rectificades al registre** en els exemples tractats i la data d'operació original. Això és diferent de l'exigència **interna** de la taula `factura_rectificacio` a PrisMa, que serveix d'integritat i traçabilitat.
- La FAQ AEAT inclou també **exemples de rectificació d'una rectificativa prèvia**; si PrisMa bloqueja un determinat perfil R→R és una **restricció funcional o de validació fiscal pròpia**, no una prohibició general deduïble d'aquestes FAQ. No s'habilita cap perfil amb aquesta anotació.

**Abast del contrast:** lectura de fonts oficials i comparació documental, sense dictamen fiscal individual ni prova del desplegament. No es dedueix cap data nova d'obligatorietat de les hipòtesis de calendari que no estiguin formalment reflectides als textos oficials verificats. La declaració global de PrisMa continua en **BORRADOR / NO SUSCRIBIR** i requereix revisió separada.

## 6. UML existent, vigència i paquet proposat

`02-uml-actual-final.md` **existeix a main** i inclou diagrames Mermaid de casos d'ús, classes, seqüència, activitat, estats i components, però fixa `main@21aca531...` de 09/10. La representació del camí `AeatRectificationMapper` i diversos avisos de PR «no integrada» són **històrics** després de #677 i #1358. No s'elimina ni es presenta com a vista real del SHA 29/10.

**Diagrames necessaris (6):** casos d'ús (separació UC074/005/007), activitat (decisions/errors/reintents), seqüència (actor/proxy/SIF/BD/AEAT/PDF), estats (aprovació i confirmació/AEAT), components (responsabilitats) i ER (vincle R/original). **Desplegament propi UC005:** NO APLICABLE; usar arquitectura i entorns SIF compartits. La vista corregida és [UML runtime main 29/10](2026-10-29-uml-runtime-main.md), **només en aquesta PR documental**.

**Cobertura UML integrada a main al tall:** 0/6 models acreditats com a fotografia **actual** de totes les fronteres de #1358; 6 tipus tenen representació històrica però es classifiquen DESACTUALITZATS per al SHA actual. **Cobertura proposada per aquesta PR:** 6/6 diagrames estàtics actualitzats, subjectes a revisió i merge. No són proves d'execució.

## 7. Incoherències materials i pendents

1. El `README.md` **de main auditat** manté la frase «font canònica actual 10/10» i estats històrics de #366/#381/#500/#502; a **aquesta PR #1416** s'ha afegit un únic avís inicial de 29/10 que fixa el SHA, l'enllaç a l'auditoria/UML i el tractament històric d'aquests rètols. La resta de les 92 línies originals romanen intactes.
2. `02-uml-actual-final.md` barreja MAIN de 09/10 i FINAL #218 no fusionada; la ruta de mapper antiga no ha de passar per executable principal actual.
3. `2026-10-26-*.md` i `2026-10-27-reconciliacio-main159.md` afirmaven legítimament «només candidata» en el seu tall; ara s'han de marcar com a fotos històriques, sense reescriure l'evidència.
4. PR #880/#1296/#1322/#1333 continuen DRAFT encara que deltes concrets s'han integrat per #1358. Ni «tot pendent» ni «tot fusionat» és correcte.
5. Les suites i fitxers MySQL existeixen, però les 43 execucions registrades i comprovades a `results.json` són proves locals sobre SQL modelat/SQLite o transport sintètic; CI no té PASS remot verificat. **Proves de concurrència/locks/durabilitat amb MySQL i AEAT real pendents**. L'únic blob que ha canviat després de la integració és `FiscalCorrectionCaseSource.php` (35/36 encara exactes), i les proves històriques no s'atribueixen al seu nou SHA.
6. Manca el postflight de schema/migracions executades i custòdia PDF/QR en hosting; documentar-ho com a **no verificable**, no afirmar absència de codi.
7. **PENDENT VALIDACIÓ FISCAL** dels casos reals (R1/R3/R4, I/S, originals múltiples, descomptes, USOC); les polítiques del projecte no substitueixen assessorament ni prova normativa.
8. Els documents compartits poden cobrir l'obligació SIF; no cal duplicar declaració responsable ni polítiques de hash/QR a la carpeta UC005.
9. `README.md` té edicions alternatives a les PR DRAFT #880 i #1322; s'han inspeccionat ambdós HEAD abans d'afegir **només una capçalera** al README base de main, preservant-ne la resta exactament. Les PR propietàries **no han estat modificades ni integrades**; en una fusió posterior cal conservar aquest avís i fer una conciliació tres vies dels seus continguts sense pèrdua documental.

### Matriu d'inventari documental (fitxer / acció)

| Àrea | Element | Estat al main auditat | Evidència | Acció |
|---|---|---|---|---|
| Governança | AGENTS/protocol/decisió UC005 | COMPLET I ACTUALITZAT | `AGENTS.md` i `00-control/01-governanca/` | cap duplicació |
| Dossier | README d'estats al main auditat | DESACTUALITZAT a main; avís **NOMÉS EN PR** | `UC-005/README.md` de main i capçalera de #1416 | conservar avís durant la conciliació amb #880/#1322 i integrar després de revisió |
| Dossier | fitxa funcional | PARCIAL | `01-fitxa-auditoria-tracabilitat.md` | vincular inventari actual |
| Dossier | revisió implementació #1358 | PARCIAL | `2026-10-27-integracio-main.md` | integrar postmerge SHA i proves |
| Codi/API | contractes PHP i API | PARCIAL | `rectify.php`, `classify-correction.php`, proxy | completar taula formal per acció/error |
| UML | principal de 09/10 | DESACTUALITZAT | `02-uml-actual-final.md` | conservar històric, nou model |
| UML | fotografia 29/10 | ABSENT a main | `2026-10-29-uml-runtime-main.md` d'aquesta branca | revisar PR i integrar |
| Fiscal | decisió R/S/anul·lació | COMPLET I ACTUALITZAT | `documentacio/06-compliment-aeat/` | reutilitzar |
| Fiscal | declaració responsable global | PARCIAL | esborrany pendent de validació | tancament del SIF, no de la UC |
| BD | DDL versions i model | PARCIAL | `sif/database/migrations/` | postflight read-only a l'entorn |
| Proves | 43 runners locals (31 PHP, 8 CJS, 4 Python) registrats amb exit=0 | COMPLET I ACTUALITZAT com a evidència HISTÒRICA | `documentacio/05-proves-i-evidencies/UC-005/2026-10-27-main-integration/results.json` i `README.txt` | No atribuir a execució nova del SHA actual; verificar MySQL i entorn separat |
| Validació | MySQL, PRE/AEAT, UI real, PDF/QR | NO VERIFICABLE | sense acta d'execució d'entorn en aquest tall | QA independent |
| Històric | antiga UC005/PR218 | DESACTUALITZAT com a font vigent | `documentacio-pendent-validacio/` i #218 | conservar, no copiar |

## 8. Contracte funcional actual, alternatives i criteris d'acceptació (complement de traçabilitat)

**Font d'aquest annex:** lectura estàtica de `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` i de les evidències exactes del 27/10. Aquest apartat consolida els punts 3, 5, 9, 11, 12 i 13 de l'inventari, però **no converteix els tests no executats en PASS** ni certifica l'elegibilitat fiscal dels supòsits reals. Els contractes de cada capa s'han de llegir independentment.

### 8.1. Precondicions i postcondicions, per frontera

| Frontera | Precondicions comprovades en codi | Postcondicions i límits |
| --- | --- | --- |
| Consulta / INTRANET (UC007) | Relectura i autorització per objecte; origen i UUID de factura iguals al de la vista | Retornar context autoritzat. La consulta no genera ni aprova rectificatives |
| Proposta / aprovació (UC074) | Rol/scope UC074, política i entorn, dades correctores i causa explícita, evidència fiscal original verificable | Decisió persistent vinculada a original i font; un `APPROVED` **no** és una factura R ni un reemborsament |
| Proxy INTRANET UC005 | POST, bandera UI habilitada, sessió/rol, same-origin, CSRF, JSON, UUID i event UC074 vàlids | Envia `preview`/`confirm` a PAY/SIF amb actor i signatura interna; errors tècnics SIF 401/5xx es projecten com 502 sense donar un fals ACK |
| API UC005 SIF | POST signat HMAC amb protecció de replay, rol/scope UC005 separat del rol UC074, flag d'execució i `classification_event_uuid` | Resol la decisió UC074, no accepta tipus fiscal/any/AEAT directament del navegador; deriva la classificació autoritativa |
| Preview / confirm SIF | Original i registre fiscal coherents, font i política aprovades, imports i línies fiscalment interpretables, `expected_fingerprint` de 64 hex a confirm | Preview retorna fingerprint; confirm emet/reutilitza R només amb revalidació de la font; drift provoca conflicte sense certificar una emissió nova |
| Emissor / persistència | Clau d'idempotència, original fiscal immutable, bloquejos i transacció; `beforeCommit` sobre l'original | Graf de nova R o reutilització, registre fiscal, cua i job PDF compartit, relació `factura_rectificacio`, estat funcional original, auditories terminals en commit. El registre `REQUESTED` previ **no** és emissió |
| Cua / AEAT (UC009) | Claim i payload immutable; guard UC005 de **totes** les originals previ a begin/send | Pot passar a `REVIEW`, `RETRY`, `SENT` o `DEAD_LETTER`; l'estat AEAT real i el PDF segueixen cicles asíncrons independents |

Fonts: `intranet/InvoiceTreatmentWorkflow.php`, `intranet/ajax/alumnes/sifRectificarFactura.php`, `sif/public/api/factures/rectify.php`, `sif/src/Service/RectificationCommandService.php`, `sif/src/Service/ManualRectificationService.php`, `sif/src/Service/InvoiceService.php`, `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Repository/FiscalQueueRepository.php`. Veure el [diagrama de seqüència i estats del SHA auditat](2026-10-29-uml-runtime-main.md).

### 8.2. Accions i contractes API sense barrejar canals

| Acció | Canal/capa | Entrades indispensables | Sortida o error que cal provar |
| --- | --- | --- | --- |
| `propose` | `InvoiceTreatmentWorkflow::dispatch` | `action, uuid_factura, billing, facts` | Proposta del servidor `PROPOSED`; dades no autoritzades o alienes rebutjades |
| `approve` | Workflow + UC074 SIF | `confirmed=true, proposal_uuid` resolt al servidor i token vigent | `APPROVED` només si és una proposta vàlida i hi ha autorització |
| `context`, `status`, `load_approved` | Workflow → API/cas | `uuid_factura` i context autoritzat | Recuperació de decisió/executat; fallback a context UC005 si l'executor no pot llegir el selector UC074 |
| `preview` | Workflow/proxy → `rectify.php` | `uuid_factura`, `correction`, `classification_event_uuid`; `view_token` a la UI | `fingerprint` del SIF i import fiscal; vista `PREVIEWED`, caducitat de canal 300 s |
| `confirm` | Workflow/proxy → `rectify.php` | Mateixa font i classificació, `confirmed=true`, `view_token`, `expected_fingerprint` | `uuid_factura`, `num_visible`, audit/resultat; UI `COMMITTED` o `UNKNOWN` si l'ACK no s'acredita |

A la **API interna SIF** `rectify.php` també hi ha accions UC074 `propose_recipient_correction`, `approve_proposal`, `proposal_status`, `approved_rectification_context` i `approve_classification`, governades per scopes i flags diferents. No inferir que les accions UI són paràmetres equivalents del proxy UC005. El proxy `sifRectificarFactura.php` només admet `preview` i `confirm`. El mapa exacte de permisos l'ha de completar una prova RBAC en entorn.

### 8.3. Alternatives, excepcions i casos límit

| ID | Situació / alternativa | Comportament de codi o invariant de referència | Estat d'evidència |
| --- | --- | --- | --- |
| AL01 | Petició equivalent repetida | `InvoiceService` cerca idempotència amb lock i retorna el resultat existent; el callback torna a comprovar l'original | Runner local sintètic; MySQL multiprocés pendent |
| AL02 | Mateix identificador amb payload discordant | No emetre una segona R silenciosament; comprovar conflict/fail-closed de la petició real | Test d'integració MySQL pendent |
| AL03 | Decisió UC074 absent, expirada o amb política/entorn diferent | No emetre, demanar aprovació o reclassificació | Proves pures i de workflow; rol real pendent |
| AL04 | Font fiscal alterada entre preview i confirm | `expected_fingerprint` comparat amb preparació i relectura sota lock; 409 si hi ha deriva | Prova sintètica present; concurrència real pendent |
| AL05 | Segona pestanya, token de vista obsolet o preview caducat | Bloqueig 409 i nova lectura/preview, sense emetre amb estat antic | `InvoiceTreatmentWorkflow.php`; HTTP/browser sintètics |
| AL06 | ACK de confirm perdut | UI `UNKNOWN`, reconsulta de decisió i audit terminal correlacionat; cap segon confirm automàtic | Proves de workflow conservades; tall de xarxa real pendent |
| AL07 | Original AEAT no acceptada, òrfena, autorreferenciada o amb evidència insuficient | Guard pre-transport; `REVIEW` abans de ledger/HTTP | 29 proves FakePDO documentades; AEAT TEST pendent |
| AL08 | Rectificació amb diverses originals | Guard exigeix evidència i fingerprint de cadascuna; no afirmar que el productor accepta qualsevol variant fiscal | FakePDO present; MySQL i aprovació fiscal pendents |
| AL09 | Diferències I / substitució S | I representa efecte diferencial; S representa import final corregit (no delta negatiu), calculat sobre original immutable | Confirmació/mapper sintètics; fiscalitat dels casos reals pendent |
| AL10 | Dades fiscals d'entrada incompletes, moneda amb subcèntims o receptor divergent | Rebuig de dades no fiables i no inferir identificador fiscal d'un domicili | Proves no-DB monetàries/UC087; PRE pendent |
| AL11 | Fallada d'auditoria terminal o d'enllaç R→original | Callback abans del commit: fallada força rollback del graf nou | Test sintètic 183 PASS; MySQL real pendent |
| AL12 | Factura R i devolució bancària | Rectificar no genera per si mateix una `payment_transaction` de REFUND | Separació contractual UC005/006; prova bancària no aplicable a l'emissió R sola |
| AL13 | F2, F3, R5, R→R, zero, packs, grups, USOC i descomptes | No generalitzar l'elegibilitat; aplicar només política i variants explícitament acreditades; `PENDENT VALIDACIÓ FISCAL` quan sigui aplicable | Matrius i issues #528/#734; acceptació fiscal global pendent |

**Precisió:** la classificació `R1` no es pot deduir d'una fallada de dades. Tampoc no s'ha d'afirmar que tota R successiva sobre una original està prohibida: alguns callers apliquen restriccions addicionals, mentre el servei genèric pot admetre una nova rectificació subjecta al contracte aprovat. El moviment econòmic és d'altres UC.

### 8.4. Matriu de proves funcional documentada i gates que resten

Els noms de fitxer són els de les proves, **no pas certificats d'execució nova**. El control AC13 s'ha incorporat en la reauditoria de 02/11; els dotze primers corresponen a l'inventari del tall anterior. La columna «27/10» es basa en [results.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/results.json) i els logs corresponents.

| Criteri | Test/evidència del repositori | Evidència 27/10 | Prova física o fiscal que resta |
| --- | --- | --- | --- |
| AC01 · Confirm crea R/relació/registres coherent | `sif/tests/run-uc005-confirm-path-no-db.php` | exit=0; 183 comprovacions al log | MySQL 8.4 amb `TestDatabase::fresh` sobre BD aïllada |
| AC02 · Mateixa clau no duplica R | Mateix runner i `ManualRectificationConcurrencyTest.php` del runner MySQL | Reutilització sintètica | Dues transaccions PDO reals, bloquejos i rollback |
| AC03 · Font modificada es rebutja | `run-uc005-source-guard-pure.php` i `run-uc005-confirm-path-no-db.php` | exit=0 | MySQL entre preview/commit, zero graf nou |
| AC04 · UC074 font/política i actor aprovador | `run-uc074-approval-snapshot-no-db.php`, `run-uc074-case-executor-no-db.php` | exit=0 | RBAC, HMAC, política, revocació i dues sessions HTTP reals |
| AC05 · I/S, imports exactes i data operació | `run-uc005-money-boundaries-no-db.php`, `run-uc005-original-operation-date-no-db.php` | exit=0 | XML/XSD i casos fiscals acceptats |
| AC06 · Receptor original immutable | `run-uc087-rectification-identity-no-db.php` | exit=0 | Original NIF/IDOtro i política fiscal internacional |
| AC07 · AEAT no surt sense font acceptable | `run-uc005-aeat-guard-fakepdo-unit.php` | exit=0; 29 comprovacions | Worker MySQL zero intent/HTTP + AEAT TEST |
| AC08 · PDF únic, QR i custòdia | `run-uc005-document-handoff-no-db.php`, `run-pdf-fiscal-unit.php` | exit=0 | PDF/QR final llegit, bytes/hash i ACL privada |
| AC09 · UNKNOWN i recuperació exacta | `intranet/tests/invoice-treatment-workflow.test.cjs`, `invoice-treatment-status.test.cjs` | exit=0 | Tall real de resposta, reinici i consulta persistent |
| AC10 · API i proxy deneguen accés insegur | `intranet/tests/test-invoice-treatment-workflow-http.py`, `sif/tests/Integration/RectificationHttpEndpointTest.php` | HTTP local sintètic exit=0; test MySQL definit | HMAC/CSRF/sessió/origen/per-objecte real |
| AC11 · R1/R3/R4 i packs/grups/USOC | `run-uc005-confirm-path-no-db.php` + dossier fiscal compartit | Parcial segons fixtures | Decisió fiscal per variant + MySQL/XML/AEAT, no declarar GO global |
| AC12 · Declaració, versió, conservació | Declaració responsable global en esborrany i arquitectura documental compartida | No acredita versió signada | Declaració del SIF vigent, proves de conservació, exportació i traça |
| AC13 · CLI excepcional en LOCAL/DEV/TEST | `sif/tests/run-uc005-cli-safety-pure.php` i `RectificationCliExecutionPolicy.php` | `exit=0`; log CLI **17 PASS / 0 FAIL**, amb PRE/PROD bloquejats i emissió sense opt-in rebutjada | Inspecció de configuració i permisos reals sense executar emissió; mai acreditar autorització UC074 a la via CLI |
| AC14 · Cicle de vida d'auditoria REQUESTED/terminal/FAILED | `RectificationCommandService.php` i `sif/tests/Integration/RectificationCommandServiceTest.php` | Prova de `REQUESTED` definida; runner local de confirm cobreix audit terminal i rollback amb BD simulada | Verificar amb MySQL transaccional: REQUESTED previ, SUCCEEDED/REUSED dins commit, FAILED best effort, fallada del mateix auditor i fallades anteriors a REQUESTED |

**Interpretació de l'acceptació:** la fitxa de proves està documentada, però els casos AC01–AC14 **no estan globalment ACCEPTATS** perquè falta execució real o validació fiscal. La suite `sif/tests/run-uc005-tests.php` s'ha localitzat a main però no s'ha executat en aquesta auditoria. Els 43 exit=0 són evidència històrica amb SQL modelat/SQLite, no el gate d'acceptació MySQL.

### 8.5. Matriu breu d'errors HTTP per frontera

| Resposta | Frontera i comprovació observada | Límit |
| --- | --- | --- |
| 400 | JSON invàlid al proxy o API SIF | No pressuposa mateixa forma d'error |
| 401 | Autenticació API interna no vàlida | El proxy pot transformar 401 del SIF en 502 |
| 403 | Flag, scope o autorització rebutjada | No acredita permisos reals sense prova |
| 405 | Mètode diferent de POST | Proxy i API SIF |
| 409 | Token desfasat, fingerprint/decisió/font divergent o execució incerta | No reintentar confirm automàticament |
| 413 | Cos de petició superior al límit de 1 MiB | Límit llegit a `rectify.php` |
| 415 | `Content-Type` no JSON | Validació del proxy INTRANET |
| 422 | Dades/UUID, moneda, acció o fingerprints invàlids | `SifException::validation` retorna 422 |
| 502 | Fallada de pont o resposta SIF no fiable | No interpretar com a rollback cert; revisar estat |
| 503 | Servei SIF indisponible quan es retorna aquesta excepció | Separar indisponibilitat de validació fiscal |

**Navegabilitat actualitzada a la PR (no a main):** `UC-005/README.md` de main continua contenint referències datades del 10/10, però en aquesta PR s'hi ha incorporat un avís **additiu i reversible** amb enllaços a l'auditoria i a l'UML del SHA 29/10. No s'han eliminat ni reescrit documents històrics. Les versions alternatives #880/#1322 continuen obertes; cal mantenir l'avís nou quan es conciliïn i **no fusionar-les en bloc**.

### 8.6. Reavaluació prudent de cobertura

La base auditada de **8/15 (53,3%)** mesurava els documents integrats a main **abans de #1416** i es manté per comparabilitat. Aquest annex aporta la descripció actual de pre/postcondicions, alternatives, estats, criteris i matriu de proves **a la PR**, però no prova que els 7 elements parcials siguin materialment complets i integrats: la coherència global amb els fronts #880/#1322, la integració del nou índex a main, la prova amb MySQL, la fiscalitat real i les evidències d'entorn continuen pendents.

**Classificació:** `DOCUMENTACIÓ PARCIAL` al main auditat; documents revisats `PREPARATS EN PR #1416`; no `DOCUMENTACIÓ COMPLETA` ni `DESENVOLUPAMENT/VALIDACIÓ COMPLETS` per aquest canvi.


## 9. Criteris de tancament

- **DOCUMENTACIÓ COMPLETA:** fitxa/índex actualitzats a un únic SHA, diagrames actualitzats, contractes i matriu traçables, coherència revisada i documents integrats a main. **No acreditada**.
- **DOCUMENTACIÓ PREPARADA:** nous documents d'aquest lot publicats en PR sense merge, però els pendents d'índex/acceptació i QA continuen oberts.
- **DOCUMENTACIÓ PARCIAL:** qualificació global actual de la UC: hi ha documents desactualitzats, matriu de proves de món real no completada i índex pendent de reconciliació.
- **DESENVOLUPAMENT:** codi del circuit selectiu a main per #1358; no confondre amb completitud de tots els supòsits o validació d'entorn.
- **DESPLEGAMENT:** no verificat.
- **Acció documental següent:** revisar el README amb avís additiu de #1416, conciliar els futurs canvis de #880/#1322, verificar enllaços i integració documental amb autorització separada; després, validació per evidències reals sense modificar el codi funcional.

**Veredicte d'aquest tall:** **PARCIAL**. Aquesta PR aporta una nova auditoria i models versionables, **no** autoritza un canvi d'estat funcional ni el tancament legal del SIF.

## 10. Revalidació posterior — 02/11/2026 (sense execució de tests)

**Tall nou del repositori:** `main@dd9fb575890413e0dae155faa0a2c60c76aef890` (merge #1448 de 02/11). Aquest SHA és posterior al SHA **immutable** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` auditat als apartats 0–9; no es reescriu retrospectivament l'evidència de 29/10. El nou main és 158 commits per davant del tall fixat. La PR #1416 segueix amb base de 29/10, en esborrany i sense merge; cal reconciliar qualsevol nova modificació del mateix perímetre abans d'integrar-la.

### 10.1. Contrast de blobs i límit del que acredita

S'ha rellegit el manifest canònic [selected-sources.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/selected-sources.json) i s'han comparat individualment les **36 rutes** amb `main@dd9fb575`:

- **35/36 blobs coincidents** amb les fonts seleccionades per #1358, sense noves divergències en aquestes rutes respecte de la revisió de 29/10.
- **1/36 diferent**: `sif/src/Service/FiscalCorrectionCaseSource.php`, blob esperat `3bf0b6ddc73e58d792ca929a63e88b7def5c7bbb` i blob de main `c792227dd2688ef5881c936403c216b4853925fd`. És el delta compartit de **UC-076** sobre la derivació de `subsanation_kind`, no una prova de regressió o de PASS.
- Contrastats fora del manifest i **immutables respecte del 29/10**: `ManualRectificationService.php`, `InvoiceService.php`, `RectificationRepository.php`, `FiscalQueueProcessor.php`, `RectificationSourceAeatSendGuard.php`, `FiscalQueueRepository.php`, `InvoiceTreatmentWorkflow.php`, `sif/tests/run-uc005-tests.php` i els dos documents anteriors `UC-005/README.md` i `2026-10-27-integracio-main.md` a main.
- Dues modificacions d'INTRANET detectades fora del manifest (`intranet/sif-verifactu.php` i `intranet/js/sif-verifactu.js`) passen de rutes absolutes a **rutes relatives** de panell; la inspecció de les diferències no les situa com a punts d'entrada de confirmació d'UC005.

**Límit:** el compare global de main inclou 158 commits i l'API pot limitar el llistat de fitxers comparats. Aquest contrast **no és una auditoria exhaustiva de tots els fitxers modificats** ni certifica que totes les dependències del SIF continuïn sense alteracions. Acredita únicament els blobs/fitxers efectivament inspeccionats. L'estat desplegat continua NO VERIFICABLE.

### 10.2. Normativa oficial verificada de nou el 02/11

- [BOE — RD 1007/2023, consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): el portal mostra com a **última actualització publicada el 03/12/2025**. La disposició final quarta continua indicant **01/01/2027** per al col·lectiu de l'art. 3.1.a) i **01/07/2027** per a la resta de l'art. 3.1. No presentar una proposta d'ajornament a 2028 com a modificació normativa vigent sense BOE posterior.
- [AEAT — FAQ procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html): actualitzada a **21/10/2026**; diferencia R1–R5 i modalitats I/S, data d'operació original i la identificació opcional de factures rectificades **al registre** dels supòsits descrits. L'enllaç obligatori propi de PrisMa no s'ha de confondre amb una obligació general d'un camp XML.
- [AEAT — FAQ declaració responsable](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html): la responsabilitat és del productor del **SIF** i correspon a **cada versió**, no a cada UC; es requereix incorporació al producte i conservació de les declaracions exigibles. El document global de PrisMa segueix en estat de **BORRADOR / NO SUSCRIBIR**, sense certificat de desplegament.

Aquestes fonts no resolen per si soles l'elegibilitat dels supòsits fiscals reals d'UC005: **PENDENT VALIDACIÓ FISCAL**. No s'ha tramès res a l'AEAT.

### 10.3. Cobertura documental i decisió de tancament

- **A main:** la línia base del 29/10 segueix en **8/15 = 53,3 %** de controls documentals estrictament complets en aquell tall; la PR #1416 encara **no** és a main.
- **A la candidata #1416:** els **15/15 punts tenen un apartat o una referència** amb el contracte, les alternatives, el seu estat i/o l'evidència. Aquesta és una **cobertura de presència i navegació, no un 100 % de completitud verificada**: queden pendents revisió editorial de les interdependències, acceptació del paquet, integració a main i evidències reals d'entorn/fiscalitat per a diversos supòsits.
- **UML:** els sis diagrames Mermaid nous són a la PR, no a main; no es dupliquen els històrics ni es crea un desplegament específic d'UC005.
- **Proves:** no s'ha executat PHP, MySQL, navegador real, AEAT, PDF/QR o HTTP en aquesta revalidació. Els 43 `exit=0` del 27/10 romanen evidència local acotada a la composició d'aleshores.

**Veredicte:** DOCUMENTACIÓ PARCIAL A MAIN / PAQUET DOCUMENTAL PREPARAT A LA PR #1416, **sense GO funcional, fiscal ni de desplegament**. Les divergències entre dates no s'han de resoldre reescrivint captures històriques; qualsevol actualització posterior s'ha de fixar al seu SHA.

### 10.4. Frontera CLI de desenvolupament — no confondre amb aprovació UC074

Els scripts **legacy** `sif/scripts/preview-manual-rectification.php` i `sif/scripts/process-manual-rectification.php` no utilitzen la mateixa frontera d'aprovació humana que l'API UC005. Abans de carregar la connexió de BD invoquen `RectificationCliExecutionPolicy::assertAllowed()`. Contracte inspeccionat a `main@dd9fb575890413e0dae155faa0a2c60c76aef890`:

| Punt d'entrada | Autorització/classificació | Entorns i tipus | Evidència i limitació |
| --- | --- | --- | --- |
| HTTP INTRANET → SIF `rectify.php` | Sessió/CSRF i autorització per objecte al canal; HMAC/replay/rol UC005 al SIF; aprovació persistent UC074 amb fingerprint sota lock | Flags UC005/UC074 i tipus/mode decidits pel servidor | Flux canònic UC005; proves locals, sense E2E amb entorn real |
| CLI `preview-manual-rectification.php` | Política de CLI, **sense aprovació humana UC074** | Només `LOCAL/DEV/TEST`; tipus `R1/R3/R4`, motiu, mode i referència explícits | Dry-run de desenvolupament; no acredita classificació fiscal |
| CLI `process-manual-rectification.php` | Mateixa política prèvia a connexió; invoca `ManualRectificationService` directament, **sense `RectificationCommandService::confirm`** | Només `LOCAL/DEV/TEST`, més `SIF_UNCLASSIFIED_RECTIFICATION_CLI_ENABLED=1` per emetre; **PRE/PROD rebutjats fins i tot amb opt-in** | Excepció de desenvolupament, no canal operatiu de facturació |

`ManualRectificationPayloadBuilder::forOriginalInvoice()` manté el default intern `R1` quan el caller no aporta tipus. **No equival a permetre R1 implícit a l'API:** `RectificationCommandService::prepare()` retira el tipus del caller i imposa el de la decisió UC074, mentre que `RectificationCliExecutionPolicy` exigeix tipus explícit abans d'invocar el builder. El default del component de baix nivell **no és una aprovació de negoci**.

La política CLI comprova `config['env']` i l'opt-in. Aquesta revisió estàtica **no certifica** configuració real del hosting, absència d'accés a dades reals a DEV ni impossibilitat d'ús indegut fora del SIF versionat. Cal una verificació **sense emissió** de configuracions i desplegament, mantenint els scripts restringits.

**Traçabilitat:** `sif/src/Service/RectificationCliExecutionPolicy.php`, `sif/scripts/preview-manual-rectification.php`, `sif/scripts/process-manual-rectification.php`, `sif/src/Service/ManualRectificationPayloadBuilder.php`, `sif/src/Service/RectificationCommandService.php`, `sif/tests/run-uc005-cli-safety-pure.php`. `results.json` de 27/10 conserva `exit=0` del test CLI; no s'ha reexecutat ni s'ha provat amb MySQL/hosting.

**Estat:** frontera i codi **VERIFICATS ESTÀTICAMENT**, proves locals històriques, verificació d'entorn **PENDENT**. Cap canvi funcional, flag, DDL o enviament AEAT.

### 10.5. Auditoria no és un sol estat persistent: REQUESTED, terminals i FAILED

**Codi contrastat a `main@0654d87f1fc8b04aba96ddbe10086393998ee27f`:** `sif/src/Service/RectificationCommandService.php`, especialment `confirm()` (aprox. línies 74–278) i `appendFailureAudit()` (aprox. línies 453–475), més `intranet/InvoiceTreatmentWorkflow.php`. Els seus blobs inspeccionats continuen idèntics als del tall del 29/10. El `REQUESTED` s'intenta afegir abans d'entrar al bloc `try` d'emissió. El resultat terminal de la factura `SUCCEEDED` o `REUSED` es desa com **un altre esdeveniment** de `sif_audit_event` dins del callback `beforeCommit`. El `FAILED` es procura registrar després d'una excepció de l'emissor, però aquest registre d'error és **best effort** i una segona excepció d'auditoria es captura silenciosament per preservar l'excepció inicial.

| Moment | Registre/event | Límits i interpretació |
| --- | --- | --- |
| Validació prèvia de fingerprint/actor/source | Pot haver-hi un rebuig **abans** de `REQUESTED` | No exigir sempre un `REQUESTED` quan la petició es rebutja en la preparació |
| Després de preparar confirm i abans de l'emissió | `RECTIFICATION_CONFIRM / REQUESTED` sobre UUID original | És evidència de petició, **no** de nova R fiscal ni de commit |
| Dins del callback transaccional de l'emissor | `RECTIFICATION_CONFIRM / SUCCEEDED` o `REUSED` sobre UUID rectificativa | El resultat és coherent amb el commit quan la transacció acaba; no confondre amb ACCEPTED AEAT, PDF READY ni REFUND |
| Excepció durant l'emissió | S'intenta `RECTIFICATION_CONFIRM / FAILED` sobre UUID original | Pot no existir si també falla la inserció de l'auditoria; no certificar per defecte un `FAILED` durable |
| Resposta HTTP perduda després de commit | UI `UNKNOWN`; consulta de l'ACK terminal correlacionat | Un error/timeout del canal no demostra rollback; no repetir confirm a cegues |

**Incoherència documental corregida:** el diagrama d'estats UC005 anterior a aquesta revisió mostrava només `REQUESTED`, `SUCCEEDED` i `REUSED`, ometia `FAILED` i podia suggerir una transició d'estat de fila. S'ha corregit a [UML runtime 29/10](2026-10-29-uml-runtime-main.md) i el control **AC14** exigeix verificar el camí d'error en MySQL i les fallades d'auditoria.

**Evidència existent i gap:** `sif/tests/Integration/RectificationCommandServiceTest.php` inclou comprovació del registre `REQUESTED`; `sif/tests/run-uc005-confirm-path-no-db.php` cobreix el resultat terminal i rollback en memòria (log 27/10: 183 PASS, no MySQL). **No s'ha executat una nova prova** i no s'ha acreditat en aquesta revisió una suite específica completa de `FAILED` best effort en MySQL/concurrència. No afegir una afirmació «auditoria d'error sempre garantida» al dossier, al diagrama o als criteris d'acceptació.

### 10.6. Control de vigència (02/11/2026)

`main@0654d87f1fc8b04aba96ddbe10086393998ee27f` és un nou SHA posterior al tall `dd9fb575`. S'han rellegit al nou SHA **10 fitxers** de nucli UC005 i dependències directes (comanda, emissor, cua AEAT, repositori de rectificatives, proves, workflow, política CLI i índex), amb els **mateixos blobs** documentats en el tall anterior per aquests fitxers. Això no vol dir que tot el repositori ni tots els 36 blobs de #1358 s'hagin comparat de nou al nou SHA, ni és una execució funcional. No s'ha modificat cap executable en aquesta PR.

**Veredicte persistent:** documentació de #1416 preparada per revisió, documentació de `main` encara parcial mentre la PR no estigui fusionada, validació de l'AEAT/hosting i fiscalitat real pendents.
