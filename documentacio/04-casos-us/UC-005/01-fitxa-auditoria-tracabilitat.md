# UC-005 · Fitxa funcional, auditoria tècnica i matriu de traçabilitat

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-005.** La rectificativa és un document nou amb vincle a l'original; el payload i l'evidència de classificació s'han de validar abans d'executar. No confondre-la amb un REFUND.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **AVÍS DE VIGÈNCIA:** aquest fitxer conserva un tall històric de l'auditoria. Per a l'estat executable actual i la semàntica fiscal reconciliada, preval [13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md). En particular, no s'ha d'interpretar `AeatRectificationMapper` com el mapper efectiu de l'emissió actual: el registre fiscal es genera centralment des del snapshot immutable.

> **Actualització posterior al tall original (09/10/2026):** la PR [#329](https://github.com/orgmeriemprismacat-del/verifactu/pull/329) s'ha fusionat a `main` (merge `10c2e42ec0089e4acffe1a8b24fa1a18a5ccbd09`). Els guards purs `FiscalRectificationTypeCompatibility`, `FiscalCorrectionSourceGuard` i `FiscalCorrectionSourceFingerprint` i els seus tests ja existeixen a `sif/`. **No estan cablejats** al classificador UC-074, al resolver transaccional ni al worker AEAT. Runner unitari amb fitxers byte-idèntics: **19/19 PASS local** (PHP 8.4.24); CI GitHub **NO VERIFICADA** (`failure`, `steps=[]`), MySQL/E2E/PRE i producció NO VERIFICATS. El contingut històric de sota descriu el tall anterior de `main`, no un estat de producció posterior. Evidència: [lot fiscal 1](04-lot-guards-fiscals-2026-10-09.md).


**Tall contrastat:** main@21aca531d32c93044fe031e9efe6ccf58bcc6b9e, 2026-10-09.  
**Tipus:** rectificar una factura fiscal ja emesa, sense editar directament la factura original.  
**Regla d'evidència:** els números de línia i blob SHA següents corresponen a MAIN del tall; la realitat desplegada NO ha estat observada.

## 1. Actors, responsabilitats, permisos

| Actor/component | Responsabilitat | Estat |
|---|---|---|
| Personal intranet amb permís fiscal explícit | consultar, previsualitzar i confirmar la R, segons rol | Adaptador desenvolupat a codi-drive; desplegament NO VERIFICAT |
| Responsable fiscal autoritzador (UC-074) | classificar/aprovar motiu, mode i tipus R abans d'executar | MAIN només consumeix decisió persistent; productor humà candidat a #218 |
| SIF/UC-005 | valida fingerprint, congela snapshot, emet o reutilitza R, registra audit | IMPLEMENTAT PARCIALMENT MAIN |
| Servei emissor de factures SIF | numeració fiscal, registres, cua i commit | IMPLEMENTAT MAIN; validació d'entorn pendent |
| Cua AEAT i worker | eventual transport, estat AEAT i evidència | Codi present; guard complet de font només a #218 |
| UC-055 documents | PDF/XML/QR i custòdia SHA | productor/renderers complets candidats #218; E2E pendent |
| Alumne, empresa, tutors | consulta autoritzada o afectació indirecta, **mai autoritat per emetre R** | Accessos per objecte NO VERIFICATS en desplegament |

No substituir la configuració real de rols per etiquetes inventades: MAIN usa SIF_RECTIFICATION_WRITE_ROLES (sif/config/sif.php:63-72). UI: SIF_UC005_RECTIFICATION_UI_ENABLED. Execució: SIF_UC005_RECTIFICATION_ENABLED, desactivat per defecte.

## 2. Preconditions, flux, postcondicions

**Precondicions (controlables al servidor):**
- factura original SIF amb UUID, emissor, numeració, estat i dades fiscals coherents; no deduir equivalència entre original/ i producció;
- decisió UC-074 immutable APPROVED de tipus RECTIFICATION, mateix identificador de factura i correction_fingerprint verificat; el backend no accepta triar tipus R arbitrari des del navegador;
- rol/scope d'execució vàlids i signatura HMAC/replay; per al navegador sessió, permís, same-origin i token CSRF;
- característiques fiscals compatibles amb el mapper suportat; fail-closed en cas contrari;
- FINAL afegeix comprovació de política, entorn, source_fingerprint i elegibilitat de tipus fiscal abans d'emetre/enviar.

**Flux principal a MAIN (codi observat):**
1. Pàgina de consulta mostra factura original i, si flag actiu i hi ha decisió UC-074 consumible, ofereix previsualitzar (codi-drive/intranet-actual/js/alumnes-factura.js:619-682).
2. AJAX POST sifRectificarFactura.php normalitza correction i crida client intern amb actor i CSRF (codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php:11-111). Encara NO traslladat a intranet/.
3. Endpoint POST /api/factures/rectify.php valida feature/rol i signatura interna, localitza classificació persistent, invoca preview/confirm (sif/public/api/factures/rectify.php:36-191).
4. preview() calcula snapshot i fingerprint; confirm() valida expected_fingerprint i recalcula dins la transacció amb original rellegida/locked (RectificationCommandService.php:33-215).
5. InvoiceService.issueInvoice() accepta callback beforeCommit dins TransactionRunner; ManualRectificationService hi fa SELECT FOR UPDATE, verifica original i crea vincle R→original, marca original RECTIFIED abans del commit (InvoiceService.php:46-134; ManualRectificationService.php:49-82).
6. La resposta identifica R creada/reutilitzada; la consulta pot navegar original ↔ R (codi-drive/intranet-actual/js/alumnes-factura.js:573-593).

**Postcondicions esperades:** R fiscal nova o mateixa R reusada idempotentment; relació factura_rectificacio, original RECTIFIED, registre i seqüència SIF, traça correlacionable; original sense UPDATE de dades fiscals. Documents i estat AEAT posteriors han de provenir de jobs/transport verificats, no de l'èxit de la petició HTTP.

**Alternatives/excepcions:** decisió absent o no aprovada; rol negat; petició no POST; CSRF/HMAC/replay incorrecte; fingerprint modificat; original absent/alterada; AEAT snapshot invàlid; perfil fiscal no admès; emport/IVA inconsistent; concurrència sobre original; fallada transaccional; document o transport encara PENDING/RETRY/REVIEW. Cap d'aquests casos pot generar un fals SUCCEEDED.

## 3. Els quatre estats contrastats

| Àrea | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT MAIN | FINAL (part pendent) |
|---|---|---|---|---|
| Anul·lació antiga | AJAX GET anularFactura_Factures.php amb $_GET | NO VERIFICAT | codi original preservat; nou flux R separat | no usar GET ni mutació històrica de factura emesa |
| Pantalla factures | JS original amb modal anular i confirmar | NO VERIFICAT | JS desenvolupat de consulta SIF a codi-drive; no equival a intranet/ desplegada | adaptador minimal a intranet/, separat de read model UC-007 |
| Comanda R | inexistent com a UC-005 SIF en original/ | NO VERIFICAT | RectificationCommandService preview/confirm i emitter SIF | compatibilitat fiscal ampliada només amb prova/regla |
| Decisió UC-074 | NO VERIFICADA en original | NO VERIFICAT | consumidor FiscalCorrectionDecisionResolver amb correction_fingerprint | productor aprovat i source/policy/environment server-owned, #218 candidat |
| AEAT font original | NO VERIFICADA | NO VERIFICAT | snapshot oficial i mapper AeatRectificationMapper limitat | assertSendable + workflow REVIEW en font no acceptable, #218 candidat |
| PDF/QR/XML | no equiparar a SIF | NO VERIFICAT | peces de document SIF compartides | renderers/worker candidats #218 i E2E real |
| QA | NO VERIFICAT | NO VERIFICAT | suite UC005 al repo; resultat del tall NO EXECUTAT | PHP CLI, MySQL, concurrència, PRE/AEAT, documents i prova de navegació |

### Fitxers ORIGINAL i desenvolupats: origen i decisió

| Fitxer | Blob SHA MAIN | Funció/troballa | Destí |
|---|---|---|---|
| original/intranet/ajax/alumnes/anularFactura_Factures.php | 3b619093356a8de0f20f68bd71b4d93fb5ae20f9 | $_GET['dataAnulacio'] línia 19, crida anularFactura() línia 22 | **conservar immutable, no portar** |
| original/intranet/js/alumnes-factura.js | 4bbe64ccd7434c8aa907d04cb26c8a096be58422 | modal anula-factura, AJAX línies 529-585 | **conservar immutable** |
| codi-drive/intranet-actual/alumnes-factura.php | 46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc | flag i token pàgina, JS versionat línies 11-61 | **candidat a intranet/ només si diff i ruta validades** |
| codi-drive/intranet-actual/js/alumnes-factura.js | 967395873d063b2b6564c331878c4b9e6a7a02bf | preview/confirm 9-42, panell 619-757, consulta compartida UC-007 | **candidat conjunt, no copiar sencer encara** |
| codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php | f285aecfa988a923f3a0dfb441368cd737e3ae43 | POST, CSRF, actor, validació 11-111 | **candidat a intranet/ajax/alumnes**, dependències pendents |
| codi-drive/intranet-actual/SifRectificationAccess.php | cf6b4c0f5849d7009f7935a0b345680249dd8ce9 | rol+CSRF 10-70 | **candidat a intranet/**, verificar compatibilitat UC-001 |
| intranet/SifInternalApiClient.php | 56ce9a61d20d6f667bad7fd7fc286db792379cc4 | client SIF compartit, **SHA idèntic a codi-drive** al tall | **ja integrat; reutilitzar, no duplicar** |
| intranet/SifAuthenticatedActor.php | 74f5970bf8bb12ff68cf00cce93b71d19b10f4b7 | resolució identitat | **ja integrat** |
| intranet/SifLegacyInvoiceMutationGuard.php | 00365fb435225ce6e241b5fce576bd15fad454bb | guard read/cutover compartit UC-001/007 | **ja integrat**, no modificar sense regressió |

La ubicació original/intranet/alumnes-factura.php no existeix com a fitxer pla a l'arrel de original/intranet/; no afirmar que el PHP original de pàgina s'hagi auditat. Hi ha arbres originals templates/ i ajax/ a completar.

## 4. Mapa executable MAIN: fitxer, línia, mètode i SHA

| Contracte | Fitxer i posició | SHA blob | Estat |
|---|---|---|---|
| Endpoint signat POST i flags | sif/public/api/factures/rectify.php:36-191 | 5cb7831d7e0d4b2eb98e65a5c0a233e7fd1572ae | IMPLEMENTAT |
| Preview/confirm i doble fingerprint | sif/src/Service/RectificationCommandService.php:33-215 | 7ea9493596d20006e22f3f110c0d813e6cf72094 | IMPLEMENTAT |
| Resolver decisió APPROVED UC-074 | sif/src/Service/FiscalCorrectionDecisionResolver.php:18-85 | 8aefb545e08f97e9ee0b82700abe2d17cd2c563d | IMPLEMENTAT PARCIAL |
| Contracte decisió RECTIFICATION | sif/src/Service/FiscalCorrectionDecisionGuard.php:9-64 | 7b24af84bfb12feb979498220f534077a7ea0cb3 | IMPLEMENTAT |
| Issuer transaccional beforeCommit | sif/src/Service/InvoiceService.php:46-138 | 4aeade7dd04290d1cb8fd815e40679f7f05cb52d | IMPLEMENTAT |
| Bloqueig original / relació R | sif/src/Service/ManualRectificationService.php:49-82 | f920994c7667b7fd1c650a4d71ba9a6f62ab080e | IMPLEMENTAT |
| SQL INSERT relació i UPDATE original | sif/src/Repository/RectificationRepository.php:7-57 | cfde6630d028dbc3f78f826f9f94f1198c04ab39 | IMPLEMENTAT |
| SELECT FOR UPDATE factura/registre | sif/src/Repository/ManualPaymentInvoiceRepository.php:7-48 | d3a408682a7c84d07ba2f562c77666382f6200c1 | IMPLEMENTAT |
| Normalitzador imports, receptor, mode | sif/src/Service/ManualRectificationPayloadBuilder.php:16-90,217-329,364-415 | 7212318d39084623000919c03c46b126760718e3 | IMPLEMENTAT PARCIAL |
| Mapper AEAT, perfil simple | sif/src/Service/AeatRectificationMapper.php:22-110,134-185 | 75fd36a21bdfb094ca41f65d022957577e24bd40 | IMPLEMENTAT LIMITAT |
| Config rectificativa / rols | sif/config/sif.php:63-72,121-134 | cc739f35719b5a6e7326c0482b13d740e2d4abaa | IMPLEMENTAT; ENTORN NO VERIFICAT |
| Suite de tests UC005 | sif/tests/run-uc005-tests.php:12-99 | b8646996174bcea2b8ad439e9fb3741dc5b0791a | TEST PRESENT, EXECUCIÓ DEL TALL NO VERIFICADA |

## 5. Dades, transacció i relacions

- factura: original (UUID_FACTURA, ESTAT_FACTURA), R emesa amb sèrie fiscal diferenciada; no editar imports/línies fiscals de l'original.
- factura_rectificacio: INSERT vincle UUID_FACTURA_RECTIFICATIVA → UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO, DETAILS; índexs, unicitat i integritat a comprovar amb migracions exactes + MySQL controlat (no deduir execució de BD).
- factura_registres: snapshot fiscal immutable per recuperar font AEAT; FOR UPDATE via ManualPaymentInvoiceRepository.
- factura_linia, fiscal_sequence, fiscal_queue, fiscal_chain_state, factura_documents/document_job: serveis compartits d'emissió i distribució; la implicació final exigeix evidència de proves.
- sif_audit_event / operational_event: REQUESTED i resultat fiscal/reutilització, amb correlació; auditar rollback de traça terminal.
- fact_rels: navegació UC-007 i visibilitat d'origen; inspecció de migració de visibilitat i permisos per objecte encara pendent d'E2E.
- aeat_submission_attempt: evidència d'intents/respostes, verificar correlació CSV/estat final contra AEAT en preproducció.

**Invariant de transacció:** callback beforeCommit d'InvoiceService garanteix que el lligam R, estat original i auditoria terminal puguin compartir transacció amb emissió. Encara cal acreditar a la mateixa versió runtime el rollback/lock, no solament llegir el codi.

## 6. Matriu de traçabilitat acció → interfície → codi → dades → prova/evidència

| ID | Acció/pàgina | Component / dades | Prova aplicable | Estat |
|---|---|---|---|---|
| U5-01 | Consulta /alumnes/factura/ | JS consulta UC-007; fact_rels, factura | UI GET/rol i visibilitat objecte | CANDIDAT codi-drive |
| U5-02 | Mostra panell i decisió | JS uc005RenderRectificationPanel, InvoiceQueryService | absència de decisió = cap botó executable | CANDIDAT codi-drive |
| U5-03 | Previsualitza | JS uc005SifRectificationPreview → proxy → POST rectify.php | rol/CSRF/HMAC/replay | IMPLEMENTAT PER CAPES, E2E PENDENT |
| U5-04 | Resolver classificació | FiscalCorrectionDecisionResolver, sif_audit_event | classificació d'altra factura o payload rebutjada | IMPLEMENTAT PARCIAL |
| U5-05 | Construir snapshot fiscal | ManualRectificationPayloadBuilder, factura/registres | exempció/IVA/moneda/import | IMPLEMENTAT LIMITAT |
| U5-06 | Recalcular fingerprint | RectificationCommandService, invoice+payload | drift entre preview/confirm | IMPLEMENTAT, CI DEL TALL PENDENT |
| U5-07 | Emissió/reús | InvoiceService, factura, fiscal_sequence, fiscal_queue | idempotència i rollback | IMPLEMENTAT, CI DEL TALL PENDENT |
| U5-08 | Enllaçar R→original | RectificationRepository, factura_rectificacio | doble confirm i concurrència multiprocés | IMPLEMENTAT, CI DEL TALL PENDENT |
| U5-09 | Marcar original RECTIFIED | RectificationRepository, factura | original immutable fora d'estat | IMPLEMENTAT, CI DEL TALL PENDENT |
| U5-10 | Auditoria terminal | RectificationCommandService, sif_audit_event | error d'auditoria força rollback | IMPLEMENTAT, CI DEL TALL PENDENT |
| U5-11 | Consultar R i original | InvoiceQueryService, factura, fact_rels | visibilitat alumne/empresa | PARCIAL, E2E PENDENT |
| U5-12 | Aprovar UC-074 | FiscalCorrectionClassifier, decision + source fingerprint | rol/policy/entorn/AEAT/accés | NOMÉS #218 |
| U5-13 | Guard AEAT font R | RectificationSourceAeatSendGuard i worker | no enviar si original no ACCEPTED | NOMÉS #218 |
| U5-14 | Produir documents | document_job, renderers, factura_documents | PDF/QR/XML READY/SHA, accés privat | PART #218, E2E PENDENT |

## 7. Criteris d'acceptació i abast pendent

- Dada fiscal corregida només per flux rectificatiu legal/classificat, mai per UPDATE de l'original.
- Aprovar UC-074 amb rol diferent del rol que executa UC-005, i demostrar que el navegador no controla R-type ni identitat SIF.
- Rebutjar F2, F3, R sobre R, R5 i total zero sense política fiscal acreditada; les regles exactes de compatibilitat són propostes de #218, no implementació MAIN.
- Mateixa request/payload retorna R idempotent; request conflictiva no emet nova R; dos processos sobre original no produeixen dues R.
- Comprovar schema/migracions, atomicitat econòmica i fiscal, errors transitoris de BD, auditoria i outbox.
- UE per UC-007/001: no activar endpoints llegats que permetin anul·lació fiscal directa; els fitxers originals continuen com a evidència.
- Obtenir execució PHP/MySQL verda sobre SHA exacte del lot executat, CI GitHub efectiu o causa comprovada de fallada d'infraestructura, E2E TEST/PRE, certificat/AEAT i documents READY.
- Registrar evidència de desplegament separada (absent).

**Estat:** preparació documental contrastada en aquest lot; codi implementat parcialment a main i millores crítiques encara a #218; sense prova funcional nova ni desplegament acreditat. **UC-005 NO APTA PER ACCEPTACIÓ FINAL / PROD**.
