# PAY-DEV · Runbook d'activació i recuperació de l'accés OTP (UC-1764)

> **ESTAT REVALIDAT 16/11/2026:** la PR funcional #1768 i les correccions #1777, #1781 i #1782 **ja són a `main`**; no cal tornar a fusionar la branca funcional. El DDL i la presència física del camp `SMTP_DESTINATION_EMAIL` a `sif_dev` **continuen sense inspecció de MySQL real**. Per comprovar les **46 columnes, 8 índexs, 9 CHECKs i 1 FK**, executar el [diagnòstic read-only SQL](../../sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql) a phpMyAdmin amb la BD correcta, **sense permisos ROOT/performance_schema**. [Revalidació amb proves realment acreditades](../04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md). En aquesta PR es proposa auditar denegacions OTP; no suposar que l'ampliació estigui desplegada. El fix cookies #1765 manté els AJAX originals i neteja `pay_access_*`, no introdueix `/checkout-data/`.


**Data:** 14/11/2026. **NO-GO operatiu actual:** documentació preparada, codi OTP candidat en branca; creació manual de tres taules comunicada per la responsable; no tenim evidència del `SHOW CREATE TABLE` real, permisos, SMTP i Redsys E2E. **Aquesta guia no autoritza encendre el flag ni fer FTP sense completar la matriu de QA.**

## 1. Resum executiu de superfícies

- **WEB-DEV:** `web/app/PagamentCursAutomatic.php`, JS `web/public/js1619773569/mostrarPagamentAutomatic.min.js`, `web/public/pagina_confirmar_facturacio_automatic.php`, `web/app/inc/CourseBillingConfirmation.php`. S'han de veure curs/import sense nom i DNI abans de validar OTP.
- **PAY/SIF-DEV:** `sif/public/pay-web.php`, `sif/src/Service/PaymentAccessOtpService.php`, `sif/public/api/payment-access/contact.php`, dependències de perfil SMTP, SIF API i accés SQL.
- **PAY checkout privat:** còpies sota `sif/private/checkout-release/` i `release-manifest.json` han de coincidir exactament amb els fitxers font que es promouen, no amb una versió històrica.
- **Intranet-DEV:** formulari `alumnes-autoritzar-pagador.php`, JS `uc1764-payer-contact.js`, `SifInternalApiClient.php` i entrada a la fitxa de l'alumne.
- **BD SIF:** només tres taules `payment_access_contact`, `payment_access_challenge`, `payment_access_audit`, amb columna de destinació SMTP QA.
- **SMTP:** perfil **existent** de `WEB.params/autentificacioPagament`. Cap nou cron ni worker. No alterar el worker de resguard de pagament.
- **Redsys/AEAT/PDF:** mateixa ruta i treballadors de cobrament actuals; el control OTP únicament autoritza l'accés al checkout CURS.

## 2. Control físic previ de la BD (phpMyAdmin sobre `sif_dev`)

La responsable indica que les taules ja s'han creat. Abans d'aplicar una migració o d'activar, confirmar amb consultes **només de lectura**:

~~~sql
SELECT DATABASE() AS schema_actual;
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME;

SHOW CREATE TABLE payment_access_contact;
SHOW CREATE TABLE payment_access_challenge;
SHOW CREATE TABLE payment_access_audit;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE,
       COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, COLUMN_NAME, SEQ_IN_INDEX
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('payment_access_contact',
                     'payment_access_challenge',
                     'payment_access_audit')
ORDER BY TABLE_NAME, CONSTRAINT_NAME;
~~~

**Atenció a la deriva identificada:** el DDL de la candidata posterior inclou `payment_access_challenge.SMTP_DESTINATION_EMAIL VARCHAR(254) NULL`. Aquest camp **no apareixia** a la primera lectura de la migració en la revisió documental inicial. No pressuposar que existeix a les taules creades a mà. Si manca, cal una **migració additiva revisada** en el procés de migracions (i reconciliació de `sif_schema_migration`), sense recrear la taula ni perdre dades. **No** executar el bootstrap del SIF sobre una BD no buida.

L'índex únic `uq_payment_access_active_source` protegeix la unicitat d'ACTIVE amb una columna generada. La FK `fk_payment_challenge_contact` només va de challenge cap a contacte; `audit` **no té FK física**. Revisar claus i `CHECK` en MySQL 8 real abans de confiar en aquesta integritat.

## 3. Variables d'entorn (fora del repositori)

| Variable | Regla |
| --- | --- |
| `SIF_ENV` | `development` per a la candidata; bloqueig funcional en altres entorns |
| `SIF_PAYMENT_ACCESS_OTP_ENABLED` | Deixar `0` fins a GO explícit de DEV; no elevar a PRE/PROD |
| `SIF_PAYMENT_ACCESS_OTP_SECRET` | Secret aleatori independent d'almenys 32 caràcters; no registrar en Git ni logs |
| `UC014_COURSE_CHECKOUT_HMAC_SECRET` | Secret de token original, mantenir-lo; mínim 32 caràcters |
| `SIF_DEV_SMTP_TEST_RECIPIENT` | Destinació de proves QA DEV obligatòria per evitar enviar codis a persones reals |
| `SIF_NOTIFICATION_SMTP_ENABLED` | Verificar el perfil de transport existent abans del primer enviament |
| `SIF_DB_DSN` / `SIF_LEGACY_DB_DSN` | Respectivament SIF-DEV i WEB-DEV de consulta amb privilegis mínims |
| `SIF_REDSYS_COURSE_CUTOVER_ENABLED` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` | Valors coherents amb checkout canònic, exigits per la pantalla candidata |
| `SIF_PAYMENT_LINK_REVOCATION_ENABLED` | Si `1`, el servei OTP consulta bloqueig d'enllaç; el flux no ha d'ometre aquesta protecció |
| `SIF_PAY_WEB_ROOT` | Ruta privada correcta del mirror PAY; cap PHP privat sota `public/` |
| Credencials existents `SIF_INTERNAL_API_*` | Server-to-server d'Intranet i permís intern per a contacte; no al navegador |

No copiar secrets a `web/public` ni reutilitzar la clau OTP com a HMAC del checkout. A Intranet DEV cal el flag de la pantalla i les credencials internes ja establertes, amb `SIF_ENV=development`. Si algun valor falten, deixar l'endpoint desactivat i comunicar un error genèric.

## 4. Revisió de codi i paquet FTP

1. Reconciliar la branca OTP amb `main` actual. La branca funcional observada tenia una diferència gran respecte de `main`; no sobreescriure millores de retorn, correus, factures, cookies ni altres canals.
2. Comparar amb la PR [#1765] **ja fusionada a `main`, sense prova de FTP/E2E conjunta**(https://github.com/orgmeriemprismacat-del/verifactu/pull/1765) (solució HTTP 431) perquè conserva cookies per vista `pay_access_<endpoint_hash>_<view>`, que expiren en el primer AJAX, i **no** utilitza `PRISMA_PAY_BROWSER_ACCESS`; la sessió OTP continua sent `PRISMA_PAY_ACCESS`. No afirmar compatibilitat només perquè les cookies tenen noms diferents.
3. Confirmar que el manifest `sif/config/pay-domain-deployment.json`, el builder selectiu `sif/scripts/build-web-pay-ftp.cjs` i el mirror privat de checkout inclouen els mateixos fitxers revisats i tots els hashes correctes.
4. Revisar `php -l` dels PHP modificats, `node --check` dels JS i la suite `sif/tests/payment_access_otp_policy_no_db.php` **després** de reconciliar. A Comvive sense SSH, no dependre de suposats comandaments CLI disponibles; preparar validació per FTP/navegador o evidència de l'entorn permès.
5. Validar que els fitxers de privacitat, CSP, `.htaccess` i rutes amb `Origin`/host esperats continuen donant 403 en bypass; confirmar els permisos d'Intranet en l'API signada.
6. Publicar **només després del GO** el conjunt coherent WEB/PAY/Intranet/secret de runtime, en ordre controlat. La fusió a GitHub no equival a FTP ni a activar el flag.

## 5. Primer circuit real DEV de prova (sense dades personals reals)

1. Crear o recuperar una matrícula CURS fictícia amb `IDPAG` únic i fraccionament, amb saldo pendent; garantir que no està revocada.
2. Obrir la URL original i observar dades del curs i import editable, **sense nom, DNI ni correu acadèmic**, ni a l'HTML ocult.
3. Prémer «Sol·licita codi d'accés». Comprovar que en DEV el SMTP efectiu és el correu QA, no la persona real; distingir `RECIPIENT_EMAIL_SNAPSHOT` de `SMTP_DESTINATION_EMAIL`.
4. Introduir un codi incorrecte, després el correcte. Comprovar intents, caducitat i grant, i que dos POST directes fiscals sense verificació eren 403.
5. Revisar les dades fiscals completes, introduir l'import exacte, continuar Redsys sandbox i comprovar un sol charge/assignació/factura per cobrament legítim.
6. Des de Secretaria, autoritzar contacte alternatiu, consultar historial, revocar-lo i comprovar que codi i sessió antics no tornen a obrir fiscalitat.
7. Repetir amb dues pestanyes, molts enllaços antics i cookies d'assaig; comprovar absència d'error 431 i que l'OTP no interfereix amb la confirmació de pagament.
8. Confirmar que el correu d'OTP **no** arriba al resguard, però el correu de pagament confirmat **sí** manté la còpia obligatòria i el text original revisat.

## 5 bis. La pantalla continua mostrant nom/DNI en lloc del codi temporal

**La fusió a main no publica el PHP ni activa el flag del servidor.** La funció `PagamentCursAutomatic::__mostrarPagamentTargeta()` només genera el botó si `getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'`. A PAY-DEV, quan el flag manca o està a `0`, es manté el formulari antic. Això no prova cap error en les taules.

Comprovar de manera ordenada, **sense reenviar cap pagament**:

1. Que els PHP/JS de WEB i **els miralls `sif/private/checkout-release/`** del darrer `main` són els que té físicament `SIF_PAY_WEB_ROOT` a PAY-DEV; no n'hi ha prou amb fusionar GitHub. El router públic `sif/public/pay-web.php` i `sif/src/Service/PaymentAccessOtpService.php` també s'han de desplegar.
2. Que el procés **PAY-DEV**, no només WEB-DEV, té `SIF_ENV=development`, `SIF_PAYMENT_ACCESS_OTP_ENABLED=1` i `SIF_PAYMENT_ACCESS_OTP_SECRET` de mínim 32 caràcters dins la configuració privada carregada per `sif/config/load-runtime-secrets.php`. No exposar el secret a HTTP/HTML/logs/Git.
3. Que el checkout CURS canònic ja opera amb `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`, a més de conservar `UC014_COURSE_CHECKOUT_HMAC_SECRET` i la ruta de PAY privada. No canviar aquests flags només per forçar una captura de pantalla.
4. Que la taula `payment_access_challenge` té `SMTP_DESTINATION_EMAIL` i que el correu `SIF_DEV_SMTP_TEST_RECIPIENT` de QA està configurat. Si falten, **no activar el nou flux** fins completar la configuració de forma segura.
5. Tornar a obrir l'enllaç original de CURS i revisar el HTML de la primera càrrega: amb el flag actiu apareix `id="prisma-pay-request-code"` i desapareixen els inputs acadèmics `dniInscrit`/`email`. Si el HTML ja conté el botó però no funciona, comprovar que el JS s'ha actualitzat amb la versió `uc1764-otp-20261114`, la ruta `/sollicitarCodiPagament/`, el header `Origin` i la resposta AJAX.
6. Aquest lot és **només per a CURS individual**. Els formularis PACK/GRUP (`/pagaments/` i `/packs/confirmacio/`) no incorporen aquest botó i no se'ls ha d'activar el gate de CURS.

**Diagnòstic:** si continuen sortint nom i DNI, sospitar primer de `SIF_PAYMENT_ACCESS_OTP_ENABLED` OFF / PHP checkout privat antic. Si el botó apareix però no envia, revisar secret, SMTP, esquema i endpoint; si no avança després de validar, revisar sessió i controls de servidor. **No desactivar els controls fiscals ni Redsys per corregir la UI.**

## 5 ter. Error HTTP 503 `ACCESS_UNAVAILABLE` en demanar el codi

La resposta `{ok:false,error:"ACCESS_UNAVAILABLE"}` de `POST /sollicitarCodiPagament/` arriba al servidor PAY i ha superat el control inicial d'origen i host. **No demostra** que l'error sigui del SMTP: la mateixa resposta pot procedir del secret del codi, connexió SIF/WEB, perfil `WEB.params`, columna absent, PHPMailer o transport.

A partir del canvi de diagnòstic, PAY retorna una referència **aleatòria** `reference` de 16 caràcters hexadecimals (també a la capçalera `X-Prisma-Payment-Access-Trace`), visible al navegador. Només el registre privat de PHP inclou un missatge com:

```text
UC1764_OTP_FAILED trace=<referència> action=request stage=<etapa> reason=<motiu-segur>
```

El log **mai** inclou codi OTP, correu del destinatari, matrícula, token signat, credencials SMTP, text d'excepció PDO o SQL. El nom d'etapa és de la llista fixa del servei: `INPUT`, `CONFIG`, `SIF_CONNECTION`, `WEB_CONNECTION`, `TOKEN`, `CONTACT`, `SCHEMA`, `SMTP_PROFILE`, `QA_RECIPIENT`, `SMTP_TRANSPORT`, `SESSION`, `RATE_AND_CHALLENGE`, `CHALLENGE_CLAIM`, `SMTP_SNAPSHOT`, `SMTP_SEND`, `SMTP_EVIDENCE`. El motiu és un codi controlat, no el text cru de l'error.

**Ordre per solucionar un 503 real:**
1. Comprovar amb la referència del navegador el registre PHP corresponent en l'error log privat de PAY-DEV. No compartir secrets, tokens, dades fiscals ni adreces completes.
2. `CONFIG`/`TOKEN` amb `OTP_SECRET_MISSING` → revisar `SIF_PAYMENT_ACCESS_OTP_SECRET` i la clau HMAC existent. No canviar la clau HMAC per crear codis de prova.
3. `WEB_CONNECTION` o `SMTP_PROFILE` → confirmar que `SIF_LEGACY_DB_DSN` és `web_dev` en el servei i que hi ha exactament un perfil actiu `params.TIPUS='autentificacioPagament'` compatible amb el transport existent. No mostrar `VALOR`.
4. `SCHEMA` → comprovar només amb una consulta READ-ONLY que existeix `sif_dev.payment_access_challenge.SMTP_DESTINATION_EMAIL`; **no executar DDL a cegues**.
5. `QA_RECIPIENT` / `SMTP_TRANSPORT` / `SMTP_SEND` → verificar la bústia QA privada, el PHPMailer instal·lat i l'acceptació SMTP. A DEV el correu va sempre a QA; `SMTP_ACCEPTED` no és prova de recepció.
6. `RATE_AND_CHALLENGE`, `SMTP_SNAPSHOT`, `SMTP_EVIDENCE` → consultar les tres taules SIF, índexs i permisos SQL; no crear factures ni pagaments per diagnosticar OTP.

Ara el servei comprova la columna `SMTP_DESTINATION_EMAIL` i prepara el perfil/transport SMTP **abans** de crear la petició de codi i consumir el límit per hora. Això evita challenges artificials en errors evidents de configuració.

**Canvi UX:** el formulari continua mostrant curs i imports, el botó de codi és blanc, secundari i centrat; l'enllaç «EFECTUA EL PAGAMENT» (HTML `<a>`) és bloquejat amb `aria-disabled`, `tabindex`, `data-otp-locked` i CSS fins que el servidor verifica el codi. El control server-side de `/confirmarFacturacioAuto/` i `/efectPagAuto/` es conserva i és l'autoritat, no les classes CSS.

En publicar per FTP, **no oblidar** els dos CSS de `web/public/css1619773569/`, els JS/HTML de `web/public/` i els seus miralls de `sif/private/checkout-release/`, `sif/src/Service/PaymentAccessOtpService.php` i `sif/public/pay-web.php`. Els CSS són servits per WEB-DEV i no per la còpia privada PAY. No cal alterar ni reiniciar els workers postpagament ni les bases de dades per aquest canvi.

## 6. Diagnòstics i recuperació segura

| Incidència | Com diagnosticar | Acció segura |
| --- | --- | --- |
| Tres taules creades, però error SQL en desafiaments | `SHOW CREATE` i `information_schema.COLUMNS`; buscar `SMTP_DESTINATION_EMAIL` | No fer CREATE a cegues; preparar ALTER additiu i validar migracions |
| OTP no apareix al navegador | Flag i `SIF_ENV`, paritat WEB/PAY i cache JS | No obrir endpoint de dades fiscals com a workaround |
| Resposta 403 a fiscalitat | Cookie de sessió, token, origin, contacte vigent, exp i revocació | Tornar a verificar per circuit normal; no desactivar guard |
| No arriba codi a QA | Perfil `WEB.params/autentificacioPagament`, SMTP efectiu i `SIF_DEV_SMTP_TEST_RECIPIENT` | Diferenciar resultat incert de reintent; no enviar a persones reals |
| Error 431 / cookies grans | PR #1765, rutes `/ajax/` originals, cookies `pay_access_*` antigues i vistes en pestanyes | Provar neteja/transport sense perdre control de pagaments ni fer doble càrrec |
| Contacte alternatiu canviat, sessió antiga | Historial ACTIVE/REVOKED i challenge/verified_until | Fail-closed, nova verificació; conservar auditoria |
| Cobrament incert en retorn | Consultar estat canònic del SIF i `DS_ORDER` abans de reiniciar el checkout | **No pagar de nou** fins a confirmar l'estat; no tocar fiscalització |

## 7. Rollback i criteri GO

Rollback preferent del nou mòdul: **desactivar només el flag OTP**, conservar totes les taules i l'històric de challenges/contactes per auditoria, i tornar al conjunt coherent de fitxers revisat anteriorment només amb procediment de release. La desactivació reobre el flux antic de checkout: cal valorar el **risc de privacitat** i no presentar-lo com a retorn segur a producció. **Mai** esborrar factures, registres fiscals o cobraments per revertir l'OTP.

Criteri GO DEV: DDL/columnes/grants concordants + secret i SMTP QA + 403 sense grant + dades fiscals només amb grant + flux centre i revocació + fraccions i Redsys sense duplicats + cookies 431 + fitxers reals FTP i proves de la [matriu UC-1764](../04-casos-us/UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md). Un **GO PRE/PROD** requereix un projecte posterior; el codi actual conté explícitament la restricció `SIF_ENV=development`.

**Referències:** [Contracte API](../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [Diccionari](../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [Decisió](../../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md).

## 5 quater. Botó «Sol·licita codi d'accés» sense resposta (16/11/2026)

**Símptoma:** a la confirmació de CURS, el botó no mostra cap missatge ni el formulari del codi. Sense la consola ni Network de DEV no es pot afirmar si l'origen és un JavaScript antic o una excepció del client.

**Canvi acotat:** les dues pantalles CURS associen el clic per delegació al contenidor AJAX i no validen l'import en sol·licitar un codi OTP. L'import es continua comprovant en clicar «Pagar» i al servidor PAY/SIF. Si manca el token, s'explica l'error sense intentar cap acció fiscal. La versió JS incorpora un identificador de cache nou, i les còpies privades PAY i els SHA-256 del manifest es mantenen sincronitzats.

**Verificació al navegador:** el botó ha de mostrar immediatament «Estem preparant el codi d’accés» i iniciar un únic POST a /sollicitarCodiPagament/ sobre PAY-DEV. Si no hi ha petició de xarxa, comprovar que PAY serveix la versió nova del JS i el HTML del fragment; comprovar possibles excepcions de la consola. Si hi ha HTTP 503, utilitzar només la referència opaca X-Prisma-Payment-Access-Trace i l'entrada privada UC1764_OTP_FAILED, sense compartir ni registrar codis, cookies o tokens.

**Proves i desplegament:** el contracte web/tests/uc1764_otp_request_ui_contract_no_db.cjs comprova la vinculació delegada, el no prevalidar l'import i el cache busting. La lectura de fonts no acredita cap execució SMTP/HTTP/MySQL/FTP a DEV ni cap desplegament. No repetir matrícules, obrir fiscalitat sense OTP ni desactivar el control.
