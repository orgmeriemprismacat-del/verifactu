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

## 6. UML existent, vigència i paquet proposat

`02-uml-actual-final.md` **existeix a main** i inclou diagrames Mermaid de casos d'ús, classes, seqüència, activitat, estats i components, però fixa `main@21aca531...` de 09/10. La representació del camí `AeatRectificationMapper` i diversos avisos de PR «no integrada» són **històrics** després de #677 i #1358. No s'elimina ni es presenta com a vista real del SHA 29/10.

**Diagrames necessaris (6):** casos d'ús (separació UC074/005/007), activitat (decisions/errors/reintents), seqüència (actor/proxy/SIF/BD/AEAT/PDF), estats (aprovació i confirmació/AEAT), components (responsabilitats) i ER (vincle R/original). **Desplegament propi UC005:** NO APLICABLE; usar arquitectura i entorns SIF compartits. La vista corregida és [UML runtime main 29/10](2026-10-29-uml-runtime-main.md), **només en aquesta PR documental**.

**Cobertura UML integrada a main al tall:** 0/6 models acreditats com a fotografia **actual** de totes les fronteres de #1358; 6 tipus tenen representació històrica però es classifiquen DESACTUALITZATS per al SHA actual. **Cobertura proposada per aquesta PR:** 6/6 diagrames estàtics actualitzats, subjectes a revisió i merge. No són proves d'execució.

## 7. Incoherències materials i pendents

1. El `README.md` manté la frase «font canònica actual 10/10», amb SHA antic, i els estats històrics de #366/#381/#500/#502; després de #1358 no pot ocupar la primera prioritat sense un avís de superació.
2. `02-uml-actual-final.md` barreja MAIN de 09/10 i FINAL #218 no fusionada; la ruta de mapper antiga no ha de passar per executable principal actual.
3. `2026-10-26-*.md` i `2026-10-27-reconciliacio-main159.md` afirmaven legítimament «només candidata» en el seu tall; ara s'han de marcar com a fotos històriques, sense reescriure l'evidència.
4. PR #880/#1296/#1322/#1333 continuen DRAFT encara que deltes concrets s'han integrat per #1358. Ni «tot pendent» ni «tot fusionat» és correcte.
5. Les suites i fitxers MySQL existeixen, però les 43 execucions registrades i comprovades a `results.json` són proves locals sobre SQL modelat/SQLite o transport sintètic; CI no té PASS remot verificat. **Proves de concurrència/locks/durabilitat amb MySQL i AEAT real pendents**. L'únic blob que ha canviat després de la integració és `FiscalCorrectionCaseSource.php` (35/36 encara exactes), i les proves històriques no s'atribueixen al seu nou SHA.
6. Manca el postflight de schema/migracions executades i custòdia PDF/QR en hosting; documentar-ho com a **no verificable**, no afirmar absència de codi.
7. **PENDENT VALIDACIÓ FISCAL** dels casos reals (R1/R3/R4, I/S, originals múltiples, descomptes, USOC); les polítiques del projecte no substitueixen assessorament ni prova normativa.
8. Els documents compartits poden cobrir l'obligació SIF; no cal duplicar declaració responsable ni polítiques de hash/QR a la carpeta UC005.
9. `README.md` té edicions als fronts encara oberts #880 i #1322; **no s'edita en aquest lot** per evitar solapar altres fronts. Cal fer després una inserció mínima a l'índex amb conciliació tres vies.

### Matriu d'inventari documental (fitxer / acció)

| Àrea | Element | Estat al main auditat | Evidència | Acció |
|---|---|---|---|---|
| Governança | AGENTS/protocol/decisió UC005 | COMPLET I ACTUALITZAT | `AGENTS.md` i `00-control/01-governanca/` | cap duplicació |
| Dossier | README actual com a índex d'estats | DESACTUALITZAT | `UC-005/README.md` | avís additiu post-PR; revisar conflictes |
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

## 8. Criteris de tancament

- **DOCUMENTACIÓ COMPLETA:** fitxa/índex actualitzats a un únic SHA, diagrames actualitzats, contractes i matriu traçables, coherència revisada i documents integrats a main. **No acreditada**.
- **DOCUMENTACIÓ PREPARADA:** nous documents d'aquest lot publicats en PR sense merge, però els pendents d'índex/acceptació i QA continuen oberts.
- **DOCUMENTACIÓ PARCIAL:** qualificació global actual de la UC: hi ha documents desactualitzats, matriu de proves de món real no completada i índex pendent de reconciliació.
- **DESENVOLUPAMENT:** codi del circuit selectiu a main per #1358; no confondre amb completitud de tots els supòsits o validació d'entorn.
- **DESPLEGAMENT:** no verificat.
- **Acció documental següent:** conciliació del README amb #880/#1322 i revisió de PR documental; després, validació per evidències reals sense modificar el codi funcional.

**Veredicte d'aquest tall:** **PARCIAL**. Aquesta PR aporta una nova auditoria i models versionables, **no** autoritza un canvi d'estat funcional ni el tancament legal del SIF.
