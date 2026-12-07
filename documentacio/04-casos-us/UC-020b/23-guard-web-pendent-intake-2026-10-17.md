# UC-020b · Verificació obligatòria de matrícula pendent abans de crear el cas

**Data:** 17/10/2026. **Estat:** implementat en branca #973, sense merge, DDL, flags ni desplegament.
**Main de contrast:** `489c2bcff4a1dae1b95c369c171e817f199a1142`. **Branca:** `audit/uc020b-sensitive-invoice-projection-20261016`.

## Problema concret resolt

El primer tall del productor d'expedients es basava en la fila `SIF.commercial_operation` (i el seu subjecte), però encara no exigia que la fila real `WEB.inscripcions` continués present, pendent i coherent. Això podia obrir una petició PENDING sobre un apunt comercial antic o una matrícula modificada.

## Codi actual

- Nou `sif/src/Service/SensitiveDiscountPendingEnrollmentGuard.php`: només lectura amb connexió WEB provinent de `ConnectionFactory::makeLegacy` (credencials WEB read-only que s'han de configurar en hosting). Comprova que la BD connectada sigui **exactament `web_dev`**, taula `inscripcions` InnoDB, una única fila per SOURCE_ID, TIPUS_DESC sensible 5–8 idèntic, VALID_DESC=0, mateix CURS i MES, i `A_PAGAR` coherent amb NET_AMOUNT de l'operació SIF, fent servir `DecimalAmount` exacte.
- `SensitiveDiscountCaseIntakeAuthority` exigeix ara un `SensitiveDiscountPendingEnrollmentGuard` com a dependència obligatòria i l'executa amb l'operació ja bloquejada per SIF, **abans de revisar la concessió**. No hi ha bypass o fallback quan falla la connexió WEB.
- `POST /api/discount-sensitive/intake.php` obre la connexió WEB **després** de validar el HMAC i la forma de la petició (evita una connexió legacy extra davant peticions no autenticades), i només després invoca l'alta PENDING.
- Dues regressions més del servei d'autorització comproven que el lector WEB és obligatori i que una matrícula canviada impedeix crear cas fins amb rol i concessió vàlids. Un runner separat prova el lector real amb PDO simulat.

## Proves realment executades amb PHP 8.4.24

- `run-uc020b-pending-web-enrollment-fakepdo.php`: **25 PASS, 0 FAIL**, bytes exactes de classe i runner contrastats amb blobs Git.
- `run-uc020b-case-intake-authority-fakepdo.php`: **23 PASS, 0 FAIL** amb mock explícit del lector WEB i core de registre, que tenen runners separats.
- `uc020b-signed-case-intake-pure.php`: **20 PASS, 0 FAIL** de transport HMAC, de la passada immediatament anterior.
- Runner global `run-uc020b-offline-suite.php`: **7/23 processos locals PASS, 223 asserts, 0 FAIL**. Resten **16/23 runners sense executar** en aquest checkout parcial. Comprovacions `php -l` de les quatre fonts noves/modificades materialitzades: **4 PASS**.

El fake PDO no prova connexions MySQL reals ni absència de pagaments legacy per IDPAG. Tampoc certifica atomicitat entre les bases: l'operació SIF es bloqueja però WEB continua amb una lectura no atòmica. A les fases posteriors cal repetir la validació amb el `payment fence` durable i CAS WEB dels fronts corresponents. **El guard no permet cobrar ni obrir el writer WEB 5–8.**

## Dependències de funcionalitat encara absents

Encara no existeix un productor públic validat que pugui crear una nova `WEB.inscripcions` pendent de categoria documental 5–8: la ruta actual `web/ajax/enviarInscripcio.php` roman expressament en 503 per aquests tipus. El nou intake només pot obrir un expedient sobre una matrícula i `commercial_operation` **preexistents i coherents**, amb un grant explícit d'operació. La concessió d'accés a la prova d'UC-116 és una altra autorització distinta: no s'ha creat automàticament, i cal una acció administrativa aprovada per provisionar-la.

Les decisions de catàleg/eligibilitat, rols/grants, retenció, texts genèrics i fiscalitat resten PENDENT DE DECISIÓ/VALIDACIÓ FISCAL. Les PR #958/#972/#950 i #996 són els fronts propietaris de la custòdia i dels pagaments; no s'han duplicat. **Sense merge ni activació.**
