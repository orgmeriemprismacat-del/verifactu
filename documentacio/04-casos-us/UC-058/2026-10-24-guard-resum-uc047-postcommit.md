# UC-058 — prova de resum UC-047 tipificat abans d'encolar el rebut

**Data:** 24/10/2026. **Base de codi** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, PR propietària [#1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221). Es manté la decisió conjunta `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`.

## Defecte reproduïble per lectura

`Uc023FirstManualSettlementDispatcher::execute()` ja impedia invocar la notificació quan el resum UC-047 no era `VERIFIED`, però `Uc023PostcommitManualNoticeRuntime::afterCommit()` només rebia el resultat `PROJECTED` d'UC-023. La precondició UC-047 existia **només al consumidor actual**, no a l'API del runtime. Un consumidor nou o un error de cablejat podria ometre-la sense que el servei UC-058 fallés tancat (quan s'habilitin els flags). Aquest forat és una regressió de contracte, **no** una prova d'un enviament real incorrecte.

## Canvi restringit

- `Uc023PostcommitManualNoticeRuntime::afterCommit(..., array $summary = [])` exigeix internament resum `VERIFIED`, `uuid_payment` idèntic al CHARGE original, `invoice_count` enter positiu i els tres indicadors de no-repetició de diners/emissió en `false`. Absència, error o contradicció → `PENDING / UC058_UC047_SUMMARY_NOT_VERIFIED`, `notification_queued=false`, `smtp_attempted=false`, `retry_payment=false`. Es conserva el doble opt-in i no es crea cap servei de diners.
- L'únic consumidor directe `Uc023FirstManualSettlementDispatcher` passa el resum que ja acaba de comprovar, mantenint el guard de VERIFIED anterior. No es toca el llançador d'F1, CHARGE, writer WEB ni cap ruta pública.
- Nou `run-uc058-postcommit-summary-guard-no-db.php`: els casos negatius i positius són sintètics, amb PDO fake i callback d'outbox injectat, sense socket, SMTP, BD, HTTP, dades ni flags persistits.

## Límits de recuperació i propietaris

El CLI `sif/scripts/recover-uc023-web-family.php` (propietari [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218)) pot reaplicar la projecció WEB des del mateix CHARGE SIF, però no consta que reprengui el resum UC-047 i l'avís UC-058 després d'`--apply`. Cal recuperar únicament aquests efectes postcommit, amb relectura autoritativa i claus idempotents; **mai** tornar a cobrar, emetre una F1 o fer replay SMTP. Aquesta PR UC-058 **no modifica** el CLI d'una altra PR. `SAVE_SEND` de notes i acord de fraccionament no forma part del rebut.

**Qualificació:** revisió estàtica de la candidata (resultats en fitxer d'evidència apart). Tests PHP natius, MySQL8, SMTP, HTTP/E2E, concurrència i acceptació conjunta **NO EXECUTATS per ajornament explícit #1239**. No hi ha merge, deploy, FTP, DDL, flags, banc, AEAT ni activació de transports.


## Traçabilitat del resultat idempotent (24/10/2026)

El valor `QUEUED_OR_REUSED` **no distingeix per si sol** una notificació nova d'una notificació que ja era `SENT` o `SENDING`. El runtime UC-058 exposa ara `outbox_status` **només després d'un resultat tipificat vàlid**, sense consultar ni tornar a enviar SMTP. El dispatcher privat copia els camps `notification_uuid`, `notification_outbox_status` i `notification_idempotency_reused` al resultat de la primera F1; si no hi ha outbox acreditat, són `null` i `notification_queued=false`. `SENT` significa acceptació anterior del transport, **mai lliurament a bústia**.

Aquest canvi és de traçabilitat del rebut ja confirmat, no afegeix un consumidor ni un estat fiscal. Els casos de regressió sintètica cobreixen `PENDING` nou, `SENT` reutilitzat i terminals falsament declarats com a nous. Proves PHP reals **NO EXECUTADES** per #1239.


## 24/10/2026 · ACK de projecció WEB UC-023 complet

L'ACK de `Uc023WebPaymentProjectionRuntime` no és un simple estat `PROJECTED`: porta `uuid_factura` canònic, `inscription_id` positiu, `projected_payment` decimal de dos dígits i `retry_payment=false`. El guard local `Uc023PostcommitManualNoticeRuntime::verifiedUc023Projection` comprova ara aquests camps **abans d'intentar el lector WEB/outbox**. Un `PROJECTED` orfe o incomplet retorna `PENDING` sense correu ni reintent econòmic. Això complementa, però **no substitueix**, les relectures autoritatives de CHARGE, factura, assignació i receptor del servei d'encolament. No es canvia l'esquema ni el productor UC-023.

Regressions negatives amb ACK sense UUID, identificador textual, quantitat no exacta i `retry_payment=true` afegides al runner sintètic. Execució nativa ajornada per #1239; no certificar PASS funcional per lectura estructural.


## 24/10/2026 — identitat original del rebut en el gate de l'outbox

El resultat `PROJECTED` de WEB i el resum `VERIFIED` d'UC-047 tenen estructura pròpia, però no demostren per si sols que el primer pertanyi a la **mateixa factura i inscripció** del `UUID_PAYMENT` retornat pel COMMIT fiscal. Ara `Uc023FirstManualSettlementDispatcher` transmet explícitament els tres identificadors originals de l'emissió confirmada: `uuid_payment`, `uuid_factura` i `inscription_id`.

`Uc023PostcommitManualNoticeRuntime::verifiedUc023Projection` compara aquests valors, amb tipus estrictes, amb l'ACK WEB i el `UUID_PAYMENT` que valida UC-047. També rebutja una projecció d'import acumulat igual a zero: no és un rebut confirmat. Quan falta una identitat o hi ha contradicció, retorna `PENDING / UC058_UC023_RECEIPT_IDENTITY_NOT_VERIFIED` abans d'obrir WEB/encolar; aquest codi només pot sortir del dispatcher mitjançant whitelist. El paràmetre de compatibilitat és opcional, però **sense la prova d'identitat original no hi ha encolament**, encara que els flags estiguessin habilitats.

Regressions sintètiques afegides per a factura aliena, inscripció aliena, UUID_PAYMENT diferent, prova absent i `projected_payment=0.00`. **NO EXECUTADES** en PHP per l'ajornament #1239. Es preserva el lector SIF/WEB autoritatiu del servei d'outbox; aquesta comprovació no és una afirmació de prova MySQL/SMTP.
