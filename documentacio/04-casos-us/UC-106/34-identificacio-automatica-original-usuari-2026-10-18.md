# UC-106/34 · Identificació automàtica dels cursos amb inscripcions.USUARI

**Instrucció expressa de la responsable, 18/10/2026:** «revisa el codi original. secretaria no ha de fer cap vinculacio ni verifacio. es fa automatic a partir del inscripcions.USUARI».

## Procedència revalidada

- `original/intranet-alumne/inc/comprovarSessio.php@26a4ea1a1cbb6594376dca0ca4110261cdd03bb8`: recupera `$USER->username` de la sessió autenticada Moodle.
- `original/intranet-alumne/IntranetAlumne.php@cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4`: llista les matrícules amb `WHERE i.USUARI = ?`, a partir de l'usuari de sessió. L'històric feia `bind_param('d', $user)`; ara es preserva la identitat **sense conversions de float ni coercions del navegador**.
- `original/web/ajax/enviarInscripcio.php@2c730d9193ff36b698d341e329a8f77273e3f089`: `inscripcions.USUARI` deriva dels dígits del document acadèmic, no de l'ID intern de Moodle.

Aquests components demostren la **identificació històrica automàtica**; Secretaria no registrava cap correspondència manual. La taula de l'UC106 introduïda recentment bloquejava la consulta quan no existia un registre `VERIFIED`, fet que no correspon al circuit original.

## Decisió i delta

**DEC-UC106-USUARI-AUTOMATIC-2026-10-18-01, ACORDADA** (afegida al registre de decisions). **SUPERADA PER aquesta decisió** la proposta `PROP-UC106-IDENTITAT-2026-10-17-01` quant a verificació humana de cada matrícula, taula `uc106_campus_enrollment_binding` obligatòria i nous rols de Secretaria. El DDL anterior es preserva com a artefacte històric **NO EXECUTAR**.

En `web/inc/Uc106VerifiedCampusAccess.php` es manté la interfície coneguda per als consumidors, però `courses()` i `link()` deleguen al lector existent `ExistingCoursePaymentAccess` amb el `username` que retorna **únicament el principal de la sessió Moodle del servidor**. Es requereix username canònic decimal no zero, coherent amb `WEB.USUARI` numeric, i revalidació exacta de propietat en PHP fins i tot si MySQL fa coincidències per collation/coerció. IDPAG duplicat, import sense deute, matrícula no elegible o compte no autenticat deneguen el token; no s'emet ni es cobra una segona matrícula. `assertBoundEnrollment()` revalida el mateix owner per ID dins de la transacció de confirmació UC107 amb opció `FOR UPDATE`, sense dependència de `VERIFIED`.

La pantalla de pagaments explica que no hi ha matrícula associada a l'usuari Moodle, no que falta verificació manual. El manifest v13 descriu el contracte original automàtic. No canviar el generador HMAC, el selector PAY, SIF, Redsys, AEAT, resguard acadèmic ni el canal separat de Secretaria.

**Límit real:** en comptes històrics amb username no decimal, zeros inicials o propietat que no encaixa amb el `USUARI` numèric, no s'inventa una vinculació ni es força una atribució de matrícula. Aquest cas és una incompatibilitat de dades que requereix diagnòstic tècnic, **no** una obligació funcional de Secretaria de verificar manualment tots els alumnes. La semàntica d'un bearer HMAC ja emès i la verificació física del sistema no són cobertes per aquesta correcció.

## Proves i verificació

- Regresions PHP i fixtures `intranet-alumne/tests/course_payment_verified_binding_test.php`, `course_payment_runtime_test.php`, `Support/PortalDatabaseFixture.php` actualitzades per identificar via username i sense cap registre `VERIFIED`.
- Contracte de font `web/tests/uc106_verified_binding_contract_test.cjs` actualitzat per impedir que es restableixi el JOIN a la taula manual.
- **PENDENT EXECUCIÓ del checkout complet**: PHP natiu, Node CLI i proves conjuntes amb UC107, Moodle/MySQL/WEB/PAY/SIF/SMTP/TPV/AEAT. Aquests fitxers preparats no són PASS per la sola presència al repositori.
- **NO** s'ha executat cap DDL, cap INSERT de vinculacions, cap accés a dades personals, FTP, deploy ni activació de flags.

**Estat:** adaptació en PR fins a validar les regressions; UC106 no acredita GO d'operació. Aquest document corregeix expressament la interpretació d'UC106/17 i els índexs previs, que queden com a historial SUPERAT en l'aspecte d'identificació manual.
