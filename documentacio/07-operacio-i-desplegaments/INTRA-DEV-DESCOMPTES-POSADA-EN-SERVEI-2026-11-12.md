> **Fotografia històrica de #1673. SUPERADA PARCIALMENT PER [la compleció de #1726](INTRA-DEV-DESCOMPTES-COMPLECIO-2026-11-12.md) i [el procediment operatiu de 13/11](INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md):** ja estan implementats el visor privat novell, els correus originals complets i les dues entregues independents. UC111 ja carrega el runtime abans dels flags, utilitza el perfil `WEB.params.autentificacioSecretaria` i té wrapper Comvive propi. Els pendents de codi descrits al final són de la fotografia inicial; la verificació del hosting continua separada.

> **SUPERAT PARCIALMENT PER [la correcció de pantalla original](INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md):** Validar recupera les dues taules i l’històric es trasllada a Dades/Històric amb una migració de menú pròpia. Les noves cues retornen també cognoms, DNI i correu per reproduir les columnes originals; la descripció inferior de la cua UC111 anterior és històrica. #1673 ja està fusionada; aquesta nota no acredita desplegament.

# Validar descomptes · preparació de la posada en servei DEV

> **Auditoria posterior:** [casos i correus revisats contra main i l’original](INTRA-DEV-DESCOMPTES-AUDITORIA-CASOS-CORREUS-2026-11-12.md).
> La càrrega i els permisos corregits no certifiquen el procés complet.
> Es documenten mancances de correus, casos bloquejats i el consumidor UC111 separat.

**Data:** 12/11/2026 (Europe/Madrid). **PR:** [#1673](https://github.com/orgmeriemprismacat-del/verifactu/pull/1673).
**Decisió:** [DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01.md).

## Resultat i límit del lliurament

Es corregeix la causa de codi que impedia accedir a l'apartat tot i disposar
dels permisos d'`apartats`: filtres paral·lels de noms de rol, exclusions del
menú i contractes de rol diferents entre INTRA i SIF. La pantalla s'integra
al shell DEV, amb icona `fact_check`, consulta separada d'edició i cua de
docents novells. Les respostes distingeixen sessió, permís i servei no disponible.

**12 suites locals, 411 comprovacions PASS; sintaxi de 47 PHP i 8 JS correcta.** S'ha reproduït el missatge antic
a la URL DEV sense sessió autenticada. No s'ha desplegat per FTP ni s'ha
validat l'entrada amb un usuari real. La fusió a GitHub es comprova a la PR;
no equival a actualització de Comvive ni a activació dels circuits.

La paritat completa amb els justificants, missatges i enllaços del monòlit
original encara té pendents concrets, descrits al final. Aquest lliurament
permet preparar consulta i controls administratius sense declarar resolts
aquests pendents.

## Fitxers i ordre de desplegament

Utilitzar un arbre canònic de `main` que inclogui aquesta PR. El paquet de
lliurament és una **actualització sobre una instal·lació existent**, no una
instal·lació autònoma dels portals: conserva les rutes relatives `intranet/`
i `sif/` i inclou un manifest de bytes. No s'han copiat `original/` ni
`codi-drive/`, ni credencials.

1. Fer còpia dels fitxers que es substitueixen. Conservar els fitxers privats
   de configuració, custòdia i logs existents. Posar els circuits de decisió
   d'aquest apartat en pausa mentre es canvien les dues parts.
2. Instal·lar primer les classes, configuracions PHP i APIs SIF del manifest
   al desplegament PAY-DEV; després els PHP i recursos INTRA corresponents.
   **No desplegar només el PHP de la pantalla:** els dos extrems han de
   compartir la nova comprovació d'`apartats`.
3. Mantenir el DocumentRoot d'INTRA a `intranet/public/`. A PAY, conservar
   la topologia ja instal·lada: els `config/`, `src/`, `scripts/`, `vendor/`
   i `private/` queden privats; només les entrades `sif/public/` són públiques.
   Els cron nous van a `scripts/`, mai al DocumentRoot.
4. Comprovar la configuració privada indicada a continuació, tornar a entrar
   a la intranet i fer les comprovacions funcionals del circuit que s'activi.
   Fer una recàrrega completa perquè el navegador obtingui els JS nous.

No cal una migració DDL per a la correcció d'accés. La SQL del 12/11 és
exclusivament de diagnòstic. El canvi opcional de la icona a BD del 10/11
continua comentat; la interfície ja normalitza la icona en temps d'execució.

## Permisos i consulta immediata

La taula `intra_dev.apartats` ha de contenir **una única fila** per a
`/alumnes/validar-descomptes/`, amb majúscules/minúscules exactes. El rol vigent
de l'usuari ha d'estar a `ROLS_VISUALITZAR`; per resoldre, també a
`ROLS_EDITAR`. Els valors numèrics han de correspondre als rols reals del
projecte. Revisar-los amb **Gestionar accessos**, sense inventar IDs ni afegir
una excepció de SUPERADMIN al codi.

Diagnòstic de només lectura:
[`2026_11_12_inspect_validar_descomptes_dev.sql`](../../intranet/database/migrations/2026_11_12_inspect_validar_descomptes_dev.sql).

L'entrada i la cua de novells no depenen d'un flag d'edició USOC. Per consultar
calen les connexions lectores existents a `intra_dev` i `web_dev`, i una sessió
DEV vigent. La cua novella retorna un màxim de 50 files per pàgina i no exposa
DNI, correu ni rutes de document. Els registres contradictoris queden visibles
per revisar, sense decisió disponible.

Els noms `SIF_USOC_MANAGE_ROLES`, `SIF_UC116_SECRETARY_ROLES` i els mapes
UC020b antics **no són la política del personal d'aquest apartat**. SIF
verifica una afirmació HMAC d'INTRA i rellegeix l'usuari/ACL actuals; la falta
de connexió o una revocació no es converteixen en autorització.

## Configuració d'INTRA

Integrar selectivament
[`intranet/config/discounts.runtime.example.ini`](../../intranet/config/discounts.runtime.example.ini)
al fitxer privat existent `intranet/private/config/runtime-secrets.ini`, o al
camí definit a `INTRA_RUNTIME_SECRETS_FILE`. El carregador rebutja claus
duplicades: editar les línies existents. No posar claus del runtime PAY en
aquest fitxer ni substituir-lo completament amb l'exemple.

Les URL canòniques de DEV són:

| Circuit | URL interna |
|---|---|
| USOC | `https://pay-dev.prisma.cat/api/usoc/manage.php` |
| Cua de justificants | `https://pay-dev.prisma.cat/api/discount-evidence/queue.php` |
| Lectura i resolució de justificants | `https://pay-dev.prisma.cat/api/discount-evidence/manage.php` |
| Crear expedient documental | `https://pay-dev.prisma.cat/api/discount-sensitive/intake.php` |
| Projectar tarifa documental | `https://pay-dev.prisma.cat/api/discount-sensitive/projection.php` |
| Decisió de docent novell | `https://pay-dev.prisma.cat/api/novice-promotion/manage.php` |

Reutilitzar `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET` privats i
coherents amb el receptor SIF. No generar una parella nova només en un extrem.

| Funció | Claus d'activació a INTRA | Dependència operativa |
|---|---|---|
| USOC | `SIF_UC019_SECRETARIA_DEV_ENABLED=1` | Endpoint USOC i writer/journal configurats a PAY |
| Cua i resolució de justificants | `SIF_UC116_SECRETARY_DEV_ENABLED=1` | Custòdia privada i concessió per expedient |
| Expedient documental | `SIF_UC020B_SECRETARIA_DEV_ENABLED=1`, `SIF_UC020B_INTAKE_DEV_ENABLED=1` | Polítiques d'intake i catàleg a PAY |
| Projecció de tarifa | `SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED=1` | Proveïdor privat de projecció, writer i concessions per acció a PAY |
| Resolució de novells | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1`, `SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1` | Writer WEB explícit i journal/outbox UC111 a PAY |

La plantilla no activa els flags. Preparar cada circuit amb les seves
dependències i posar a 1 només els que s'hagin comprovat en DEV.

El writer UC111 necessita `SIF_NOVICE_WEB_WRITE_DSN`,
`SIF_NOVICE_WEB_WRITE_USER` i `SIF_NOVICE_WEB_WRITE_PASSWORD` explícits. La DSN
ha de resoldre `web_dev`; `inscripcions` i `recent_titulat` han de ser InnoDB.
No hi ha fallback a l'usuari lector. Les dades privades no es retornen als
errors ni al navegador.

## Configuració de PAY/SIF

Conservar les connexions SIF i WEB, HMAC i claus existents. La verificació
independent necessita `SIF_LEGACY_INTRANET_DB_DSN`,
`SIF_LEGACY_INTRANET_DB_USER` i `SIF_LEGACY_INTRANET_DB_PASSWORD` al runtime
PAY, amb lectura d'`intra_dev.usuaris` i `intra_dev.apartats`. El servei
verifica `SELECT DATABASE()`; una connexió a una altra base es rebutja.

USOC continua necessitant el seu writer `SIF_UC019_WEB_WRITE_*`, el journal
de decisions i `SIF_UC019_SECRETARIA_DEV_ENABLED=1`. El link segur existent
depèn de `SIF_PAY_WEB_ROOT` i `SIF_UC019_PAYMENT_HANDOFF_SECRET` coherents amb
el consumidor PAY. És una operació posterior a una decisió confirmada i
no constitueix un cobrament.

UC116 conserva la custòdia `SIF_UC116_PRIVATE_ROOT`, la validació de hash i
les concessions individuals vigents. UC020b conserva els catàlegs,
`SIF_UC020B_INTAKE_*`, `SIF_UC020B_PROJECTION_DEV_ENABLED`,
`SIF_UC020B_PROJECTION_WEB_WRITE_*`, els codis de concessió per acció, estats
admesos i `config/private/uc020b-projection-hooks.php`. Aquesta correcció no
inventa les polítiques comercials que faltin en una instal·lació.

UC111 requereix també `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` a PAY,
taules/journal de promoció i la configuració privada de la notificació.
Si una petició queda incerta després del commit WEB, la UI conserva actor,
inscripció, resolució i requestId per recuperar-la. No crear una decisió
oposada ni esborrar el reintent per forçar una resposta.

## Avisos i cron de DEV

Els dos workers USOC/documental de la taula següent carreguen el runtime privat abans de comprovar els flags i
recuperen l'SMTP de la mateixa font que l'original de Secretaria:
`web_dev.params`, `TIPUS='autentificacioSecretaria'`, una única fila vigent
amb format `email|password|display-name`. Aquest perfil és independent del
perfil de pagaments. Les credencials no es copien al repositori.

Calen PHPMailer desplegat a `sif/vendor/phpmailer/src`, les connexions SIF/WEB,
un `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid i coherent amb WEB si comparteix runtime.
Si `WEB_DEV_SMTP_MODE` existeix, ha de ser `redirect`, amb el mateix destinatari.
Tots els enviaments d'aquests workers en DEV es redirigeixen a la bústia QA.

| Cron privat sense arguments | Flags | Registre privat |
|---|---|---|
| `scripts/comvive-usoc-secretary-notifications.php` | `SIF_UC019_SECRETARIA_DEV_ENABLED=1` i `SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED=1` | `private/logs/usoc-secretary-mail-last.json` |
| `scripts/comvive-discount-evidence-notices.php` | `SIF_UC116_SMTP_DEV_ENABLED=1` | `private/logs/discount-evidence-mail-last.json` |

Cada execució tracta com a màxim un avís pendent. `IDLE` no vol dir correu
enviat; `PENDING` confirma cua, i `SENDING` incert requereix conciliació.
La prova local no ha executat cap cron a Comvive ni cap SMTP real.

**Correcció de vigència (13/11):** la descripció anterior d’UC111 com a consumidor
que llegia el flag abans del runtime i usava SMTP d’entorn ha quedat **SUPERADA
PER #1726**. `process-uc111-secretary-outbox.php` carrega primer el runtime,
utilitza `DiscountSecretaryLegacySmtpProfile` i disposa de
`comvive-novice-secretary-notifications.php`, amb
`SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` i `SIF_UC111_SECRETARY_SMTP_ENABLED=1`.
El resultat és `private/logs/novice-secretary-mail-last.json`. Consultar el
[procediment vigent](INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md) abans de configurar els tres crons.

## Comprovació després de pujar el paquet

Amb un usuari autoritzat, entrar a
`https://intranet-dev.prisma.cat/alumnes/validar-descomptes/` i comprovar el
menú, l'històric i la cua novella. Amb només lectura, les decisions han
d'estar ocultes o desactivades i el servidor ha de rebutjar un POST d'edició.
Amb el circuit de decisió configurat, usar un cas DEV controlat: verificar
estat WEB/SIF, un sol registre de decisió, recuperació amb el mateix requestId
i resultat de l'outbox. Confirmar l'enviament QA separadament.

Per una incidència d'entrada, consultar el codi segur
`INTRA_DISCOUNTS_ENTRY_FAILED` o `INTRA_DISCOUNTS_SHELL_FAILED` al registre
PHP. Un 401 requereix iniciar sessió; un 403 requereix revisar la fila i els
rols d'`apartats`; un 503 apunta a configuració/dependències, no a un rol nou.

## Evidència local reproduïble

[Resultats de les 12 suites](../05-proves-i-evidencies/INTRA-DESCOMPTES/2026-11-12-discounts-local.json),
PHP 8.4.27 i Node 24.22.1. Les proves executen els guards i scripts reals amb
adaptadors IO, PDO sintètic, SQLite o DOM/fetch sintètics. No s'han connectat
a BD, HMAC remot, SMTP ni comptes reals.

| Suite | Comprovacions PASS |
|---|---:|
| `intranet/tests/test-discounts-apartats-runtime.php` | 86 |
| `intranet/tests/discounts-ui-permissions.test.cjs` | 42 |
| `intranet/tests/test-dev-validar-descomptes-entry.php` | 65 |
| `intranet/tests/uc019-secretaria-boundary.test.cjs` | 19 |
| `intranet/tests/uc019-secretaria-runtime.test.cjs` | 21 |
| `intranet/tests/uc111-secretary-offline-orchestration-test.php` | 23 |
| `intranet/tests/uc111-secretary-cutover-gated-http-test.php` | 17 |
| `intranet/tests/uc111-secretary-queue-read-test.php` | 33 |
| `intranet/tests/uc111-secretary-queue-dom.test.cjs` | 20 |
| `sif/tests/discount-section-intranet-acl-test.php` | 47 |
| `sif/tests/run-discount-secretaria-smtp-profile-no-db.php` | 18 |
| `sif/tests/run-discount-notice-cron-offline.php` | 20 |

Executar els `.php` amb `php <fitxer>` i els `.cjs` amb `node <fitxer>`.
La suite DOM novella requereix `jsdom` accessible a Node (dependència de
desenvolupament; no pujar `node_modules` al hosting). La suite UI utilitza
Python 3 per inspeccionar HTML. S'inclou una prova equivalent de navegador
amb Playwright, però **no ha passat ni s'ha pogut executar**: Chromium falla
abans de començar perquè l'entorn rebutja el socket amb `EPERM`.
No hi ha afirmació de validació visual, MySQL real o E2E de hosting.

## Pendents de la fotografia inicial de #1673 (històric)

Els punts 1–3 següents **no descriuen el codi actual**: han estat superats per
la compleció de #1726 enllaçada a la capçalera. Es conserven per traçabilitat
de la revisió. El punt 4 continua exigint evidència operativa del hosting.

1. **Visor privat de titulacions novelles:** la cua i la resolució estan
   preparades, però no s'ha implementat una descàrrega UC111 per Secretaria
   amb concessió/revocació per expedient. La càrrega privada Campus és un
   circuit diferent. Els documents antics de `resguards/` no tenen una
   vinculació privada verificada; no es reconstrueixen URL amb DNI.
2. **Correu original complet i còpia de Secretaria:** USOC i UC116/UC020b
   mantenen els seus cossos simplificats i un outbox ALUMNE. La correcció
   d'SMTP/cron no afegeix el cos original ni una còpia idempotent separada.
3. **UC020b:** completar la projecció no encola l'avís automàticament. Cal
   l'acció existent `reconcile-notification` amb la seva concessió de cas.
   El correu segueix sense enllaç de pagament (`NOT_PROVIDED`). No s'ha
   reutilitzat el token USOC ni el checkout breu per alterar aquest contracte.
4. **Entorn real:** FTP, sessió real, claus, estat de taules, custòdia,
   concessions de cas, SMTP QA i recorregut PAY s'han de verificar al hosting.

Per aquests motius, la consulta i les correccions d'autorització tenen
evidència local; no es certifica la paritat funcional global del monòlit ni
l'activació de PRE/PROD.
