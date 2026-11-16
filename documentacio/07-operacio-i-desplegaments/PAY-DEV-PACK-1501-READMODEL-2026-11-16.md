# PAY-DEV · PACK 1501 persistent — diagnosi i read model (16/11/2026)

## Context i evidència
La pàgina `/pagaments/<bearer>` de PACK utilitza `ajax/mostrar_pagina_pagament_grup_automatic.php` i `PagamentGrupAutomatic`. El `1501` és un **fallback de presentació**, no un resultat Redsys ni la situació real del deute.

- Les correccions #1810 (eliminar `EdicioPack::setInfo()` durant el checkout PACK) i #1813 (doble `closeStmt()` al constructor `Curs`) estan fusionades a `main`. **Ni el merge ni el release-manifest demostren que les còpies privades efectives de PAY-DEV estiguin actualitzades.**
- La traça anterior `PAY_GROUP_VIEW_1501 stage=ENROLLMENT_SCOPE site=ConnexioBBDD_PreparedStatment.php line=274 class=Error` és compatible amb el doble tancament ja corregit a #1813, però no és una prova que aquesta fos l'única causa. No s'ha lliurat una nova traça del mateix PACK després de comprovar els bytes desplegats.
- Un segon defecte **comprovat al codi de main**: el lector PACK construïa `new EdicioPack()` → `new Curs()` per cada línia, malgrat tenir `ANY/MES/CURS` de la matrícula i una consulta de l'edició exacta. `Curs` consulta la pròxima edició oberta, `params`, perfils, imatges, etc.; la seva fallada pot bloquejar el pagament d'una matrícula existent. A `mostrar()`, `Text::obtenirTextHTML()` consultava `cursives` per formatar el títol del pack; tampoc no és necessari.
- La consulta d'edicions PACK no comprovava explícitament unicitat, no feia `store_result/free_result` abans de reutilitzar el mateix statement i el lector convertia diverses causes de PACK en `UNCLASSIFIED`.

**No hi ha prova E2E de la causa precisa al hosting**. Aquest canvi elimina dependències fràgils i aporta codis verificables, no promet curar qualsevol 1501.

## Canvi de codi proposat (només lectura)
1. `PagamentGrupAutomatic` obté directament el títol, URL opcional i dates de la **mateixa edició `ANY/MES/CURS` de la matrícula PACK**. El filtre de consulta original `PUBLIC=1`, `ESTAT!='0'`, `informacio.ESTAT=1` es conserva. Refusa 0 o >1 coincidències amb motius separats `PACK_VIEW_EDITION_NOT_FOUND` i `PACK_VIEW_EDITION_AMBIGUOUS`. Cap elecció arbitrària de registre ni conversió a una altra edició.
2. El resum PACK es dibuixa com un snapshot de dades textuals validat i escapades, sense construir `Curs`, `EdicioPack`, `Info`, `Url` ni fer consultes extra. URL absent o no local → títol sense enllaç, **no** error 1501. Títol sense `cursives` SQL. No afecta el GRUP.
3. Les dues rutes AJAX incorporen codis de rebuig coneguts del PACK i, **només a `SIF_ENV=development`**, els headers `X-Prisma-Pay-Renderer-SHA` i `X-Prisma-Pay-Curs-SHA` (12 caràcters hex del SHA-256 calculat del fitxer PHP real). No inclouen path, IDPAG, token ni dades d'alumnes. No són cap mecanisme d'autorització.
4. Fonts WEB i miralls `sif/private/checkout-release` idèntics; manifest privat actualitzat només per als tres PHP modificats. SQL de diagnosi exclusivament SELECT, amb variable de sessió local `@pack_diagnostic_idpag`.

Es mantenen: tokens, cookies, scope `TIPUS_INSC=P`, `INSC CURS` actiu, comprovació saldo `assertDisplayBalance`, flag PACK billing/confirmació fiscal, guarda PAY/SIF de deute, Redsys, idempotència, cues, factures, correus i AEAT. No es modifica cap import ni matrícula existent.

## Desplegament selectiu — dues ubicacions imprescindibles
Amb còpia prèvia i comprovació de la configuració efectiva `SIF_PAY_WEB_ROOT`:

| Font del repositori | Destí WEB-DEV | Destí PAY-DEV privat |
|---|---|---|
| `web/app/PagamentGrupAutomatic.php` | `htdocs/app/PagamentGrupAutomatic.php` | `SIF_PAY_WEB_ROOT/PagamentGrupAutomatic.php` (mirall a `sif/private/checkout-release/`) |
| `web/public/ajax/mostrar_pagina_pagament_grup_automatic.php` | `htdocs/public/ajax/...` | `SIF_PAY_WEB_ROOT/ajax/...` |
| `web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` | `htdocs/public/ajax/...` | `SIF_PAY_WEB_ROOT/ajax/...` |
| `sif/private/checkout-release/release-manifest.json` | — | `SIF_PAY_WEB_ROOT/release-manifest.json` |

`Curs.php` i `EdicioPack.php` de #1813/#1810 han de seguir coherents amb el manifest privat per a altres circuits. **No** substituir `sif/public/`, tota la carpeta WEB o `original/`; **no** habilitar flags comercials per fer desaparèixer un error.

## Acceptació real a PAY-DEV (GET, sense pagar)
1. Fer lint dels sis PHP WEB/PAY. Executar `php sif/tests/run-pay-pack-info-render-no-db.php`, `php sif/tests/run-pay-pack-enrolled-snapshot-no-db.php` i regressions GRUP `node sif/tests/run-pay-group-1501-diagnostics-no-db.cjs` en un checkout local complet.
2. Publicar els fitxers del canal amb les seves dependències i contrastar els tres SHA-256 del manifest. Després de FTP, comprovar que opcode cache no continua servint bytes antics; no donar per fet que els fitxers WEB actualitzen PAY.
3. Obrir **només amb GET** el mateix enllaç de PACK existent, no generar matrícula ni cridar Redsys. A Network del GET de `mostrar_pagina_pagament_grup_automatic.php`, comparar `X-Prisma-Pay-Renderer-SHA` i `X-Prisma-Pay-Curs-SHA` amb els 12 primers caràcters del manifest i del Curs real. Si manquen, verificar que l'AJAX efectiu s'ha desplegat i `SIF_ENV=development`.
   Si el motiu és `PACK_CHECKOUT_SECRET_MISSING`, verificar **només l'existència i format** (mai el valor) de `SIF_UC015_PACK_CHECKOUT_HMAC_SECRET` en el runtime PAY; no desactivar les comprovacions ni inventar claus a mitja operació. `PAY_URL_ENVIRONMENT_MISSING` o `WEB_URL_ENVIRONMENT_MISSING` apunten a l'entorn efectiu, no a un error bancari. El guard `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED` ha de seguir tancat fins a autorització independent.
4. Si encara falla, buscar al mateix instant `PAY_GROUP_VIEW_1501 trace=... stage=... reason=... site=... line=... class=...` i la capçalera `X-Prisma-Pay-Group-Trace`. Per la confirmació PACK, `PAY_PACK_CONFIRMATION_FAILURE` / `X-Prisma-Pay-Pack-Trace`. Compartir només traça, fase, motiu, fitxer, línia i hora; **no** token, URL signada, DNI, dades personals, SQL ni secrets.
5. Per `PACK_EDITION_NOT_FOUND` o `PACK_EDITION_AMBIGUOUS`, executar `web/database/diagnostics/uc015_pack_payment_1501_readonly_2026_11_16.sql` a phpMyAdmin WEB-DEV amb l'IDPAG indicat **només dins el vostre entorn**. Revisa coincidències i els filtres de curs; no modificar `PUBLIC/ESTAT` per conjectura. `PACK_REFERENCE_*` implica revisar un marcador històric, no reescriure'l sense procediment. `PACK_INFO_QUERY_FAILED` implica una consulta/taula que cal auditar.
6. Si la pantalla es dibuixa però la targeta indica `pagament ... no disponible temporalment`, és **un guard de configuració del checkout**, no el 1501. No saltar-se la confirmació de facturació.
7. Abans de qualsevol nou POST de cobrament, conciliar l'estat autoritatiu a SIF i Redsys i les assignacions reals; un GET correcte no acredita que el pagament funcioni.

### Estat
**Documentat:** sí. **Implementat:** candidata en branca. **Proves:** inspecció estàtica i proves no-DB versionades; PHP/MySQL/HTTP/FTP natius pendents. **Verificat hosting:** no. **Desplegat:** no. **PROD/PRE:** NO-GO.

El defecte funcional pot persistir si la matrícula PACK concreta no té cap edició elegible segons els **filtres ja existents**, si el marcador PACK és incorrecte o si el PAY privat encara carrega una versió anterior. En aquests casos el nou codi categoritza l'incident, però **no autoritza ajustar les dades ni obrir el cobrament**.
