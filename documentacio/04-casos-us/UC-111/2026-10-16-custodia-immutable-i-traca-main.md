# UC-111 — Reauditoria de custòdia immutable i dependències de circuit (16/10/2026)

**BASE FIXADA:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Estat: PARCIAL / NO-GO, sense merge ni desplegament.** Aquest dossier és una revalidació nova i limitada, no una certificació de totes les A111-01…12.

## Jerarquia i procedència

Consultats `AGENTS.md`, els README del repositori, SIF, WEB, INTRANET i documentació, el registre i protocol `DEC-GOV-2026-10-11-01`, els dossiers UC-111, els antecedents `uc-111-accions.md`, les PR i els issues relacionats. Les afirmacions documentals del 09/10 sobre el contingut de `main` i la identitat de blobs antics **estan SUPERADES PER aquest contrast de SHA del 16/10 només en el perímetre revalidat**. Les decisions funcionals i fiscals anteriors **no** són substituïdes. La decisió `DEC-USOC-JASOM-SALDOS-2026-10-15-01` s'inclou a la PR #900, encara **no integrada a main** en aquest tall. No s'infereix cap aprovació nova.

**PR obertes i sense merge al tall**:
- [#878](https://github.com/orgmeriemprismacat-del/verifactu/pull/878) DRAFT head `7988c02f3adf5465aebc54a06b8defa8abfecb2c`: quarantena 503 d'upload WEB, guard de VALIDAT cru, identificador API estricte, proves i README compartit.
- [#900](https://github.com/orgmeriemprismacat-del/verifactu/pull/900) DRAFT head `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`: escriptor WEB/secretaria, saldo JASOM i altres àmbits. És una **dependència**; no se n'importa codi.
- [#915](https://github.com/orgmeriemprismacat-del/verifactu/pull/915) DRAFT head `4c9b53b3c2827c694e62927b0bd0a0e93f62f9ef`, **apilada sobre #900**: preclaim abans de WEB, checkpoints després de projecció SIF, outbox i reintents; sense SMTP.
- [#906](https://github.com/orgmeriemprismacat-del/verifactu/pull/906) DRAFT: modifica també `intranet/js/alumnes-validar-descomptes.js`; solapament amb #915.
- [#311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) i [#755](https://github.com/orgmeriemprismacat-del/verifactu/issues/755) segueixen oberts per cutover, SMTP real, idempotència durable i reconciliació. Les PR #589/#590 incorporaren serveis **inerts**; la #762 fusionà el 503 protector. L'històric de #817/#820/#825 no s'ha de promocionar una altra vegada sense comparar la versió integrada.

## Regla funcional i traça real

UC-111 = dret futur per una persona amb sol·licitud de docent novell en una inscripció **JASOM**. L'alta i l'aportació de titulació no concedeixen saldo. Secretaria autoritzada decideix sobre la prova: `recent_titulat.VALIDAT` = 0 pendent, 1 validat, 2 rebutjat. Amb validació positiva i **JASOM íntegrament facturat i pagat**, la concessió ha de ser única per persona. Codi preparat/lliurat, reserva/aplicació, baixa/traspàs i devolució són fases diferents, no equivalen a cobrament real ni a una altra concessió. Un mail acceptat per SMTP no prova recepció. Canvi d'actor, enrolment, identitat, import o decisió sota la mateixa clau ha de fallar tancat.

| Acció | Entrades → serveis / dades → sortides | Contrast i límit |
| --- | --- | --- |
| A111-01 Alta JASOM | WEB `ajax/enviarInscripcio.php`; `inscripcions`, `recent_titulat` → `NovicePromotionEnrollmentStager::stage` → `commercial_operation` i `discount_validation` | Handler WEB sí; servei SIF existeix a main, **crida real WEB→SIF no acreditada** amb les fonts llegides. Cap grant en alta. |
| A111-02 Justificant | WEB `ajax/enviarImatgeSocRecentTitulat.php` → futur pont autenticat → `NovicePromotionEvidenceService`, `discount_evidence`, custòdia privada | **FAIL de frontera a main**: moviment a directori públic i extensió del navegador. #878 proposa 503 (no integrat). Storage SIF existent, ara endurit **només en aquesta branca**; no hi ha endpoint privat de pujada acreditat. |
| A111-03 Secretaria | Pantalla de validació → JS → `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` → futur writer WEB, journal SIF, projector, outbox | El handler `main` respon **503 abans de cap mutació**. #915 té implementació apilada; no és main ni prova de SMTP real. Reintentar després de fallada incerta no pot reenviar correus ni canviar la decisió. |
| A111-04 Grant postpagament | `factura` + `fact_rels` + `payment_transaction`/`payment_allocation` + decisió VALIDATED → `NovicePromotionGrantService::issueForOperation` → `novice_promotion_grant` | Guarda F1/F2 emeses, tots els cobraments reconciliats i unicitat; **integració real de callback/reconciliador no reexecutada**. |
| A111-05 Codi i lliurament | `NovicePromotionCodePreparationService`, `novice_promotion_code_outbox`, verificació de destinatari, `NovicePromotionPrivateMailWorker` | Serveis presents; **adaptador SMTP efectiu de secretaria i lliurament E2E no acreditats**. Fallada o resultat incert = recuperació auditada, sense dret nou. |
| A111-06 Saldo / consum | `NovicePromotionRedemptionService`, reserves i aplicacions → `novice_promotion_application` | Codi SIF identificat; connector de checkout del canal real, preus i factures destí no revalidats. #900 conté treball de saldo per titular encara en branca. |
| A111-07 Traspassos | `NovicePromotionCourseTransferReviewService` i confirmacions primer/successiu | Serveis presents; evidència de canvi, rectificació i connector intranet real no executats. |
| A111-08 Baixes | serveis de review/activació de saldo derivat → `novice_promotion_derived_balance` | Cobertura segons variant no certificada; no convertir saldo promocional en CHARGE. |
| A111-09 Consum derivat | `NovicePromotionDerivedBalanceRedemptionService` → `novice_promotion_derived_application` | Codi localitzat, wiring a checkout i proves de concurrència pendents. |
| A111-10 Procedència | `NovicePromotionLineageSnapshotService` + polítiques i historial | Classes presents, cadena transversal encara no revalidada E2E. |
| A111-11 Reemborsament arrel | `NovicePromotionRootRefundPlanService` i review, freeze/revisió | Sense aprovació o evidència externa no inferir refund ni saldo lliure. |
| A111-12 Execució i recovery | `NovicePromotionRootRefundExecutionService` i serveis de resolució/recuperació | Connectors reals i reconciliació de pagaments/rectificatives no acreditats en aquest tall. |

**Seqüència d'error/recuperació:** alta pendent → evidència validada tècnicament en storage privat (sense aprovació automàtica) → decisió secretaria autenticada → journal `REQUESTED` **abans de WEB** → commit legacy sense SMTP → `LEGACY_COMMITTED` → projecte SIF verificat → `SIF_PROJECTED` → avís idempotent en outbox → `OUTBOX_QUEUED` → transport amb destinatari efectiu verificat. Aquesta seqüència és **contracte candidat en #915, no execució actual**. Si WEB ha persistit i SIF falla, evitar èxit fals i reconciliar per identificadors/actor/decisió, mai crear preclaim retroactiu. Si el transport és ambigu, no repetir concessió. El 503 de main protegeix el punt de tall actual.

## Matriu de procedència i promoció selectiva

| Fitxer / superfície | Blobs comprovats en el tall | Classificació |
| --- | --- | --- |
| `web/ajax/enviarImatgeSocRecentTitulat.php` | main = codi-drive `5719ff2b7d198f2a19ba8634141ebd9f2d1df476`; original `7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1` | **Pendent de substitució** per custòdia segura; quarantena només #878. La fitxa antiga que els tracta com a blobs idèntics queda **SUPERADA PER** aquesta comprovació. |
| `web/ajax/enviarInscripcio.php` | main `e07c92e348e414e16296e76194e1a8450722facd`; codi-drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; original `2c730d9193ff36b698d341e329a8f77273e3f089` | **Adaptat a main**, preservar guards de preu/cobraments; #900 n'és propietari de nous canvis, no copiar origen. |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | main `82cc9ad748c8bffe9ad78b451285c0404912f12e`; codi-drive `98c90c8ff7ec142a0ede3ceb8ec839ced99dc36d`; original `6a1697ea6d8b7d1e9b55d386717e314a9240e301` | **Substituït per guard 503 en main**; successor en #900/#915; no reactivar SMTP legacy. |
| `intranet/js/alumnes-validar-descomptes.js` | main `42e4823e544496cfb873edffc9143ac1da3ea516`; codi-drive `dce06c04c5cb8b0ac476fc19b1ce482ef194fede` | **Adaptat a main** (AJAX mateix origen, no URL PROD fixa); canvis d'idempotència en #906/#915. |
| `intranet/LegacyNoviceDecisionWriter.php` | main `b2228533264d90439ee3cd4d79cda455644e312a` | **Ja consolidat però inert**; guard de valor cru pendent en #878/#915, sense doble implementació. |
| `sif/public/api/novice-promotion/manage.php` | main `285c42cfcd652e2c397d6af3b821b99d7ed1f816` | **Ja consolidat parcial** (HMAC i projecció); validació estricta de ID i preclaim en #878/#915. |
| `sif/src/Service/NovicePromotionEvidenceService.php` | main `47544cff5e2308bb7465b7c6bb519b5f8c0908fb` → candidat `90862194a7937281890abe3d2f09ec392337e50b` | **ADAPTAT EN AQUESTA BRANCA**: comprovació MIME sobre bytes **abans de PREPARED**; encara no existeix upload HTTP autenticat. La política MIME/quantitat/retenció exigeix configuració fiable. |
| `sif/src/Service/FilesystemNovicePromotionPrivateEvidenceStorage.php` | main `2cd4e5d9c92c63d9c6e8bd66272a26948d90b76d` → candidata `5be192b00d8fe21a255fc9e6c9e4de28e3e99921` | **ADAPTAT EN AQUESTA BRANCA** (sense substituir res de #878/#915). |
| `sif/tests/run-uc111-private-storage-offline.php` | nou blob `5128a06191d45eecc7d5c55aaa2cb1a4e10dcc17` | **NOU**, proves aïllades d'immutabilitat, sense migracions ni dades reals.
| `sif/src/Service/NovicePromotionEvidenceMimeGuard.php` | nou blob `a69c0d06a50b1ff9cd93799f9e754072421ad745` | **NOU**, fail-closed quan contingut i MIME declarat divergeixen; no es confon amb antivirus ni validador de PDF complet.
| `sif/tests/run-uc111-mime-guard-offline.php` | nou blob `085d05196ff4d5ccec2a11fe0628a3850bfac39c` | **NOU**, set regressions MIME amb fitxers sintètics. |

Ni `original/` ni `codi-drive/` modificats. Les diferències actuals són en part enduriments correctes i no justifiquen reposar fitxers originals. No s'ha revisat un per un tot el codi de les accions A111-06…12: són inventari i dependències, no afirmacions de completitud.

## Correcció concreta publicada en aquesta PR

Defecte de `main`: el storage de titulació feia `is_file(destination)` i posteriorment `rename(temporal,destination)`. Dos workers poden observar destí absent i el segon `rename` pot **substituir bytes ja publicats**, infringint immutabilitat. La carpeta `novice-evidence` i la destinació tampoc es refusaven explícitament com a symlink ni es verificaven els bits de permisos d'objectes preexistents.

Correcció: fitxer temporal únic al mateix directori, 0600, hash SHA-256 i mida comprovats, publicació amb **`link(temporal,destination)` exclusiva**, reutilització només de bytes i permisos idèntics, conflicte 409 si un altre contingut guanya, prohibició de symlink com a directori/destí, directori privat 0700 i `deletePrivate` restringit al mateix objecte opac. L'API de la classe, els contractes de metadades PREPARED/READY/FAILED i les migracions es mantenen. El root real ha d'estar configurat **fora del DocumentRoot HTTP** i en un filesystem compatible amb hard links; no s'afegeix cap valor per defecte ni flag.

La inspecció MIME real s'afegeix ara al servei de metadades mitjançant `NovicePromotionEvidenceMimeGuard`, immediatament després de la validació de mida/hash/allowlist i **abans** de desar PREPARED: PDF real declarat com a PDF passa, text que es declara PDF és 422, fitxer inexistent és 503. La detecció amb `finfo(FILEINFO_MIME_TYPE)` continua sent una comprovació heurística: no analitza fitxers maliciosos, PDF poliglota ni acreditació de titulació. **No** substitueix endpoint autenticat, ownership de matrícula, antivirus si escau, ni política de retenció aprovada. Un atacant amb capacitat d'alterar arbitràriament el mateix directori privat continua fora del model de concurrència ordinari i exigeix control d'usuaris/permisos a nivell d'hosting.

## QA i operació pendent

- **PASS local PHP 8.4.24:** 4 lints (`php -l` dels dos helpers i dos runners; **el fitxer principal de servei, modificat amb una crida, només revisat estàticament i sense lint del fitxer complet**), **18/18 casos, 0 FAIL** (11 custòdia + 7 MIME) executant `php sif/tests/run-uc111-private-storage-offline.php` i `php sif/tests/run-uc111-mime-guard-offline.php` en una còpia local exacta per SHA. Són fitxers temporals sintètics, nets al final; cobreixen checksum, permisos, replay, hash diferent, symlinks, eliminació, i competició de dos processos via `pcntl_fork` en aquest PHP; el runner informa SKIP explícit si el platform no admet symlink o pcntl. **PASS verificació de blobs** local/publicat.
- **FAIL de recorregut actiu al tall main:** upload WEB insegur; secretaria respon intencionadament 503. Això no és un FAIL de les 11 proves del lot sinó un bloqueig de negoci/seguretat preexistent.
- **NO EXECUTAT:** suite UC111 MySQL (connexions/migracions reals), prova E2E `NovicePromotionEvidenceService::store` amb metadades+disc, HTTP WEB→PAY amb HMAC/actor/sessió/CSRF, lectura/retenció de document, dos workers en filesystem d'hosting, SMTP, navegador, callbacks Redsys, import real, AEAT, rectificatives, DEV/TEST/PRE/PROD, E2E i CI remota.
- **Configuració i dades posteriors:** inspeccionar sense mutació l'arrel privada i modes 0700/0600, disponibilitat `link()`, taules `discount_validation`/`discount_evidence` i migracions `000031` i `000038…040`, rols, secrets/HMAC des d'entorn, URL WEB→PAY homòloga, destinataris verificats, contracte de retenció, desplegament coordinat de frontend/backend. No aplicar cap DDL fins a autorització.
- **No fet:** merges, FTP, desplegaments, migracions, notificacions, sessions reals ni activació de flags.

**Proper ordre de conciliació**: resoldre review i solapaments #878 ↔ #900 → #915 (i JS #906), completar pont segur de pujada/document i transport amb resultat incert, revalidar consumers A111-04…12, executar proves d'integració/en entorn **quan s'autoritzi**. Fins llavors: **UC-111 NO ACABADA / NO-GO**.
