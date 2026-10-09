# UC-012 — Lot preparatori: frontera d'autorització i CSRF de reclamacions

**09/10/2026 · proposta de canvi de codi aïllat.** Base al crear la branca: `main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431`. Sense cutover, SQL, workers ni desplegament. El helper queda **inert** mentre cap endpoint no l'inclogui.

## Codi incorporat i procedència
- `intranet/ClaimLegacyMutationGuard.php`, blob `e7b1d4e74798fefca63845344ce981820c4a9a34`: nou guard que fa servir **exactament** les classes compartides existents de main: `intranet/LegacyInvoiceMutationAuthorization.php` blob `214e56495463059d426261cc20d1877fa2601944` i `intranet/IntranetMutationCsrf.php` blob `6eba1e1ae2e6ae0bdea1494b77a8b69b0a7fb76c`.
- `intranet/tests/test-uc012-claim-mutation-guard.php`, blob `67813928cd657aa930c3d1201b72b47448f63112`: 40 comprovacions amb actors falsos; no fa SQL ni envia SMTP.
- `intranet/tests/run-uc012-guard.sh`: lint i execució reproduïble.

El guard de la PR #224 (`codi-drive/intranet-actual/ClaimLegacyMutationGuard.php`, blob `d920247d8fbd9875307219f2551f7cf2b9bc0fa0`) resol la pàgina de permís a partir de `HTTP_REFERER`, usa `$_POST['csrfToken']` contra `$_SESSION['csrf_claim_payment']` i accepta només dos arguments a `assertAllowed`. **AQUESTA VERSIÓ NO ES TRASLLADA BIT A BIT.** La nova versió obliga el tercer argument `$stage`, fixat al codi servidor del writer, i usa el token compartit de sessió de `IntranetMutationCsrf` amb el header `X-CSRF-Token`, scope `uc012_debt_claim` i TTL de dues hores.

## Contracte per al futur consumidor (NO CONNECTAT)
| Endpoint original/candidat | Crida servidor obligatòria | Permís consultat |
|---|---|---|
| `updDadesPrimeraReclamacio.php` | `assertAllowed($usuari,$intranet,'FIRST')` | `/facturacio/primera-reclamacio/` |
| `updDadesRecordatoriPagament.php` | `assertAllowed($usuari,$intranet,'COURSE_END')` | `/facturacio/recordatori-pagament/` |
| `updLastClaimPay.php` | `assertAllowed($usuari,$intranet,'FINAL')` | `/facturacio/reclamacio-final/` |
| `updEntityClaimPayDefaulter.php`, `updAlumnNoCertClaimPayDefaulter.php`, `updAlumnCertClaimPayDefaulter.php` | `assertAllowed($usuari,$intranet,'DEFAULTER')` | `/facturacio/morosos/` |

**Validació pendent:** contrastar que aquests camins canònics són realment les claus de `Intranet::consultaRolsEdiicio` a l'entorn autoritatiu. Si la taula de permisos utilitza una altra ruta, la validació haurà de fallar tancada: no degradar a un Referer proporcionat pel navegador. Un cop l'operador entra a la pàgina, el servidor haurà de generar `IntranetMutationCsrf::token('uc012_debt_claim')` i enviar-lo al JS en una meta etiquetada; el JS enviarà `X-CSRF-Token`. No utilitzar un token de pagament o de factura de diferent scope.

No s'ha implementat aquí la deserialització/restauració de `$_SESSION['usuari']` i `$_SESSION['intranet']`: continua sent part de l'adaptador legacy a revisar per cada endpoint. Aquest helper **no** s'ha d'utilitzar a les PR #140/#224 sense reconciliar les seves firmes i el contracte del client. No fa el mateix que el guard de #224 fins que s'adaptin els consumidors.

## Eines locals, execució i resultat
```bash
bash intranet/tests/run-uc012-guard.sh
```

**Prova local executada 09/10/2026:** PHP 8.4.24; `php -l` del guard i del test: sense errors; `UC-012 claim guard tests: 40 passed, 0 failed`. La còpia local de les dues dependències compartides es va contrastar per `git hash-object` contra els blobs reals de main, amb SHA idèntics. Els blobs del guard i el test pujats a GitHub coincideixen amb els fitxers PHP que es van provar localment.

### 40 comprovacions cobertes
- 4 accions autoritzades per fase.
- Rebuig d'elevació per Referer amb rol d'una altra pantalla, fases inexistents o en minúscules i actors invàlids.
- GET, Origin absent, origen o Referer extern, XMLHttpRequest absent.
- Header CSRF absent, erroni, estructurat com a array, token d'un altre àmbit o caducat; regeneració i sessió tancada.
- Identificadors d'inscripció positius, sintaxi no numèrica, booleans, valors fora de rang i cadena no canònica.

**Límits:** fake d'usuaris i permisos; no HTTP real, cap sessió d'usuari productiva, cap BD, cap estat SMTP i cap prova amb les pantalles modificades. El PASS local és exclusiu d'aquest helper.

## Gate abans de la PR següent
1. Revisar la veritat de rutes d'edició de l'Intranet i verificar roles per les sis accions amb dades de test.
2. Canviar els sis writers de PR #224 perquè passin la fase **fixa al servidor** i no el Referer, i puguin trobar les dependències a `intranet/`; decidir la resolució segura de sessió abans del guard.
3. Canviar les quatre pantalles i JS per usar el token scoped del servidor amb `X-CSRF-Token`; no habilitar els writers fins que hi hagi E2E.
4. Comprovar `claimMutationRequestId` per retries i que no caigui mai en `Math.random()` per generar UUID idempotents en navegadors antics.
5. Mantindre `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED=0` fins a reconciliar models SQL #140/#224 i executar les proves de `02-proves-evidencies-i-merge-gates.md`.

**RESULTAT:** DOCUMENTAT i IMPLEMENTAT (helper inert); PROVAT localment 40/40; VERIFICAT només l'abast unitari local; PRODUCCIÓ NO VERIFICADA; UC-012 global NO-GO.
