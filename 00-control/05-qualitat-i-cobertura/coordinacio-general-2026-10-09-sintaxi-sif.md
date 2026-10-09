# Desbloqueig de sintaxi i càrrega PHP del SIF · 2026-10-09

**Propietari:** Codex GENERAL. **Branca:** `codex/sif-php-parse-repair-2026-10-09`. **Base:** `8f5e6c8faadbaf91810061e9755f634f9d2e0e69`.

Després de superar les migracions amb la candidata de [#391](https://github.com/orgmeriemprismacat-del/verifactu/pull/391), la suite global no podia carregar les classes de test per un error de parser. El lint complet va revelar també un error al servei de saldos. Corregits aquests dos errors, la càrrega va detectar un tercer defecte de resolució del tipus PDO. Es corregeixen en aquest lot separat de les migracions.

| Fitxer | Defecte | Canvi acotat / propietat |
|---|---|---|
| [CreditBalancePayloadBuilder.php](../../sif/src/Service/CreditBalancePayloadBuilder.php) | Dos `\n` literals apareixen dins de `movementDate(...)`; PHP rebutja el fitxer | Substituir-los per salts de línia reals. Es manté la validació de data introduïda al commit `9929c6e12`. PR compartides #166/#147 contrastades |
| [BankReceiptPaymentContractTest.php](../../sif/tests/Integration/BankReceiptPaymentContractTest.php) | Tres fragments de codi entre cometes dobles intenten interpolar `$payload` i `$actor` | Escapar els dòlars per comparar el text literal. Cap asserció eliminada ni suavitzada. #229 també conservava el defecte al HEAD `39cdc906581fe14112175e27ca3deec4139695e6` |
| [RedsysGroupPaymentIntentServiceTest.php](../../sif/tests/Integration/RedsysGroupPaymentIntentServiceTest.php) | El fake PDO resol `PDOStatement` dins del namespace dels tests, classe inexistent; el lint no ho detecta | Afegir `use PDOStatement` per resoldre el pare i el tipus de retorn. Mateix defecte a #229 i a `main@74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a` |

La candidata #166 (`c85b6ea14abed733e10046d8aa34d0abf82bce52`) conserva el mateix defecte del builder. #147 (`2d13fb1226f02ec25ce8d3c2b4faf591c8daf3e7`) conté una versió anterior amb altres diferències funcionals; no s'ha importat el fitxer sencer. No es canvia cap contracte de pagament, endpoint, SQL, original o snapshot.

La nova auditoria UC-016 [#394](https://github.com/orgmeriemprismacat-del/verifactu/pull/394), HEAD `4a10b7f84a81d9453308d0a238f5309c7998054a`, afegeix només quatre documents i assenyala explícitament proves de grup pendents. S'ha llegit el seu dossier d'evidències i contrastat la llista de fitxers: no implementa aquesta reparació. Aquest lot no valida el ledger individual ni les candidatures UC-016A/B.

## Validació directa

PHP CLI 8.4.22, Windows. Executats tots els mètodes públics `test*` de les dues classes existents, amb errors PHP convertits en excepcions:

- `CreditBalancePayloadBuilderTest`: **5 PASS**, incloses data impossible i futura, compensació normalitzada i import invàlid.
- `BankReceiptPaymentContractTest`: **3 PASS**, identitat/rols del servidor, dependències de preflight i gate global.
- Lint de `sif/src`, `sif/tests`, `sif/scripts`, `sif/public` i `sif/config`: **938 fitxers correctes, exit 0**.
- Després del tercer canvi, càrrega conjunta amb `tests/bootstrap.php` i els mateixos tres globs del runner: **412 fitxers / 412 classes / 1.725 mètodes descoberts**, exit 0. És una comprovació de càrrega; no són 1.725 proves executades. Lint del fitxer de grup també correcte.
- `git diff --check`: correcte.

La comprovació de sintaxi s'ha fet per lots de 30 fitxers, convertint qualsevol sortida no nul·la a 1 perquè `xargs` no abandoni la resta de l'inventari quan PHP retorna 255. El recompte no inclou els artefactes ignorats de `sif/var/`.

```bash
find sif/src sif/tests sif/scripts sif/public sif/config -type f -name '*.php' -print0 |
  xargs -0 -n 30 bash -c 'php -l "$@" || exit 1' _
```

## Composició de la prova global

La font QA parteix dels blobs Git exactes de la base, amb les tres correccions d'aquest lot i **només** la migració preparatòria de #391 (blob `9c914b416c622ffd8bb2f4df125030ca21e931d6`). Aquesta composició és local; la migració no forma part del diff d'aquesta branca. Sense #391, la base encara falla preparant `course_change_event`.

Entorn: PHP 8.4.22, MySQL 8.0.40 nou a `127.0.0.1:13319`, MySQL X i log binari desactivats, usuari amb permisos només a tres bases sintètiques, INI privat buit explícit, `SIF_ENV=test`, AEAT desactivat. Runner canònic: `php sif/tests/run-tests.php`. No substitueix Linux/MySQL 8.4 de CI ni acredita serveis externs, preproducció o desplegament.

## Estat de la candidata

**DOCUMENTAT / IMPLEMENTAT:** tres correccions delimitades, sense canvis funcionals deliberats ni assertions relaxades. **PROVAT / VERIFICAT:** les vuit proves directes, el lint i la càrrega conjunta descrits. **PENDENT:** la suite global continua executant-se sobre la composició local; encara no hi ha resultat final i ja s'hi observen fallades que requereixen classificació. La candidata roman DRAFT. **DESPLEGAT:** no.

`main` recontrastat a `74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a`: cap diferència respecte la base en els tres fitxers reparats, migracions, motor de migració, suport o runner de tests. Els nous canvis de domini UC-012/guards de rectificació d'aquest `main` no formen part de la composició provada.

CI externa: el workflow dedicat de #391, [run 37986461960](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37986461960), acaba `failure` amb `steps=null` al job `114009563269`; no és cap prova executada. El bloqueig de compte acreditat a #308 continua pendent de resolució externa. Cap merge en aquest lot.
