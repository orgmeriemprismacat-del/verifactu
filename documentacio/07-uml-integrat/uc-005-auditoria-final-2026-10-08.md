# UC-005 · Auditoria final detallada — 2026-10-08

**Cas d'ús:** UC-005 · Rectificar una factura  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca d'auditoria:** `audit/uc-005-gaps-2026-10-08`  
**PR:** #218  
**Estat productiu:** **NO-GO**  
**Motiu del NO-GO:** falta evidència CI executable del head final i prova real de preproducció/AEAT/storage.  
**Estat del core:** **IMPLEMENTAT I DEFENSIU**

---

## 1. Veredicte executiu

UC-005 ja disposa d'un recorregut coherent i executable per al camí suportat:

`aprovació fiscal UC-074 -> event immutable -> consulta SIF -> preview -> confirm -> factura R -> relació amb original -> registre fiscal -> cua AEAT -> PDF/XML/QR -> consulta posterior`.

La reauditoria ha eliminat els principals buits interns detectats:

- any fiscal de la R heretat incorrectament de l'original;
- doble autoritat de mapping AEAT;
- worker documental incomplet per XML/QR;
- productor UC-074 absent per al camí RECTIFICATION;
- permisos UC-074 i UC-005 barrejats;
- manca de traça operacional UC-074;
- normalització monetària amb `float`;
- decisions UC-074 no lligades criptogràficament a la font fiscal original;
- decisions d’una policy version o entorn anterior executables en runtime;
- documentació FINAL contradictòria;
- absència d'un E2E de servei UC-074 → UC-005;
- absència d'un verificador read-only de preproducció complet.

No s'han obert casos fiscals que no disposen de criteri/prova suficient. Aquests continuen **fail-closed**.

---

## 2. Matriu principal: documentat / implementat / verificat / pendent

| Àrea | Documentat | Implementat | Verificat | Pendent |
|---|---|---|---|---|
| Fitxa funcional UC-005 | Sí, v1.4 | N/A | Reconciliada | CI/preprod |
| Cas d'ús ACTUAL/FINAL | Sí | N/A | Reconciliat | — |
| Classes ACTUAL/FINAL | Sí | N/A | Reconciliades | — |
| Seqüències ACTUAL/FINAL | Sí | N/A | Reconciliades | — |
| Activitats/pàgines | Sí | N/A | Reconciliades | — |
| Consulta factura SIF | Sí | Sí | Cobertura existent | preprod |
| UI UC-005 read-only | Sí | Sí | Contract tests | preprod |
| Proxy intranet UC-005 | Sí | Sí | Contract tests | preprod |
| API `rectify.php` | Sí | Sí | Contract/integration tests | CI final |
| HMAC/replay | Sí | Sí | Cobertura existent | preprod |
| Scope UC-005 | Sí | Sí | Unit tests | preprod |
| Productor UC-074 RECTIFICATION | Sí | Sí | Integration/E2E de servei | preprod |
| Scope UC-074 separat | Sí | Sí | Unit + negative test | preprod |
| Event `FISCAL_CORRECTION_CLASSIFIED` | Sí | Sí | Integration test | preprod |
| `operational_event` UC-074 | Sí | Sí | Integration/E2E test | preprod |
| Resolver UC-074 | Sí | Sí | Integration tests | preprod |
| Fingerprint correcció | Sí | Sí | Integration tests | preprod |
| Fingerprint font fiscal | Sí | Sí | Read model + E2E + verifier | preprod |
| Policy version activa | Sí | Sí | Resolver/read model tests | preprod |
| Entorn UC-074 actiu | Sí | Sí | Resolver/read model tests | preprod |
| Preview UC-005 | Sí | Sí | Integration tests | preprod |
| Confirm UC-005 | Sí | Sí | Integration tests | preprod |
| Atomicitat | Sí | Sí | Baseline + rollback tests | CI final |
| Idempotència | Sí | Sí | Tests | CI final |
| Concurrència MySQL | Sí | Sí | Baseline 57/57 | repetir preprod |
| Any fiscal server-owned | Sí | Sí | Unit/integration coverage | CI final |
| Decimal fiscal exacte | Sí | Sí | Tests afegits | CI final |
| Mapping AEAT central | Sí | Sí | Tests existents | AEAT TEST real |
| R1–R5 | Sí | Sí | Protocol tests + compatibilitat origen | AEAT TEST real |
| DIFERENCIES/I | Sí | Sí | Tests | AEAT TEST real |
| SUBSTITUCIO/S | Sí | Sí | Tests | AEAT TEST real |
| `FacturasRectificadas` | Sí | Sí | Tests | AEAT TEST real |
| `ImporteRectificacion` | Sí | Sí | Tests | AEAT TEST real |
| PDF | Sí | Sí | Unit/contract | storage real |
| XML | Sí | Sí | Unit/contract | storage real |
| QR | Sí | Sí | Unit/contract | lectura real |
| Worker documental | Sí | Sí | Codi + tests | execució real |
| Worker AEAT | Sí | Sí, amb guard final de font UC-005 | Suites transversals + guard específic | R real en TEST |
| E2E UC-074 → UC-005 | Sí | Sí | Test de servei/MySQL | HTTP/preprod |
| Preflight backend | Sí | Sí | Contract test | executar entorn |
| Preflight intranet | Sí | Sí | Contract test | executar entorn |
| Verificador preproducció | Sí | Sí | Contract test | executar cas real |
| Classificador UC-074 genèric multi-via | Sí com a pendent | No | N/A | futur |
| Total rectificatiu zero | Sí com a bloqueig | Rebuig explícit | Unit test | criteri fiscal |
| Perfils fiscals complexos | Sí com a bloqueig | Fail-closed | tests parcials | regla + prova |
| CI head PR #218 | Sí | N/A | **NO ACREDITAT** | jobs fallen sense steps/logs |
| Producció | Sí | N/A | **NO-GO** | superar gates |

---

## 3. Fitxa funcional

### Documentat

La fitxa `documentacio/06-fitxes-funcionals/uc-005.md` està actualitzada a v1.4 i incorpora:

- immutabilitat;
- autorització;
- UC-074;
- atomicitat;
- idempotència;
- concurrència;
- fiscalitat;
- AEAT;
- documents;
- preproducció;
- estat NO-GO.

Les seccions del 2026-10-03 que descrivien el runtime antic estan marcades com **HISTÒRIC / SUPERSEDIT**.

### Pendent real

Només les evidències d'entorn i els casos fiscals que deliberadament continuen fora de suport.

---

## 4. Superfície intranet / JavaScript

### Implementat

Runtime canònic:

- `codi-drive/intranet-actual/alumnes-factura.php`;
- `codi-drive/intranet-actual/js/alumnes-factura.js`.

UC-005:

- consulta read-only;
- projecció `fiscal_correction_decision`;
- preview;
- confirm;
- CSRF;
- error 409 força reclassificació/repreview;
- cap selector R1-R5 al panell UC-005.

UC-074:

- helper `uc074ApproveFiscalRectification`;
- proxy `sifClassificarCorreccioFiscal.php`;
- feature flag separat;
- backend amb rol/scope fiscal separat.

### Eliminat del model vigent

`js/alumnes-factura-sif.js` no forma part del runtime actual.

---

## 5. Seguretat i autorització

### UC-005

`InternalRectificationScopeResolver` controla:

- `preview`;
- `issue`.

### UC-074

`InternalFiscalCorrectionScopeResolver` controla:

- `approve_rectification`.

`SIF_UC074_CLASSIFICATION_WRITE_ROLES` és una configuració obligatòria pròpia i no reutilitza `SIF_RECTIFICATION_WRITE_ROLES`. A la intranet, `SIF_UC074_CLASSIFICATION_UI_ROLES` pot restringir encara més la presentació del formulari.

Això evita que tenir permís per emetre una rectificativa impliqui automàticament tenir permís per aprovar la classificació fiscal.

Existeix prova negativa específica: actor amb només `rectification_scope` → **403** en UC-074.

### Frontera HMAC

Els endpoints interns utilitzen:

- key id;
- timestamp;
- request UUID;
- actor;
- rols;
- hash del body exacte;
- HMAC SHA-256;
- replay guard persistent.

---

## 6. Productor UC-074

### Implementat

`FiscalCorrectionClassifier::approveRectification()`:

1. exigeix actor fiscal resolt;
2. bloqueja la factura original amb `FOR UPDATE`;
3. recupera snapshot AEAT immutable;
4. normalitza correction;
5. aplica `policy_version` del servidor;
6. valida R1–R5, mode i compatibilitat amb el tipus de factura original;
7. comprova executabilitat amb el mateix builder UC-005;
8. calcula `correction_fingerprint`;
9. calcula `source_fingerprint` sobre factura + registre fiscal original;
10. reutilitza una decisió equivalent només si font, entorn i policy també coincideixen;
11. registra `operational_event`;
12. registra `sif_audit_event`;
13. retorna UUID de decisió.

### Reintent

Un reintent equivalent:

- conserva el mateix `decision_event_uuid`;
- escriu `FISCAL_CORRECTION_CLASSIFICATION_REUSED`;
- escriu event operacional `REUSED`.

### Límit explícit

No és un motor jurídic automàtic que dedueixi totes les vies fiscals.

---

## 7. Builder rectificatiu

### Implementat

`ManualRectificationPayloadBuilder`:

- sèrie R;
- R1–R4 per originals F1 dins el flux acreditat; F2/R5 queden bloquejats fins cobertura funcional específica; F3 és fora d'abast;
- originals ja rectificatives R1–R5 queden bloquejades fins a política específica;
- DIFERENCIES / SUBSTITUCIO;
- receptor original per defecte;
- receptor corregit només en SUBSTITUCIO;
- fiscalitat exempta simple;
- fiscalitat amb IVA només amb dades explícites coherents;
- referència immutable a original;
- idempotency key;
- no hereta l'any de l'original.

### Enduriment 2026-10-08

Imports i percentatges normalitzats amb aritmètica decimal/cèntims.

No s'utilitza `float` per:

- formatar l'import rectificatiu;
- validar base + IVA = total;
- calcular diferències base/quota;
- construir el valor canònic que participa en idempotència/fingerprint.

Precisió > 2 decimals → **422**, sense arrodoniment silenciós.

---

## 7.1. Receptor corregit en SUBSTITUCIO

La frontera UC-074 aplica abans de persistir l'aprovació les mateixes restriccions d'identitat que el mapper AEAT central necessita per al destinatari:

- nom/raó social obligatori i màxim 120 caràcters;
- NIF/CIF obligatori, normalitzat a majúscules i patró alfanumèric de 9 caràcters;
- el proxy intranet aplica la mateixa validació abans de signar la petició;
- una identitat que el mapper AEAT rebutjaria no pot quedar registrada com a classificació `validated_executable_for_uc005=true`.

Això elimina el fals positiu en què UC-074 podia aprovar un receptor que després fallaria només al confirm/emissió.

---

## 8. Atomicitat

El commit UC-005 inclou:

- `factura` R;
- `factura_linia`;
- `factura_registres`;
- `factura_registre_control`;
- `fiscal_queue`;
- `fact_rels`;
- `factura_rectificacio`;
- original → `RECTIFIED`;
- `document_job` PDF/XML/QR;
- `operational_event`;
- `sif_audit_event` terminal.

Si falla qualsevol pas abans del commit, la nova R no queda parcialment consolidada.

---

## 9. Concurrència i TOCTOU

### Implementat

- lock de cadena fiscal;
- lock de factura original;
- relectura de l'original;
- relectura del snapshot AEAT;
- recalcul del fingerprint dins la transacció.

### Evidència

Baseline PR #131:

**57 passed / 0 failed**, inclosa prova multiprocés.

Cal repetir la prova sobre l'entorn d'entrega/preproducció.

---

## 10. Any fiscal

### Gap detectat

La R podia heretar `ANY_FACT` de l'original.

### Corregit

- `ManualRectificationPayloadBuilder` no materialitza `year`;
- `InvoiceRepository` crea `issuedAt` en `Europe/Madrid`;
- l'any per defecte surt de `issuedAt`;
- el caller no pot imposar `year`.

Això permet rectificar una factura d'un exercici anterior sense reutilitzar-ne incorrectament la numeració fiscal.

---

## 11. AEAT / VERI*FACTU

### Autoritat executable

`InvoiceRepository -> FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

### Corregit

`InvoiceService` ja no genera un segon mapping legacy abans del snapshot central.

L'endpoint UC-005 no construeix `AeatRectificationMapper` com a autoritat.

### Compatibilitat del tipus rectificatiu

`FiscalRectificationTypeCompatibility` aplica una regla server-side abans de persistir UC-074 i la torna a comprovar en executar UC-005:

- `F2` → bloquejat per UC-005 fins cobertura funcional específica;
- `F1` → R1–R4; `R5` rebutjat en el flux acreditat actual;
- origen ja rectificatiu `R1–R5` → bloqueig fail-closed fins a política específica;
- la UI UC-074 només mostra les opcions compatibles amb `TIPUS_FACTURA` de l'original.

Això evita que una selecció humana formalment vàlida R1–R5 generi un tipus incompatible amb l'original.

### Porta final abans de l'enviament AEAT

`RectificationSourceAeatSendGuard` revalida la dependència just abans del transport:

- si el registre no té `factura_rectificacio`, el worker transversal continua igual;
- si és una R UC-005, la factura original i el seu darrer registre han de tenir el mateix estat AEAT;
- el worker recupera el `source_fingerprint` congelat a `RECTIFICATION_CONFIRM` i el recomputa contra factura + registre fiscal original;
- qualsevol mutació de la font després del confirm bloqueja el transport;
- només `ACCEPTED` o `ACCEPTED_WITH_ERRORS` permeten enviar la R;
- `REJECTED`, divergència o manca d'estat mouen la R a `REVIEW`;
- s'obre `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED`;
- no es fa cap crida de transport per aquella R i la cua serial queda aturada fins conciliació.

Això cobreix tant el cas en què la R s'havia preparat mentre l'original encara era pendent però l'original és rebutjada abans del torn d'enviament, com una mutació local de la font posterior al confirm.

### Fail-closed

No s'activen per inferència:

- múltiples desglossaments;
- recàrrec complex;
- canvi de perfil;
- variants ISP/no-subjecció no acreditades.

---

## 12. Documents

### Implementat

`VerifactuFiscalDocumentRenderer` fa dispatch:

- PDF → `VerifactuFiscalPdfRenderer`;
- XML → `VerifactuFiscalXmlRenderer`;
- QR → `VerifactuFiscalQrRenderer`.

El worker:

1. reclama job;
2. carrega snapshot immutable;
3. comprova hash fiscal;
4. renderitza;
5. escriu storage privat;
6. comprova SHA-256;
7. registra `factura_documents`;
8. marca job `COMPLETED`.

---

## 13. E2E de servei

`FiscalCorrectionUc005EndToEndTest` cobreix:

1. factura original;
2. aprovació UC-074;
3. resolució de decisió;
4. preview UC-005;
5. confirm;
6. factura R;
7. relació exacta;
8. original `RECTIFIED`;
9. audit UC-074;
10. operational UC-074;
11. audit UC-005;
12. operational UC-005;
13. jobs PDF/XML/QR.

Aquesta és una prova E2E de servei/MySQL, no una prova de transport extern.

---

## 14. Verificador de preproducció

`sif/scripts/verify-uc005-preproduction.php` és read-only.

Exigeix evidència de:

- entorn TEST/PRE;
- preflight verd;
- original i R existents;
- any/sèrie/tipus correctes;
- relació exacta;
- event UC-074 aprovat;
- actor humà i rol autoritzat;
- correction fingerprint recomputable;
- source fingerprint recomputable contra la factura i registre fiscal actuals;
- policy version igual a runtime;
- SOURCE_ENVIRONMENT igual a runtime;
- policy version coherent;
- operational event UC-074;
- confirm UC-005 usant el mateix event;
- snapshot AEAT R;
- referència exacta a l'original;
- cua enviada;
- factura i registre ACCEPTED;
- intent AEAT amb CSV/evidence/hash/http status;
- PDF/XML/QR COMPLETED;
- documents READY;
- hash storage coherent;
- fitxers físics vàlids;
- cap incidència oberta.

---

## 15. CI

### Evidència històrica útil

PR #131: **57/57 PASS** en UC-005.

### Head PR #218

GitHub Actions està generant runs, però els runs UC-005 observats acaben en `failure` amb:

- job creat;
- `steps = null`;
- `logs_url = null`;
- cap step executat.

El mateix patró afecta simultàniament altres workflows del repositori.

Per tant:

- no es pot declarar CI verda;
- tampoc hi ha evidència que la fallada provingui d'un test UC-005;
- **no fer merge com a entregable final fins obtenir una execució efectiva**.

---

## 16. Pendents que NO s'han de “resoldre” inventant regles

### Total zero

Continua rebutjat explícitament.

Pot existir una necessitat de negoci de corregir receptor/concepte sense variació monetària, però falta determinar el tractament fiscal executable exacte.

### Classificador UC-074 genèric

Continua pendent la deducció automàtica de:

- RECTIFICATION;
- SUBSANATION;
- CANCELLATION;
- NONE;
- complementària.

UC-005 no el necessita quan hi ha aprovació humana RECTIFICATION.

### Perfils fiscals complexos

Només activar-los després de:

- regla documentada;
- mapping;
- XML/XSD;
- tests;
- evidència AEAT.

---

## 17. Gates de producció

### Gate 1 — CI

Suite UC-005 verda sobre el SHA exacte.

### Gate 2 — configuració

Preflight backend i intranet verds.

### Gate 3 — UC-074 real

Actor/rol fiscal real, decisió, correction fingerprint i source fingerprint persistits; policy version i entorn vigents.

### Gate 4 — UC-005 real

Preview + confirm sobre aquella decisió.

### Gate 5 — AEAT TEST

Original en estat AEAT compatible i `source_fingerprint` encara idèntic al moment d'enviament de la R; R acceptada i evidència conservada.

### Gate 6 — documents

PDF/XML/QR COMPLETED + READY + hash/storage verificats.

### Gate 7 — consulta

Original, R, estat AEAT, documents i audit visibles/coherents.

### Gate 8 — incidències

Cap incidència bloquejant oberta.

---

## 18. Veredicte final

### DOCUMENTAT

**SÍ.** El paquet UC-005 està reconciliat i els documents històrics estan identificats com a tals.

### IMPLEMENTAT

**SÍ, per al camí suportat RECTIFICATION.**

### VERIFICAT

**PARCIALMENT.**

Verificat per proves prèvies i cobertura de codi/suite; falta una execució efectiva del head final i preproducció real.

### PENDENT

- CI efectiva;
- preproducció;
- AEAT TEST;
- storage/document real;
- total zero si s'ha de suportar;
- perfils complexos si s'han d'activar;
- classificador UC-074 genèric multi-via si es vol automatitzar.

### PRODUCCIÓ

**NO-GO.**

El NO-GO ja no és per absència del core UC-005, sinó per **evidència final d'entorn i validació externa**.


## 19. Tancament de la via CLI directa — 2026-10-08

Durant la reauditoria s'ha detectat que `sif/scripts/process-manual-rectification.php` podia emetre una factura R directament amb `ManualRectificationService` en preproducció, sense passar per la frontera UC-074/UC-005.

Aquesta via queda ara classificada com a **diagnòstic insegur de desenvolupament** i s'ha endurit:

- només s'admet en `local|development|test`;
- `preproduction` i `production` fallen abans de qualsevol mutació;
- fins i tot en entorns locals exigeix `SIF_UNSAFE_MANUAL_RECTIFICATION_CLI_ENABLED=1`;
- l'entrada monetària ja no s'arrodoneix amb `float`: més de 2 decimals es rebutgen;
- els contract tests del CLI formen part de `run-uc005-tests.php` i del workflow UC-005.

Per tant, la via d'entrega PRE/PROD queda reduïda al contracte controlat:

`UC-074 classification -> decision_event_uuid -> UC-005 preview -> UC-005 confirm`.

`preview-manual-rectification.php` continua sent read-only/diagnòstic i també conserva decimals exactes.


## 20. UI de substitució amb receptor corregit

El formulari UC-074 del perfil inicial suportat exposa, quan es tria `SUBSTITUCIO`, el snapshot de receptor:

- nom/raó social;
- NIF/CIF;
- adreça;
- CP;
- població;
- província;
- país ISO-2;
- correu.

Nom i NIF/CIF són obligatoris. El bloc `billing` només s'envia en `SUBSTITUCIO`; `DIFERENCIES` el rebutja.

La suite incorpora un E2E específic que exigeix:

- receptor nou persistit a la R;
- receptor de l'original intacte;
- `TipoRectificativa=S`;
- `ImporteRectificacion` derivat de l'original.

La UI mostra etiquetes descriptives segons la nomenclatura AEAT, sense convertir-les en classificació automàtica. R5 no s'ofereix en la versió 1.0.0; el flux acreditat UC-005 parteix de F1 i ofereix R1–R4 i les factures ja rectificatives queden bloquejades.
