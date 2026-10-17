# UC-117 — Traça obligatòria per a reintents GIFT i RELEASE idempotent (17/10/2026)

**Estat:** implementació funcional acotada **EN BRANCA #943**, no integrada, sense desplegament, DDL, flags, correus ni ús de BD real. **UC-117 global PARCIAL / NO-GO**. Aquest dossier amplia [08 — diagnòstic del ledger](08-auditoria-ledger-entitlements-2026-10-17.md) amb canvis efectius al camí de bescanvi GIFT. No converteix un diagnòstic en consum o política de restitució.

## 1. Font de veritat i abast

- Baseline canònic reconsultat: `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`.
- `AGENTS.md`, protocol del 11/10 i registre canònic consultats. Es manté que cada dret comercial és específic, que la factura emesa és immutable i que un reintent és idempotent i traçable.
- `CommercialEntitlementRepository` ja implementava GIFT `claimGiftHolder / reserve / consume / release`, amb event append-only i transacció de l'orquestrador. `GiftRedemptionService` ja verificava origen pagat, destí i fons; no s'ha creat un nou circuit fiscal.
- `#1052` és la PR **propietària de la consolidació UNIQUE/MEETING** (porta selectivament #953/#967/#956 i un gate de pricing OFF). Aquesta PR #943 no toca ni substitueix els seus fitxers WEB, el manifest, ni els flags; no doble-promocionar els canvis d'origen.
- DEC-UC106 manté la matrícula impagada sense caducitat automàtica. El `RELEASE` acotat a GIFT **no** allibera cupons WEB després d'un KO Redsys, timeout o baixa.

## 2. Defectes de runtime corregits en branca

### Reintent RESERVE

La implementació canònica acceptava qualsevol event del mateix `ACTION` i `CAUSATION_ID` com a replay d'una fila ja `RESERVED`. Ara exigeix que sigui una transició GIFT `ISSUED/ACTIVE→RESERVED` de resultat `SUCCESS`, mateix `UUID_ENTITLEMENT`, `CAUSATION_ID`, cap operació de consum i `RESERVED_AT` existent. Si no, **409 sense nova escriptura**.

### Reintent CONSUME

`CommercialEntitlementRepository::consume()` podia retornar la mateixa operació `CONSUMED` amb `reused=false` quan faltava l'event `CONSUME`. Ara necessita comprovant immutable `RESERVED→CONSUMED`, `SUCCESS`, mateixa clau d'idempotència, `UUID_OPERATION` exacte i `CONSUMED_AT`. Retorna `reused=true` només si tot coincideix.

La via **efectiva** `GiftRedemptionService::redeem()` també invoca `assertConsumedReplay()` després d'adquirir el lock del dret però **abans** de rellegir l'origen i reintentar la conciliació de fons. Si falta la traça, la transacció es reverteix i no es comunica fals èxit. No s'ha alterat el camí nominal de consum ni el retry posterior del llegat quan hi ha evidència vàlida.

### Reintent RELEASE

El mètode GIFT `release()` ja podia dur un dret reservat a `ACTIVE` o `EXPIRED` amb un event `RELEASE`. Ara un reintent sobre aquests estats retorna `reused=true` **únicament** si existeix el mateix event `SUCCESS`, `RESERVED→ACTIVE/EXPIRED`, mateix `UUID_ENTITLEMENT`, `CAUSATION_ID` i `REASON_CODE`, sense `RESERVED_AT` ni `UUID_OPERATION`. Una fila `ACTIVE` original o un dret `CONSUMED` no es pot alliberar amb aquesta via. Es preserven totes les comprovacions del camí normal `RESERVED`.

**Regla de seguretat:** cap d'aquestes modificacions executa un RELEASE nou per un canvi d'estat bancari, no edita factures, no activa un dret nou, ni aprova transferències, anul·lacions o restitucions no documentades. Els casos històrics sense events correctes necessiten anàlisi humana, no reparació silenciosa.

## 3. Fitxers i SHA remots

| Ruta | Blob publicat a #943 | Estat |
| --- | --- | --- |
| `sif/src/Repository/CommercialEntitlementRepository.php` | `ec10658994189b3da479e19179a949ec25bf95c2` | Adaptat del main; replays GIFT strictes |
| `sif/src/Service/GiftRedemptionService.php` | `496acb93fd557a488bdbf9ad965ea5f23208e8b7` | Adaptat del main; servei real consulta event |
| `sif/src/Domain/CommercialEntitlementReplayEvidence.php` | `f916a29a6d07f76106f82db58e8df9283f55acc1` | Nou comprovador pur, sense DML |
| `sif/tests/run-uc117-gift-replay-evidence-no-db.php` | `f8ee424b3e800a21f414889add8d3bc0b4f34209` | 27 casos PHP del helper, exactament provats |
| `sif/tests/run-uc117-gift-replay-wiring-no-db.php` | `f1cebc8690276a44a56a552e5baf4415287aac71` | Test executable del repositori/servei complets amb PDO fake; preparat, no executat íntegrament aquí |
| `sif/tests/uc117_gift_replay_wiring_contract.cjs` | `eff5a1440d9e4bf931bff861e4e202b198eeb141` | Contracte estàtic del wiring, prova reproduïda sobre fonts GitHub exactes |
| `.github/workflows/uc117-entitlement-ledger-offline.yml` | `9549e942fd55600cabe9eeaa029ac5b18f6ee661` | Lint + suites PHP i contracte Node, matriu 8.2/8.4, sense BD |

`original/` i `codi-drive/` no s'han tocat. No s'ha reactivat el generador de promocions legacy, ni escrit al ledger amb rutes anteriors.

## 4. Proves reals i no realitzades

**PASS local verificat** (PHP 8.4.24): `php sif/tests/run-uc117-gift-replay-evidence-no-db.php` **27/27** casos purs, incloent replay RESERVE/CONSUME/RELEASE vàlids i casos de manca d'event, contradicció de motiu/operació, canvi de clau i timestamps absents. `php -l` sobre helper, test pur i test de wiring **3/3 PASS**. Node 22.16.0: sintaxi del contracte PASS, i la mateixa lògica sobre blobs GitHub reals **12/12 PASS estàtic**. Comprovació de hash de fitxers nous local→GitHub executada.

**NO EXECUTAT EN AQUEST TALL:** runner PHP complet `run-uc117-gift-replay-wiring-no-db.php` contra checkout íntegre, suites MySQL 8 reals, dues sessions, navegador, SMTP, Redsys, cobrament, PDF/QR i AEAT. La prova de wiring està **preparada**, no es presenta com a PASS natiu. Les CI anteriors tenien jobs sense passos; verificar el nou workflow sense inventar que els asserts s'han executat.

**Prova a executar després d'integrar:** executar el runner complet i la suite GIFT existent, inspeccionar efecte del nou rebuig sobre històrics consumits/RESERVED sense event, i confirmar que no s'han d'alliberar codis WEB ni mutar factures. L'absència de dada en un entorn no autoritza corregir-la directament.

## 5. Pendents de UC-117 global

- **#1052:** consolidar UNIQUE/MEETING amb main actual, preservant #978, #963/#976 i proves de tipus/curs/snapshot; no fusionar duplicats #953/#967 de manera independent.
- **Decisió comercial pendent:** consum de cupó UNIQUE a matrícula persistent impagada vs reserva, anul·lació/restitució, transferibilitat, acumulació, zero net i codes històrics amb `#`.
- **Validació fiscal pendent:** menció de codis als PDF i tractament de drets amb valor monetari. No canviar factura emesa.
- **Entorn:** migracions i índexs aplicats, concurrència real, integritat de dades històriques, autorizació, logs/rate-limit, outbox, WEB→PAY→SIF i E2E. Proves UC107 expressament ajornades es respecten.

**Estat separat:** canvi de runtime GIFT **IMPLEMENTAT EN BRANCA**; helper **PROVAT offline**; verificació completa i CI **PENDENTS**; UC-117 transversal **PARCIAL / NO-GO**; sense merge, DDL, FTP, desplegament, flags o secrets.

## 6. CI del HEAD auditat

Workflow específic `UC-117 entitlement ledger read-only offline` run `38984895979`: GitHub el marca com **failure** als jobs PHP 8.4 `117253947473` i PHP 8.2 `117253947683`, però la lectura dels dos retorna **`steps=[]`**. Per tant, la CI **NO acredita execució d'asserts**, tampoc permet atribuir el vermell al PHP. No reexecutar compulsivament ni confondre les 27 comprovacions locals del helper amb aquesta CI. Evidència exacta al [JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-replay-evidence.json).
