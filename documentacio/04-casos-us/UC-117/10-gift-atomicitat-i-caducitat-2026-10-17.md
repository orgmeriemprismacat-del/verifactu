# UC-117 — Atomicitat obligatòria i caducitat de mutacions GIFT (17/10/2026)

**Lliurament:** codi funcional a la branca de la PR #943, no integrat ni desplegat. **UC-117 global PARCIAL / NO-GO**. Aquest canvi amplia el [dossier 09, replays GIFT](09-gift-replay-i-release-idempotent-2026-10-17.md), no obre una política comercial de reassignació ni una restitució de codis UNIQUE.

## 1. SHA i normes revisats

- Tall canònic examinat: `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`; `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef` i protocol de decisions 11/10.
- El registre de decisions manté UC-106: la inscripció impagada és persistent, **sense venciment ni alliberament automàtic**. Una fallada Redsys no autoritza cap escriptura `promocions.USED=0`.
- L'esquema SIF de `commercial_entitlement` i `commercial_entitlement_event` prové de la migració `2026_09_16_000005_add_operation_lifecycle_tables.sql` (arxiu versionat, **no aplicat aquí**). Els timestamps de drets es tracten com a `DATETIME` UTC.
- La PR [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052) és la propietària de UNIQUE/MEETING (inclou el forward-port de #953/#967 i pricing-OFF) i **no es duplica** en aquest canvi; #978 continua requerint reconciliació dels fitxers WEB compartits. No s'ha fet cap merge.

## 2. Defecte i recorregut efectiu

El repositori públicament invocable `CommercialEntitlementRepository` ja feia transicions GIFT `CLAIM`, `RESERVE`, `CONSUME` i `RELEASE`, seguides per `appendEvent()`. Els serveis principals obren una transacció, però el repositori **no exigia per si mateix** una transacció activa. Si un consumidor nou cridés un d'aquests escriptors en autocommit i fallés l'INSERT de l'event, podria quedar una mutació sense traça. Això és un risc del contracte de la classe, **no una incidència reproduïda al hosting**.

La nova política pura i concreta de GIFT `GiftEntitlementTransitionGuard`:

- Rebutja tota **mutació nova** de titular, reserva, consum, alliberament o append d'esdeveniment sense `PDO::inTransaction() === true` abans del primer UPDATE/INSERT.
- Rebutja **CLAIM nou, RESERVE nou i CONSUME nou** quan `EXPIRES_AT` és anterior o igual al rellotge UTC rebut; caducitat amb format de BD invàlid també falla tancada. Sense venciment explícit, aquesta comprovació no imposa TTL.
- **No bloqueja RELEASE d'una reserva caducada**: el comportament existent continua podent dur-la a `EXPIRED` i registrar `RELEASE`, sempre dins la transacció.
- **No converteix un replay terminal en una nova mutació**: els reintents RESERVE/CONSUME/RELEASE amb esdeveniment vàlid continuen emprant la prova immutable del dossier 09. No s'alliberen cupons WEB ni es recalculen factures.

Aquest guard s'invoca dins `CommercialEntitlementRepository`, abans dels UPDATE, i també al principi de `appendEvent`, de manera que un consumidor que esquivi l'orquestrador no pot deixar l'esdeveniment deslligat. `GiftEntitlementIssuerService`, `GiftEnrollmentStager` i `GiftRedemptionService` ja obren una transacció en les vies principals inspeccionades; no s'hi ha duplicat codi.

### Revalidació de concurrència amb el rellotge de BD

La validació PHP és defensiva, però el venciment pot canviar entre la lectura del dret i l'escriptura, encara que el consumidor hagi obtingut la fila prèviament. Per aquest motiu, els tres `UPDATE` nous de `CLAIM`, `RESERVE` i `CONSUME` incorporen el mateix predicat MySQL:

```sql
AND (EXPIRES_AT IS NULL OR EXPIRES_AT > UTC_TIMESTAMP())
```

Si l'expiració és vigent a la lectura però ha vençut o s'ha modificat en el moment de l'UPDATE, el `rowCount` no és 1 i el flux falla sense registrar consum. El predicat de l'UPDATE és una defensa addicional al lock/guard del servei; **no és prova de dues sessions MySQL**, que encara està pendent. `RELEASE` no aplica aquest predicat perquè una reserva vençuda ha de poder alliberar-se a `EXPIRED` manualment quan correspongui.

## 3. Fitxers i procedència

| Fitxer canònic | Blob després del canvi | Classificació |
| --- | --- | --- |
| `sif/src/Domain/GiftEntitlementTransitionGuard.php` | `1c9d0df07c7c333bd1d9fa89f1c935065bbb0a91` | **NOU**; guard de transacció/caducitat, sense SQL |
| `sif/src/Repository/CommercialEntitlementRepository.php` | `8010b23e627f3b6f227863255e8c1698d12542bf` | **ADAPTAT** de main, preserva la resta de GIFT/replay |
| `sif/tests/run-uc117-gift-transition-guard-no-db.php` | `2b80b5ede6ae4ead719c613845646660c0f97737` | **NOU**; proves PHP pures |
| `sif/tests/run-uc117-gift-replay-wiring-no-db.php` | `cc265a7cc35af48cfb13e56767e0d47d90713dd7` | **AMPLIAT**; proves de mètodes reals amb PDO fake, encara no executat íntegrament sobre checkout |
| `sif/tests/uc117_gift_transition_wiring_contract.cjs` | `bcd19b111ca2aea974a256598d11d938a6d88e5e` | **NOU**; contractes estàtics dels punts d'escriptura |
| `.github/workflows/uc117-entitlement-ledger-offline.yml` | `a3ddfb98177564c3c57bb823820b976359606ad0` | **AMPLIAT**; suites PHP 8.2/8.4 i Node quan hi hagi runner |

`original/`, `codi-drive/`, config privada, dades i factures **intactes**.

## 4. Proves executades i pendents

**PASS (execució efectiva local, PHP CLI 8.4.24):**

- `php -l sif/src/Domain/GiftEntitlementTransitionGuard.php`: PASS.
- `php -l sif/tests/run-uc117-gift-transition-guard-no-db.php`: PASS.
- `php sif/tests/run-uc117-gift-transition-guard-no-db.php`: **13/13 PASS**. Comprova transacció activa/absent, drets sense venciment, data futura, límit exacte, data vençuda, dia de calendari invàlid, format corrupta, valors no text i conversió UTC ↔ Europe/Madrid.
- Hash del nou guard i test local: **idèntics als blobs de GitHub** indicats.
- **18/18 comprovacions estàtiques executades** sobre el text real del repositori a GitHub: ubicació de les guardes abans d'UPDATE, transacció abans de l'INSERT de l'event i predicat de vigència UTC directament als UPDATE de CLAIM/RESERVE/CONSUME, mentre RELEASE conserva l'alliberament a EXPIRED. Són comprovacions textuals JavaScript, **no un test PHP del repositori real**.
- Les suites pures de la passada anterior es mantenen com a evidència **separada**: 27/27 replays GIFT, 16/16 diagnòstic ledger, 7/7 CLI simulat.

**NO EXECUTAT:** `run-uc117-gift-replay-wiring-no-db.php` amb els fitxers PHP de repo/servei complets, contracte CJS amb Node natiu sobre checkout íntegre, MySQL 8/InnoDB real, concurrència de dues connexions, usuaris reals, pagaments Redsys, navegador, SMTP, factura/PDF/QR, AEAT i E2E. Les proves d'entorn UC-107 diferides expressament es mantenen ajornades. Els workflows GitHub històrics fallits amb `steps=[]` no acrediten execució ni regressions; consultar la CI del HEAD nou.

## 5. Tancament i límits

**Implementat en branca:** invariants d'atomicitat i caducitat del GIFT nou, més replay RESERVE/CONSUME/RELEASE del dossier 09. **Pendent d'integrar:** #943 i #1052 al main per una autorització separada; reconciliació amb #978 i manifests del WEB/PAY. **Pendent de decisió comercial:** reserva versus consum d'un cupó UNIQUE amb inscripció impagada, restitució després de baixa, acumulació/transferència, codi antic amb # i import net zero. **Pendent de validació fiscal:** menció i tractament del dret al PDF/snapshot de línies.

El canvi no emet nous drets, no reparteix saldo, no fa restitucions ni altera la numeració fiscal. **UC-117 no pot marcar-se COMPLETADA** sense aquestes decisions i verificacions; es preserva el NO-GO d'entorn. Sense merge, rebase, FTP, migracions aplicades ni flags.
