# UC-005 · Reconciliació canònica de rectificatives i AEAT — 10/10/2026

**Tall de repositori:** `main@06a36863d1cbb8a34a827b13b5504f555508359d`  
**Objectiu:** deixar en un únic document la informació funcional, fiscal i tècnica que continua vigent després de reconciliar `sif/`, `intranet/`, `documentacio-pendent-validacio/` i els dossiers UC-005 anteriors.  
**Abast de veritat:** repositori actual. **No acredita desplegament ni resposta real AEAT PRE/PROD.**

**Decisió transversal vigent:** [rectificatives, subsanacions, anul·lacions, recuperació i separació del moviment econòmic](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). Aquesta decisió concentra les matrius `Subsanacion`/`RechazoPrevio`, `SinRegistroPrevio`, recuperació de transport i la regla **factura R ≠ devolució/cobrament**.

## 0. Trasllat selectiu iniciat sobre el main actual

Després d'aquesta reconciliació s'han reconstruït, sense fusionar els DRAFT antics en bloc, tres lots tècnics:

| PR nova | Base | Contingut | Estat |
| --- | --- | --- | --- |
| **#500** | `main` | productor UC-074, endpoint POST/HMAC desactivat per defecte, `source_fingerprint`, policy/entorn, compatibilitat fiscal i revalidació sota lock | oberta; **NO merge** fins a execució recuperable |
| **#502** | branca de #500 | guard de font al `FiscalQueueProcessor` abans de `aeat_submission_attempt.begin()` i abans de qualsevol HTTP; proves de R rebutjada/òrfena i REVIEW | PR apilada; depèn de #500 |
| **#503** | `main` | trasllat selectiu de `LegacyInvoiceReadContext.php`, `SifRectificationAccess.php` i `ajax/alumnes/sifRectificarFactura.php` al destí `intranet/`; prova de contracte passa a mirar `intranet/` | oberta; flag UI continua OFF |

Les PR antigues **#366** i **#381** queden com a procedència històrica. Els candidats operatius reconciliats són ara **#500** i **#502**.

Els workflows disparats per aquestes PR mostren fallada amb el job sense cap `step` retornat. El workflow mínim **CI runner diagnostic** també presenta el mateix patró. Això es classifica com a **evidència CI no disponible**, no com a prova de fallada funcional ni com a permís per fusionar sense prova.

## 1. Fonts i jerarquia

Per UC-005, la jerarquia actual és:

1. **Codi executable a `sif/` i `intranet/`** del SHA indicat.
2. **Aquest document** per interpretar el flux actual.
3. `01`–`12` com a evidència de l'evolució i de talls històrics.
4. `documentacio-pendent-validacio/` només com a font a reconciliar, mai com a documentació vigent.
5. `original/` és immutable i serveix per contrastar el comportament llegat.
6. `codi-drive/` és font de contrast/candidat; no és destí de desenvolupament nou.

No s'ha copiat cegament cap document antic. S'han traspassat només decisions que continuen sent compatibles amb el codi actual.

## 2. Què està implementat avui

### 2.1. Comanda i classificació consumida

`sif/public/api/factures/rectify.php` només admet POST, valida l'activació UC-005, autentica la crida interna i resol l'actor. La classificació fiscal es recupera mitjançant `FiscalCorrectionDecisionResolver`.

`RectificationCommandService::prepare()`:

- elimina `aeat_header`, `aeat_fields`, `type`, `tipus_factura` i `year` aportats pel caller;
- obliga que el tipus fiscal provingui de la classificació;
- construeix el payload de negoci/fiscal normalitzat;
- calcula un fingerprint de factura original + payload + classificació.

Per tant, **el navegador o un client de negoci no pot imposar el tree AEAT ni seleccionar lliurement R1–R5**.

### 2.2. Builder de rectificativa

`ManualRectificationPayloadBuilder` no és el productor final d'XML AEAT. La seva responsabilitat actual és construir:

- sèrie R i tipus R1–R5 autoritzat;
- imports i línia fiscal normalitzats;
- receptor original o receptor corregit només en `SUBSTITUCIO`;
- relació lògica `RECTIFIES`;
- snapshot `rectification` amb mode, motiu, UUID/número original, identitat fiscal original i, si és substitutiva, imports originals;
- camps fiscals normalitzats (`iva_regim`, base, quota, tipus, exempció, tax code/regime/qualification).

El builder rebutja estructures natives `aeat_fields`/`aeat_header`. Per a factures subjectes amb IVA, un simple `amount` no és suficient: exigeix un bloc `fiscal` explícit i coherent.

### 2.3. Atomicitat, lock i idempotència

L'emissió actual ja no té el risc històric «emetre R i després fallar en vincular-la» com a comportament normal del servei:

- `InvoiceService::issueInvoice()` obre la transacció;
- `ManualRectificationService` usa el callback `beforeCommit`;
- dins del mateix commit torna a llegir l'original amb `FOR UPDATE`;
- comprova que l'snapshot rellevant de l'original no hagi canviat;
- insereix `factura_rectificacio`;
- marca l'original com `RECTIFIED`;
- `RectificationCommandService` recalcula el fingerprint sota lock i persisteix auditoria/operació terminal i jobs documentals abans del commit.

Proves presents al repositori:

- `ManualRectificationAtomicityTest::testLinkFailureRollsBackEntireRectificationGraph`;
- `ManualRectificationConcurrencyTest::testConcurrentEquivalentRectificationNeverCreatesSecondR`;
- reintent equivalent idempotent a `RectificationCommandServiceTest`.

Això permet marcar **atomicitat del nucli R + relació + estat original com implementada al codi**. No equival a prova del runtime desplegat.

## 3. Camí fiscal AEAT real

La generació oficial actual és centralitzada:

```text
ManualRectificationPayloadBuilder
        ↓ payload normalitzat + rectification
InvoiceRepository::createInvoiceGraph
        ↓
FiscalSnapshotFactory::freeze
        ↓ snapshot fiscal immutable
RegistrationSnapshot::invoice
        ↓
FiscalMapper::map
        ↓ aeat_header + aeat_fields
RecordFactory::freeze
        ↓ hash + cadena + validació XML/XSD
factura_registres.PAYLOAD_JSON
```

Fitxers i blobs del tall:

| Peça | Blob SHA | Funció |
| --- | --- | --- |
| `ManualRectificationPayloadBuilder.php` | `7212318d39084623000919c03c46b126760718e3` | payload normalitzat + snapshot rectification |
| `ManualRectificationService.php` | `f920994c7667b7fd1c650a4d71ba9a6f62ab080e` | lock, relació i estat dins beforeCommit |
| `RectificationCommandService.php` | `7ea9493596d20006e22f3f110c0d813e6cf72094` | preview/confirm, fingerprint i audit |
| `InvoiceRepository.php` | `8979d8dfd4e1b231488620634d10ee557b4cf4f7` | congela snapshot i registre AEAT |
| `FiscalSnapshotFactory.php` | `97d95941897d3aea6983a17e9f02b27382656781` | snapshot fiscal immutable + identitat runtime |
| `RegistrationSnapshot.php` | `5fc0cbe0eea4c299b8016778b06488e6e9514d37` | mapper + cadena global |
| `FiscalMapper.php` | `9eeb87a74590af24df8d2ff5b486a3977e57cae1` | camps AEAT, incloses rectificatives |
| `RecordFactory.php` | `117624bf4614d40a2feecc786317d62bff22ffb4` | invariants R, hash i freeze |

### 3.1. Semàntica fiscal traspassada de la documentació pendent

Aquestes decisions continuen vigents i queden incorporades aquí:

| Regla | Implementació actual |
| --- | --- |
| Rectificativa és una factura nova R1–R5 | `FiscalMapper`/`RecordFactory` només admeten metadades de rectificació amb tipus R |
| `DIFERENCIES` | `TipoRectificativa=I` |
| `SUBSTITUCIO` | `TipoRectificativa=S` |
| Referència a l'original | `FacturasRectificadas.IDFacturaRectificada` des del snapshot `rectification.invoices` |
| Imports originals | `ImporteRectificacion` obligatori en S; prohibit en I per `RecordFactory` |
| `Desglose` | generat centralment des de línies fiscals normalitzades; no acceptat com a tree lliure del caller |
| Sistema informàtic | congelat des de configuració runtime del servidor; no des del navegador |
| Original | no s'edita fiscalment; es conserva l'evidència i només canvia l'estat funcional a `RECTIFIED` |
| Subsanació/anul·lació | fluxos diferents; no són substituts de la factura rectificativa |

`RecordFactory::checkAlta()` reforça explícitament:

- R1–R5 exigeixen `TipoRectificativa` I o S;
- S exigeix `ImporteRectificacion`;
- I prohibeix `ImporteRectificacion`;
- una F ordinària no pot portar camps de rectificació.

## 4. Què NO és la font real del mapping

Existeix `sif/src/Service/AeatRectificationMapper.php` i l'endpoint encara en construeix una instància per compatibilitat de l'arquitectura existent. Tanmateix, **`RectificationCommandService` no la crida en el flux actual**.

Per tant:

- no documentar `AeatRectificationMapper` com el productor efectiu de `TipoRectificativa`, `FacturasRectificadas`, `ImporteRectificacion` o `Desglose`;
- la font efectiva és el pipeline central `FiscalSnapshotFactory → RegistrationSnapshot → FiscalMapper → RecordFactory`;
- qualsevol futura eliminació de la dependència antiga s'ha de fer en una PR tècnica separada amb regressió, no dins d'aquest trasllat documental.

Aquesta precisió corregeix la representació antiga de `01-fitxa-auditoria-tracabilitat.md` i `02-uml-actual-final.md`.

## 5. Classificació UC-074: part resolta i part pendent

A `main` existeix el **consumidor**:

- `FiscalCorrectionDecisionResolver` exigeix un event APPROVED;
- comprova que l'event sigui UC-074/RECTIFICATION;
- comprova la mateixa factura;
- verifica `correction_fingerprint`;
- `FiscalCorrectionDecisionGuard` valida la forma final de la classificació.

També existeixen guards purs de font i compatibilitat.

El **productor humà complet UC-074** amb binding de `source_fingerprint` + policy + entorn continua fora de main, però ja ha estat reconstruït selectivament sobre el main actual a la PR **#500**. La #366 queda com a procedència històrica. #500 continua sense merge perquè no hi ha una execució CI/MySQL recuperable.

No copiar el productor de `documentacio-pendent-validacio/` ni de branques antigues com si fos integrat.

## 6. Guard d'origen abans d'enviar a AEAT

`RectificationSourceAeatSendGuard` és codi real a main i valida, entre altres coses:

- que una R1–R5 tingui relació fiscal;
- que l'original existeixi;
- que hi hagi evidència fiscal de l'original;
- que l'estat original sigui ACCEPTED o ACCEPTED_WITH_ERRORS segons política;
- que existeixi `RECTIFICATION_CONFIRM`;
- que el `source_fingerprint` no hagi derivat.

Però `FiscalQueueProcessor::processNext()` **encara no invoca aquest guard** abans de crear l'intent i cridar `AeatTransport::send()`.

Per tant:

- el guard és **IMPLEMENTAT**;
- el wiring pre-transport és **PENDENT**;
- la implementació s'ha reconstruït com a PR apilada **#502** sobre #500; #381 queda com a procedència històrica;
- no es pot marcar la protecció «R no surt si la font no és enviable» com a verificada end-to-end a main fins que #500/#502 es provin i s'integrin.

## 7. Intranet: què s'ha traspassat i què no

A main:

- `intranet/alumnes-factura.php` ja és GET-only i fail-closed;
- la lectura UC-007 i l'edició UC-005 estan separades;
- `Uc001InvoicePageActorMode` només dona token CSRF a un editor autoritzat;
- `intranet/js/alumnes-factura.js` ja conté client preview/confirm.

Al `main` d'aquest tall encara falten a l'overlay `intranet/` `LegacyInvoiceReadContext.php`, `SifRectificationAccess.php` i `ajax/alumnes/sifRectificarFactura.php`. El trasllat selectiu ja està preparat a la PR **#503**, que reutilitza els serveis compartits actuals i canvia la prova de contracte perquè validi `intranet/` en lloc de `codi-drive/`.

El `Uc001InvoicePageCutoverGate` continua mantenint `safe_to_deploy=false`; la PR #503 no és una autorització de cutover ni activa la UI per defecte.

## 8. Proves existents i evidència

La suite UC-005 actual inclou, entre d'altres:

- atomicitat rollback;
- concurrència/idempotència;
- fiscalitat subjecta i canvi de receptor en substitució;
- mapping de diferències i substitució;
- rebuig si canvia el snapshot AEAT entre preview i confirm;
- endpoint signat/scoped i desactivat per defecte;
- resolució d'event UC-074 APPROVED;
- guard d'origen ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED/divergència;
- protocol AEAT de rectificatives.

`.github/workflows/uc005-rectification.yml` prepara MySQL 8.4 i executa `php sif/tests/run-uc005-tests.php`.

**Evidència actual:** els últims runs UC-005 observats el 10/10/2026 en PR recents apareixen `failure` amb el job sense `steps` detallats, de manera que no s'han d'utilitzar com a prova verda del SHA actual. Això és una incidència de CI/evidència, no una justificació per rebaixar els invariants del codi.

Les proves existents demostren intenció i cobertura versionada; **PROVAT/VERIFICAT sobre el SHA actual exigeix una execució recuperable amb logs**.

## 9. Estat actual per dimensió

| Àrea | Documentat | Implementat main | Prova versionada | Verificat SHA actual | Producció |
| --- | --- | --- | --- | --- | --- |
| R + relació + original RECTIFIED atòmics | Sí | Sí | Sí | pendent d'execució recuperable actual | No verificada |
| I/S + FacturasRectificadas + ImporteRectificacion | Sí | Sí, mapper central | Sí | pendent d'execució recuperable actual | No verificada |
| Desglose fiscal normalitzat | Sí | Sí | Sí | pendent d'execució recuperable actual | No verificada |
| UC-074 consumidor APPROVED | Sí | Sí | Sí | parcial | No verificada |
| UC-074 productor complet source/policy/env | Sí, FINAL | **No a main**; reconstruït a #500 | candidat | No, CI no recuperable | No |
| Guard font AEAT | Sí | Classe sí | Sí | parcial | No |
| Wiring guard → worker abans ledger/HTTP | Sí, FINAL | **No a main**; PR apilada #502 | candidat | No, depèn de #500/CI | No |
| UI/proxy UC-005 intranet | Sí | parcial a main; trasllat complet candidat #503 | contracte actualitzat a la PR | No E2E | No |
| AEAT TEST/PRE real + certificat + XML/CSV | Sí com a gate | No acreditat | — | No | No |

## 10. Informació traspassada i informació descartada

### Traspassada a la documentació canònica

La decisió transversal s'ha materialitzat també a `documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md`, en lloc de deixar-la només implícita en aquest UC. De `documentacio-pendent-validacio/` s'han preservat conceptualment:

- separació rectificativa / subsanació / anul·lació;
- immutabilitat de l'original;
- modes diferències/substitució;
- semàntica d'`ImporteRectificacion`;
- necessitat de referenciar l'original;
- fail-closed quan les dades fiscals no permeten mapping inequívoc;
- necessitat d'evidència PRE/AEAT abans de producció;
- matriu de subsanació (`Subsanacion=S` + `RechazoPrevio=N|S|X`) i les seves precondicions locals;
- matriu d'anul·lació (`SinRegistroPrevio`/`RechazoPrevio`);
- bloqueig de correccions noves mentre l'estat remot és `REVIEW`/`PROCESSING`;
- separació entre factura rectificativa i moviment econòmic: una R no crea per si sola cap `payment_transaction`.

### No traspassada com a veritat actual

- rutes/classes que ja no coincideixen amb l'arquitectura central;
- afirmacions que situen `AeatRectificationMapper` com a mapper efectiu;
- riscos d'atomicitat postemissió que el `beforeCommit` actual ja resol al nucli;
- qualsevol afirmació de desplegament;
- productor UC-074 o wiring worker que només existeixen en PR DRAFT;
- còpies completes de `codi-drive/`.

## 11. Següent ordre segur de treball

1. Mantenir aquest document com a font canònica i no reobrir els talls antics com si fossin pendents actuals.
2. Validar i integrar **#500** (reconstrucció selectiva del productor UC-074).
3. Després, validar **#502** i retargetar-la a main: guard UC-005 abans de ledger/HTTP amb regressió UC-009.
4. Validar **#503** (adaptador intranet), mantenint el cutover i el flag UI desactivats fins a prova controlada.
5. Recuperar una execució CI/MySQL amb logs sobre el SHA candidat.
6. Fer TEST/PRE real amb certificat i conservar XML request/response, CSV, hashes i incidències.
7. Només després valorar GO de release/producció.

## 12. Conclusió

La troballa original «el negoci crea una R però no construeix el conjunt oficial AEAT» **ja no descriu el codi actual**.

El codi actual separa correctament:

- **negoci normalitzat** al builder,
- **snapshot fiscal immutable**,
- **mapping AEAT central**,
- **freeze/hash/cadena** al registre.

El que continua obert no és la construcció de `TipoRectificativa`/`FacturasRectificadas`/`ImporteRectificacion`, sinó els punts d'orquestració que encara no són main complet: **productor UC-074**, **guard pre-transport cablejat al worker**, **adaptador intranet complet** i **evidència real PRE/AEAT**.
