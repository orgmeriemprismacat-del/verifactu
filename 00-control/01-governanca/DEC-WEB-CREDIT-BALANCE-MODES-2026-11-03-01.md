# DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01 — Modes d'exposició del saldo WEB

**Data:** 03/11/2026  
**Estat:** ACORDADA per la responsable («anem per arreglar el saldo» després d'aprovar la proposta d'una variable amb tres valors).  
**Abast:** WEB-DEV, WEB-PRE, WEB-PROD; interfície d'inscripció individual ordinària.  
**Estat de lliurament:** documentat i implementat en branca; verificació d'entorn, credencials, SIF real, pagaments i desplegament **NO** completats.

## Problema

`WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED` encén a DEV una targeta de 35 € ficticis independentment de la identitat. Cal poder provar el disseny, ocultar-lo i preparar un futur mode amb saldo real d'una persona autenticada sense mostrar ficticis a PRE/PROD ni habilitar compensacions indegudes.

## Acord

La variable privada `WEB_CREDIT_BALANCE_MODE` admet `off | simulation | real`:

- `off`: targeta no visible.
- `simulation`: targeta **fictícia** només si `SIF_ENV=development`. El guard del checkout continua impedint-ne el consum.
- `real`: selecciona la futura via de lectura però, sense identitat verificada/autoritzada i API de consulta WEB→SIF segura, és **NO OPERATIU / NO-GO**: no retorna ni renderitza imports.

La variable nova té prioritat sobre `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED`. Si la nova no existeix, es conserva l'antic comportament a DEV (amb `0` com a rollback); valor nou buit o desconegut = `off`. `simulation` està prohibida a PRE/PROD. Mode desconegut/entorn desconegut falla tancat. `real` només és etiqueta de política; no és cap autorització d'ús.

## Requisits pendents per a `real`

- Identitat de l'alumne provada independentment del DNI/correu introduït, amb autorització de subjecte i protecció contra enumeració.
- Lector SIF acotat, autenticat de servidor a servidor, separant monetari/promocional i filtrant saldo actiu, no reservat, no caducat i aplicable al curs concret.
- Cap accés públic directe a `/api/students/economics.php` ni HTML amb UUID de crèdit o dades de tercers.
- Revalidació transaccional de saldo, idempotència i atribució al pagament/factura al SIF abans de permetre consumir crèdit. Sense aquestes garanties, el POST continua retornant `COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE`.
- Proves de persones sense saldo, saldo zero, caducitat, concurrència, canvi d'alumne, retards i fallada API, entorns DEV/PRE/PROD i regressions del checkout.

## Abast exclòs

No modificar les taules, les migracions, el reader econòmic d'intranet, Redsys, el pagament real ni els imports sintètics. Cap activació ni desplegament autoritzats automàticament. La simulació no es promociona a PRE/PROD. Els flags privats no són funcionalitats activables des del navegador.

## Alternativa descartada

Dos booleans independents `SHOW_SIMULATION` i `LOOKUP_REAL`: poden entrar en contradicció. Un únic selector evita la combinació ambdós ON.

## Traçabilitat

- Font de política: `web/app/inc/CourseRegistrationDevActivation.php`.
- Consumidor: `web/app/InscripcioCurs.php` manté `previewFromEnvironment()`, que ara només és true per a `simulation`.
- Configuració d'exemple: `web/config/credit-balance-modes.example.ini`.
- Tests: `web/tests/course_dev_activation_policy_test.php` i `web/tests/course_credit_preview_test.cjs`; proves real/PAY pendents.
