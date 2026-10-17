# UC-117 · GIFT: codi canònic, consulta bloquejada i prova de reserva abans de consumir (17/10/2026)

**Estat:** implementació funcional en la branca de la [PR #943](https://github.com/orgmeriemprismacat-del/verifactu/pull/943); **no integrada a main**, sense migració/desplegament/flags. Actualitza parcialment els dossiers [09](09-gift-replay-i-release-idempotent-2026-10-17.md), [10](10-gift-atomicitat-i-caducitat-2026-10-17.md) i [11](11-gift-claim-replay-proof-2026-10-17.md). **UC-117 global PARCIAL / NO-GO.**

## 1. Baseline i procedència

- Tall main de partida: `489c2bcff4a1dae1b95c369c171e817f199a1142`. S'han reconsultat `AGENTS.md`, el registre canònic i el protocol de decisions vigents. Cap política fiscal o comercial nova s'ha aprovat.
- Front compartit UNIQUE/MEETING: **#1052**, encara DRAFT i no fusionat. #978 continua sent propietari de la promoció temporal i comparteix el writer WEB/manifest amb #1052. Aquest lot no toca ni el writer, ni `promocions.USED`, ni els manifests de release.
- El cicle GIFT especialitzat és del SIF; `GiftEnrollmentStager` i `GiftRedemptionService` creen transaccions sobre la BD SIF abans del claim/reserve/redeem. La política de matrícula impagada persistent d'UC106 es manté: cap expiració automàtica ni alliberament de codis després de fallada Redsys.

## 2. Correccions funcionals

**CLAIM inicial i identitat del codi.** `CommercialEntitlementRepository::claimGiftHolder` valida que el `CODE_HASH` de la fila rebuda correspon exactament al hash canònic proporcionat i que el titular provisional és el que pertoca. El `UPDATE` compara `UUID_ENTITLEMENT`, `HOLDER_PARTY_KEY`, `STATUS`, **`CODE_HASH`** i `ENTITLEMENT_TYPE=GIFT`; comprova al motor SQL que no hagi expirat. Evita que una altra fila, codi o canvi concurrent produeixi una assignació amb un dret obsolet.

**Lectures bloquejades.** `findByCodeHash($db, $hash, true)` exigeix una transacció activa abans de fer `SELECT ... FOR UPDATE`; la previsualització pública/no-mutadora `false` es conserva. `findEquivalentEvent()` exigeix igualment transacció activa i fa una lectura bloquejada `ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE`; amb dos events mateix dret/acció/causació falla, sense un replay arbitrari.

**RESERVE → CONSUME.** `CommercialEntitlementRepository::consume()` ja no es basa només en `STATUS='RESERVED'`. Abans de l'UPDATE de consum exigeix `RESERVE/SUCCESS`, mateix `UUID_ENTITLEMENT`, mateix `CAUSATION_ID` i estat d'origen/FINAL compatible amb `CommercialEntitlementReplayEvidence::assertReserved()`. Si manca l'event, és d'una altra clau, està duplicat o és inconsistent, es retorna conflicte **abans de modificar el ledger**. Els controls de transacció, caducitat PHP i `UTC_TIMESTAMP()` dins UPDATE romanen vigents.

**Sense polítiques noves.** Aquesta correcció no fa reserves noves, cancel·lacions, alliberaments de promocions `UNIQUE`, restitucions ni facturació. Els events històrics inconsistents s'investiguen, no es fabriquen.

## 3. Fitxers i SHAs Git verificats

| Fitxer | Blob a #943 | Classificació |
| --- | --- | --- |
| `sif/src/Repository/CommercialEntitlementRepository.php` | `c274a69a48b9ecbf22c983adf63d64b73477c96f` | **ADAPTAT**; GIFT CAS/hash, lock i prova RESERVE |
| `sif/tests/run-uc117-gift-claim-cas-no-db.php` | `7c0524f1bb59bb63682ed4870b8f671b17744c1d` | **NOU**; prova real de CLAIM amb PDO fake |
| `sif/tests/run-uc117-gift-reservation-proof-no-db.php` | `5dca1208b55423391a53332267004df125c7e155` | **NOU**; prova real de reserva→consum amb PDO fake |
| `sif/tests/run-uc117-gift-replay-wiring-no-db.php` | `6ceab081f0f2464bde277a921e99fee7571ce6d0` | **AMPLIAT**; suite funcional del servei i repositori, NO executada completa |
| `sif/tests/uc117_gift_transition_wiring_contract.cjs` | `a9990aa4cf878a09db3d09e8902896f8eaf6e2ef` | **AMPLIAT**; contractes de CAS i reserva |
| `sif/tests/uc117_gift_replay_wiring_contract.cjs` | `bb79cfe0ecdfde6c7e5c535aa8497d54996f45f6` | **AMPLIAT**; relectura d'events bloquejada |
| `.github/workflows/uc117-entitlement-ledger-offline.yml` | `f00df912a47581e38e5bf9e4e156dcd27e140af6` | **AMPLIAT**; PHP 8.2/8.4 |

No s'han copiat fitxers massius de `original` o `codi-drive`; cap migra ni toca credencials o dades.

## 4. Proves executades realment

**PHP CLI natiu 8.4.24 sobre els fitxers exactes de GitHub, reconstruïts en checkout local aïllat i verificats amb `git hash-object`:**

- `php sif/tests/run-uc117-gift-claim-cas-no-db.php`: **19/19 PASS** amb `CommercialEntitlementRepository` real, guard real i PDO doble. Cobreix bloqueig en autocommit, consulta no bloquejada, hash canònic, compare-and-set fallit i correcte, i event CLAIM únic amb titular hashejat.
- `php sif/tests/run-uc117-gift-reservation-proof-no-db.php`: **26/26 PASS** amb repositori real. Cobreix event RESERVE absent, clau diferent, event fallit/duplicat, caducitat, transacció absent, CAS concurrent fallit, event CONSUME correcte i absència de DML als rebutjos.
- `php -l`: **7/7 PASS** als 5 PHP productius i els 2 tests reconstruïts (repositori, proof, transition, `SifException`, `UuidGenerator` i els dos tests).
- **SHA local i remot**: els dos tests i el repositori donen exactament els blobs Git de la taula.

El motor MySQL real, dues sessions i l'HTTP/browser **NO EXECUTATS**. El test amb PDO simulat valida les invocacions i les respostes del codi PHP, però no prova `SELECT FOR UPDATE` ni `UTC_TIMESTAMP()` sobre un servidor real.

Les suites antigues del dossier 11 estan separades: 45/45 replay GIFT pur, 13/13 transacció/caducitat pur, 17/17 auditoria del ledger simulada i 7/7 frontera CLI sintètica. No sumar-les com a proves MySQL ni E2E.

## 5. Bloquejos restants

- **#943 i #1052 encara DRAFT/no merge.** Reconciliar #1052 ↔ #978 en fitxers WEB compartits sense perdre drets ni preus; no fer doble forward-port de #953/#967.
- Decisió comercial pendent: reserva vs consum d'un codi UNIQUE quan la matrícula persistent encara és impagada; baixa/restauració, acumulació, transferibilitat, codis amb `#` i zero net.
- Validació fiscal i test de WEB→PAY/SIF/Redsys/AEAT, PDF/QR, SMTP, MySQL 8 en dues sessions i històrics GIFT. Tests d'entorn UC107 expressament ajornats continuen ajornats.
- CI de GitHub no s'ha de marcar PASS sense passos executats. **NO GO de producció** independent de l'estat del codi.

**Estat separat:** codi funcional del subcircuit GIFT **IMPLEMENTAT EN BRANCA**, dos tests nous **PROVATS offline (45/45)**, MySQL/hosting **NO VERIFICATS**, UC-117 global **PARCIAL**, cap merge, FTP, desplegament, migració, flags o dades reals.

## Estat real del workflow al HEAD del 17/10

Al HEAD `0490ab39189c69ba7b1784b506d7a3131d8f38a1`, el workflow específic de la UC-117 [run 38993524034](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38993524034) figura `completed/failure`. Tant el job PHP 8.4 (`117280859580`) com el job PHP 8.2 (`117280859665`) retornen **`steps=[]`**. Per tant la CI és **NO VERIFICABLE A NIVELL D'ASSERTS**: no se'n pot inferir ni un FAIL funcional del PHP ni un PASS d'execució. La suite local sí s'ha reexecutat després d'actualitzar el workflow: **19/19 + 26/26 = 45/45 PASS**, set lints PHP PASS i els tres blobs locals del repositori/tests concorden exactament amb GitHub. Cap connexió a BD.

[Evidència JSON amb tots els resultats i límits](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-native-cas-reserve-evidence.json).
