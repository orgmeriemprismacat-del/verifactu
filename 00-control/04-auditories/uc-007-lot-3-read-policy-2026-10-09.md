# UC-007 · Lot 3 — autorització de lectura de factura (09/10/2026)

**Estat:** helper integrat a `main` via [PR #339](https://github.com/orgmeriemprismacat-del/verifactu/pull/339) (merge `f6352c6a1ffc6cfff888c39fc30265165826b6cf`); prova local amb BD simulada **10/10 PASS**; HTTP/BD real, CI, desplegament i cutover **NO VERIFICATS / NO-GO**.

## 1. Punt de partida real

- Base de branca: `main@2235b2d2f86e6960253caf463a55180f4eaeddea`.
- UC-007 existent a main: `sif/` amb API de lectura, `intranet/` amb l'actor/client SIF compartits (aportacions UC-001), i `codi-drive/intranet-actual/` amb la pantalla i bridges encara **no migrats**.
- Codi `original/`: no consta `original/intranet/LegacyInvoiceReadAuthorization.php`; sí endpoints històrics en `original/intranet/ajax/alumnes/` que utilitzen GET. **Original no equival a producció actual.**
- Branca `audit/uc-007-tancament-2026-10-08` / PR #219: gran lot històric que no es fusiona en bloc. PR #301 (guard rols/fitxa) i #321 (paginació/rectificatives) continuen separades i no s'importen.
- Consultades les PR obertes #229, #301, #321, #218, #227, #242, #305, #308, #312 i #331: no modificaven cap dels fitxers d'aquest lot a la comparació.

## 2. Fitxer promogut (única classe nova en aquest lot)

- Font desenvolupada: `codi-drive/intranet-actual/LegacyInvoiceReadAuthorization.php`; blob Git **`3ca78423c89e1f9f102aafa42264dc72f2b1ed97`**.
- Destí: `intranet/LegacyInvoiceReadAuthorization.php`. **Mateix SHA de blob**, còpia 1:1 justificada per tractar-se d'un helper nou que encara no existeix a `intranet/`; no s'ha copiat cap pàgina, endpoint, servei SIF ni `Intranet.php`.
- Mètode `LegacyInvoiceReadAuthorization::assertCanView($user, $page)`: consulta parametritzada `SELECT ROLS_VISUALITZAR FROM apartats WHERE URL = ? LIMIT 1`, comprova `tePermisVisualitzacio` i denega amb 403 si la política no existeix, és buida o l'usuari no té permisos.
- **Dependència runtime:** `ConnexioIntranet`/mysqli de la intranet completa i un usuari autenticat amb rols vigents. El helper aïllat **no és executable com a endpoint HTTP** i no el consumeix cap URL de `intranet/` en aquesta branca.
- **No duplicació:** `SifAuthenticatedActor`, `SifInternalApiClient` i `SifLegacyInvoiceMutationGuard` ja són compartits a `intranet/` per UC-001 i no es tornen a copiar.

## 3. Evidència de prova directa

Prova: `intranet/tests/test-uc007-invoice-read-authorization.php` (blob `4eaf2067d5a5badaa8efd3fe674282cf7f05d3a7`). Runner: `intranet/tests/run-uc007-read-boundary.sh`.

Comanda local executable:
```bash
bash intranet/tests/run-uc007-read-boundary.sh
```

Resultats en PHP CLI 8.4.24:
- `php -l` **PASS** als dos PHP.
- **10/10 PASS** amb ConnexioIntranet simulada: rol permès, rol absent, usuari nul, falta de mètode d'autorització, fila de política absent, rol de política buit, ruta amb text d'injecció no interpolada a SQL, comprovació del placeholder `URL = ?`, connexió fallida sense fail-open i tancament de statements en el fake.
- El SHA de `LegacyInvoiceReadAuthorization.php` local coincideix amb el de la font GitHub; test local i fitxer publicat coincideixen també per blob Git `4eaf2067...`.
- **No executat:** PDO/mysqli real, BD d'intranet, cookies de sessió, canvis de rols post-login, HMAC, actors FULL/MINIMAL SIF, HTTP, CSRF, navegador, MySQL 8, preproducció o CI del HEAD. Cap PASS d'aquests sistemes és inferible de la prova fake.

## 4. Què no es trasllada encara i per què

- `codi-drive/intranet-actual/LegacyInvoiceReadContext.php`: invoca `inc/comprovarSessio.php`, carrega `Intranet.php` i serialitza/deserialitza objectes de sessió. Aquestes dependències no existeixen encara completes a `intranet/` i la validació de rols *vigents* després de revocació segueix pendent.
- `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php`: depèn del context anterior, actor, HMAC, cerca d'inscripcions en `ConnexioWeb` i del client; no es pot migrar com a endpoint segur aïlladament.
- `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php`: depèn de `LegacyInvoiceReadContext` i `SifInternalDocumentClient`, no promoguts; cal validar bytes/hash/ledger UC-080 en preprod.
- `codi-drive/intranet-actual/js/alumnes-factura.js` i `alumnes-mostrar-alumne.js`: consumidors de múltiples UC (UC-001, UC-002, UC-005, UC-042, UC-007); els botons, assets efectius, POST/GET, tokens CSRF i errors s'han de migrar de manera coordinada i provada.
- `original/` i `documentacio-pendent-validacio/`: no tocar. `sif/`: no duplicar ni moure.

## 5. Matriu mínima de traçabilitat i gate

| Acció | Font / codi | Dada | Prova | Estat |
|---|---|---|---|---|
| F01 iniciar consulta intranet | `LegacyInvoiceReadContext::open` (només `codi-drive/`) | sessió, `apartats.URL` | E2E absent | PENDENT de migració |
| Verificar accés al menú | `intranet/LegacyInvoiceReadAuthorization::assertCanView` | `apartats.ROLS_VISUALITZAR`, rol usuari | 10/10 amb fake | IMPLEMENTAT en branca, PROVAT només aïlladament |
| F02-F05 consulta factura | `sifFactures.php` (només `codi-drive/`) + `sif/` | UUID/inscripció, factura i relacions | suite SIF/MySQL pendent | NO CUTOVER |
| F07 bytes documentals | `sifDocument.php` (només `codi-drive/`) | documentId + UC-080 | storage/hash/HTTP pendent | NO CUTOVER |

**Defensa en profunditat obligatòria:** validar el permís de pàgina (aquest helper) **no** concedeix automàticament accés a totes les factures. Cada UUID i cada document requereixen la política SIF `canView/project` per actor/rol/objecte. Les peticions navegador també requereixen controls same-origin, CSRF quan correspongui, sessió i revalidació de rols.

**Punts crítics abans d'integrar endpoints:** executar tests mysqli sobre taula `apartats`, comprovar actualització de rols en sessió, autoritzar per objecte al SIF, provar errors i denegacions sense PII, i validar que els components ja promoguts a `intranet/` siguin consumits realment. **No fer merge com a tancament de UC-007 ni desplegar.**

## 6. Resultat de la integració (posterior a l'auditoria inicial)

- **09/10/2026, PR #339 fusionada a main**: commit `f6352c6a1ffc6cfff888c39fc30265165826b6cf`.
- Les rutes `intranet/LegacyInvoiceReadAuthorization.php` i `intranet/tests/test-uc007-invoice-read-authorization.php` conserven els blobs inspeccionats `3ca78423c89e1f9f102aafa42264dc72f2b1ed97` i `4eaf2067d5a5badaa8efd3fe674282cf7f05d3a7`, respectivament; runner `f63bffc4af4ed401e5988aa03d31667208c21c68`.
- La integració **no significa** que `LegacyInvoiceReadContext` ni `sifFactures.php` o `sifDocument.php` siguin a `intranet/`; els endpoints consumidors, sessions i dependències segueixen pendents.
- **No s'ha fet cap desplegament** ni prova mysqli/HTTP. La validació 10/10 és només del helper amb DB simulada, i no certifica l'ús de permisos actualitzats o d'autorització SIF per objecte.
- Les PR #301 i #321 romanen independents: no s'han fusionat com a part de #339. Actualitzar `main` abans de qualsevol treball nou sobre components compartits.
