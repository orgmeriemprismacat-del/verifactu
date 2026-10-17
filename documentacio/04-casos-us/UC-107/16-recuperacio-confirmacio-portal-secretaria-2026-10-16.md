# UC-107 · Recuperació V2 des del portal autenticat o secretaria

> **REVALIDACIÓ POSTMERGE 17/10/2026:** **SUPERADA PER #1053** (merge `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`) la comparació històrica `WEB.USUARI = Moodle.username` que es conserva més avall com a procedència. El titular del PORTAL es verifica ara per vinculació `uc106_campus_enrollment_binding` **VERIFIED**, origen i ID Moodle estables, snapshots i `FOR UPDATE` al mateix emissor WEB; [#1055](https://github.com/orgmeriemprismacat-del/verifactu/pull/1055), merge `ddb0ec986ef6454883b0a17df6dc211b146ba8b5`, n'exigeix InnoDB. El shell i el botó #1054 són també integrats, sense prova d'entorn. **NO** es recupera V1 CBC, no hi ha deducció per DNI, correu o username. El complement de secrets HMAC no blancs [UC107/21](21-broker-hmac-secret-no-blanc-2026-10-17.md) està **en branca**, no integrat a aquest tall. Les proves UC107-FIN continuen ajornades.


**Decisió funcional ACORDADA (16/10/2026):** l'alumne pot recuperar una nova
confirmació des del portal Moodle o sol·licitant-la a secretaria.
[DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](../../../00-control/01-governanca/DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md).

**Baseline inicial:** main 23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c.
**PR #1034 INTEGRADA A MAIN**, merge
fe615c8e48d8fb01352ee9b7fc538d5fca6fec58. Arbre HEAD
f39445cc34c8bdfb7d351c49e09202eed1e0809d idèntic a l'arbre
postmerge de main. No es copien original/, codi-drive/ ni es reobren
els escriptors antics, decoder V1, facturació o fiscalitat.
**Codi implementat a main, NO activat.** Proves d'entorn i UC107-FIN ajornades.

## Seguretat: WEB conserva la clau mestra de confirmació

El primer candidat distribuïa UC107_CONFIRMATION_RECOVERY_MASTER_KEY al
portal/intranet. Aquesta opció ha estat **SUPERADA PER** un emissor
privat WEB amb dues credencials HMAC de propòsit limitat, sense
copiar la clau V2 de WEB/PAY a Moodle o Intranet.

Uc107RecoveryPrivateClient.php signa una petició POST amb
Uc107RecoverySignedProtocol.php: mètode i ruta, canal, timestamp
(acceptació de fins a 90 s), nonce aleatori de 128 bits i SHA256
del body JSON. Els secrets de portal i secretaria són diferents,
privats i de 32 bytes mínims:
UC107_RECOVERY_PORTAL_HMAC_SECRET i
UC107_RECOVERY_SECRETARY_HMAC_SECRET.
L'endpoint WEB autentica HMAC en temps constant, rebutja secrets
de canal idèntics, càrrega no canònica i usuaris sense credencial,
i fixa l'origen per SIF_ENV. El client exigeix HTTPS amb
verificació de certificat, timeout, resposta limitada i no redirecció.

L'entrada WEB ajax/uc107ConfirmationRecoveryInternal.php exigeix
POST application/json, HTTPS del vhost real, host esperat exacte
sense confiar en X-Forwarded-*, Content-Length <=1536 i signatura
vàlida abans de llegir la BD. No exposa identificadors, secrets
ni errors interns al navegador. La clau V2 s'obté de
WEB.params amb TIPUS=keyEncriptar vigent i únic, **només des de WEB**.

## Revalidació de matrícula i registre durable

El servei WEB inc/Uc107ConfirmationRecovery.php fa SELECT preparat
sota transacció per ID de matrícula, estat acadèmic 0/1, IDPAG
positiu i no compartit ni amb baixes, i canal CURS/USOC
individual o TALLER. L'alumne requereix USUARI de WEB igual
literalment al username actual de Moodle; secretaria exigeix
rol expressament configurat i verificació d'identitat.
No es condiciona a saldo o pagament pendent: un curs pagat
també té dret a la seva confirmació històrica.

WEB emet només Uc107ConfirmationTokenV2::issue(ID original,
keyEncriptar vigent, scope COURSE/TALLER). URL de PAY amb
fragment /confirmacio/#uc107v2… o /tallers/confirmacio/#uc107v2…
i mai bearer en path/query. El lector PAY V2 existent
torna a verificar AEAD i scope.

La taula WEB uc107_confirmation_reissue_audit, DDL additiva
**preparada però NO executada**, exigeix InnoDB i
REQUEST_HASH UNIQUE (derivat del canal+nonce), registre de canal,
ID original, actor (pseudònim per portal), referència interna,
SHA256 del token i data. No guarda token, DNI, correu ni clau.
El SELECT, emissió i INSERT de l'auditoria participen en una
transacció: error o nonce repetit rebutjat sense retornar bearer.
Un nou nonce pot generar un altre comprovant sense nou
INSERT d'inscripció, IDPAG, SMTP, Redsys o factura.

## Portal real

La pàgina canònica intranet-alumne/meus-cursos.php,
promoguda a main després de l'inici de #1034, incorpora
selectivament js/course-confirmation.js quan el flag està ON.
El script aporta navegació «Recuperar comprovant de matrícula»
encara que el contingut del portal es regeneri per AJAX.
La pàgina pagaments-cursos.php inclou un botó independent del
pagament per matrícula eligible.

L'endpoint ajax/cursos/obtenirUrlConfirmacio.php accepta
només POST same-origin amb idInsc i sesskey de Moodle.
Revalida CampusPaymentSession::open i confirm_sesskey.
Només aleshores el backend Moodle signa un missatge HMAC
PORTAL cap al WEB. WEB no confia en cap DNI/email/USUARI
aportat pel navegador: comprova l'ID de matrícula i
l'usuari literal amb la BD. El navegador verifica el
host PAY del mateix entorn, path admès i fragment V2.

**Límit de dades:** els DDL de WEB defineixen inscripcions.USUARI
com a enter derivat de dígits del document, mentre que Moodle
pot usar username alfanumèric. No es pressuposa correspondència,
no es fa fallback a DNI ni equivalència de collation. Si no
coincideixen, l'alumne ha de contactar amb secretaria fins que
el mapatge real s'acrediti en proves/dades.

## Secretaria

La pantalla intranet/confirmacio-matricula.php s'obre des de
enllac-pagament-curs.php i exigeix LegacyInvoiceReadContext,
SifAuthenticatedActor, rol extra configurat, vhost HTTPS,
POST amb Origin same-origin i IntranetMutationCsrf.
L'operadora comprova la identitat i aporta una referència
d'expedient no personal. Un backend staff diferent signa
HMAC SECRETARIA, WEB revalida el rol de secretaria, torna
a consultar la matrícula original i guarda la traça
de reemissió abans de retornar el V2. Després l'operadora
pot copiar-lo personalment al titular. No hi ha SMTP automàtic.

S'admet secretaria per matrícula sense usuari Moodle,
però no compartir IDPAG/participant de PACK o GRUP amb el
token individual. No s'inventa correspondència civil
ni s'assigna nova matrícula.

## Fitxers, dependències i procedència

**Nous WEB:** inc/Uc107ConfirmationRecovery.php,
inc/Uc107RecoverySignedProtocol.php,
inc/Uc107RecoveryPrivateClient.php,
ajax/uc107ConfirmationRecoveryInternal.php i migració
web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql.

**Canals adaptats:** intranet-alumne/meus-cursos.php,
pagaments-cursos.php, ajax/cursos/obtenirUrlConfirmacio.php,
js/course-confirmation.js; intranet/confirmacio-matricula.php,
enllac-pagament-curs.php, js/uc107-confirmation-secretary.js.

**Manifest:** sif/config/pay-domain-deployment.json afegeix
selectivament WEB endpoint i helpers; mòdul parcial
intranet-alumne/config/uc107-confirmation-recovery.json
separa les credencials HMAC per canal de la clau mestra
WEB.params.keyEncriptar, que mai es comparteix.

**Proves preparades, NO EXECUTADES aquí:**
web/tests/uc107_confirmation_recovery_no_db.php, fixture
mysqli sintètic i intranet-alumne/tests/
uc107_confirmation_navigation_contract_test.cjs.

Històric: les DEC-UC107-CONFIRMATION-V2-2026-10-16-02
i fitxes 12/14/15 continuen vigents per V2/fail-closed;
**SUPERADA PARCIALMENT PER DEC-03** únicament la manca
d'una via funcional triada per al titular.

## Preparació operativa sense activació

Pendent: verificar els vhosts Moodle/INTRANET/WEB/PAY i SIF_ENV,
TLS real (el vhost WEB ha de marcar HTTPS sense confiar en
capçalera client), rols de secretaria, sesskey Moodle, credencials
HMAC de mínim 32 bytes diferents, propietat WEB.USUARI real,
SQL/grants de la nova taula amb REQUEST_HASH UNIQUE, manifest
de release de cada canal i cURL disponible. El flag
UC107_CONFIRMATION_RECOVERY_ENABLED roman OFF.

**NO EXECUTAT:** proves UC107-FIN-01..17, MySQL,
sessions reals, HTTP/cookies/TLS, Chrome/Moodle, SMTP,
Redsys, AEAT, E2E, FTP, DDL aplicada o flags.
El codi integrat no prova funcionament al hosting
ni suposa que tot l'alumnat tingui mapatge Moodle compatible.

**Resultat:** via programada de recuperació des del portal o
secretaria, sense exposar la clau V2 als dos canals.
Abans de GO cal configuració autoritzada i validació d'entorn,
no repetir inscripcions. Les fonts de la PR #1034 ja són a main.
