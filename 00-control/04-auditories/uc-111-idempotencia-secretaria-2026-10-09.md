# UC-111 — Coordinació de treball paral·lel (2026-10-09)

**Branca exclusiva:** `fix/uc-111-secretaria-idempotency-2026-10-09`  
**Base revisada:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`  
**Àmbit:** A111-03, reús segur del requestId de validació secretaria. **No és una aprovació de tota la UC-111.**

## Fet i verificat
- `main` ja inclou l'auditoria parcial UC-111 a `documentacio/04-casos-us/UC-111/`. No recrear-la, ni fer cherry-pick de la branca històrica `docs/uc-111-auditoria-consolidada-2026-10-09`.
- El handler contrastat a `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `98c90c8f`, línies 78–87) memoritza només la clau `requestId` i permet replay incompatible.
- L'original `original/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `6a1697ea`) és un handler GET antic. **NO MODIFICAR**.
- S'han creat el helper i el candidat corregit a `intranet/`, una prova segregada i la nota amb UML/criteris de merge [04-idempotencia-secretaria-candidat](../../documentacio/04-casos-us/UC-111/04-idempotencia-secretaria-candidat-2026-10-09.md).
- Helper `intranet/NoviceValidationRequestMemo.php`: blob `f5b2717714dff8ac3aa00495dd6e4413534f3b7f`, PHP lint **PASS**, 9 checks locals de memòria/col·lisió **PASS**. Test complet versionat i handler **NO executats**.

## Sense canvis sobre altres UC
- NO modificar `sif/`, `original/`, `codi-drive/` ni les carpetes web/portal tutor/alumne.
- NO fusionar ni desplegar aquest candidat fins validar dependències compartides de clients SIF, les proves PHP/MySQL/HTTP, i la reconciliació d'errors.

## Conflictes i bloquejos
- Falten encara a `intranet/` dependències UC-111 `LegacyNoviceValidationLookup.php`, `SifInternalNovicePromotionClient.php` i el compartit `SifInternalUsocClient.php`. Coordinar amb Codex/UC-020 abans de promocionar; no importar la còpia completa de `codi-drive/`.
- CHECK `uc111-tests` a `main@eda2f15f`: **failure** (2 check-runs observats); causa **NO VERIFICADA**.
- A111-02 custòdia privada i E2E JASOM, correu i devolucions continuen bloquejats, sense certificació de producció.

**Acció esperada del coordinador:** fer compare de la PR amb el `main` actual, revisar si altres PR afecten clients SIF compartits, executar les proves d'aquesta branca i decidir integració **només** quan les dependències i validacions quedin acreditades.
