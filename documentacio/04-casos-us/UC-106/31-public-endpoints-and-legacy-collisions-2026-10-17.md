# UC-106/31 · Tres punts d'entrada del portal: frontera privada i col·lisions històriques (17/10/2026)

**Tall canònic abans del lot:** `main@8b7efc6d33391703e711e8cefd4119d20bb31c16`. `AGENTS.md`, el registre/protocol de decisions vigents, UC-106/17, /29 i /30, els fitxers de `main`, `original/` i `codi-drive/` han estat consultats. **Aquest lot no modifica cap front bancari/fiscal aliè** ni resol el procediment humà de vinculació.

## Defectes d'execució corregits als tres consumidors propis d'UC-106

El `meus-cursos.php` modern ja rebutjava un bootstrap Moodle absent/malmès amb error genèric (PR #1082), però aquests tres consumidors de la mateixa navegació feien `require_once` del helper `CampusPaymentSession.php` **abans del bloc try/catch**, i dos només exigien un `PRISMA_COURSE_ACCESS_CODE_ROOT` absolut. Això deixava un comportament inconsistent per helper Moodle absent/corrupt, i permetia seleccionar un directori WEB privat situat físicament dins del DocumentRoot públic; el preflight advertia el problema però no era un guard de runtime. No és un defecte de titularitat de la matrícula ni una raó per restaurar el JS/endpoint llegat.

| Fitxer canònic | Blob candidat revisat | Adaptació concreta |
| --- | --- | --- |
| `intranet-alumne/pagaments-cursos.php` | `b78589c6d877e1f2602d3aaa1d5e9b6c8675f8c0` | GET abans de carregar Moodle, comprovació de helper present/llegible dins `try`, denegació de `codeRoot` igual o subordinat al portal real, inclòs symlink |
| `intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | `1159b059526c1476b5c43b08cc742d832fd254f4` | GET i `Sec-Fetch-Site` abans de Moodle, mateixa frontera privada i captura neutra de fitxer absent o PHP malmès |
| `intranet-alumne/ajax/cursos/contextPagament.php` | `bbcd9433ae52645f2f5c028ee8ffda6460aca8f1` | GET/Fetch guard, helper dins `try`, URL privada accessible només després de validar `realpath` fora del portal |

**Recuperació:** mètode no autoritzat → 405 (GET permès); context AJAX cross-site → 403; sessió Moodle real denegada → 401; helper absent, sintaxi corrupta, codi privat públic, symlink dins el portal o entorn/config no provisionats → **503 opac**, sense PDF, token, factura, nova matrícula, dades personals, secret, consulta WEB ni fallback del username. El saldo/deute, binding `VERIFIED`, IDPAG únic, emissor HMAC i consumidor PAY continuen subjectes a les seves comprovacions pròpies; cap bypass.

## Diagnòstic selectiu del mecanisme original

El codi original **sí** relacionava `Moodle.$USER->username` amb `WEB.inscripcions.USUARI`, calculat pels dígits del document (vegeu [UC106/29](29-contrast-identitat-original-i-vinculacio-2026-10-17.md)). Aquest algoritme descriu la identitat **històrica** dels cursos, però no acredita per si sol el nou vincle permanent `MOODLE_USER_ID + ENROLLMENT_ID + IDPAG_SNAPSHOT` com a `VERIFIED`.

Preparat el nou `web/database/diagnostics/UC106_LEGACY_ACCOUNT_COLLISIONS_READ_ONLY.sql` (blob `43250681e8fdd7bd03abf52ee464d539145513fd`): **tres SELECT agregats** que només retornen comptadors de matrícules/camps buits, grups d'un mateix `USUARI` associat a documents diferents i IDPAG repetits. No imprimeix DNI, USUARI, IDPAG, correu o identificadors Moodle; no fa cap JOIN entre BD, alta, `INSERT ... SELECT`, backfill, revocació, ni connexió automàtica al servidor. **SQL preparat, no executat**: requereix una BD WEB autoritzada i comprovació física de l'esquema.

**Decisió pendent real i acotada:** `PROP-UC106-IDENTITAT-2026-10-17-01` continua `PROPOSADA/PENDENT VALIDACIÓ` sobre qui comprova la identitat de cada expedient i el compte Moodle, evidència opaca custodiada, revocació/reassignació i efecte sobre un token PAY v1 ja emès; no sobre com funcionava el llegat. Mantenir l'accés automàtic modern només si la vinculació individual ja ha estat acreditada. `DEC-UC106` (matrícula i IDPAG persistents, sense baixa automàtica per abandó) i `RAT-UC106-TRES-VIES` segueixen acordades; UC115 continua pausada.

## Proves de codi executades sobre blobs Git exactes

S'han comparat els hashes locals `git hash-object` dels **tres PHP reals**, el runner Python, la suite CJS i el SQL amb els blobs publicats a GitHub. En entorn local PHP 8.4.24 CLI, Python 3.13.5 i Node 22.16.0:

- `php -l` dels tres punts d'entrada: **3 PASS**.
- `python3 -m py_compile intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py`: **PASS**.
- `python3 intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py`: **152/152 PASS**, executant els tres PHP originals amb Moodle/WEB ficticis i comprovant GET vàlid, mètodes bloquejats, cross-site, helper absent/corrupt, root públic/symlink, secret absent i errors 401/403/405/503.
- `node intranet-alumne/tests/uc106_portal_entrypoint_private_root_contract_test.cjs`: **34/34 PASS**, comprovació de l'ordre dels guards, excepcions opaces i tres SELECT exclusivament agregats.
- **Total assertions executades: 186 PASS, 0 FAIL.** Les lints no se sumen com assertions. [Registre amb SHA i limitacions](../../05-proves-i-evidencies/UC-106/2026-10-17-three-portal-entrypoints-native.json).

El workflow UC106 té els dos tests nous i lint de contextPagament, però **no** s'infereix CI verda: GitHub Actions ja havia reportat jobs amb passos `steps=[]`. No s'ha executat la suite completa en checkout integrat, cap MySQL real, cap navegador ni cap E2E.

## Estat independent i portes posteriors

**IMPLEMENTAT i PROVAT localment** el guard dels tres endpoints en aquesta PR; manifest UC106 **v10** actualitza #1054/#1082 com a **integrades a main però NO desplegades** i inventaria el diagnòstic/les fronteres nous **en branca**. #1019 està a main per al lector d'estat CURS/USOC, però no valida el productor genèric. #996→#1060/#978 i #852/#976 encara són de fronts propietaris, sense reimplementar aquí. Falta aprovar l'operativa de vinculació, aplicar DDL/grants per separat i verificar expedients, Moodle, HTTP, WEB/PAY/SIF/Redsys, SMTP, concurrència, AEAT i E2E als entorns autoritzats.

**Sense merge (fins a integració expressament autoritzada), desplegament, FTP, flags, secrets, migració ni escriptura de dades en aquest lot. UC106 global continua PARCIAL / NO-GO operatiu.**

## UC-106/31b · Integració postmerge de la PR #1101 (17/10/2026)

**Canvi integrat a `main`:** [PR #1101](https://github.com/orgmeriemprismacat-del/verifactu/pull/1101), merge `894048e330ef52a3c5ddf67d2ec327b930ec3685`. Els SHA dels tres PHP de portal i del diagnòstic SQL després del merge coincideixen amb els blobs exactes executats localment abans de la integració.

**SUPERADA PER aquesta verificació d'integració** la nota històrica de l'apartat anterior «Sense merge» i l'estat «en branca» només pel que fa al codi UC-106/31. Es preserven com a evidència temporal del desenvolupament; les proves locals de 152 PHP i 34 Node continuen sent les que es van executar contra el mateix codi, sense reinterpretar-les com E2E.

**NO desplegat / NO activat:** cap FTP, DDL, grants, canvis de dades, flags, secrets o enviaments. Les tres rutes integrades no acrediten la configuració física del DocumentRoot, el compte Moodle real ni la propietat de les inscripcions sense binding `VERIFIED`. La verificació humana del nou binding, la política de revocació dels tokens v1, els fronts de pagament #996/#1060/#978 i #852/#976 i les proves WEB/PAY/SIF/Redsys/AEAT/SMTP/E2E continuen pendents. **UC-106 global: PARCIAL / NO-GO operatiu.**
