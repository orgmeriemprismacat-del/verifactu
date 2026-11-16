# UC-1764 · Codi d'accés al pagament de PACK i GRUP (PAY-DEV)

**Estat (16/11/2026): implementat en branca de revisió. NO fusionat, NO desplegat, NO provat HTTP/MySQL8/SMTP/Redsys.**
Referència funcional canònica: issue #1850; no substituir cap decisió històrica de UC-015/016/088. Aquesta extensió és específica de DEV.

## Experiència exigida

CURS, PACK i GRUP mantenen el seu resum comercial (preu, pagat, pendent, import fraccionat si ja és elegible). En comptes dels camps de nom, document i NIF/NIE, el primer pas ofereix **Verificació de l'accés**: «Sol·licita codi d'accés», introduir sis xifres i verificar. Un cop concedit l'accés es pot obrir **la confirmació fiscal existent**, que conserva el pagador declarat, el receptor, els imports i la selecció de línies. La validació de la titularitat de targeta no s'infereix del codi.

La pàgina anterior al codi no ha d'incloure correu ni DNI acadèmics, tampoc en inputs ocults. El sistema només dirigeix el missatge al contacte que PAY/SIF resolen al servidor. A PAY-DEV el correu real s'ha de redirigir a la bústia QA definida per la política OTP existent; no executar el flux amb destinataris reals.

## Identitat i controls

- CURS: `v1`, servei `PaymentAccessOtpService` existent i canvi funcional zero.
- PACK: `p1`, HMAC `SIF_UC015_PACK_CHECKOUT_HMAC_SECRET`, `IDPAG` i conjunt complet d'inscripcions tipus P; document/correu acadèmics coherents o autorització activa de Secretaria.
- GRUP: `g1`, HMAC `SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET`, `IDPAG` i membres tipus G; contacte de `respGrups` únic o autorització activa de Secretaria. Un GRUP d'una sola inscripció és possible; PACK exigeix almenys dues.
- La fila mínima activa només és una àncora d'emmagatzematge del challenge; la **identitat real** és `SOURCE_TYPE + IDPAG + SCOPE_SHA256`, l'autorització i el hash del correu. Canviar membres, imports o contacte invalida l'accés; la revocació no fa retornar a l'email antic.
- Codi temporal: 6 xifres, HMAC (mai text pla en BD), 10 minuts; 5 intents; 60 s entre peticions, 4/h; sessió verificada 30 minuts com a màxim i no més enllà de l'expiració del token.
- `pay-web.php` fa el gate **abans** del POST de confirmació fiscal, de `/efectPagGrupsAuto/` i de `/pagamentReceptor/`. No és suficient bloquejar només el botó JS. Els POST continuen aplicant CSRF, límits de saldo i guards SIF.

**Atenció:** la política existent de verificació OTP de CURS només es declara activa a `development`. Aquesta ampliació no habilita TEST, PRE o PROD.

## Activació (després de QA i autorització)

1. No publicar cap fitxer del draft ni activar cap flag sense el mateix lot complet i proves. No canviar `SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED` en PRE/PROD.
2. Inspeccionar `SHOW CREATE TABLE payment_access_contact`, `payment_access_challenge` i `payment_access_audit` a `sif_dev`, verificació de MySQL 8 / CHECK i còpies de seguretat.
3. Aplicar **una sola vegada** `sif/database/migrations/2026_11_16_0001765_grouped_payment_access_otp.sql` (no crea taules, només amplia CHECK i columna nullable). Registrar aplicació: no és una migració idempotent.
4. Publicar SIF `GroupedPaymentAccessIdentity.php`, `GroupedPaymentAccessOtpService.php`, `public/pay-web.php` i PAY private `PagamentGrupAutomatic.php`, `pagina_pagament_grup_automatic.php`, CSS/JS i `release-manifest.json`. Actualitzar WEB equivalent d'aquests quatre últims fitxers, no només la còpia WEB.
5. Després de proves i revisió, a **PAY-DEV únicament**, amb `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`, secrets HMAC existents i SMTP QA correcte, activar `SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1`; per defecte **0**. No utilitzar ni inventar cap adreça real de destinatari al navegador.
6. Verificar que la URL `/pagaments/...` carrega CSS `5.3-uc015-uc1764-grouped-otp-20261116` i JS `pay-uc015-uc1764-grouped-otp-20261116`; revisar cache web, PAY i OPcache.

## Pla de proves obligatori abans de GO

- Lint PHP 8 i JS Node; test estàtic `node web/tests/uc1764_grouped_payment_otp_no_db.cjs`; integritat del manifest.
- MySQL8 real: CHECK dels tres tipus, columna `SCOPE_SHA256`, challenge/sessió, contacte autoritzat, revocació, 1/2+ inscripcions, tipus barrejats, manca de preu, canvi de grup.
- HTTP PAY-DEV i SMTP redirect QA: nou codi, correcte/incorrecte, caducat, cinquè error, ràtio 60 s/4 h, dos navegadors, reintents, reenviament, canvi de contactes, cookies i versió de assets. **Cap codi a logs**.
- Provar salt directe als POST `/confirmarFacturacioPack/`, `/confirmarFacturacioGrup/`, `/efectPagGrupsAuto/` i `/pagamentReceptor/` amb OTP absent/aliè: 403, sense intent bancari.
- Comprovar mateix flux en PACK complet/fraccionat i GRUP, diversos receptors fiscals, correu de Secretariat i responsive, mantenint el bloc independent de transferència.
- Validar desviaments de PAY i WEB i que la confirmació fiscal posterior continua editable, sense canvi d'import fiscal o DS_ORDER.

**NO-GO** a integració/desplegament de cobrament fins passar les proves reals; una PR o un merge no desplega Comvive per FTP.

## Diagnòstic segur de HTTP 403/409 OTP · 16/11/2026

Incident observat al PAY-DEV amb el checkout `/pagaments/`: `POST /sollicitarCodiPagament/` retorna `403` i `ACCESS_UNAVAILABLE`. Això prova que la petició ha superat el control d'origen i host: el control inicial respondria `ACCESS_DENIED` sense referència. Tampoc prova un fallada SMTP o un pagament Redsys.

**Mancança a main anterior al fix:** `sif/public/pay-web.php` només registrava `UC1764_OTP_FAILED` per a `503`; en `403/409` la referència del navegador no tenia una entrada privada correlacionable, de manera que no es pot atribuir la denegació sense proves addicionals. La proposta de correcció, sense canvis de negoci, afegeix `UC1764_OTP_DENIED trace=<ref> action=<request|verify|status> stage=<TOKEN|CONTACT|...> status=<403|409> reason=<codi-allowlist>` al log privat, sense IDPAG, cookies, URL, OTP, correus, NIF, SQL, missatge cru o secret. El JSON públic continua sent genèric.

**Com discriminar el problema després de desplegar el canvi i repetir només la sol·licitud OTP:**

- `stage=TOKEN` + `CHECKOUT_TOKEN_INVALID_OR_EXPIRED`: verificar la vigència del token de **30 minuts de la pàgina oberta** i que la clau HMAC del token PACK/GRUP sigui igual per al PHP que emet el formulari i el servei SIF que valida. Reobrir l'enllaç original reutilitzable ha d'emetre un token nou; mai reaprofitar un `p1/g1` caducat en correus o bookmarks.
- `stage=CONTACT` + `SCOPE_NOT_PAYABLE`: comparar la matrícula que el PHP comercial ha renderitzat amb les files llegides per `SIF_LEGACY_DB_DSN` de PAY (ha d'apuntar a `web_dev`, no a una altra BD); revisar `TIPUS_INSC`, `INSC CURS`, nombre de membres i estat pendent. La validació PACK actual requereix almenys dues inscripcions acadèmiques **actives**; la pantalla comercial pot renderitzar amb menys, un desajust a investigar abans de canviar una regla de negoci.
- `stage=CONTACT` + `CONTACT_REVOKED` o `PAYMENT_LINK_REVOKED`: denegació legítima fins que Secretaria revisi i autoritzi la recuperació. **No** eliminar bloquejos, història ni autoritzacions com a workaround.
- `stage=CONTACT` + `SCOPE_AMBIGUOUS`, `CONTACT_AMBIGUOUS` o `CONTACT_CHANGED`: comprovar la coherència del conjunt complet PACK/GRUP i els contactes autoritzats, amb consultes **read-only** i sense imprimir dades personals al log.

No suposa validació HTTP/MySQL/SMTP/FTP ni autorització per desactivar OTP, alterar imports, intencions Redsys, dades fiscals o revocacions. El test `sif/tests/run-uc1764-otp-denied-log-no-db.cjs` cobreix només el contracte de logs de manera estàtica.
