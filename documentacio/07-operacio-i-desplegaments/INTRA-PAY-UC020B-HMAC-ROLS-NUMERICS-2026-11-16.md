# INTRA/PAY DEV · UC020b · 403 SIGNED_ROLES_INVALID amb rols numèrics (16/11/2026)

**Tipus:** correcció tècnica del contracte HMAC existent, sense nova política de permisos.  
**Decisions vigents:** `DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01` i `DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01`.  
**Canal afectat:** PAY/SIF (`sif/src/Service/InternalApiAuthenticator.php`); INTRA és el productor autenticat, però no necessita canviar el seu rol ni les seves claus.

## Evidència i causa

Els POST d'INTRA `/ajax/alumnes/projectSensitiveDiscountPrice.php`, acció `bind-approved-amount`, retornaven HTTP 403 amb `phase=PAY_REQUEST reason=UPSTREAM_HTTP_403`. El log PAY corresponent és explícit: `UC020B_PROJECTION_FAILURE action=bind-approved-amount phase=APPLICATION reason=SIGNED_ROLES_INVALID http=403`.

El client d'INTRA ja havia verificat sessió, `apartats`, CSRF i format dels rols abans de signar. El receptor PAY ja havia validat la signatura HMAC i `DiscountSectionIntranetAcl`. La fallada era al pas posterior: `InternalApiAuthenticator::normalizeRoles()` convertia els rols normalitzats en claus associatives i retornava `array_keys($roles)`. En PHP, les claus `'1'`, `'2'` i `'78'` es converteixen automàticament als enters `1`, `2` i `78`, mentre que `SensitiveDiscountProjectionCaseAuthority::assertAllowed()` exigeix, correctament, rols signats de tipus `string`. Un sol rol enter provocava `SIGNED_ROLES_INVALID` abans d'aplicar cap preu.

La reproducció amb PHP 8.4 confirma la conversió automàtica de tipus. No és una autorització de l'actor absent ni una raó per afegir rols al runtime.

## Correcció acotada

La normalització continua fent `strtoupper(trim(...))`, descartant buits, eliminant duplicats i conservant l'ordre; però ara desa cada **valor normalitzat com a string**, no un booleà, i retorna `array_values($roles)`. Les claus internes poden continuar sent numèriques perquè no es transmeten.

La llista canònica de rols **no canvia en bytes** (`implode(',', $roles)`), de manera que la signatura, el registre antireplay i el contracte HTTP romanen intactes. Es mantenen:
- HMAC amb actor i rols, signatura, timestamp, nonce i comprovació de replay.
- Relectura independent de `intra_dev.usuaris` i `intra_dev.apartats` a PAY.
- Validació estricta de rols del consumidor, permisos per acció, vinculació a expedient, idempotència, comprovació de tarifa i bloquejos econòmics.
- Separació DEV de PRE/PROD; cap canvi de configuració, DDL, secret, SMTP, factura o pagament.

**Proves de regressió versionades:** `sif/tests/run-uc063-real-hmac-no-db.php` comprova IDs numèrics 1/2/78 com a strings, la persistència al journal, el rol 0 i el rebuig del canvi maliciós de la capçalera; `sif/tests/run-uc020b-projection-diagnostics-no-db.php` conserva el mapa segur de `SIGNED_ROLES_INVALID`.

## Validació d'entorn pendent

1. Executar els dos tests anteriors i `php -l` dels fitxers modificats; els resultats no s'han d'inferir del commit.
2. Desplegar selectivament el `InternalApiAuthenticator.php` de PAY-DEV amb les dependències coherents; **no** copiar `original/` ni substituir secrets.
3. Des de la sessió existent d'INTRA-DEV, reprendre **la mateixa petició de negoci** de projecció (mateix `request_id`); no tornar a validar ni generar una matrícula.
4. Comprovar HTTP 200 i fases `APPROVED_AMOUNT_BOUND` i següents, només si els permisos, estat i imports reals continuen sent vàlids. Un 403 posterior amb **una altra raó** s'ha de diagnosticar, no esquivar.
5. El 409 documental de `manageSensitiveDiscountEvidence.php` és una incidència separada: registrar la traça `INTRA_DOCUMENTARY_FAILURE` i, si prové de PAY, `UC116_CUSTODY_FAILURE`. No assumir que aquesta reparació del 403 resol el 409.

**Estat:** codi i regressions preparats en branca; CI, PHP nadiu del repositori complet, MySQL/HTTP autenticat, FTP i desplegament no acreditats. No proclamar una validació aplicada sense prova real.
