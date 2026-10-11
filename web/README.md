# WEB/ecommerce — esquema legacy i bootstrap DEV/PRE

Els canvis de codi de la web es fan en aquesta carpeta. `codi-drive/` i `original/`
es conserven com a referències; no són directoris de desenvolupament ni paquets
per desplegar sencers. El SIF viu a `sif/`, i cada intranet a la seva carpeta
(`intranet/`, `intranet-tutor/`, `intranet-alumne/`).

La separació de confirmacions i pagaments cap a PAY es prepara a `web/` i `sif/`.
Consulta el [runbook WWW/PAY](../documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
per a les dependències de la release, configuració, proves i límits de desplegament.
`web/` és una selecció de fitxers modificats i no una instal·lació autònoma completa.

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
abans dels consumidors. Els bundles modificats usen `?ver=pay-3` i el helper `?ver=2`.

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

## Font Awesome 7.3.1 — Kit Free SVG + JavaScript (11/10/2026)

Les 25 pàgines canòniques de WEB/PAY (`pagina_*.php` i els quatre retorns Redsys)
fan servir un únic script diferit `https://kit.fontawesome.com/4243633f4a.js`.
Al panell Font Awesome configurar **7.3.1**, tecnologia **SVG + JavaScript**,
**Free Full Library** i compatibilitat amb noms/estils anteriors activada.
Les opcions By Style/By Icon i CSS-only no són necessàries i poden requerir Pro.
SVG+JS converteix els elements `<i>` i detecta per defecte els fragments AJAX
mitjançant MutationObserver. No afegir Kits o `font-awesome-prisma.min.css` a JS.
Les fletxes del footer mòbil es dibuixen amb CSS natiu en el fragment AJAX;
no es necessita carregar `Font Awesome 5 Free` només pels pseudo-elements.
jQuery 3.5.1 i Bootstrap 4.5.0 es mantenen; no fer upgrades de dependències
durant aquesta migració. El full històric de `codi-drive/` no s'ha modificat.

**Important:** l'script no revela ni garanteix la tecnologia/versió real
configurada al Kit remot. És imprescindible una prova de navegador DEV/PRE,
amb capçal/peu i formularis via AJAX, icones de marques, console errors,
transferència i CSP/tercers. Scripts externs en PAY poden veure tokens de la URL:
revisar explícitament exposició de tokens i autorització abans del desplegament.
No activar PAY ni considerar el checkout apte per producció amb aquest canvi.
Prova estàtica: `node web/tests/fontawesome_svg_kit_contract_test.cjs`.

**Invalidació de caché (Font Awesome):** els bundles `mostrar*` modificats
s'han de servir amb `?ver=pay-3` (en totes les 25 pàgines canòniques).
Els clients encara amb la versió `pay-2` podrien servir JavaScript cachejat
que injecti el full de fonts històric. Publicar les noves pàgines i els
bundles simultàniament, sense barrejar releases ni entorns.
