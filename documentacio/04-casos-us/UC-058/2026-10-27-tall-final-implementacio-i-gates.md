# UC-058 — Tall final de la implementació de codi i gates de publicació (27/10/2026)

**Objectiu d'aquest tall:** tancar l'abast d'implementació aprovat sense duplicar els consumidors i separar-lo explícitament de la validació conjunta i del desplegament. **Codi UC-058 dins el perímetre aprovat: IMPLEMENTAT EN CANDIDATA.** No equival a merge, integració a DEV, autorització d'SMTP o acceptació E2E.

## 1. Font canònica i reconciliació

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main` contrastat: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`.
- PR integradora: [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), branca `integration/uc002-023-047-058-postcommit-20261026`, `OPEN/DRAFT/NO-GO`.
- Històric específic [#1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221) **inclòs en la història de #1331** (GitHub compare: 543 ahead / 0 behind). No cal tornar a portar #1221 ni duplicar executors. La integradora també conté el recorregut postcommit UC-002/023/047; no importar massivament les branques #1218 o #1109.
- Dependència de propietat UC-111: [#1109](https://github.com/orgmeriemprismacat-del/verifactu/pull/1109) continua separada. El canvi selectiu a `NoviceSecretaryOutboxDeliveryGate` està en #1331, i s'ha comunicat a la PR propietària per revisar-lo abans d'una fusió.

## 2. Matriu de codi completat dins la UC-058

| Canal/plantilla | Productor/consumidor propietari | Estat |
| --- | --- | --- |
| CURS `COURSE_PAYMENT_CONFIRMED` | Productor de curs i `process-course-notification-outbox.php` | Codi integrat a `main`, millores comunes en candidata |
| PACK complet/fraccions | Productor PACK / `PrivatePaymentNotificationWorker` | Codi integrat a `main`, guards comuns en candidata |
| GRUP rebut sense factures personals | Productor GRUP / worker privat | Codi integrat a `main`, guards comuns en candidata |
| REGAL compra | Productor de compra / worker privat | Codi integrat a `main`, guards comuns en candidata |
| USOC canvi curs | Productor i compositor específic / worker privat | Codi integrat a `main`, guards comuns en candidata |
| USOC validació Secretaria | Productor propi / `process-usoc-secretary-notifications.php` | Codi integrat a `main` |
| Rebut manual UC-002 i fracció UC-023 | `ManualCourseReceiptNoticeService`, compositor i worker manual, resum fiscal UC-047 `VERIFIED` | **Només candidata #1331**, gates OFF |

Els executors són exclusius per plantilla. La producció del missatge utilitza l'outbox SIF amb clau d'idempotència i UUID immutable; cap worker de notificacions emet F1 ni CHARGE. `SENDING` amb SMTP incert queda per a revisió humana, mai per a reenviament automàtic. La fracció manual exigeix resum original i factura fiscal única verificats.

**Exclusions de perímetre, no pas funcionalitat perduda:** `GIFT_RESERVATION_*`/`GIFT_REDEEM_*` (cutover WEB), `NOVICE_DECISION_*` (UC-111) i `SAVE_SEND` de notes d'alumne ([#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237)). No se'ls atribueix cap enviament del worker genèric.

## 3. Enduriment final implementat en la candidata

Els increments de 27/10 cobreixen: UUID canònic i transport SMTP abans de SQL; postclaim `SENDING` encara vigent; comparació semàntica de JSON, relectura de destinatari/adjunt; error pretransport separat del resultat SMTP ambigu; límit de recuperació de 100 rebuts; comprovació estricta de factura original UC-047; transaccions manual de requeue i reconciliació amb ACK de BEGIN/COMMIT; errors PDO silenciosos de `prepare/execute/fetch/fetchAll/rowCount` en consumidor, servei central i productor `NotificationOutboxRepository`; protecció del journal de propietat UC-111.

No s'ha introduït cap política nova de pagament, plantilla de notificació ni canal addicional. No existeix cap segon worker ni segona ruta de notificació del rebut manual.

## 4. Inventari release i proves executades

**Manifest PAY comprovat a l'HEAD consultat:** `sif/config/pay-domain-deployment.json` blob `e2f39c570f804a47a5764c4bf96404c6af0f1ff1`, amb **1.232 entrades SIF, 135 WEB i 702 WEB-runtime**; 0 duplicats en cada llista. Els 11 paths runtime crítics consultats (ledger, repository, gate UC-111, workers i scripts privats) consten **exactament un cop**. Aquest control no executa el builder.

**Gate offline UC-058:** `php sif/tests/run-uc058-implementation-offline.php` amb **21 scripts declarats i 21 fitxers localitzats a GitHub** a la candidata. El gate complet **NO S'HA EXECUTAT** en un checkout íntegre; no assignar-li PASS.

**Proves PHP 8.4.24 natives del subconjunt local disponible (fitxers de test amb hashes Git idèntics a GitHub):**
- `run-uc058-cli-operator-safety-no-db.php`: **18/18 PASS**;
- `run-uc058-operator-transaction-fences-no-db.php`: **24/24 PASS**;
- `run-uc058-outbox-enqueue-idempotency-no-db.php`: **25/25 PASS**;
- `run-uc058-uc111-journal-membership-no-db.php`: **9/9 PASS**, amb classe local reduïda al mètode compartit (no equival a executar la classe completa).

**Total: 76 comprovacions PASS en quatre tests acotats, no 21 suites.** Cap MySQL, SMTP, HTTP ni AEAT. Artefacte de sortides locals: `uc058_offline_subset_2026-10-27.json` de la sessió de comprovació, amb hashes i codis de sortida. No extrapolar aquests resultats a altres scripts.

## 5. Gates pendents abans de fusió / release

1. Amb un checkout complet i `SIF_ENV=local`, executar `php sif/tests/run-uc058-implementation-offline.php`, guardar `HEAD`, versió PHP i sortida dels **21** scripts. Reparar només fallades reproduïdes; cap suite executada s'ha d'anotar com a superada sense resultat real.
2. Revisar els contractes compartits UC-111 #1109, especialment `NoviceSecretaryOutboxDeliveryGate`, `NotificationOutboxDeliveryService` i els seus locks `journal → outbox`, i conservar codi més recent del front propietari. Evitar imports globals de PR divergents.
3. Fase d'acceptació conjunta prevista a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239): MySQL8/locking/concurrència, HTTP/HMAC, replay després de COMMIT, PDFs, Redsys, SMTP QA DEV, comprovació de rutes PAY i WEB, 503/410/flags. No executar proves destructives fora de fixtures `sif_test*`; `sif_dev`, `factures` i dades reals mai són fixtures destructives.
4. Qualsevol fusió a `main`, transferència FTP, DDL, retirada de hard-503, activació de flags o enviament SMTP requereix un GO diferenciat després dels gates. A la fotografia actual la PR queda **OPEN/DRAFT/NO-GO**.

**Conclusió honesta:** **TANCAMENT D'IMPLEMENTACIÓ DE CODI DEL PERÍMETRE UC-058: SÍ, EN CANDIDATA.** **CICL E2E/VALIDACIÓ CONJUNTA, MERGE I DESPLEGAMENT: NO.** No hi ha un defecte nou acreditat que justifiqui reobrir una altra implementació paral·lela només perquè els tests d'entorn siguin diferits.
