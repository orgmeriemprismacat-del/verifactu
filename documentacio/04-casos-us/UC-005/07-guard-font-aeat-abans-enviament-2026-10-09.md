# UC-005 · Lot 3A — autorització de la font per enviar a AEAT

**Tall:** 2026-10-09. **Origen:** PR #218 (`audit/uc-005-gaps-2026-10-08`); extracció selectiva sobre `main` actual. **NO modifica ni activa el worker AEAT.**

## Objectiu i resultat

Un original fiscal usable en fase de classificació UC-074 pot continuar en estat `PENDING`; **no** és necessàriament transmissible a AEAT com a dependència d'una rectificativa. Abans del transport cal evidència que l'original ha quedat `ACCEPTED` o `ACCEPTED_WITH_ERRORS`, amb concordança factura/registre ALTA, i que el `source_fingerprint` immutable és el que es va confirmar.

- `sif/src/Service/RectificationSourceAeatStatePolicy.php`: guard **pur** que reusa `FiscalCorrectionSourceGuard` per requerir registre ALTA i excloure històric NO_VERIFACTU i REJECTED. Exigeix dos estats idèntics i ambdós en `ACCEPTED|ACCEPTED_WITH_ERRORS`. No fa consultes ni transmissions.
- `sif/src/Service/RectificationSourceAeatSendGuard.php`: part DB extreta i adaptada de la PR #218; si existeix relació `factura_rectificacio`, carrega original + registre, delega estats al guard pur i verifica fingerprint congelat en l'auditoria `RECTIFICATION_CONFIRM`. No canvia registres ni envia res. Si no hi ha relació, retorna sense efecte per protegir les altres UC/altres tipus de registre.
- `sif/tests/Unit/RectificationSourceAeatStatePolicyTest.php`: 10 escenaris de font aprovada/rebutjada.
- `sif/tests/Integration/RectificationSourceAeatSendGuardTest.php`: 6 escenaris de BD importats de PR #218, pendents de MySQL.
- `sif/tests/run-uc005-aeat-source-unit.php`: runner PHP sense DB. `sif/tests/run-uc005-tests.php` i `.github/workflows/uc005-rectification.yml` incorporen proves i lint.

## Evidència executada

`php -l` de la política i el seu test/runner: **PASS**. `php sif/tests/run-uc005-aeat-source-unit.php` sobre una còpia temporal amb dependències `SifException`, `FiscalCorrectionSourceGuard`, `Assert`, `bootstrap`, `autoload`: **10 PASS / 0 FAIL**. El SHA Git dels tres fitxers nous de política/unit test/runner coincideix amb el blob publicat a GitHub:

```text
c792f7105bd0529c06a4a6869a3e63bc3151c55c  RectificationSourceAeatStatePolicy.php
5004a65c869dac77ed304508f6878462ecfec55c  RectificationSourceAeatStatePolicyTest.php
7f93ccb5efeedd42b2910eca5c7b634222e26c65  run-uc005-aeat-source-unit.php
24df774570dd05f78227ee933fb13df90d284450  FiscalCorrectionSourceGuard.php [ja a main]
```

**NO EXECUTATS:** sis tests DB MySQL de `RectificationSourceAeatSendGuardTest`, workflow CI, expedició real de cua, transport AEAT i preproducció. Sense aquests resultats no es pot considerar verificat el comportament complet.

## Frontera amb la UC-009 i gates

`FiscalQueueProcessor` és compartit i té PR concurrents de la UC-009 (incloent #313/#316/#324). **Aquest lot NO l'edita ni el reconnecta.** El mètode `assertSendable()` segueix inactiu en `main` fins a un lot de connexió delimitat que:
1. Invocarà el guard després de reservar la cua, però **abans de qualsevol transmissió remota**.
2. Si el guard refusa, mourà la cua a `REVIEW` / HOLD amb incidència transaccional i cap HTTP de sortida.
3. Mantindrà la idempotència AEAT, el tractament de duplicats i el ledger d'enviaments dels altres casos d'ús.
4. Exigirà tests dirigits UC-005 i regressió UC-009 per comprovar que no hi ha efectes creuats.

**Estat:** només classe i contracte implementats, unitari pur verificat; BD/cua/AEAT NO-GO. No toca `original/`, `codi-drive/`, `intranet/`, configuració ni flags de producció.
