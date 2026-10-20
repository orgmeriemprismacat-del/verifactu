# UC-112/73 · Composició exacta del repositori bancari propietari #976

**Data:** 20/10/2026 · **PR receptora:** #1181, branques sense merge · **HEAD inicial:** `0b14a0eab360ac6b2ee928da9b7257510fae03fb` · **main revisat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`.

## Motivació i propietat
`RedsysPaymentIntentService::assertNoCompetingUnnotifiedCourseIntent` depèn de `RedsysPaymentIntentRepository::findUnnotifiedBySource`. El blob heretat de main `735edecb4cd2247693c1fd6e1a6786937d054204` podia convertir `PDOStatement::fetchAll(false)` en `[]`, com si no existís cap ordre pendent. El front **propietari** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) ja havia corregit aquest defecte juntament amb `findByDsOrder/findByUuid`, `insert` i els altres accessos PDO. No es reimplementa ni s'obre un patch rival: la candidata integradora UC-112 incorpora **exactament els mateixos Git blobs** (no una còpia reescrita).

| Path | Blob owner #976 | Acció |
| --- | --- | --- |
| `sif/src/Repository/RedsysPaymentIntentRepository.php` | `931752d2db5a2b5df756b08d7ee5ea3ce25bf127` | Promoció exacta a #1181 |
| `sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php` | `2b830e4094d89124eb6bb6a512e9e7b76a527223` | Promoció exacta a #1181 i connexió al gate |

**HEAD owner observat:** `867c5d09e0d1ef12c3e39253031fc77a03b7d461` (OPEN/DRAFT, no integrat a main). La prova de procedència és la identitat SHA dels blobs, preservant el lloc i autoria original.

## Contracte efectiu
- `prepare/execute/fetchAll=false` ja no equival a absència de `DS_ORDER` ni d'intenció, retorna 503
- `FOR UPDATE`, esquema d'intents i snapshots immutables preservats
- Error MySQL `23000/1062` es propaga perquè el servei genèric faci rerelectura idempotent; errors FK no es maquillen
- L'absència confirmada de `redsys_verified_intent_retirement` `42S02/1146` només permet la consulta conservadora **sense exclusió**, que bloqueja reemissions no verificades
- No s'han introduït emissions de factura, notificacions Redsys ni operacions bancàries fictícies

## Gates
`sif/tests/run-uc112-selective-offline.php --course-only` té **16** subprocessos: 11 lint PHP i 5 runners, incloent el test exactament de #976. El conjunt general té **41** (18 lint + 17 runners + 6 probes de zona). Workflow UC-112 invoca el subset i inclou el repo com a trigger. Tristate 0=PASS, 1=FAIL real, 2=NO EXECUTAT. **En aquesta publicació no consta encara execució dels 16/41 subprocessos sobre checkout íntegre**. Les 70 proves PHP que figuren al dossier propietari #976 són històriques sobre el blob original; no substitueixen l'execució d'aquesta composició.

Pendent d'entorn i operació: MySQL8 concurrència, Redsys callback HMAC, payment_transaction/CHARGE/F1, PDF/QR/AEAT/SMTP, host DEV/PRE, flags i activació. **UC-115 PAUSADA; cap merge ni deploy**. Aquesta PR encara no canvia main.

## Compatibilitat del PDO sintètic amb el repo promogut · 20/10/2026

El runner UC-112 definia un `PDOStatement` sintètic amb constructor propi. Després de promocionar el repo de #976, `findByDsOrder/findByUuid` consulta `errorCode()` per diferenciar absència legítima de fallo SQL. En PHP 8.4.24, l'objecte sintètic sense override reprodueix **Error: X object is uninitialized**; el repo de producció no té aquesta fallada, només el doble de prova. S'ha implementat `Uc112BankProofStmt::errorCode(): ?string` retornant `00000` quan els errors no es simulen amb excepció/false i afegit un assert al mateix runner. **PHP natiu aïllat:** classe mínima sense override falla com esperat, classe amb override retorna `00000`. Runner complet UC-112 **NO EXECUTAT** sobre checkout físic, per tant cap fals PASS de la suite.
