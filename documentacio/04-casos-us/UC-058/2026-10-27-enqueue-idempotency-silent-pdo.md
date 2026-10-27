# UC-058 — Productor d'outbox: idempotència i errors SQL silenciosos

**Data:** 27/10/2026  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Candidata:** [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), **OPEN/DRAFT/NO-GO**. No es modifica `main`, no s'activen flags ni SMTP.

## Defecte detectat

`sif/src/Repository/NotificationOutboxRepository.php` és l'únic repositori de persistència d'outbox dels productors compartits. Amb `PDO::ERRMODE_SILENT`, `findByIdempotencyKey()` podia retornar `null` després d'un `SELECT` fallit perquè ignorava `execute() === false`. `enqueue()` podia continuar després d'un `INSERT` retornant `false`, buscar una fila amb la mateixa clau i declarar la notificació **nova** sense acreditar l'escriptura ni comprovar-ne la identitat completa. La fallada silenciosa per clau duplicada necessitava, en canvi, la mateixa recuperació idempotent estricta que el camí `PDOException 23000`.

Els camps requerits acceptaven cadenes només d'espais abans de normalitzar-se, fet que podia convertir una identitat aparentment informada en buida.

## Implementació aplicada a la candidata

- `findByIdempotencyKey()` comprova `PDOStatement`, `execute() === true` i, si `fetch() === false`, només tracta la fila com absent quan no hi ha error SQLSTATE (`00000`, `02000` o cap codi). Un error de fetch no és absència.
- `enqueue()` comprova el `prepare`, `execute` i `rowCount() === 1` de l'`INSERT`. La fallada silenciosa només es tracta com a duplicat si el codi SQLSTATE és **23000**, es pot rellegir la clau i **tots els camps del missatge coincideixen**. Una altra fallada no genera un fals `CREATED`.
- Després de crear el registre, es torna a llegir i es comproven els camps congelats, la clau i el mateix `UUID_NOTIFICATION`; no es pot retornar un `idempotency_reused=false` sobre un altre missatge.
- La normalització dels identificadors obligatoris rebutja valors buits. No es canvien camps fiscals, DDL, plantilles, política de reintents, destinatari ni contingut de les notificacions.

**Compatibilitat compartida:** el productor també s'utilitza amb les decisions UC-111, però el seu `NoviceSecretaryOutboxDeliveryGate` i l'ordre de locks `journal → outbox` no s'han tocat. Aquesta regressió inclou creació i reús d'una plantilla sintètica UC-111 al nivell de persistència; **no** valida el journal, el transport SMTP ni l'acceptació E2E d'UC-111.

## Proves natives acotades

`SIF_ENV=local php sif/tests/run-uc058-outbox-enqueue-idempotency-no-db.php` — **25 PASS / 0 FAIL**, PHP 8.4.24, sobre la classe `NotificationOutboxRepository` real i les dependències amb blobs idèntics a GitHub, reconstruïts localment; PDO/Statement sintètics, **sense MySQL ni SMTP**. Inclou fallades de `prepare/execute/fetch`, `INSERT` silenciós, zero/múltiples files, lectura posterior absent/divergent, UUID diferent, duplicat reutilitzable, contradiccions i cinc camps requerits només amb espais; dos controls de persistència UC-111.

- Lint PHP dels cinc fitxers del subconjunt: **PASS**.
- **5 mutacions negatives** (retirar ACK de consulta, ometre error `INSERT=false`, saltar comprovació del missatge creat, acceptar claus en blanc i ignorar error del `fetch`): totes **detectades** pel runner, i el test torna a passar un cop restaurada la font. També es prova un resultat `fetch=false` amb SQLSTATE estàndard `02000` (sense dades) que no és un error.
- Hashes exactes i comandes: [evidència JSON](../../05-proves-i-evidencies/UC-058/2026-10-27-enqueue-idempotency-native-php84.json).
- Registre incorporat al gate `php sif/tests/run-uc058-implementation-offline.php`: **20 suites preparades**, però **no** s'ha executat el gate complet en un checkout íntegre.

## Límits de validació i release

Els tests PDO simulats acrediten els guards del codi però **no** la transaccionalitat real, el `REPEATABLE READ` de MySQL8, els conflictes de clau simultanis, els locks UC-111, els endpoints HTTP, HMAC, Redsys, SMTP QA, l'entorn DEV ni el desplegament FTP. Un duplicat que no es pugui tornar a llegir continua fallant tancat; no es crea una segona notificació ni es reintenta el cobrament. L'acceptació conjunta UC-002/023/047/058 i els tests d'entorn continuen ajornats per la [issue #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Estat separat:** DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVES LOCALS ACOTADES PASS / NO VERIFICAT DEV / NO INTEGRAT `main` / NO DESPLEGAT.
