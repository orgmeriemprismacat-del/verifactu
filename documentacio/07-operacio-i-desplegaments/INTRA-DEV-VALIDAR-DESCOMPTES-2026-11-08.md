# INTRANET-DEV · Validar descomptes: entrada de menú i preflight d'activació

**Data:** 08/11/2026. **Entorn:** únicament `https://intranet-dev.prisma.cat/`, DocumentRoot físic `intranet/public/`, BD `intra_dev` + `web_dev` i PAY/SIF `pay-dev.prisma.cat` + `sif_dev`.

**Acord funcional existent:** DEC-UC019-SECRETARIA-DEV-2026-10-16-01 i DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03. Aquesta correcció **no altera** la decisió comercial, fiscal ni els permisos aprovats.

## Què incorpora aquesta PR

- Restaura la URL històrica de la taula `intra_dev.apartats`: `/alumnes/validar-descomptes/`. La home, la barra lateral AJAX, el rewrite Apache i el gateway públic comparteixen exactament la mateixa URL.
- El gateway públic `intranet/public/alumnes-validar-descomptes.php` preserva `IntranetPublicBoundary::enforce`, sessió actual i rol abans de mostrar res. La pàgina canònica és `intranet/app/pages/alumnes-validar-descomptes.php`. No es reactiva `/js/alumnes-validar-descomptes.js` legacy ni es consulta `mostrarMain.php`.
- La pantalla enllaça, **només amb permisos revalidats i el gate DEV corresponent**, la revisió de justificants UC116 i el circuit documental `INSCRIPCIO` UC020b amb projecció de la tarifa. Les tres autoritats són independents: lectura històrica, decisió USOC i decisió documental.
- `IntranetRuntimeEnvironment` accepta un conjunt **tancat** de claus de configuració per als descomptes al fitxer privat `private/config/runtime-secrets.ini`. Cap clau té valor per defecte, cap flag s'activa, cap secret es versiona ni es transmet per HTTP.
- El missatge de denegació UC116 ja no exigeix acceptar una oferta nova, d'acord amb la decisió acordada.

## Comprovació inicial, **només lectura**

1. Verificar que `intranet-dev.prisma.cat` serveix `intranet/public/` com a DocumentRoot, amb HTTPS i PHP 8.4, i que la sessió autenticada `login → home → logout` funciona. Conservar els secrets i el manifest `PRISMA_INTRA_DEV_ACCESS_V2` vigents; **no repinar** els hashes per fer passar un preflight.
2. A `intra_dev`, comprovar que existeix **una sola** fila `apartats` amb `URL='/alumnes/validar-descomptes/'`, que el seu pare és visible i que `ROLS_VISUALITZAR` inclou els rols legítims de Secretaria. No inserir un duplicat ni concedir permís de decisió a través de la visibilitat del menú.
3. Comprovar `intra_dev.usuaris.ROLS` i `intra_dev.rols(ID, ROL)` per a cada persona que ha de validar. `meriem_developer` no rep automàticament permisos funcionals ni documentals pel fet de tenir accés al login de DEV.
4. Al privat d'INTRANET, comprovar que l'INI es llegeix **fora** de `public/` i que les variables preexistents de procés no contradiuen la configuració: les variables de procés tenen prioritat. No divulgar mai els valors secrets en cap rebut.
5. Verificar la connexió amb `web_dev`, `intra_dev`, i el contracte HMAC TLS de PAY/SIF a `pay-dev.prisma.cat`. La verificació ha de ser de les rutes reals de cadascun dels circuits i de les seves taules, no únicament d'un `GET` HTTP 200.

SQL de diagnòstic **SELECT** a la pestanya SQL de `intra_dev` a phpMyAdmin:

```sql
SELECT ID, NOM, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ROLS_EDITAR
FROM intra_dev.apartats
WHERE URL = '/alumnes/validar-descomptes/';

SELECT ID, USUARI, ROLS
FROM intra_dev.usuaris
WHERE USUARI = 'meriem_developer';

SELECT ID, ROL
FROM intra_dev.rols
ORDER BY ID;
```

## Gates independents; tots queden OFF fins a preflight

| Circuit | Intranet DEV | PAY/SIF i autoritat obligatòria |
| --- | --- | --- |
| Afiliació USOC (tipus 4) | `SIF_UC019_SECRETARIA_DEV_ENABLED`, `SIF_USOC_MANAGE_ROLES`, `SIF_INTERNAL_USOC_URL`, HMAC `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET` | API `/api/usoc/manage.php`, actor i rols signats, `VALID_DESC` i COMMITTED amb requestId idempotent |
| Consulta històrica tipus 5–8 | Rols actuals `SECRETARIA`/`GESTIO`/`FACTURACIO` segons `intra_dev.rols` | Lectura de `web_dev.inscripcions`, mai decisió documental |
| Expedient UC116 | `SIF_UC116_SECRETARY_DEV_ENABLED`, `SIF_UC116_SECRETARY_ROLES`, HMAC | Cua, prova READY, grant individual `READ_EVIDENCE` i `DECIDE_DISCOUNT` al SIF |
| Matrícula documental UC020b (5–8) | `SIF_UC020B_SECRETARIA_DEV_ENABLED`, `SIF_UC020B_SECRETARIA_ACTION_ROLES_JSON`; intake i projecció requereixen els seus flags `SIF_UC020B_INTAKE_DEV_ENABLED` i `SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED` | Matrícula original amb IDPAG i operació SIF; justificant privat confirmat, grants revocables per expedient, projecció comercial autoritzada i recuperable |
| Administrar concessions | `SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED`, `SIF_UC116_GRANT_ADMIN_ENABLED`; actor/rol/credencial **administratius separats** | Només responsable autoritzada; permisos individuals, revocables i limitats al cas |

**Ordre d'activació:** primer connexions + esquema i preflight de només lectura; després UI de lectura i rols revalidats; després cua documental i permisos individuals; finalment habilitar POSTs de decisió i projecció en DEV amb matrícula sintètica i comprovació postcommit. No activar massivament els flags, no introduir secrets al repositori i no tocar PRE/PROD.

## Prova focal

Des d'un checkout complet, executar `php -l` dels PHP canviats i:

```bash
php intranet/tests/test-dev-validar-descomptes-entry.php
php intranet/tests/test-dev-explicit-rewrites.php
php intranet/tests/test-dev-student-menu-read.php
```

Aquestes proves són locals i **no** acrediten Apache, MySQL, sessió, HMAC, permisos ni la funcionalitat HTTP real.

Proves HTTP requerides sobre host: accés anònim i rol no autoritzat rebutjats; menú existent per actor autoritzat; `GET /alumnes/validar-descomptes/` amb sessió revalidada; `GET /validar-descomptes-sensibles.php` / `GET /uc116-justificants.php` només si estan expressament habilitades. USOC: llistat, preview, aprovació i denegació amb mateix requestId al reintentar, sense generar càrrec/factura. UC020b: matrícula original amb IDPAG, prova READY, grant individual, descàrrega + hash, aprovació/denegació, projecció DONE i notificació pel circuit propi. Un HTTP 503 no autoritza cap salt de la barrera fiscal/comercial.

## Vincle amb l'incident de descompte per discapacitat

L'exemple WEB-DEV conegut que respon `PENDING_SIF`, `sifOperationStaged=false`, `sifCaseCreated=false`, `evidenceStored=false` i `reviewCaseCreated=false` **no és encara validable a Intranet**: s'ha de resoldre primer el handoff WEB → PAY/SIF i el dipòsit documental de la mateixa matrícula. El desbloqueig de menú no ha de fabricar expedients, marcar `VALID_DESC=1` per SQL, reservar places ni activar pagaments.

**Estat de lliurament:** codi de navegació i configuració privada proposat a PR; tests afegits però execució de checkout complet pendent; host, flags, DDL, HMAC, grants i flux funcional E2E **no verificats**. **Sense FTP, SQL, DDL, fusió a main, notificacions, Redsys, factures ni efectes econòmics.**


## Auditoria addicional del repositori (09/11/2026) · PR #1621

### Inventari físic i correccions de connexió

- Presència de **48/48** dependències nuclears comprovada amb el tree Git: `intranet/public/`, `intranet/app/pages/`, `intranet/public/js/`, `intranet/public/ajax/`, `intranet/app/ajax/`, `intranet/app/` i APIs `sif/public/api/discount-evidence/`, `discount-sensitive/`, `usoc/`. Ara s'hi afegeix el nou `intranet/app/UC020bGrantOwnerAccess.php`, que s'ha de transferir com a dependència privada addicional.
- Corregit `intranet/app/ajax/alumnes/manageSensitiveDiscountEvidence.php` perquè inclogui el client **canònic** `intranet/app/SifInternalDiscountEvidenceClient.php`, en lloc del pont antic d'arrel.
- `UC020bGrantOwnerAccess` centralitza, **sense permisos per defecte**, la sessió revalidada, l'actor administrador i el rol de la pantalla `administrar-descomptes-sensibles.php` i del seu POST `manageSensitiveDiscountGrants.php`. L'entrada principal ofereix l'enllaç administratiu només a qui supera aquest control, independentment de si és Secretaria o té permís de lectura UC116.
- Les tres APIs PAY/SIF `discount-sensitive/intake.php`, `discount-sensitive/projection.php` i `discount-evidence/grants.php` carreguen `config/load-runtime-secrets.php` **abans** de llegir `SIF_ENV` o el flag DEV. La política DEV continua OFF si no hi ha configuració. `sif/config/sif.php` conserva el mateix loader via `require_once`.
- Actualitzats els tests de Secretaria/UC019/UC020b/UC116 que encara llegien fitxers i JS de les ubicacions anteriors a la separació privada/pública. No es restauren els paths legacy ni els seus mutadors.

### Requisits externs que **no** es poden acreditar només amb GitHub

1. INTRANET: `private/config/runtime-secrets.ini` ha de contenir les claus d'aquells circuits realment habilitats; els valors efectius de `intra_dev.rols` i `usuaris.ROLS` han de coincidir amb els mapes de rols aprovats. El compte Developer no dona per defecte `READ_EVIDENCE` ni `DECIDE_DISCOUNT`.
2. PAY/SIF: mateixa parella HMAC i actors autoritzats als dos extrems; `SIF_UC116_PRIVATE_ROOT` fora del webroot; taules `discount_validation`, `discount_evidence_access_grant` i journaling/projector reals, amb concessions individuals vigents.
3. **Bloqueig de projecció comercial:** `sif/config/uc020b-projection.php` exigeix els JSON privats de rols/codis/estats, credencial de connexió *writer* a `web_dev` i un provider real `sif/config/private/uc020b-projection-hooks.php` amb les closures de negoci autoritzades. Aquest provider no és codi públic del repositori i **no s'ha inventat ni instal·lat**. Un 503 és correcte si falta.
4. **Origen WEB:** `web/public/ajax/requestSensitiveDiscountPendingEnrollment.php` pot crear la matrícula `PENDING_SIF` sense stage SIF si el flag `WEB_UC020B_SIF_STAGE_DEV_ENABLED` no està habilitat o el staging falla. `uc020b-submeter-justificant.php` exigeix, addicionalment, pujada UC020b habilitada i la custòdia correcta. No atribuir a INTRANET un expedient que no existeix al PAY.
5. **Docent novell UC111:** la pàgina original també tenia revisió de `recent_titulat` (JASOM). El nou mòdul canònic no n'inclou la UI antiga. L'endpoint `sendMsgValidatProfessorNovell.php` continua amb gates `SIF_NOVICE_SECRETARY_*` propis i no s'ha reactivat ni declarat funcional pel simple desbloqueig de UC019/116/020b.
6. **Proves del hosting:** no s'han executat PHP-FPM/Apache, MySQL8, HMAC HTTP, permisos de fitxer, document READY ni un E2E d'aprovació, denegació, projecció i no cobrament. Sense aquests resultats el **GO operatiu continua pendent**.

### Comprovacions del checkout complet

```bash
php intranet/tests/test-dev-validar-descomptes-entry.php
php sif/tests/run-uc020b-private-runtime-flag-bootstrap.php
php intranet/tests/uc020b-secretaria-page-static.php
php intranet/tests/uc020b-secretaria-evidence-gate-pure.php
php intranet/tests/uc020b-signed-case-intake-pure.php
php intranet/tests/uc020b-projection-transport-pure.php
php intranet/tests/uc116-secretary-access-pure.php
php intranet/tests/uc116-internal-client-pure.php
php intranet/tests/uc116-queue-client-pure.php
node intranet/tests/uc019-secretaria-boundary.test.cjs
node intranet/tests/uc019-secretaria-runtime.test.cjs
node intranet/tests/uc020b-price-projection-ui.test.cjs
node intranet/tests/uc020b-secretaria-resolution-idempotency.test.cjs
```

Abans del test, fer `php -l` dels PHP afectats, i comprovar que els tests executen el **codi canònic**. La preparació de tests no equival a un PASS: guardar la sortida exacta de cada execució i separadament l'evidència HTTP a DEV. No tocar dades ni enviar correus durant l'auditoria read-only.

**Estat actualitzat:** inventari de rutes/fitxers Git verificat i correccions versionades en PR #1621, però **sense test PHP/JS integral ni activació verificada a Comvive**. Main pot avançar paral·lelament; revisar divergències abans de fusionar. PRE/PROD no afectats per l'activació.
