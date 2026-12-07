# UC-047 — Postcondició del cursor de revisions SIF i 167 PASS PHP (21/10/2026)

**Estat:** correcció funcional publicada i provada a la PR propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), però no integrada a `main`. La UC global continua NO-GO per la composició aliena de #976 i les proves físiques pendents.

## Fonts, decisió i límits

**Main fixat en aquesta iteració:** `38b9f05253c668960c848f3a91224ff63683ff0a`. Revisíó de `AGENTS.md`, protocol i registre de decisions; `DEC-UC047-STATE-2026-10-16-01` està **ACORDADA i versionada només a #946**. La proposta anterior `UC047-STATE-01` és **SUPERADA PER** la decisió aprovada. La revisió és **operativa** del resum WEB de l'últim estat SIF, no un canvi de versió fiscal; no causa emissió, cobrament, rectificativa, assentament ni transmissió AEAT.

El codi de `LegacySummaryRevisionRepository::capture()` executava `UPDATE sif_legacy_summary_revision` i, si `execute()` retornava èxit, confirmava la transacció i retornava la revisió proposada sense rellegir el cursor. SQL permet `execute()===true` encara que la clàusula WHERE no actualitzi cap fila. Això podia conduir a una **revisió WEB afirmada però no persistida a SIF**, en contradicció amb la DEC vigent. El defecte s'ha reproduït amb un doble PDO que informa èxit sense modificar la fila; no s'ha afirmat que hagi ocorregut a producció.

## Canvi implementat a #946

- Repositori anterior: `sif/src/Repository/LegacySummaryRevisionRepository.php@f5586836d5d28f53d3e332eb2e2ea056da226d33`.
- **Repositori corregit:** `@c7096619f940d34a4e06998727a3d3f745f37e82`, commit [f9c2d536](https://github.com/orgmeriemprismacat-del/verifactu/commit/f9c2d536278408e2c5f80e955f5fa258fa21d42b). Dins de la transacció pròpia, rellegeix `VERSION_NO, SNAPSHOT_HASH ... FOR UPDATE` després de l'UPDATE i abans del COMMIT. Si falta fila, no concorda el número o no concorda el SHA-256 observat, retorna **409** i la transacció reverteix. Manté idempotència quan la revisió no ha canviat; **no exigeix rowCount=1**.
- Dobles de persistència: `sif/tests/Support/Uc047JournalPdo.php@6639584b26c6236f5d853a0273cf66d2d846922e`, commit [17aac0e9](https://github.com/orgmeriemprismacat-del/verifactu/commit/17aac0e9fe5d3c2d1f936aa057e91ea0ace728a3), flag `dropRevisionUpdate`.
- **Regressió nova:** `sif/tests/Contract/uc047-revision-postconditions-no-db.php@bcaa15af8875891df552d982937b4fb7ffd5da88`, commit [be0f505f](https://github.com/orgmeriemprismacat-del/verifactu/commit/be0f505f23886a944065f14a11bae0d078329bd0).
- Runner focal `sif/tests/run-uc047-contracts-no-db.php@cd82a8357ba5e3e6028f41aa7af6870675ef7647`, commit [186359bf](https://github.com/orgmeriemprismacat-del/verifactu/commit/186359bfe7f2518bd99c1e091c4f9680e022dc22). El nou contracte figura també al runner canònic `sif/tests/run-uc047-offline.php@9e5e9047c13edde4db5bcbe49527594caed690f0` i al lint de `.github/workflows/uc047-offline.yml@701c78c02e669e14f23ec7e71deae1d080b5ef03`.

No s'ha creat una implementació competidora en #976, ni editat el worker Redsys compartit, ni alterat cap taula, import fiscal, migració o credencial.

## Evidència PHP executada sobre fonts reals

**PHP 8.4.24 CLI**, fitxers PHP exactes de GitHub restaurats en un checkout **acotat** i comparats per `git hash-object` amb els SHA anteriors. Lint del repositori, test i doble: **PASS**.

| Test de cursor (mateix executiu) | Abans | Després |
| --- | ---: | ---: |
| Primera revisió, idempotència, transició PAID→REFUNDED→PAID | PASS | PASS |
| UPDATE silenciós de revisió 3 ha de ser 409, sense avançar | FAIL | PASS |
| L'UPDATE silenciós inicial ha de ser 409 | FAIL | PASS |
| La fallada inicial ha de revertir l'INSERT del cursor | FAIL | PASS |
| Cursor corrupte, transacció activa, error SQL i rollback | PASS | PASS |
| **Total prova específica** | **12 PASS / 3 FAIL, exit 1** | **15 PASS / 0 FAIL, exit 0** |

**Runner focal real complet:** `php sif/tests/run-uc047-contracts-no-db.php` → **167 PASS / 0 FAIL, exit 0**, repartits en nou processos PHP separats: 11 mutants worker, 17 guards Redsys, 18 journal, **15 cursor revisió**, 7 procedència `PROJECTION_KEY`, 18 historial WEB orfe, 26 lector estricte, 41 consumidor REGAL real sense constructor i 14 credencials WEB. SHA-256 de sortida `752912daa61e9b6ca530b5374460e1c9f7338a443aa8b9ab2b6b20a6622e1ecb`.

**Font d'evidència estructurada:** [2026-10-21-revision-cursor-167-pass.json](../../05-proves-i-evidencies/UC-047/2026-10-21-revision-cursor-167-pass.json).

Aquestes proves utilitzen classes i mètodes de producció reals amb **PDO i mysqli simulats** i no creen pagaments ni toquen bases de dades. El checkout acotat **no és un clon complet** de la branca. Les assercions de persistència indiquen comportament de codi, no durabilitat física InnoDB.

## NO-GO i treball extern

**GitHub Actions:** [run 39620177327](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39620177327) del commit de workflow registra `uc047-offline` i `uc047-release` en failure amb **0 passos executats**. PHP a CI = NO EXECUTAT, no FAIL funcional demostrat.

**NO EXECUTAT:** suite agregada completa `run-uc047-offline.php` amb els runners extensos de recuperació i versions, test MySQL8 amb dues sessions, `GET_LOCK`, transaccions i permisos reals, HTTP WEB REGAL, callback/worker Redsys, SMTP/AEAT i DEV/PRE/PROD. No convertir el PASS focal en GO de release.

**Dependència PR #976:** `sif/config/pay-domain-deployment.json` sense les 8 fonts SIF i lector `web/inc/SifLegacySummaryReader.php`; `sif/scripts/process-redsys-callback-queue.php` encara no injecta el writer resum independent com a sisè argument. Els projectors econòmics CURS/PACK/GRUP necessiten escriptors comercials propis, no permisos ampliats sobre `SIF_LEGACY_DB_*` ni sobre el writer de resum.

**Estat:** DOCUMENTAT a PR #946 · IMPLEMENTAT EN BRANCA · PROVAT FOCALMENT (**167 PASS**) · INTEGRACIÓ A MAIN / VERIFICACIÓ FÍSICA / DESPLEGAMENT **PENDENTS**. Cap merge, DDL, FTP, grants, secrets, flags, cron ni dades fiscals reals.
