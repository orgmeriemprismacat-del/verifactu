# UC-020b — Pont d'expedient, revisió UC-116 i preparació comercial

**Data:** 16/10/2026. **Estat:** CANDIDAT EXECUTABLE EN BRANCA, PARCIAL / NO-GO d'UC-020b.
**Repositori:** orgmeriemprismacat-del/verifactu, PR #973.
**Main inicial d'aquest lot:** cbcb547c31967f43592a79a1cb36bfa18f8e5565. **Main posterior comprovat:** 1253b53091fbee6b62f107f80cffe83199d0d39b.
**Dependències en branca, NO integrades:** #958, #972, #950, #996. #987 de secretaria USOC està tancada sense merge; no és executora de 5–8.

## Regla i decisions

Les categories documentals del llegat `TIPUS_DESC=5..8` requereixen prova sensible restringida. La causa personal no es publica a la factura/correus ni s'utilitza com a preu. El text neutre tècnic `Descompte aplicat` que utilitza aquest lot **no és aprovació dels textos fiscals finals**.

**PENDENT DECISIÓ FUNCIONAL:** descripció i elegibilitat legal/comercial de cada categoria, imports/tarifes i acumulació, prova vàlida, rols/grants, termini exacte en finals de mes, text públic definitiu i la frontera de participació/tercer receptor. **PENDENT VALIDACIÓ FISCAL:** representació de reduccions i rectificacions postemissió. No es registra cap DEC nova com a ACORDADA només a partir d'aquest encàrrec tècnic.

Regles confirmades preservades: petició/validació no equivalen a cobrament; una factura emesa no es modifica; denegació ha de considerar Alumne PrisMa realment elegible i si no, tarifa ordinària amb reconfirmació. El proveïdor d'AP de #963/UC-020a continua sent l'autoritat comercial, no el navegador.

## Codi afegit a #973 (no confondre amb els executors d'UC-116)

| Ruta | Funció real |
| --- | --- |
| `sif/src/Service/SensitiveDiscountCaseRegistrationService.php` | Crea `discount_validation.PENDING` només sobre `commercial_operation` existent, pendent, no cobrada/no fiscalitzada, participant declarat únic, categoria configurada, regla i autorització per expedient explícites. Parent `FOR UPDATE`, idempotència en `IDEMPOTENCY_KEY`, rollback en error. No crea op/entitlement/bytes. |
| `sif/src/Service/SensitiveDiscountApprovedAmountBinder.php` | Després d'una resolució UC-116 `APPROVED` + work `REVIEW/PENDING_PROJECTION`, vincula `RESULT_DISCOUNT_AMOUNT` amb una cotització actual, autoritativa i congruent amb el snapshot immutable. Parent lock → case lock; replay idèntic, contradiccions 409. No modifica preus WEB. |
| `sif/src/Service/SensitiveDiscountPublicLineFactory.php` | Construeix un component compatible amb `InvoiceDiscountLineSplitter` únicament amb resolució `APPROVED`, import verificat, regla congelada i sense factura anterior. Origen i text públics neutres, cap prova/motiu/actor al resultat. No emet factura. |
| `sif/src/Service/SensitiveDiscountDenialOfferPlanner.php` | Amb resolució `REJECTED` i reconsulta comercial fiable, ofereix AP si elegible, altrament tarifa base. Exigeix revisió explícita del preu per la persona; no modifica `inscripcions`, no genera enllaços ni habilita pagament. |
| Guard WEB i filtre de consulta de la PR #973 | Bloqueig de `5..8` abans de BD/IDPAG/SMTP i retirada recursiva de claus sensibles explícites a la resposta fiscal FULL. `CONCEPTE`/`DETALL` lliures segueixen necessitant política d'origen. |

**El servei de registre no té ruta HTTP pública.** Les dues closures obligatòries, `authorizeCase` i `resolveRule`, exigeixen implementacions servidor-autoritatives. Sense llistes de tipus, estats i rols confirmats, la construcció falla tancat amb 503; no hi ha flag d'activació ni bypass. El registre pressuposa que l'operació comercial SIF i el beneficiari ja existeixen. **El writer WEB actual està barrat per a 5–8:** cal dissenyar i integrar el productor de peticions prepagament, sense eliminar la contenció actual.

## Seqüència objectiu i estat real

1. WEB/PAY prepara una operació pendent i una identitat verificada **[encara falta l'adaptador de canal]**. No enviar una persona o autorització del POST com a autoritat.
2. El servei nou registra `discount_validation` PENDING amb hash de l'actor, `rule_code` i versió segura. És l'única escriptura nova d'aquest servei; no hi ha import fiscal ni dret concedit. Requereix les taules de la migració històrica 000004 físicament verificades.
3. UC-116 #958/#972 (en branques) fa SUBMIT → READY → preview/download per rol/grant → resolució amb hash revisat → `discount_evidence_work.REVIEW/PENDING_PROJECTION`. Cap còpia de storage en aquesta PR.
4. Amb APPROVED, `SensitiveDiscountApprovedAmountBinder` exigeix work real i quote monetària fiable. Només llavors `SensitiveDiscountPublicLineFactory` pot preparar la línia neutra perquè un emissor legalment autoritzat la consumeixi després d'un cobrament vàlid.
5. Amb REJECTED, `SensitiveDiscountDenialOfferPlanner` només retorna la proposta AP/ordinària després de la revalidació autoritativa; exigeix reconfirmació del nou import, sense fer `UPDATE` silenciós ni donar per pagat.
6. **Falten** el consumidor durable PENDING_PROJECTION, la mutació WEB amb locks/CAS i conciliació de crash entre BD, la notificació postcommit sense causa personal, el canal HTTP autenticat des de WEB/INTRANET, la vinculació de l'oferta a pagament/CURS i el guard de factura. No s'ha activat el P05 503 de `main`.

### Errors i recuperació implementats en aquests serveis

- Operació liquidada, factura, intent o pagament preexistent: 409, cap escriptura de cas/quote.
- Absència de dret per expedient: 403, transacció revertida.
- Regla o cotització no configurades/autoritatives: 503, cap import nou.
- Doble sol·licitud amb mateix requestId i mateix payload: reutilitza UUID. Canvi de categoria, regla o actor: 409. Doble requestId per mateix expedient: 409 per reconciliar.
- Documents pendents, resultat contradictori, treball absent/ambigu o versions múltiples: 409, cap resultat comercial.
- Import amb precisió no vàlida, canvi de tarifa, emissió existent o AP desconegut: bloqueig, no devolució ni rectificativa inferida.
- INSERT/UPDATE fallit: rollback local dins la mateixa BD. **No és prova d'atomicitat inter-BD**, perquè la projecció WEB encara no està connectada.

## Procedència i solapaments

Codi nou i independent: no es modifica `original/`, `codi-drive/`, `DiscountEvidenceResolutionService` (#972), `DiscountEvidencePrivateStorage` (#958), `RedsysCoursePaymentIntentService` (#996), la consulta/presentació compartida UC-007 ni el P05 propietari d'UC-019. El guard WEB en #973 havia estat reconciliat amb `main` preservant `USOC_PAYMENT_MODEL` i el text de reserva, i necessita nova comparació amb el `main` del merge eventual.

Es reutilitzen taules `commercial_operation`, `commercial_operation_party`, `discount_validation` (DDL 000004 de main) i `discount_evidence_work` de la migració candidata UC-116 #972. No s'afegeix ni s'aplica DDL. `sif_audit_event` i `operational_event` de seguiment transversal **encara no estan connectats** per aquest lot; les noves files, el hash i la work de #972 són evidència parcial, no auditoria transversal completa.

## Proves i SHA

**PHP 8.4.24 CLI local, bytes idèntics als blobs publicats:**
- `run-uc020b-case-registration-fakepdo.php`: **25/25 PASS** (locks simulats, permisos, replay amb JSON reordenat MySQL, duplicats, errors i rollback).
- `run-uc020b-approved-amount-fakepdo.php`: **27/27 PASS** (work UC-116 simulada, quotes exactes, no revisió = 409, fallada d'UPDATE i rollback).
- `run-uc020b-public-line-pure.php`: **16/16 PASS**.
- `run-uc020b-denial-offer-pure.php`: **20/20 PASS**.
- **88 PASS / 0 FAIL** nous i **8 lints PHP PASS** (4 serveis + 4 runners). Els tres fitxers dependents reusats `SifException`, `DecimalAmount` i `UuidGenerator` s'han substituït al sandbox per blobs exactes de main (SHA al JSON d'evidència).
- La part anterior de #973 va acreditar **27/27 PASS** aïllats (projecció/guard WEB); no barrejar execucions/HEAD sense distingir-les.

**NO EXECUTAT:** driver MySQL real/dues transaccions, esquemes/grants físics, HTTP HMAC/CSRF/actor, pantalla i navegador, proveïdor real de regla/preu/AP, SMTP/outbox, PDF i export amb dades sintètiques de punta a punta, Redsys, AEAT, DEV/PRE/PROD, DDL, FTP o flags. **Proves d'entorn ajornades**, sense inferir PASS.

## Criteri de tancament

El **nucli de registre, comprovació de revisió, preparació de la línia i oferta de denegació és implementat i provat aïlladament**. La **UC-020b en conjunt segueix parcial** perquè el producte encara no executa el recorregut de formulari → expedient → prova → decisió → preu/WEB → comunicació → cobrament/factura. No alterar la qualificació a IMPLEMENTADA/VERIFICADA/DESPLEGADA fins a unir les fronteres, confirmar les decisions i separar les proves ambientals.

### Enduriment posterior del binder (mateixa PR)

Ara el binder exigeix estats pendents explícitament configurats, moneda EUR, snapshot documental segur i hash d'actor, a més de la revisió UC-116 i la cotització versionada. Cinc regressions negatives noves per estat, moneda, regla i absència de configuració: **27/27 PASS**. PHP lint PASS. El resultat continua sent només un import associat al cas, **no** una aplicació a WEB ni permís de cobrament.

**Guarda addicional sense regla de compatibilitat aprovada:** per una mateixa operació i beneficiari, el registre no admet una segona categoria documental distinta amb requestId nou. S'exigeix reconciliació explícita, no acumulació implícita. Cas negatiu afegit: **25/25 PASS**; total nou **88 PASS / 0 FAIL**.
