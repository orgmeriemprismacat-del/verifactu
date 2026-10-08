# UC-005 · Tancament de l'auditoria i gates de producció

**Tancament inicial:** 2026-10-04  
**Revalidació:** 2026-10-08  
**Base revalidada:** `main` a 2026-10-07 + PR #218  
**Estat de l'auditoria:** **TANCADA ESTRUCTURALMENT I REVALIDADA**  
**Estat de producció:** **NO-GO FINS SUPERAR ELS GATES PENDENTS**

## 1. Resum executiu

UC-005 disposa d'un core executable i defensiu per:

- consumir una decisió fiscal UC-074 persistent;
- previsualitzar la rectificació;
- congelar un fingerprint;
- confirmar sobre el mateix snapshot;
- emetre/reutilitzar una factura sèrie R;
- vincular-la amb l'original;
- marcar l'original `RECTIFIED`;
- registrar auditoria i event operacional;
- encadenar i encolar el registre AEAT;
- encolar PDF/XML/QR;
- consultar posteriorment la família original ↔ rectificatives.

La revalidació del 2026-10-08 corregeix tres desalineacions importants de l'auditoria anterior:

1. **concurrència:** ja hi ha evidència CI multiprocés verda a la baseline del PR #131;
2. **worker documental:** ja existeix; PR #218 completa el dispatch PDF/XML/QR;
3. **mapping AEAT:** el FINAL executable és el pipeline immutable central, no `AeatRectificationMapper`.

Això no converteix encara UC-005 en productiu: el productor RECTIFICATION d’UC-074 ja està implementat, però falta una execució CI efectiva del head final, validar el canal complet en preproducció i acreditar els perfils fiscals activats.

## 2. Estat per capa

| Capa | Estat 2026-10-08 | Evidència / límit |
|---|---|---|
| Fitxa funcional | **RECONCILIADA PARCIALMENT** | contracte correcte; estats històrics encara s'han d'actualitzar |
| Inventari | **RECONCILIAT** | `uc-005-inventari-artefactes.md` |
| Classes ACTUAL/FINAL | **RECONCILIADES** | pipeline AEAT central + documents PDF/XML/QR |
| Seqüències ACTUAL/FINAL | **RECONCILIADES** | UI canònica, commit atòmic, workers |
| Activitats/pantalles | **RECONCILIADES** | activitats P01–P13 |
| Atomicitat R + relació + estat | **IMPLEMENTADA / VERIFICADA BASELINE** | rollback + callback beforeCommit |
| Idempotència | **IMPLEMENTADA / VERIFICADA BASELINE** | reuse mateixa R; payload divergent falla |
| Concurrència multiprocés | **VERIFICADA BASELINE** | PR #131: 57/57 |
| Any fiscal R | **CORREGIT PR #218** | no hereta `ANY_FACT`; any derivat d'`issuedAt` Madrid |
| Fiscalitat local | **FAIL-CLOSED** | casos no demostrables es rebutgen |
| SUBSTITUCIO receptor | **IMPLEMENTADA** | billing corregit només a la nova R |
| UC-074 resolver/guard | **IMPLEMENTATS** | event persistent + correction/source fingerprints + policy/entorn/estat AEAT |
| UC-074 productor RECTIFICATION | **IMPLEMENTAT PR #218** | aprovació humana autoritzada, policy server-owned, correction/source fingerprints i event immutable |
| UC-074 classificador genèric | **PENDENT** | deducció multi-via RECTIFICATION/SUBSANATION/CANCELLATION/NONE/complementària |
| Endpoint intern | **IMPLEMENTAT** | POST, HMAC, replay, rol |
| Proxy intranet | **IMPLEMENTAT** | sessió, permís, same-origin, CSRF |
| UI UC-005 | **IMPLEMENTADA COM A CONSUMIDOR** | `alumnes-factura.js` |
| Mapping AEAT | **CENTRALITZAT PR #218** | `FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot` |
| Perfils AEAT complexos | **PENDENTS / FAIL-CLOSED** | no inventar desglossaments |
| Jobs PDF/XML/QR | **IMPLEMENTATS** | mateix commit de la R |
| Worker documental | **IMPLEMENTAT** | processor + storage + registre |
| Renderer PDF | **IMPLEMENTAT** | existent |
| Renderer XML | **IMPLEMENTAT PR #218** | `XmlCodec` sobre snapshot AEAT immutable |
| Renderer QR | **IMPLEMENTAT PR #218** | PNG standalone, nivell M |
| Worker AEAT | **IMPLEMENTAT TRANSVERSALMENT** | serial, preflight, mTLS, evidence store |
| CI head PR #218 | **NO ACREDITADA** | jobs failure abans d'assignar runner (`steps=[]`, `runner_id=0`) |
| Verificador E2E UC-005 | **IMPLEMENTAT PR #218** | read-only; UC-074 + confirm + AEAT ACCEPTED + PDF/XML/QR reals |
| Preproducció | **PENDENT / BLOQUEJANT GO** | falta executar el verificador sobre un cas real |

## 3. Invariants que ja es poden considerar tancats

1. **Immutabilitat:** una factura emesa no s'edita fiscalment.
2. **Atomicitat:** R + relació + estat original + jobs + auditoria terminal comparteixen transacció.
3. **Idempotència:** retry equivalent retorna la mateixa R.
4. **Concurrència:** dues peticions simultànies no creen dues R.
5. **TOCTOU:** original i snapshot AEAT es rellegeixen/revaliden sota lock.
6. **No confiar en navegador:** R1-R5, S/I i camps AEAT no provenen del client.
7. **UC-074 persistent:** el command exigeix event immutable, correction/source fingerprints, policy version i entorn vigents; REJECTED o divergència AEAT bloquegen el flux.
8. **Any fiscal server-owned:** la R no reutilitza automàticament l'any de l'original.
9. **AEAT immutable central:** l'emissió genera un únic snapshot fiscal autoritatiu.
10. **Documents:** la R encola PDF/XML/QR idempotents.
11. **UI read-only:** l'acció UC-005 és preview/confirm, no edició de factura.

## 4. Evidència de proves

### Baseline verda

El run de PR #131 va completar:

**UC-005: 57 passed, 0 failed**

Incloent:

- atomicitat/rollback;
- idempotència;
- fiscalitat;
- mapping AEAT rectificatiu;
- canvi del snapshot entre preview i confirm;
- command preview/confirm;
- endpoint HMAC;
- proxy intranet;
- read model UC-074;
- resolver de decisió;
- concurrència multiprocés.

### Refactor UI posterior

Un run posterior va quedar en:

**56 passed, 1 failed**

perquè el test seguia intentant llegir `js/alumnes-factura-sif.js` després d'haver migrat la implementació a `js/alumnes-factura.js`.

El test actual ja està corregit i apunta al mòdul canònic.

### PR #218

La PR #218 afegeix:

- fix any fiscal;
- centralització AEAT;
- renderer XML;
- renderer QR;
- dispatcher PDF/XML/QR;
- nova prova documental;
- actualització del workflow UC-005.

Els workflows associats han finalitzat amb `failure`, però els jobs retornats per GitHub no tenen **cap step executat**, `runner_id=0`, `runner_name` buit i cap log disponible. Per tant:

- **no es declara verd**;
- **tampoc s'atribueix encara la fallada al codi**;
- cal una execució efectiva abans del merge.

## 5. Gate UC-074

UC-005 ja sap consumir la decisió, però no ha d'inventar-la.

El productor necessari per a UC-005 ja existeix per al camí RECTIFICATION aprovat per una responsable fiscal. Per passar a GO cal validar que aquest productor:

1. només és invocat per actor/rol autoritzat;
2. usa `policy_version` propietat del servidor;
3. valida R1-R5 i S/I aprovats, sense permetre que UC-005 els inventi;
4. valida que el `correction` és executable pel builder UC-005;
5. calcula `correction_fingerprint`;
6. calcula `source_fingerprint` sobre factura + registre fiscal original;
7. persisteix o reutilitza `FISCAL_CORRECTION_CLASSIFIED` només amb mateixa font, policy i entorn;
8. deixa traça d’actor, rol, política i factura bloquejada.

El classificador genèric multi-via continua pendent, però no és necessari per executar UC-005 quan hi ha una aprovació humana RECTIFICATION vàlida.

La UI de **classificació UC-074**, separada del panell UC-005 i sota feature flag propi, pot recollir l'aprovació fiscal humana. El panell **UC-005** continua sense selectors fiscals i només consumeix l'event persistent.

## 6. Gate fiscal

### Suportat

- DIFERENCIES simple;
- SUBSTITUCIO simple;
- exempt;
- IVA simple amb bloc fiscal coherent;
- identitat de la factura original congelada;
- `FacturasRectificadas`;
- `ImporteRectificacion` quan S.

### No acreditat / fail-closed

- múltiples desglossaments;
- múltiples règims/tipus;
- recàrrec d'equivalència complet;
- canvi de perfil fiscal;
- variants complexes ISP/no-subjecció;
- correccions amb total zero.

Aquests casos no s'han de desbloquejar sense regla i prova específica.

## 7. Gate documental

Amb PR #218 el pipeline queda:

`document_job -> FiscalDocumentJobProcessor -> snapshot immutable -> dispatcher -> PDF/XML/QR -> PrivateDocumentWriter -> factura_documents`.

Cal conservar evidència de preproducció per als tres formats:

- job `COMPLETED`;
- document `READY`;
- hash SHA-256 coherent;
- storage privat;
- descàrrega autoritzada;
- PDF amb QR correcte;
- XML derivat de l'AEAT immutable;
- QR PNG llegible.

## 8. Gate AEAT

El worker transversal existeix:

- preflight;
- serialització;
- certificat client;
- transport SOAP;
- evidence store;
- retry/dead-letter/review.

Per UC-005 falta provar una R real:

`R creada -> fiscal_queue -> worker TEST -> resposta AEAT -> evidència -> estat consultable`.

No és necessari reimplementar cap worker específic de rectificatives.

## 9. NO-GO productiu si falla qualsevol punt

- el canal UC-074 no està habilitat/configurat o no existeix una decisió RECTIFICATION executable i immutable per al cas;
- el perfil fiscal no està suportat;
- la suite UC-005 del head final no s'ha executat efectivament;
- preflight UC-005/AEAT no és verd en l'entorn;
- storage/binaris/certificat/configuració no estan disponibles;
- PDF/XML/QR no completen el seu cicle real;
- una R no arriba correctament a AEAT TEST;
- consulta posterior no mostra original, R, estats i documents;
- existeix una incidència fiscal/documental bloquejant.

## 10. Criteri de GO

UC-005 podrà passar a GO només amb evidència conservada de:

1. productor UC-074 RECTIFICATION validat en l’entorn i decisió humana auditada;
2. suite UC-005 verda sobre el commit exacte d'entrega;
3. concurrència/verificació MySQL del mateix commit;
4. perfils fiscals realment activats validats;
5. PDF/XML/QR generats i custodiats;
6. enviament AEAT TEST d'una rectificativa;
7. preproducció completa amb permisos/flags/configuració reals;
8. execució verda de `verify-uc005-preproduction.php` sobre UUIDs reals d'original, rectificativa i event UC-074;
9. consulta posterior de la família fiscal i auditoria.

## 11. Veredicte revalidat

**Auditoria estructural UC-005: TANCADA I REVALIDADA.**  
**Core UC-005: IMPLEMENTAT I DEFENSIU.**  
**Mancances tècniques internes principals: reduïdes a PR #218.**  
**Productor UC-074 RECTIFICATION: IMPLEMENTAT; classificador genèric multi-via encara pendent.**  
**Evidència final: CI executable + preproducció/E2E pendents.**  
**Producció: NO-GO.**


## 12. Verificador d'evidència de preproducció

PR #218 incorpora el verificador read-only:

`php sif/scripts/verify-uc005-preproduction.php --original-uuid=UUID --rectification-uuid=UUID --decision-event-uuid=UUID`

Només funciona amb `SIF_ENV=test|preproduction` i exigeix simultàniament:

- preflight UC-005 verd;
- factura original en estat `RECTIFIED`;
- rectificativa sèrie R amb tipus R1–R5;
- vincle exacte a `factura_rectificacio`;
- event `FISCAL_CORRECTION_CLASSIFIED/SUCCEEDED` d'actor humà;
- classificació UC-074 executable i coherent amb tipus/mode de la R;
- correction/source fingerprints recomputables;
- policy version i SOURCE_ENVIRONMENT iguals al runtime;
- font AEAT usable, no REJECTED ni divergent;
- `RECTIFICATION_CONFIRM/SUCCEEDED|REUSED` referenciant el mateix event UC-074;
- registre fiscal immutable de la R amb hash i `FacturasRectificadas` apuntant a l'original;
- `fiscal_queue=SENT`;
- factura i registre amb `ESTAT_AEAT=ACCEPTED`;
- intent AEAT `ACCEPTED`, CSV present, evidence ID i resposta HTTP 200 ancorada per SHA-256;
- jobs PDF/XML/QR `COMPLETED`;
- documents corresponents `READY`;
- coherència entre `STORAGE_KEY`, `PATH_FITXER` i hash;
- verificació dels **bytes reals de storage**: PDF amb capçalera PDF, XML SOAP parsejable sense DTD/ENTITY i QR amb capçalera PNG.

El verificador no crea, actualitza, reenvia ni reprocessa dades. El seu JSON és l'evidència final de gate tècnic per al cas provat.
