# UC-020 / UC-016 · Persistència de callback Redsys i comprovació de duplicats

**Data:** 20/10/2026. **Main revisat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **PR propietària:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), DRAFT, no fusionada. **Abast:** `RedsysNotificationRepository`, dependència de recuperació de notificacions de l'intent de curs que consumeix l'UC-020; sense tocar worker, callbacks HTTP, política d'import o estat fiscal.

## Fonts revisades i procedència

- `main`: `sif/src/Repository/RedsysNotificationRepository.php@f3b36682c0ef3013c0392319ba9341e898ac4e92`, amb l'exigència `BINARY DS_ORDER = BINARY ?` que preserva exactament els identificadors en una collation insensible a majúscules.
- Branca #976 abans: blob `e71ab197f16c14bdda6c663bb3e36b1b052cab64`, sense aquesta restricció binària i amb lectura `prepare/execute/fetch` i INSERT sense comprovar els falsos de PDO.
- **Blob candidat adaptat selectivament:** `f1ababeb3337d2b9a5d7bf9101956d82fc617c79`. Conserva la resta del SQL, 11 paràmetres, hash del payload, els estats de notificació i la regla de clau duplicada 23000/1062.
- **Prova executable nova:** `sif/tests/run-uc020-redsys-notification-pdo-offline.php@0190809d41d23f14c4c892e9965d66e91e02fd83`.
- No s'ha modificat `original/`, `codi-drive/`, el servei Redsys, ni cap PR UC-116/GRUP competidora. És un forward-port puntual del predicat binari de `main` i una correcció de lectura/escriptura en la **mateixa** branca propietària.

## Contracte corregit

1. `findByDsOrder`: retorna absència únicament després de `prepare/execute` vàlids i `fetch=false` amb SQLSTATE `00000/02000`. Un error silenciós, una excepció PDO o un SQLSTATE indeterminat són **503**; manté `FOR UPDATE` quan se sol·licita i compara els dos paràmetres exactes de `DS_ORDER`.
2. `recordReceived`: un `prepare/execute=false` **no** pot retornar `duplicate=false`; exigeix un `lastInsertId` positiu i representable abans de confirmar el rebut. Un resultat incert produeix `503`, sense cap segona operació a cegues.
3. Clau duplicada: només una `PDOException` explícita amb `23000/1062` permet consultar el guanyador, ara sota `FOR UPDATE` i amb comparació binària de `DS_ORDER`. Sense guanyador, cal **conciliació 503**; un duplicat contradictori dóna **409**.
4. La comprovació d'idempotència inclou ara també `IDPAG` i `SIGNATURE_VALID`, a més de l'import, codi resposta, terminal, versió de signatura i hash de payload ja existents. Un pagador o una verificació de signatura diferents **no** han de reutilitzar un callback anterior.
5. Errors PDO aliens al duplicat no s'exposen com a `PDOException` amb detall intern: `SifException::unavailable(503)`. No s'emet cap línia de factura, ni es cobra, ni es genera `DS_ORDER` en aquest repositori.

## Prova executada de la font real, sense MySQL

**PHP CLI 8.4.24** local sobre la font completa de producció, el `SifException.php` real i el runner versionat. S'han comparat els tres fitxers per `git hash-object` amb els SHA Git publicats. **25/25 PASS**, exit 0; `php -l` dels tres fitxers PASS. El primer intent del runner tenia un error de fixture: el doble PDO convertia `SQLSTATE=null` en `00000` amb `??`; s'ha reparat amb `array_key_exists`, sense modificar la font de producció, i reexecutat **25/25 PASS**.

Els 25 escenaris inclouen prepare/execute/fetch falsos i excepcions, SQLSTATE `HY000/null/00000/02000`, consulta `FOR UPDATE` amb predicat binari i dos bindings, INSERT de 11 camps, resposta `lastInsertId` falsa/zero/overflow, notificació repetida idèntica, pagador/signatura/hash contradictoris, guanyador de clau absent i SQLSTATE duplicat fals.

```sh
php -l sif/src/Repository/RedsysNotificationRepository.php
php -l sif/tests/run-uc020-redsys-notification-pdo-offline.php
php sif/tests/run-uc020-redsys-notification-pdo-offline.php
```

**NO EXECUTAT:** MySQL real, locks de dues sessions, notificació signada Redsys, worker de cobrament, persistència de factura i assignacions SIF, AEAT/PDF/QR, HTTP/SSL/HMAC, DEV/PRE/PROD, DDL, GRANTs, migracions, flags i desplegament. GitHub Actions només acreditarà proves si es poden inspeccionar passos i logs del HEAD final.

**Estat:** correcció tècnica implementada i provada **en branca #976**, no integrada a `main`. L'UC-020 completa continua **PARCIAL / NO-GO**, amb dependències #1162, #1060, #1143, #963/#1156, #1052 i decisions pendents a #973.
