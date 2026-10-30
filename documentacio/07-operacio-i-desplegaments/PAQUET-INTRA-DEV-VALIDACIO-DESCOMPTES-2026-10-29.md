# Paquet INTRA-DEV — validació mínima de descomptes

**29/10/2026. Decisió:** DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01. **Estat:** preparador candidat, sense desplegament ni activació.

La prova de compra amb descompte que exigeix validació administrativa requereix tres releases independents WEB, SIF i INTRA. La primera Intranet no ha de tenir acabades factures manuals, baixes i canvis de curs, però sí el circuit UC019, UC116 i UC020b. Es reutilitza el codi de main integrat per #1076, #1117 i #1317.

El manifest intranet/config/dev-discount-validation-release.json descriu **35 fonts**, repartides entre USOC de Secretaria (5), revisió documental 5–8 i històrics UC116 (13), preu comercial posterior a validació UC020b (9) i autenticació/connexions comunes (8). No inclou dades, SQL, secrets ni codi d'Intranet que encara s'està desenvolupant. Les 8 dependències WEB/SIF es validen per SHA però no es copien a Intranet.

Al checkout complet i net, amb Git, PHP CLI, Node i Python 3, executar:

    python intranet/scripts/build-discount-validation-dev.py --expect-source-commit=SHA40 --output=RUTA_ABSOLUTA_NOVA

El preparador compara bytes de les fonts amb els blobs Git HEAD, valida cada PHP amb php -l i cada JS amb node --check, construeix un ZIP determinista, comprova cada membre, calcula SHA-256 i publica atòmicament la carpeta amb intra-dev-discounts.zip, sidecar, bundle i evidència. No fa connexions de xarxa ni executa el PHP de l'aplicació.

**Aquest lliurable és un overlay, no una Intranet autònoma.** Exigeix sessió existent i revalidada; intra_dev per a rols/usuari, web_dev per a matrícula i preu, sif_dev per al cas fiscal; concessions per expedient, URLs i HMAC privats, i serveis WEB/PAY de versió compatible. Sense confirmació física del host/DocumentRoot de l'Intranet, no es defineix cap destinació FTP definitiva.

**NO-GO:** falta executar la construcció sobre el checkout real, comprovar les dependències a la Intranet existent, conciliació de migracions propietàries i E2E d'USOC aprovat/denegat, documents 5–8 i projecció de preus/reintents. No confondre tancament de codi amb desplegament. Flags UC019/UC116/UC020b continuen OFF fins a una activació DEV autoritzada. No FTP, DDL, SMTP, Redsys, factures o AEAT en aquesta tasca.

**Altres fronts:** #1409 és propietària de l'empaquetat WEB/PAY (encara conjunt i DRAFT), #1410 de migracions no fiscals i UC011 de l'històric. La separació final de WEB i SIF en dos ZIP és una tasca pendent del seu front i no queda acreditada per aquest overlay.

## Afegit: pla FTPS real per cada fitxer i comprovador independent

La PR prepara ara un ZIP transferible com a **mòdul dins d'una Intranet amb autenticació existent**. Dins `intra-dev-discounts.zip`, els 35 fitxers de codi estan sota `intra-dev/htdocs/`. S'ha d'obrir el ZIP i copiar **el contingut** d'aquest subdirectori al DocumentRoot **confirmat** de la Intranet destinada a DEV; no copiar `intra-dev/` com una nova subcarpeta ni sobreescriure la instal·lació sencera. El pla `transfer-plan.json` enumera exactament nom, mida i SHA-256, i diferencia els documents de suport (no transferibles). Abans de copiar, còpia de seguretat dels fitxers gestionats preexistents; no esborrar directoris ni secrets remots.

El pas de validació local és:
```bash
python intranet/scripts/build-discount-validation-dev.py --output=/ruta/nova/intra-discounts --expect-source-commit=<sha-exacte>
python intranet/scripts/verify-discount-validation-dev.py /ruta/nova/intra-discounts/intra-dev-discounts.zip --expect-source-commit=<mateix-sha>
```
El generador invoca automàticament el verificador independent, de manera que un fitxer corrupte, inesperat o amb pla de transferència alterat bloqueja la publicació del directori. Un checksum no és signatura criptogràfica de procedència; mantenir SHA Git i la traça de revisió.

**No es pot desplegar en un servidor d'Intranet buit:** no s'ha versionat un shell complet de login a `intranet/`; el mòdul fa servir `inc/comprovarSessio.php`, sessió autenticada i autorització vigent. Les URLs directes que s'han de provar un cop copiat el codi són `/alumnes-validar-descomptes.php`, `/uc116-justificants.php` i `/validar-descomptes-sensibles.php`, sempre sota el host autenticat del canal DEV, sense exposar credencials ni permetre ús anònim.

### Configuració necessària, però no inclosa en el ZIP
- Intranet: `SIF_ENV=development`; connexions de lectura `SIF_LEGACY_INTRANET_DB_*` a `intra_dev`, `SIF_LEGACY_DB_*` a `web_dev`; sessió i rol revalidats.
- SIF: `sif_dev`, APIs de validació documental i USOC, grants per expedient i proteccions contra pagament prematur.
- HMAC: `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET` exclusius de l'entorn, `SIF_INTERNAL_USOC_URL`, `SIF_UC116_INTERNAL_URL`, `SIF_UC020B_INTAKE_URL`, `SIF_UC020B_PROJECTION_URL`. No copiar secrets des de PROD.
- Flags DEV: `SIF_UC019_SECRETARIA_DEV_ENABLED`, `SIF_UC116_SECRETARY_DEV_ENABLED`, `SIF_UC020B_SECRETARIA_DEV_ENABLED`, `SIF_UC020B_INTAKE_DEV_ENABLED` i `SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED` continuen **OFF per defecte**. Configurar només quan el circuit HMAC, roles i grants s'hagi validat per provar amb dades sintètiques.

Les proves al servidor han de contemplar l'estat preactivació (503 esperat), autorització de Secretaria, consulta històrica 5–8, aprovació/denegació documental, USOC i actualització del preu abans de poder pagar. L'estat 'readyToActivate=false' es manté a tota la distribució; construir ZIP no autoritza canviar flags.

**Punt encara bloquejant:** no hi ha DocumentRoot físic confirmat de l'host Intranet DEV, ni ZIP real construït de la PR. L'entorn `intranet-pre.prisma.cat` conegut és una altra configuració i no es pot tractar automàticament com a host `intra_dev`.

### Proves de regressió de l'arxiu

`sif` i `web` tenen proves pròpies; per al ZIP d'Intranet s'afegeix `intranet/tests/verify-discount-validation-zip-no-db.py`: 8 escenaris sintètics sense connexions (ZIP vàlid, canvi de destí FTPS, flags activats, font modificada, `.env` injectat, PHP extra, informe PHP fals i checksum manipulat). Aquestes proves **s'han de executar** sobre un checkout complet; no substitueixen la comprovació real del hosting.

```bash
python intranet/tests/verify-discount-validation-zip-no-db.py
```

### Ajust visual de Secretaria a la regla vigent

Es corregeix únicament el text informatiu de `intranet/uc116-justificants.php` que encara exigia acceptació de nova oferta després de denegar un descompte. **SUPERAT PER** `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03` integrat a main: es recalcula i aplica la tarifa autoritativa, es manté la matrícula i no es genera cobrament automàtic. Prova estàtica `node intranet/tests/uc116-secretaria-denied-copy-no-db.cjs` preparada. No es canvien endpoints, autorització, import, flags o regles de negoci.

### Ordre real de prova amb desplegament controlat a DEV

**No és necessari acabar E2E abans de pujar el codi**, perquè les proves d'HTTP/SIF requereixen codi al hosting. L'ordre correcte és:
1. Compilar i verificar els tres paquets d'una versió compatible; revisar el DocumentRoot Intranet, login existent, còpia de seguretat i esquema de DEV; mantenir secrets fora del ZIP.
2. **Transferir només els 35 fitxers del mòdul al host Intranet DEV** per FTPS, amb flags operatius inicialment OFF. Fer la comparació posttransferència d'inventari/SHA i verificar que no s'ha alterat el login.
3. Comprovar rutes i controls d'accés (401/403/503 esperats abans de configurar gates) i connexió a PAY-DEV, sense modificar dades reals.
4. Preparar permisos, claus HMAC i grants per expedient a DEV i, amb autorització d'activació de proves i dades sintètiques, activar selectivament UC019/UC116/UC020b; executar consulta, aprovació/denegació i projecció de preu. Redsys i generació de factures continuen protegits pel seu gate independent.
5. Quan el circuit funcioni, enregistrar HTTP, idempotència, canvis d'estat i evidència, i deixar registrada la decisió de continuació. No extrapolar cap permís a PRE/PROD.

Així es distingeix **codi apte per transferència controlada a DEV** d'**activació funcional** i de **verificació E2E**. En aquesta PR no s'ha fet cap transferència.


## Addenda 30/10 — el host de DEV i PRE és compartit (PR #1430 a main)

**SUPERADA** la nota anterior que deia que faltava confirmar el host d'Intranet DEV: l'URL pública correcta és `https://intranet-pre.prisma.cat/intranet-dev/`; PRE utilitza `https://intranet-pre.prisma.cat/intranet-pre/`. El **directori físic FTP continua pendent**, igual que la comprovació de cookies/sessions independents.

La candidata #1426 corregeix dues URL UC116 que sortien de la carpeta d'instal·lació (`/js/uc116-secretaria.js` i `/ajax/alumnes/uc116ResumDescompte.php`). Constructor, pla de transferència i verificador ja exigeixen el host/path canònic i rebutgen el prefix PRE dins el paquet DEV. [Evidència i límits](../05-proves-i-evidencies/INTRA-DEV-SHARED-HOST-OVERLAY-2026-10-30.md).

El ZIP conté **l'overlay de 35 fitxers**; només els membres sota `intra-dev/htdocs/` són candidats de còpia, i **s'han d'instal·lar dins l'arrel física que serveix `/intranet-dev/`**, no a l'arrel del domini `intranet-pre.prisma.cat` ni a la carpeta `/intranet-pre/`. Cal preservar el login existent i els secrets. No s'ha construït el ZIP real ni s'ha fet FTP.


## Nota vigent 30/10 — dominis separats, tots amb URL a l'arrel

La responsable ha confirmat que **ja ha separat els dominis**, i la decisió [DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02](../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md) **SUPERADA** la topologia de prefixos del host compartit. A partir d'ara:
- DEV: `https://intranet-dev.prisma.cat/` i BD `intra_dev`.
- PRE: `https://intranet-pre.prisma.cat/` i BD `intra_pre`.
- PROD: `https://intranet.prisma.cat/` i BD `intranet_prisma`.

El prefix de ZIP `intra-dev/htdocs/` continua sent una convenció **local de transferència**, NO una URL pública. El manifest de 35 fitxers, el constructor i el verificador independent exigeixen un origen DEV separat del PRE, camí d'aplicació `/`, base de dades `intra_dev`, i mantenen `documentRoot=null`, `physicalHostConfirmed=false`, `cookieIsolationVerified=false`. L'overlay no crea un login nou ni pressuposa que existeixi `intranet/public/` al repositori; cal preservar i auditar l'aplicació real del hosting. Aquesta nota **substitueix els passos anteriors** que apuntaven a `intranet-pre.prisma.cat/intranet-dev/` o a una subcarpeta de PRE. [Auditoria actualitzada](../05-proves-i-evidencies/INTRA-DEV-SEPARATE-ROOT-DOMAINS-2026-10-30.md). Sense FTP, SQL ni activació.
