# DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 · Correspondència automàtica Moodle–WEB

**Data:** 17/10/2026. **Estat: ACORDADA expressament per la responsable del projecte.**
**Font:** instrucció a ChatGPT, en aquesta auditoria: «revisa el codi original. secretaria no ha de fer cap vinculacio ni verifacio. es fa automatic a partir del inscripcions.USUARI».

## Fet comprovat en les fonts originals

- `original/intranet-alumne/inc/comprovarSessio.php` (blob `26a4ea1a1cbb6594376dca0ca4110261cdd03bb8`): després de `isloggedin()`, conserva `$USER->username` com a usuari acadèmic; `$USER->id` és un identificador diferent del compte Moodle.
- `original/intranet-alumne/IntranetAlumne.php` (blob `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4`): llista cursos mitjançant `WHERE i.USUARI = ?` i el username autenticat. `bind_param('d',$user)` introduïa una conversió flotant que **no** s'ha de restaurar.
- `original/web/ajax/enviarInscripcio.php` (blob `2c730d9193ff36b698d341e329a8f77273e3f089`): desa `inscripcions.USUARI` a partir dels dígits del document d'inscripció; la columna WEB és numèrica. No crea cap registre `VERIFIED` per compte/matrícula.

**Conseqüència:** la correspondència funcional dels cursos ja es resolia automàticament a WEB amb el compte Moodle autenticat, i no requeria cap tràmit de vinculació de Secretaria.

## Regla vigent aprovada

1. **Identitat d'autoservei:** sessió Moodle viva, no guest/suspesa/eliminada, amb origen/host/entorn validats; usar **`$USER->username`** per consultar **`inscripcions.USUARI`**. No fer servir `$USER->id` com si fos `USUARI` (aquest ID pot continuar identificant l'actor d'auditoria, però no assignar-ne matrícules).
2. **Sense vinculacions manuals:** Secretaria no ha de crear, aprovar, validar o revocar cap correspondència Moodle↔matrícula. No requerir ni consultar `uc106_campus_enrollment_binding` ni cap estat `VERIFIED` com a requisit d'accés del portal. No generar les files automàticament en una taula alternativa.
3. **Comparació segura del sistema original:** comparar l'identificador del Moodle autenticat amb l'`USUARI` numèric realment emmagatzemat, amb paràmetres preparats i revalidació PHP literal. Per impedir les coincidències febles que permetien casts a `double`, no acceptar usernames no numèrics, zero, signes, zeros inicials, notació exponencial, espais, flotants ni valors fora del rang enter PHP com a coincidència automàtica. Sense inferir DNIs, emails o identitats d'una petició del navegador.
4. **Controls de pagament i comprovant:** conservar l'ID i IDPAG originals, l'estat acadèmic, la unicitat global d'IDPAG, el tipus de producte i el saldo abans d'emetre un handoff PAY; el comprovant UC107 es comprova per matrícula/owner sota el lock transaccional WEB i encara exigeix la seva auditoria i clau V2. Un token no acredita cobrament ni factura.
5. **Excepcions de dades:** una correspondència no canònica, un compte no autenticat, IDPAG compartit o dades contradictòries denega l'operació, sense vincular un altre usuari per heurística ni restaurar el token CBC. La correcció de dades d'origen si hi ha errors històrics és una incidència de dades independent, **no una revisió manual rutinària de vinculacions per Secretaria**.

## Estat SUPERADA i alternativament descartada

**SUPERADA PER aquesta decisió** `PROP-UC106-IDENTITAT-2026-10-17-01` en tot allò que exigia una prova humana, una taula `uc106_campus_enrollment_binding`, `VERIFIED_BY`, hashes de referència, i revocacions/reassignacions administratives de vincles Moodle. La proposta va néixer durant la reimplementació, però no descrivia el contracte d'identitat funcional original. **DESCARTADA** la verificació manual en massa o per cada matrícula.

**No autoritza** desplegar, executar un DDL, modificar dades, activar flags ni efectuar cobraments. La migració `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` queda **HISTÒRICA/OBSOLETA — NO APLICAR**; no es destrueixen taules ni registres preexistents sense un procediment separat. Una revocació de l'accés Moodle segueix el cicle del compte i les comprovacions dels endpoints; els bearers v1 emesos abans del canvi segueixen sotmesos al TTL i a les validacions del consumidor PAY, sense revocació instantània inventada.

## Traça i límits

Àmbit: UC-106 via portal Moodle, lector WEB, botó de pagament, comprovant UC-107 com a dependència; la via de Secretaria per obtenir un enllaç ja existia i **no** ha de validar vinculacions de compte. `DEC-UC106-2026-10-16-01` i `RAT-UC106-TRES-VIES-2026-10-16-01` continuen vigents.

**IMPLEMENTACIÓ:** per consolidar en una PR pròpia UC106 que reverteix el guard afegit de `VERIFIED` sense afectar HMAC/identitat original. **PROVES:** PHP fake mysqli, seguretat de query i UC107 transaccional amb comptadors offline. **NO VERIFICATS:** el format de usernames en comptes reals, anomalies d'identificador, la col·lisió de dígits entre documents diferents, BD WEB física, configuració Moodle, Redsys, SIF/AEAT, SMTP ni E2E. Si hi ha col·lisions històriques al camp `USUARI`, aquest camp per si sol no permet distingir persones: cal diagnosticar-les abans del GO d'entorn, sense crear per defecte una feina de verificació de vincles per Secretaria.

No es modifica `original/` ni `codi-drive/` i no es dedueix que l'adequació del codi equivalgui a un deploy.
