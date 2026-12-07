# UC-090 — Control durable d'un únic enviament i ACK de proveïdor (27/10/2026)

**Estat: CODI EN BRANCA, NO-GO de la UC-090 completa.** PR #1295 `DRAFT`. Sense fusió a `main`, cap migració aplicada, SMTP/HTTP/portal client, banc, saldo, AEAT o desplegament.

## Increment funcional

- `sif/src/Service/LateDiscountNotificationDeliveryJournal.php` afegeix `claim()` i `acknowledge()` per a `CHOICE_REQUESTED`, `CHOICE_RECORDED` i `SETTLEMENT_VERIFIED`.
- Llegeix sota `FOR UPDATE`, sempre en una transacció del caller, **primer la tria, després el resultat canònic si pertoca i finalment l'outbox**. No canvia ni crea els journals.
- Comprova `EVENT_KEY`, `EVIDENCE_HASH`, tria, pagador i certificat terminal. Descarta noves invitacions quan el cas ja té decisió, sense contactar l'usuari.
- Un proveïdor intern verificat ha de validar la persona pagadora o representació legítima, destinatari, consentiment de comunicació i canal. El servei només admet proves vinculades al cas, tipus, hash congelat i pagador. **No s'hi ha implementat cap lector d'identitat autenticada ni destinatari real**; les closures de test no són fonts de producció.
- El primer claim es desa com a `SENDING`, amb un únic intent, hash de lease i fingerprints de destinatari/autorització. Cal **COMMIT confirmat abans de qualsevol enviament extern**, amb segona comprovació de vigència al worker. La clau idempotent de proveïdor és l'`EVENT_KEY`.
- Ni un timeout ni un lease caducat fan un retry automàtic. Un `SENDING` incert exigeix reconciliar el proveïdor abans de qualsevol altra actuació.
- L'ACK només és acceptat després de llegir proves independents d'acceptació del canal amb fingerprint coincident i amb el lease original. `SENT` significa **acceptació pel canal**, mai lliurament a la bústia o dret econòmic.
- L'addició SQL preparada `sif/database/migrations/2026_10_27_000101_uc090_delivery_ack.sql` requereix 000090, 000092 i 000100; afegeix 5 camps opcionals i un CHECK d'estats. No aplicar sense preflight MySQL 8, revisió FKs, schema drift i autorització.

## Proves

`php -l` als dos PHP nous: **PASS**. `php -d error_reporting=E_ALL sif/tests/Unit/LateDiscountNotificationDeliveryJournalFakePdoTest.php`: **31 PASS / 0 FAIL**, amb PDO simulat, PHP 8.4.24. Inclou invite obsoleta, únic intent, ACK vàlid/invàlid, lease forjat, canvis de hash, avisos de resultat fiscal no acreditat, SQL `prepare=false`, rol/identitat no verificada, control de data amb rellotge de BD i replays. Les fonts i test publicats coincideixen amb blobs provats:

| Fitxer | SHA blob Git |
| --- | --- |
| `LateDiscountNotificationDeliveryJournal.php` | `cce53e4eaebaf1975c502463e3653eed1a97ddb8` |
| `LateDiscountNotificationDeliveryJournalFakePdoTest.php` | `2d3f57e548a679ecca55f302500de7bea301d818` |
| `2026_10_27_000101_uc090_delivery_ack.sql` | `1c3b89bfe9108eab5d2f56b2c8da9856f19dad8a` |

No s'ha executat MySQL 8, dues connexions concurrents, HTTP/HMAC, SMTP, simulació de proveïdor real, migració a host ni regressió completa del SHA final. Cap configuració real ha estat activada.

## Pendents per tancar UC-090 (mateix criteri DEC-UC090-POSTPAY-CUSTOMER-CHOICE)

1. **P0-B**: protegir tots els productors reals de CURS/PACK/GRUP quan hi ha descompte pendent i recongelar oferta després de denegació.
2. **P0-C**: conciliar dret net real després de rectificatives, totes les fraccions/factures i lots compartits, amb titular acreditat i sense estimar repartiments.
3. **P0-D**: origen fiscal autoritzat per factura UC-074 i execució UC-005, amb validació fiscal i recuperació de l'estat fiscal.
4. **P0-E**: autenticació del pagador/representant al canal client, elecció privada, readers de prova, executor canònic UC-028/029/105, worker de notificació real i reconciliació de resultats desconeguts. Les dues closures d'aquest increment no es poden considerar implementacions d'aquestes fonts.
5. **Proves/integració**: MySQL 8 + locks, conflictes amb `main`, tests HTTP, proveïdor, E2E, revisió fiscal, esquema i release. Les proves simulades no acrediten això.

No crear una altra font de saldo, refund ni rectificatives. No habilitar endpoints financers a partir del `should_send` de `claim()` ni enviar res abans de confirmar el commit.