# UC-117 — Replay de CLAIM GIFT amb event, hash de codi i prova del titular (17/10/2026)

**Estat:** implementat **en branca #943**, no fusionat; UC-117 completa encara **PARCIAL / NO-GO**. Continuació dels dossiers [09 — replay i RELEASE](09-gift-replay-i-release-idempotent-2026-10-17.md) i [10 — transaccions i caducitat](10-gift-atomicitat-i-caducitat-2026-10-17.md).

## Tall i necessitat

- `main` revalidat: `ecaa987c6ee7a8b7fef177315af3bf7335e78b36`; l'últim canvi detectat respecte de `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda` no altera els fitxers GIFT directes d'aquest lot.
- `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`; protocol de decisions del 11/10 blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. No s'aprova cap regla comercial nova.
- El `CommercialEntitlementRepository::claimGiftHolder()` acceptava un titular ja present amb `reused=true` només per coincidència del `HOLDER_PARTY_KEY`. No comprovava l'event `CLAIM` ni que el hash de codi aportat correspongués a `CODE_HASH`. Era una escletxa de traçabilitat i idempotència de l'API interna, **no una explotació demostrada en entorn**.

## Implementació funcional

Quan el titular actual coincideix amb el titular canònic, el repositori busca l'esdeveniment `CLAIM` de la mateixa clau de causa. El comprovador pur `CommercialEntitlementReplayEvidence::assertClaimed()` exigeix:

- Dret de tipus `GIFT`, amb `CODE_HASH` exacte (SHA-256 del codi), `HOLDER_PARTY_KEY` concordant i UUID de dret present.
- Esdeveniment `CLAIM/SUCCESS` sobre el mateix dret, `CAUSATION_ID` idèntic i `REASON_CODE = UC018_CLAIM_HOLDER`. `FROM_STATUS` i `TO_STATUS` han de coincidir en `ISSUED` o `ACTIVE`; el CLAIM original no modifica el seu estat comercial.
- El `CHANGESET_JSON` immutable ha d'indicar `previous_holder_state = UNCLAIMED` i `holder_key_hash = SHA256(titular)`, mai el document/titular en clar.
- L'estat present pot haver avançat posteriorment fins a `RESERVED` o `CONSUMED`, sense convertir això en una segona reclamació. `EXPIRED` no admet aquesta reutilització en el flux operatiu.
- Una prova absent, invàlida o contraditòria retorna conflicte 409, **sense UPDATE, sense correu, sense nova factura ni creació d'event**.

El camí de CLAIM nou continua exigint transacció activa, venciment validat per PHP i predicat `UTC_TIMESTAMP()` de l'UPDATE (dossier 10). La resta del recorregut GIFT `RESERVE/CONSUME/RELEASE` no s'ha substituït ni s'ha creat una implementació paral·lela.

**Límit històric important:** un GIFT importat o modificat manualment que ja tingués titular canònic però no un `CLAIM` vàlid quedarà bloquejat quan es vulgui fer replay. Cal diagnòstic i reconciliació autoritzada amb prova d'origen; **no se li fabrica cap event retrospectiu**.

## Fitxers, procedència i proves

| Fitxer | Blob PR #943 | Estat |
| --- | --- | --- |
| `sif/src/Domain/CommercialEntitlementReplayEvidence.php` | `7e2612097f19eda8c7caecf934b39c54247b09c1` | Adaptat: `assertClaimed` |
| `sif/src/Repository/CommercialEntitlementRepository.php` | `27e99ece286defecc7530f65b82e3a86f0168bea` | Adaptat: exigeix prova sobre holder ja associat |
| `sif/tests/run-uc117-gift-replay-evidence-no-db.php` | `7b87bf7c24f61e559ed88e5cea8d9ed3e9466093` | Ampliat amb 18 casos CLAIM |
| `sif/tests/run-uc117-gift-replay-wiring-no-db.php` | `2eeed50afbfe99a174fbd32df9ce4b2fd5a660b6` | Amplia prova de classe real amb PDO fake; no executada íntegrament aquí |
| `sif/tests/uc117_gift_replay_wiring_contract.cjs` | `90f03a31ec16910ae6a648c734d0e93ea725a197` | Afegeix comprovacions estàtiques de CLAIM |

**PASS executat localment amb PHP 8.4.24:** `php sif/tests/run-uc117-gift-replay-evidence-no-db.php` = **45/45**; `php -l` de helper i test **2/2 PASS**; hashes locals = blobs GitHub per als dos fitxers. Escenaris: replay vàlid en ACTIVE i després de consum, esdeveniment absent, titulació equivocada, hash de codi diferent, causació diferent, JSON corrupte, estat origen/destí incorrecte, event no reeixit, operació no nul·la i empremta de titular discordant.

**PASS estàtic executable:** **16/16** condicions de codi de GitHub, incloent connexió del `CLAIM` amb `assertClaimed()` abans de `reused=true`, comparacions de hashes i preservació del rollback del servei. **No** és execució del runner Node ni prova PHP del repositori complet.

**NO EXECUTAT:** runner natiu de les classes GIFT completes sobre checkout, MySQL 8/InnoDB real i dues sessions, consulta de GIFT històrics, preprod/prod, navegador, SMTP, Redsys, factura/PDF/QR, AEAT i E2E. CI amb jobs sense passos verificables no equival a suite executada.

## Coordinació i bloquejos globals

La PR [#1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052) continua sent la integradora selectiva UNIQUE/MEETING; #943 no modifica el seu writer ni manifest. La reconciliació #1052/#978, decisions d'ús/restitució de UNIQUE sobre matrícula impagada (UC106), codi històric amb `#`, acumulacions, transferència i tractament fiscal a factura/PDF continuen pendents. No s'apliquen automatismes de devolució, expiració d'inscripció o `USED=0`.

**Estats separats:** GIFT CLAIM/RESERVE/CONSUME/RELEASE endurits en branca; verificació offline pura parcial PASS; cicle UC117 general incomplet; sense merge, DDL, desplegament, FTP, flags ni operació d'entorn.

## Diagnòstic previ de compatibilitat amb drets històrics

Per no introduir una denegació silenciosa als GIFT històrics, el diagnòstic independent i **read-only** `CommercialEntitlementLifecycleAudit` afegeix `gift_claimed_without_claim_event`: recompta drets `GIFT` amb `HOLDER_PARTY_KEY` ja assignat (no `gift:unclaimed:%`) però sense un `CLAIM/SUCCESS` associat. **No mostra DNI, hash de codi, import, UUID ni titular, i no crea esdeveniments retrospectius.** És una comprovació estructural per revisar abans de l'activació, no garanteix cobertura històrica íntegra.

- `sif/src/Service/CommercialEntitlementLifecycleAudit.php` blob `794061c67218b6a56877cc7aed18345a8076c17e`.
- `sif/tests/run-uc117-entitlement-lifecycle-audit-no-db.php` blob `fdfc3902b4a008ce3fdc0ebb7af30feb03587fab`.
- **17/17 PASS** PHP 8.4.24 amb PDO simulat, `php -l` dels dos fitxers PASS i hash de blobs remot/local idèntic. MySQL real i dades històriques **NO EXECUTATS**.

[Evidència consolidada d'aquest increment](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-claim-replay-evidence.json). Els 16 controls originals del dossier 08 queden **SUPERATS PARCIALMENT PER aquesta ampliació** de la cobertura del diagnòstic, sense reescriure l'històric de proves.

## Reexecució consolidada i estat CI del nou HEAD

Reexecutades localment quatre suites sintètiques (PHP 8.4.24) després d'aquest increment: **45/45** prova GIFT replay, **13/13** guard transacció/caducitat, **17/17** diagnòstic ledger i **7/7** frontera CLI = **82/82 PASS** per a aquests àmbits acotats; `php -l` **7/7 PASS** als fitxers locals executats. Els blobs verificats amb `git hash-object` coincideixen amb els SHA del registre JSON. **No** es presenta el test del repositori GIFT complet, ni MySQL, ni E2E com a executat.

GitHub Actions run `38987357936` (HEAD anterior del mateix lot): dos jobs PHP 8.2/8.4 consten `failure`, però `steps=[]` en tots dos; **CI NO VERIFICABLE**, no és evidència de fallada dels asserts. `main` reconsultat més tard a `489c2bcff4a1dae1b95c369c171e817f199a1142`, dues commits després del tall `ecaa987...`, sense modificacions als fitxers UC-117/GIFT objecte d'aquesta auditoria. L'actualització no suposa integració ni desplegament.

El conjunt de resultats i SHAs queda consolidat a [l'evidència JSON](../../05-proves-i-evidencies/UC-117/2026-10-17-gift-claim-replay-evidence.json). Les comprovacions del nou event `CLAIM` sobre historial real requereixen accés i autorització separats: **NO EXECUTAT**.

## Replays duplicats amb la mateixa clau idempotent

El repositori podia llegir `ORDER BY RECORDED_AT DESC LIMIT 1` i acceptar un únic event, fins i tot si existien dos `commercial_entitlement_event` amb el mateix `UUID_ENTITLEMENT + ACTION + CAUSATION_ID`. El lector comú de RESERVE, CONSUME, RELEASE i CLAIM ara llegeix **fins a dues** coincidències. Si n'existeixen dues, retorna el conflicte `GIFT_LIFECYCLE_DUPLICATE_CAUSATION` sense reparar-les ni modificar el dret; només una coincidència vàlida permet el replay.

S'ha ampliat el test del repositori real amb PDO simulat: el nou fake exigeix `LIMIT 2`, ofereix dues files sintètiques i comprova el rebuig; **el runner complet continua NO EXECUTAT** en aquest entorn. **16/16 PASS estàtics** sobre el codi GitHub després del canvi, inclosa aquesta barrera. No es declara prova de concurrència MySQL. La consulta d'auditoria estructural anterior ja recompta clau d'acció/causació duplicada per a revisió humana.

