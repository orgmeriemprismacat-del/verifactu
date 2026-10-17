# UC-020d · Revalidació documental i cobertura completa d'UML (18/10/2026)

**Objectiu d'aquest control:** revisar la documentació d'un cas d'ús ja implementat al codi canònic, no considerar els documents històrics com a desplegament, i no crear un altre executor del claim promocional. **Abast:** UC-020d CURS, UNIQUE, MEETING i acumulació amb UC-020c quan escau; dependències UC-106/107, UC-014/003 i PAY/SIF només fins a la frontera de consum de la prova.

**Baseline revisat:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` (descendent del merge [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097) i de la PR documental [#1127](https://github.com/orgmeriemprismacat-del/verifactu/pull/1127)). **Canvi d'aquesta revisió:** branca documental separada, encara **no incorporada a main** mentre la PR estigui oberta. Codi/BD/flags/hosting sense cap canvi.

## 1. Fonts revalidades i abast de la comparació

| Font canònica | Blob del codi consultat | Responsabilitat |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php` | `1268f890a1018eb9e694fc6420eb4a186c57c9d9` | POST, mutex UC107, guard servidor, mail/IDPAG, transacció, snapshot, errors |
| `web/inc/CourseRegistrationPriceGuard.php` | `a93838b21c45f6adc4bb965477bf85d80811e935` | Base, elegibilitat, ACUM0/1 i preu confirmat |
| `web/inc/CourseRegistrationPromotionGuard.php` | `dafb92f3216ce27de2c1fef523d5559caca3f7e6` | UNIQUE, MEETING, temps, CAS i locks |
| `web/js1619773569/mostrarInscripcions.min.js` | `3307e2969fadf30e960c036af24ce7ac2dadb71e` | UI modal, versions AJAX i preview |
| `web/ajax/obtenirDadesPromo.php` / `web/inc/PersonalPromotionPreview.php` | `38688a5f45cf5749a903896f2632a24bad4c7697` / `9716be157fc9d48aef69172344ab796a247d53e0` | POST personal, no retornar DNI del titular |
| `web/ajax/obtenirCodisPromo.php` / `web/inc/MeetingPromotionPreview.php` | `ba7e2623c9902dd76aa278206a1a19b9f6e44c21` / `341fb01574170b2dfed72e61010948508168ccde` | GET públic, vigència de trobades a Madrid |
| `web/inc/CourseTemporalStackedSnapshotEnrollment.php` | `4c668196e4bc9cb18856a83fe5e0d9e2ad1acb06` | Inserció atòmica dels dos snapshots WEB |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `8a6d9a5284e6e793e1cd31f94cbfd6e380dd3da3` | SELECT per IDPAG/ID_INSC i flags SIF |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` | `ae20fe6b2472affa0a823ba5fca2032e2852843b` | Verificació temporal/stacked abans de factura |
| `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` | `8fe21efa60afbe629687d95433d0e3c71f1ab980` | Preu/diferències fiscals; camí amb/sense discount |

**Fonts històriques preservades:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md`, `original/web/` i `codi-drive/web-actual/`. **SUPERADA PER** el contracte de main l'afirmació històrica que el codi UNIQUE es consumeix només després de Redsys OK. No s'ha verificat el SHA físic de producció.

**Decisió activa:** `DEC-UC020C-2026-10-17-02` — `ACUM=1` calcula sobre el primer net, `ACUM=0` substitueix el temporal i calcula sobre la base original; `TIPUS=15` conserva l'elegibilitat de les cinc exclusions documentals del llegat.

## 2. Matriu d'UML i navegació dels 13 diagrames

Tots s'allotgen a [UML UC-020d postmerge](uc-020d-uml-integrat-main-2026-10-17.md) com a font editable `plantuml`/`mermaid`, sense atribuir renders o execucions físiques no realitzades.

| Nº | Vista | Superfície o decisió | Cobertura documental |
| ---: | --- | --- | --- |
| 1 | Cas d'ús formal, PlantUML | Comprador, Secretaria, WEB i lectura PAY/SIF | DESENVOLUPAT |
| 2 | Equivalència navegable, Mermaid flowchart | Selecció del codi i frontera WEB/PAY | DESENVOLUPAT |
| 3 | Activitat del POST d'alta | Same-origin, UC107 abans de preu, replay, flags, claim, snapshot, commit i rollback | DESENVOLUPAT |
| 4 | Seqüència UNIQUE / ACUM0 | Preu, titular, lock, CAS USED=1, snapshot únic, SMTP precommit | DESENVOLUPAT |
| 5 | Seqüència MEETING | GET públic, Madrid, no-op claim, `trobades FOR SHARE`, matrícula | DESENVOLUPAT |
| 6 | Seqüència ACUM1 + temporal | Primer net, quote final, dos fingerprints/snapshots, rollback | DESENVOLUPAT |
| 7 | Seqüència PAY/SIF | SELECT, flags, prova fiscal, fraccions, invoice guard i emissió posterior | DESENVOLUPAT amb GATE fiscal |
| 8 | Classes | Guards, fingerprint, UC107, readers, policies, builder | DESENVOLUPAT |
| 9 | Estats | Matrícula, codi reclamat, KO bancari i recuperació | MODEL LÒGIC, no taula nova |
| 10 | Model de dades ER | `inscripcions`, `promocions`, `trobades`, snapshots WEB | MODEL LÒGIC, no FK física acreditada |
| 11 | Components | Navegador/WEB, mutex/journal, PAY, Redsys, SIF i AEAT | FRONTERES, no hosts verificats |
| 12 | Activitat de preview | POST UNIQUE / GET MEETING / GET calcularPreu, versionat AJAX i modal | DESENVOLUPAT amb PENDENT PII |
| 13 | Seqüència de recuperació | Replay, correu pre/postcommit, rollback, COMMIT incert i consulta UC107 | DESENVOLUPAT |

**Vistes ORIGINAL/FINAL:** es documenten com a **contrastos i qualificacions** a la secció 12 de l'UML. L'original històric no és una segona versió desplegada; FINAL és l'objectiu del codi després dels gates, no una nova classe fictícia. La matriu de dades és una associació conceptual i no inventa claus foranes interservidor.

## 3. Defectes documentals observats i resolts en aquesta PR

| ID | Defecte sobre UML/fitxa integrada | Correcció documental (sense tocar codi) |
| --- | --- | --- |
| U20D-UML-01 | Activitat agrupava `obtenirDadesPromo.php` i `obtenirCodisPromo.php` com a POST | Separats **POST UNIQUE** i **GET MEETING** |
| U20D-UML-02 | Activitat/seqüència UNIQUE col·locaven mutex UC107 després del guard de preu | Mutex i `receipt.begin` abans de `PriceGuard::validate`; `receipt.start` durador després de preflight |
| U20D-UML-03 | MEETING dibuixat com si competís en el CAS `promocions.USED` | Seqüència MEETING pròpia: `claimUnique` no-op i `lockMeetingRow FOR SHARE` |
| U20D-UML-04 | No hi havia vista per endpoint AJAX ni errors/recuperació de comunicacions | Activitat de preview i seqüència de replay/SMTP/COMMIT incert |
| U20D-UML-05 | El component SIF apuntava a Redsys com si l'emissió iniciés el callback bancari | Direcció corrigida: PAY/Redsys callback/worker → emissió SIF |
| U20D-UML-06 | El cas d'ús incloïa llegir prova ⇒ preparar factura, en sentit funcional invers | La preparació de factura inclou lectura de prova WEB |
| U20D-UML-07 | L'ER ometia `trobades` com a font alternativa de `DISCOUNT_KIND=MEETING` | Associació lògica MEETING afegida, sense afirmar FK física |
| U20D-UML-08 | La fitxa agrupava flags OFF com a bloqueig fiscal universal | Diferenciació: temporal OFF sí falla explícit; UNIQUE/MEETING OFF requereix una prova de gate i és **NO-GO** |
| U20D-UML-09 | Faltava separar vista ORIGINAL, codi DESENVOLUPAT, objectiu FINAL i PRODUCCIÓ | Taula de perspectives amb producció declarada no verificada |

## 4. Criteris d'acceptació i proves

**Revisió estàtica executada en aquest tall:** **22/22 comprovacions PASS** sobre blobs GitHub reconsultats: 13 blocs de diagrames (1 PlantUML + 12 Mermaid), 4 activitats/flowcharts, 5 seqüències, classes/estats/ER, equilibri de `alt/opt/end`, links índex-fitxa-UML, GET/POST contrastats amb PHP i JS, ordre del mutex UC107 abans de PriceGuard, MEETING sense CAS, bloqueig condicional PAY, règim de perspectives i SUPERADA PER de l'històric. **Això no és execució del test Node sobre el checkout complet ni render Mermaid/PlantUML.**



| Contracte verificable | Font | Estat en aquesta revisió |
| --- | --- | --- |
| HTTP personal POST i trobades GET | PHP endpoints, JS i UML | Revisió estàtica, comprovar en test Node |
| UC107 mutex/replay abans del preu | `enviarInscripcio.php` i diagrames | Revisió estàtica, comprovar ordre |
| UNIQUE revalidat en una transacció, sense segon claim | `PromotionGuard` + `enviarInscripcio.php` | Revisió estàtica, MySQL NO EXECUTAT |
| MEETING reutilitzable i horari Madrid | `MeetingPromotionPreview`/`PromotionGuard` | Revisió estàtica, HTTP/BD NO EXECUTAT |
| ACUM1 temporal + UNIQUE: reduccions 20+8 amb 2 snapshots | `CourseTemporalStackedSnapshotEnrollment` | Revisió estàtica, E2E NO EXECUTAT |
| PAY/SIF amb lector promocional OFF i cupó no temporal | `LegacyCourseSnapshotRepository`/`LegacyCourseInvoicePayloadBuilder` | **PENDENT PROVA**, no hi ha prova de `CONFLICT` universal |
| Relacions i camps exactes de snapshots, índexs i triggers | `web/database/migrations/` | Fitxers consultats; esquema físic NO EXECUTAT |
| PlantUML i Mermaid renderitzats sense errors visuals | `uc-020d-uml-integrat-main-2026-10-17.md` | **NO EXECUTAT** fins a renderer/CI adequat |
| Test documental Node sobre checkout complet | `web/tests/uc020d_postmerge_documentation_contract_test.cjs` | Versionat, execució nativa pendent |
| PHP/MySQL dues sessions, SMTP sink, Redsys, AEAT, DEV/PRE | UC106/107, UC003/014/023 | **NO EXECUTAT**, ajornat expressament |

**No s'ha modificat** `original/`, `codi-drive/`, cap worker ni cap codi WEB/SIF de producció; els fronts #1052/#967/#956/#978/#1089/#963/#1115 tenen propietat separada. Si el gate fiscal sense descompte és un defecte real, assignar-lo al front propietari i exigir test reproduïble; **no** corregir-lo en un altre writer des de la PR d'UML. No s'ha realitzat merge, migració, FTP, desplegament ni activació de flags.

**Conclusió estricta:** la documentació funcional i la *cobertura estructural* dels diagrames estan completades per al codi DESENVOLUPAT consultat. Això no equival a render visual validat, contracte fiscal aprovat ni cas d'ús operativament verificat.
