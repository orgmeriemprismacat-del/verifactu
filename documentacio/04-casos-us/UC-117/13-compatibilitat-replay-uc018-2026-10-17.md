# UC-117 — Compatibilitat del replay GIFT amb UC-018 (17/10/2026)

**Estat:** codi funcional implementat **EN BRANCA #943**, sense merge ni desplegament. Es preserva el contracte de UC-018 amb prova de causa original i sense nova mutació. **UC-117 transversal continua PARCIAL/NO-GO.**

## 1. Baseline, propietaris i regressió detectada

- `main` revisat: `09a8c61fcd9bff68048b4985b9b0c44ec259a664`. `AGENTS.md`, registre canònic de decisions, protocol del 11/10 i fitxa UC-117 `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` consultats.
- Prova canònica existent de UC-018 `sif/tests/Integration/GiftRedemptionServiceTest.php::testReplayBackfillsOrReusesSingleCompensationAllocation` (main blob `73a23af5cd32504055bdef38ef70ab9b4bf8f3a1`) exigeix que un regal ja consumit per **la mateixa matrícula** pugui recuperar l'assignació amb **una nova clau d'idempotència de petició**.
- Les correccions inicials del dossier [09](09-gift-replay-i-release-idempotent-2026-10-17.md) havien exigit la mateixa clau de petició fins i tot al reintent de consum terminal. Això **introduïa una regressió real de contracte**, encara que el benefici de comprovar l'event immutable era correcte.
- A més, la lectura anterior de [11](11-gift-claim-replay-proof-2026-10-17.md) exigia la mateixa causa original al reús de titular: després d'un `RELEASE` explícit i legítim, una inscripció diferent del **mateix titular** duria una altra clau de petició, i la nova comprovació bloquejaria el reús del dret.
- **SUPERADA PER aquest dossier** només l'exigència de comparar el nou `idempotency_key` de petició amb el `CAUSATION_ID` original en un replay **que no modifica el dret**. Continua vigent comprovar la causa immutable original i impedir dades/evidències contradictòries. No es desbloqueja reassignar un dret ja `CONSUMED` a una matrícula nova.

## 2. Correcció funcional per al consum ja confirmat

A `CommercialEntitlementRepository::assertCommittedConsumption()`, un dret GIFT `STATUS=CONSUMED` només es considera reutilitzable si:

1. `UUID_ENTITLEMENT`, `CONSUMED_UUID_OPERATION` i operació destí són exactament els mateixos, sota transacció activa/lock de fila ja adquirida pel servei.
2. Hi ha **exactament un** event `CONSUME` per al dret i operació destí; lectura `LIMIT 2 FOR UPDATE`. Dos events o cap provoquen conflicte. La consulta no exigeix la **clau nova** com si fos l'original.
3. La causa original és no buida i `assertConsumed()` acredita `RESERVED→CONSUMED`, `RESULT=SUCCESS`, `CONSUMED_AT` i mateixa operació.
4. Un event `RESERVE/SUCCESS` de **la mateixa causa original** també existeix i és únic, amb data de reserva, origen vàlid i cap `UUID_OPERATION` associat al RESERVE.
5. Cap d'aquestes proves no fa `INSERT`, `UPDATE`, `DELETE`, emet factures, restitueix saldo ni comunica correus.

La via consumida efectiva de `GiftRedemptionService::redeem()` utilitza `assertCommittedConsumption()` **abans** de revalidar origen i conciliació. Una petició nova del mateix destí no ha de reconstruir una causa antiga a partir del navegador. La crida directa `CommercialEntitlementRepository::consume()` conserva un replay més estricte amb la mateixa causa perquè és una operació de domini i no el camí de consulta de recuperació.

## 3. Correcció funcional per al titular ja reclamat

`CommercialEntitlementRepository::claimGiftHolder()`, quan el titular canònic ja coincideix, ara invoca `assertClaimedHolder()` sense crear un segon event.

- Es llegeixen fins a dos `CLAIM` originals del dret amb `FOR UPDATE`, dins transacció.
- Només s'accepta un `CLAIM/SUCCESS` **únic** amb `CAUSATION_ID` original, `CODE_HASH` i `holder_key_hash` immutables concordants. `CommercialEntitlementReplayEvidence::assertClaimed()` continua comparant internament la causa original.
- El nou `idempotency_key` d'una futura reserva per **aquell mateix titular** no està obligat a coincidir amb la clau de reclamació inicial. La validació de matrícula/destí segueix al `GiftEnrollmentStager`; un GIFT consumit no pot passar a una operació nova.
- El `CLAIM` original absent/corrupte, un hash de codi incorrecte, dos events o un titular diferent donen conflicte, sense reparació automàtica.
- Cap política de `RELEASE` automàtic per TPV KO, caducitat de matrícula UC-106 o baixa s'ha afegit. La reassignació després d'un `RELEASE` és possible només si una altra via expressament autoritzada l'ha alliberat.

## 4. Fitxers i SHA de procedència

| Fitxer | SHA a #943 | Acció |
|---|---|---|
| `sif/src/Repository/CommercialEntitlementRepository.php` | `b7ba7d39ab965ea7286c61ced4d55697112c5279` | **MODIFICAT**: proves originals de titular i consum reutilitzat |
| `sif/src/Service/GiftRedemptionService.php` | `462eae229a103d996c27d4c9a3a16148322fcb36` | **MODIFICAT**: conserva UC018 amb nova clau i destí idèntic |
| `sif/tests/run-uc117-gift-cross-key-replay-no-db.php` | `a1d24d7045454aaf26e9a3bd7e12a5c440b41ea5` | **NOU**: 15+ escenaris PDO sintètics contra repositori real, runner versionat |
| `sif/tests/run-uc117-gift-reclaim-holder-no-db.php` | `e0d78c05c953bed3b25cf057c9302d5185de9e47` | **NOU**: reús de titular després de nova intenció, runner versionat |
| `sif/tests/run-uc117-gift-replay-wiring-no-db.php` | `f7bfccf6ffab83113bade965dc657854967daa6b` | **AMPLIAT** inicialment (actualitzar SHA més recent del HEAD) |
| `sif/tests/uc117_gift_replay_wiring_contract.cjs` | `5d39b46c3e53c6d3a5283fea7e357d40077b8b14` | **AMPLIAT**: contractes estàtics dels dos replays |
| `.github/workflows/uc117-entitlement-ledger-offline.yml` | `d6b3dd89ad500fc248bcb686397647de5976c403` | **AMPLIAT**: PHP 8.2/8.4 amb dos runners nous |

Els SHA d'aquest quadre s'han contrastat amb GitHub durant el tall; els fitxers comuns no s'han sobreescrit des d'altres PR.

## 5. Evidència precisa

**Proves locals PHP 8.4.24 executades:**

- Extracció textual del **mètode efectiu** `assertCommittedConsumption()`, empremta FNV-1a `4188755928` idèntica al text de GitHub; PHP lint PASS; **8/8 casos PASS** en un harness PHP mínim amb PDO simulat. S'han provat destí original, destí diferent, falta de reserva, CONSUME duplicat/fallit, causa discordant, RESERVE duplicat i manca de transacció.
- Extracció textual del **mètode efectiu** `assertClaimedHolder()`, empremta FNV-1a `3205202102` idèntica al text GitHub; PHP lint PASS; **8/8 casos PASS** en harness PHP mínim. S'han provat CLAIM únic, codi erroni, absència/duplicat d'events, falta de causa, JSON corrupte, estat consumit i transacció.
- Contractes estructurals sobre els blobs reals de repositori, servei i comprovador pur: **12/12 PASS** a la revisió JavaScript específica d'aquest canvi.
- Aquests harnesses proven els **dos mètodes exactes extrets de GitHub amb dependències col·laboradores mínimes**. No són l'execució del repositori/servei complet, ni de les dues suites noves publicades. Aquests tests complets s'han **VERSIONAT, PERÒ NO EXECUTAT** sobre checkout físic.
- Suite prèvia de UC018 amb MySQL real, integració WEB/PAY/SMTP/Redsys, historials, AEAT i PDF/QR **NO EXECUTADES**. GitHub Actions dels darrers HEADs continua sense passos acreditats.

L'evidència i els SHAs complets s'agrupen a [l'evidència JSON de la continuació](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-cross-key-replay-evidence.json).

## 6. Límits pendents per completar UC-117

#1052 (UNIQUE/MEETING) i #978 (promocions temporals) encara eren obertes/DRAFT al tall, i la seva conciliació WEB/manifest és d'un altre front. No existeix decisió aprovada global sobre reserva vs consum de UNIQUE amb inscripció impagada permanent, reutilització després de baixa, transferibilitat/ACUM, codis històrics amb `#` o text fiscal dels codis. La fitxa UC117 segueix `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` i `NOT_COMPLETE`: **no inventar polítiques per marcar-la COMPLETA**.

**Estats separats:** IMPLEMENTAT a #943, PROVAT parcials mètodes exactes en local, VERIFICAT entorn NO, MERGE NO, DESPLEGAT NO. No s'ha executat DDL, migració, FTP, flags ni dades reals.
