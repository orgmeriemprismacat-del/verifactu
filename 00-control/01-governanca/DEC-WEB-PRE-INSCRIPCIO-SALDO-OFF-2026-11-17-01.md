# DEC-WEB-PRE-INSCRIPCIO-SALDO-OFF-2026-11-17-01 — No mostrar el saldo a WEB-PRE

**Data:** 17/11/2026  
**Estat:** ACORDADA expressament per la responsable («vull que a pre no aparegui tot lo del saldo a la inscripcio»).  
**Abast:** interfície de la inscripció ordinària CURS de `web-pre.prisma.cat` i política de presentació de saldo.  
**Lliurament:** implementat en branca; proves PHP locals, HTTP, visual i desplegament WEB-PRE pendents de verificar.

## Decisió

A **WEB-PRE**, no mostrar cap element del mòdul «Utilitzar el meu saldo»: saldo disponible (fictici o real), casella d'ús, import a utilitzar, resums, avisos de simulació i accions DEV. L'alumnat continuarà veient el preu, els descomptes ordinaris, les dades de matrícula i el flux de pagament corresponent.

La política `CourseRegistrationDevActivation::creditBalanceMode()` retorna sempre `off` si qualsevol indicador marca PRE:
- `SIF_ENV=preproduction`;
- `WEB_DB_NAME=web_pre`;
- `HTTP_HOST=web-pre.prisma.cat` (també el port HTTPS explícit `:443`).

Això protegeix PRE si s'hi copien erròniament flags de DEV/PROD, inclòs `WEB_CREDIT_BALANCE_MODE=simulation` o `real`. La vista de CURS ja condiciona la generació del mòdul a `previewFromEnvironment()`: amb aquesta política, el PHP no genera l'HTML del saldo a PRE. La resta de formularis (PACK, GRUP, AFILIAT i TALLER) no tenien el mòdul de simulació en el codi revisat.

## Decisions relacionades

- **SUPERADA PARCIALMENT** `DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01`: la política anterior admetia `real` com a mode teòric a PRE, sense renderitzar ni habilitar saldo efectiu. A partir d'ara **PRE força `off`** independentment de la variable. A DEV continua permesa la simulació limitada i a PROD no es canvia la política actual.
- **VIGENT:** el guard del checkout rebutja l'ús de crèdit no autoritzat; retirar-ne l'aparença a PRE no és habilitar, deshabilitar ni esborrar crèdits del SIF.

## Implementació i evidència pendent

- Codi: `web/app/inc/CourseRegistrationDevActivation.php` (política backend).
- Vista consumidora existent: `web/app/InscripcioCurs.php`, ja condicionada al mode simulat.
- Regressions: `web/tests/course_dev_activation_policy_test.php`: cobertura de PRE per SIF_ENV, DB, host i port; modes `off`, `simulation`, `real` i fallback.
- Configuració operativa recomanada a WEB-PRE: `WEB_CREDIT_BALANCE_MODE=off` en l'entorn **privat del procés PHP**; no confondre `web/config/credit-balance-modes.ini` amb un carregador efectiu ni publicar secrets.
- Verificar després del desplegament: formulari real de WEB-PRE sense `#credit_saldo_bloc` ni `#credit_saldo_dev_actions` al DOM; inscripció i import a pagar intactes. Validar també que WEB-DEV continua mostrant la simulació quan està activada i que no existeix cap canvi a PROD.

## Límits

Cap modificació a taules, saldos reals, SIF, factures, Redsys, descomptes ni càlculs. GitHub no desplega fitxers per FTP: **integrat al repositori** no equival a **desplegat ni verificat a WEB-PRE**. Qualsevol activació futura de saldo real a PRE exigiria una nova decisió expressa.
