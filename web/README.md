> **UC-106/36 · pont WEB privat (18/10/2026, PR #1141 DRAFT):** els consumidors Moodle/Secretaria comproven també que `PRISMA_COURSE_ACCESS_CODE_ROOT` i cada PHP requerit no resolguin sota el `DocumentRoot` HTTP del seu host; no es modifica cap writer WEB, classe fiscal, checkout, SQL, secret ni flag. El guard és a **branca**, no a main; les comprovacions físiques d'Apache i altres virtual hosts resten pendents. [Dossier i SHAs](../documentacio/04-casos-us/UC-106/36-public-private-documentroot-2026-10-18.md).

# WEB/ecommerce — esquema legacy i bootstrap DEV/PRE

> **UC-106/35 · REVISIÓ POSTMERGE (18/10/2026):** [#1133](https://github.com/orgmeriemprismacat-del/verifactu/pull/1133) està **MERGED** a main: l'accés Moodle↔WEB és **automàtic** amb el username autenticat igual a WEB.inscripcions.USUARI, amb comparació literal i sense cap alta/verificació/revocació manual de Secretaria. El paràgraf històric de vinculació VERIFIED de sota és **SUPERADA PER** [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md); **no aplicar** la seva migració. Els guards PHP del shell i de la recuperació V2 d'[UC106/35](../documentacio/04-casos-us/UC-106/35-postmerge-recorregut-original-i-guards-2026-10-18.md) són només **en branca**, no a main. Hosting, WEB/MySQL, Redsys/SIF, SMTP, E2E i configuració no verificats. **NO-GO**.

> **HISTÒRIC — SUPERADA PER DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02. Text no vigent; el contracte correcte és automàtic. Antiga UC-106 · Vinculació Moodle↔WEB individual i acreditada (17/10/2026):** [contracte i migració preparada](../documentacio/04-casos-us/UC-106/17-contracte-vinculacio-moodle-web-2026-10-17.md). El valor `inscripcions.USUARI` del writer legacy prové dels dígits del document i **no prova** quin compte Moodle és propietari. El lector privat nou `inc/Uc106VerifiedCampusAccess.php` exigeix vinculació VERIFICADA per matrícula/origen/ID estable Moodle/instantànies WEB. **No** calcula cap vinculació amb DNI, username, correu o conversió de Moodle ID; no s'ha creat la taula ni verificat cap compte real. El portal denega l'accés en absència de vinculació; Secretaria manté la via autoritzada. No desplegar només el PHP sense el procés autoritzat de vinculació, DDL, grants i validació d'entorn.



Els canvis de codi de la web es fan en aquesta carpeta. `codi-drive/` i `original/`
es conserven com a referències; no són directoris de desenvolupament ni paquets
per desplegar sencers. El SIF viu a `sif/`, i cada intranet a la seva carpeta
(`intranet/`, `intranet-tutor/`, `intranet-alumne/`).

La separació de confirmacions i pagaments cap a PAY es prepara a `web/` i `sif/`.
Consulta el [runbook WWW/PAY](../documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
per a les dependències de la release, configuració, proves i límits de desplegament.
El [paquet de codi del circuit principal WEB/PAY](../documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md)
incorpora les dependències recuperades selectivament i el nucli SIF. La comprovació
de fitxers i sintaxi és local; configuració, dades i E2E DEV continuen pendents.
Altres mòduls, campus i assets binaris requereixen el seu inventari propi.

## Dominis i origen del helper

Confirmació de la responsable (11/10/2026): **WEB-DEV → PAY-DEV**, sense connectar
la web de desenvolupament amb el PAY de producció.

| Entorn | Pàgines, inscripcions i recursos WEB | Confirmacions i pagaments |
| --- | --- | --- |
| `development` | `https://web-dev.prisma.cat` | `https://pay-dev.prisma.cat` |
| `preproduction` | `https://web-pre.prisma.cat` | `https://pay-pre.prisma.cat` |
| `production` | `https://www.prisma.cat` | `https://pay.prisma.cat` |

`js1619773569/prisma-pay.js` és un fitxer nou propi d'aquesta separació,
introduït en aquesta tasca; no prové d'una biblioteca ni del sistema anterior.
`PrismaPay.url()` construeix URLs de PAY i `PrismaPay.webUrl()` les de la WEB
del mateix entorn. El PHP equivalent és `inc/PrismaPayUrls.php`, que llegeix
`SIF_ENV` també per als correus i els recursos HTML. Els dos s'han d'incloure
abans dels consumidors. Els bundles modificats usen `?ver=pay-2` i el helper `?ver=2`.

S'han actualitzat les peticions dels formularis, recursos, capçalera, peu, enllaços
i retorns presents en aquesta carpeta. Els AJAX transaccionals continuen dins
PAY; els d'inscripció dins WEB. El control d'origen accepta WEB-DEV/WEB-PRE i
rebutja orígens productius en aquests hosts per defecte. No s'inventa una WEB TEST:
demanar una URL pública WEB amb `SIF_ENV=test` falla explícitament.
Els dominis externs (CDN, xarxes socials i campus) mantenen la seva configuració.

Que Git mostri canvis a `codi-drive/` en aquesta tasca és esperat: el commit
`626221bd0` havia incorporat allí la primera versió per error, i el diff actual
la desfà per recuperar `626221bd0^`. No són nous canvis funcionals en aquella
carpeta. La reversió continuarà visible fins que quedi guardada en un commit.

Proves: `node web/tests/pay_domain_frontend_test.cjs` executa els vuit bundles
d'inici amb dobles de DOM/AJAX; `pay_domain_http_test.cjs` renderitza tretze
plantilles reals en DEV/PRE/PROD amb metadades i BD sintètiques.

**Ordre acordat de promoció:** quan `web_pre` estigui validada, copiar **només la seva estructura** a la futura BD `web`, sense dades de prova. Les dades necessàries es migraran després des de `gestio`, separadament i amb reconciliació. [Procediment](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Cap BD nova creada ni import executat.


**Model recomanat per WEB nou (10/10/2026):** [81 taules greenfield en InnoDB i utf8mb4 per a `web_dev`/`web_pre`](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Aquesta és l'opció per al codi nou; els SQL de `web/database/bootstrap/` continuen disponibles com a reproducció estricta legacy (80 taules MyISAM). **No importeu les dues variants a la mateixa BD**. Producció actual `gestio` continua intacta; la responsable ha decidit que la **futura BD productiva serà `web`**, encara no creada. [Runbook de transició i còpia de PRE](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


`gestio` és la base física WEB de producció i es manté **sense canvis**.

Per als entorns buits `web_dev` i `web_pre` hi ha dos SQL de creació fidel de **80 taules legacy** a [`web/database/bootstrap/`](database/bootstrap/). Cada fitxer porta `USE` fix al seu destí, només conté DDL i es pot importar per phpMyAdmin.

**Abans d'importar:** consulta [procediment i preflight](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Sense cap còpia de dades, paràmetres, alumnes ni credencials. No migrar la fiscalitat del SIF replicant les seves taules aquí. Els canvis de bridge dependran de l'auditoria de codi PHP/JS.


## Política de privadesa PAY (candidata, NO-GO fins validar)

Les plantilles transaccionals accessibles pel router PAY no han de carregar GTM, GA4,
Ads, fonts o scripts de CDN de tercers. El codi de la WEB pública conserva el
contracte separat de consentiment. La política i els límits de la reconciliació
#666/#678 es documenten a [PAY privadesa](../00-control/01-governanca/PAY-ANALITICA-I-PRIVACITAT-2026-10-12.md)
i [reconciliació de branques](../00-control/01-governanca/PAY-PRIVACITAT-RECONCILIACIO-666-678-2026-10-12.md).
El transport legacy no demostra expiració i no està autoritzat per desplegar.
