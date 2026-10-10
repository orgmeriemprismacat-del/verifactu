# UC-014 · Helper de token per al checkout web (lot aïllat) — 10/10/2026

**Base d'aquest lot:** \`main@d41b9c4d0f69c718de6d45c09cde78f869fa9090\`, després de les PR documentals #384, #404 i #437. **Aquesta branca NO activa el checkout nou, NO mou els fitxers originals ni autoritza operacions Redsys.**

## 1. Extracció acotada i compatibilitat

- **Origen funcional comparat:** [PR #227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227), \`codi-drive/web-actual/inc/CourseCheckoutToken.php\` i \`codi-drive/pay-prisma-cat-canvis-verifactu/CourseCheckoutToken.php\`, dues còpies amb el mateix blob \`73c05350656264a08a1342eb04e360375c3acc59\`. També s'ha consultat \`PagamentCursAutomatic::__mostrarPagamentTargeta()\` (lín. 432–483) i les dues versions candidates de \`pagina_efectuar_pagament_automatic.php\`, que en la PR #227 emeten i verifiquen el token.
- **Implementació única canònica proposada:** \`web/CourseCheckoutToken.php\` (**nou**, blob \`29e6da71b943837fe7c6d281931829a1bdcde12b\`, 3.258 bytes). La signatura pública \`issue(int $idPag, int $enrollmentId)\` / \`verify(string $token)\` és compatible amb l'ús de #227. No depèn de SIF, base de dades ni de classes compartides d'altres UC.
- **Modificacions justificades respecte del candidat:** límit de 256 bytes, format canònic estricte d'identificadors i expiració (inclòs desbordament d'enters), base64url HMAC SHA-256 de longitud fixada, comparació constant-time, caducitat \`<= now\` i rebuig de tokens amb espais/segments extra. Manté 30 minuts d'expiració i una tolerància de 60 segons per a futures signatures.
- **Seguretat:** \`UC014_COURSE_CHECKOUT_HMAC_SECRET\` és obligatori (almenys 32 bytes). El token només identifica \`IDPAG + ID_INSC\`; **no acredita saldo, curs, usuari, permisos, import, consentiment, pagament ni factura**. La ruta receptora ha de tornar a consultar i autoritzar-ho abans d'una intenció SIF.
- **Codi de contrast immutable** \`original/\` i \`codi-drive/\`: **no modificat**. La PR #227 continua candidata: NO traslladar/copiar les seves 68 modificacions en massa, ni duplicar el guard del worker #340 o DS_ORDER #293.
- **Consumidors i ubicacions:** a \`main\`, \`web/\` encara NO té \`PagamentCursAutomatic.php\` ni \`pagina_efectuar_pagament_automatic.php\` canònics; els candidats viuen a \`codi-drive/\` i #227. Per això **no hi ha wiring, canvi de ruta, ni d'accés web**, i aquesta PR és **DRAFT** fins reconciliar el pont i l'autenticació.

## 2. Proves realment executades

**Evidència local PHP 8.4.24**, sobre còpies verificades byte-a-byte per **Git blob SHA** contra els dos fitxers de GitHub d'aquesta branca:

\`\`\`sh
php -l web/CourseCheckoutToken.php
php -l web/tests/uc014_course_checkout_token_test.php
php web/tests/uc014_course_checkout_token_test.php
\`\`\`

Resultat: \`php -l\` **2/2 PASS**; runner PHP pur **8/8 PASS, 0 FAIL**. Casos: emissió/verificació i vincle a dos IDs; tampering en cadascun; caducitat passada i futura; overflow i ID no canònic; format/purpose/llargada; secret feble. Test: \`web/tests/uc014_course_checkout_token_test.php\`, blob \`2a20d11a7bdcc1d6e412803a562682e68c86a1b2\` (3.456 bytes). No necessita \`pdo_mysql\` ni credencials.

**Límits:** no és un test d'HTTP, CSRF, host, sessió o autorització; no prova emmagatzematge d'intencions, integritat fiscal, Redsys, concurrency MySQL, callback, preproducció ni desplegament. No reutilitzar 8/8 com a prova del flux complet. GitHub Actions es pot bloquejar abans de runner segons [issue #235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235): registrar \`steps=[]\` com NO EXECUTAT, no com test PASS/FAIL.

## 3. Integració pendent: checkpoints abans de GO

| Pas | Consumidor / control | Owner | Gate |
| --- | --- | --- | --- |
| W01 | \`web/PagamentCursAutomatic.php\`: emetre token a la pantalla targeta després de revalidar la inscripció; evitar exposar secrets | UC-014 | Comparar candidat #227, endpoint real i tests |
| W02 | \`web/pagina_efectuar_pagament_automatic.php\` o pont **pay**: verificar token abans de DB, lligar \`IDPAG + ID_INSC\` a lectura nova i permisos; no confiar en import del POST | UC-014 | Test HTTP tampering, expiració, sessió, CSRF segons política, host i error |
| W03 | Contracte entre web i **pay.prisma.cat** si són processos desplegats separadament: definir distribució de verificació sense copiar helpers a \`codi-drive/\` | UC-014 / infraestructura | Topologia i secrets verificats abans de moure fitxers |
| W04 | Un sol intent autoritzat CURS, locks SQL, callback tardà i revisió manual | #227 / UC-063 #293 | MySQL i E2E; no reimplementar el compartit |
| W05 | Worker, resultats amb dos UUID i concurrència | UC-003 #340 | 18 MySQL i regresions CURS/PACK/GRUP/REGAL/USOC |
| W06 | Factura UC-004 anterior, import parcial, projecció i outbox | UC-003 #156 / UC-004 / UC-058 | E2E SIF real i comprovacions fiscals |
| W07 | Acceptació preproducció Redsys, DRAIN/CUTOVER, rollback i manifest de desplegament | Operació | NO-GO fins evidència |

**Estats:** helper **IMPLEMENTAT en branca candidata + PROVAT (8 unitats PHP pures) + BLOB VERIFICAT**; HTTP/wiring **PENDENT**; main, runtime i producció **NO DESPLEGATS/NO VERIFICATS**. No fer merge de la PR abans de revisar explícitament la futura integració de W01–W03 o acordar que és una biblioteca inactiva deliberada.

**Nota de governança:** fitxa [UC-014](./README.md), [UML ACTUAL/FINAL](./02-uml-actual-final.md), [matriu](./03-tracabilitat-proves-i-decisions.md), [worker contractat](./04-contracte-worker-redsys-i-gates-2026-10-10.md) i [deriva original](./05-delta-procedencia-original-worker-2026-10-10.md) estan a \`main\`. Aquesta nota és complementària i **no modifica l'estat de verificació de les seves pàgines i diagrames**.
