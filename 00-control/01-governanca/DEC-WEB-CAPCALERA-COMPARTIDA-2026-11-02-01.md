# DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01

Data: 2026-11-02
Estat: ACORDADA. La responsable indica que la capçalera ha de ser uniforme per totes les pantalles i autoritza executar-ho amb «fes».
Abast: WEB pública PrisMa. No inclou intranet, autenticació del campus, PAY/SIF ni cap passarel·la de pagament.
Lliurament: implementat en branca, verificació de codi parcial; HTTP, hosting i FTP encara no acreditats.

## Regla

La navegació superior i responsive de totes les pantalles WEB ha de procedir d'una sola font canònica: web/public/ajax/mostrar_header_2.php. Les pantalles informatives no han de servir menús propis com a capçalera final. Els CSS desktop/mòbil, Font Awesome i el peu són compartits; les rutes i gates originals continuen vigents.

La WEB històrica ja utilitza el mateix endpoint amb JavaScript. Els quinze controladors Public*Page.php el renderitzen directament amb PublicPrismaShell (sense request HTTP de capçalera), i carreguen el peu del mateix endpoint existent, amb alternativa legal si el servei falla. El JS compartit delega la navegació mòbil i controls de peu i no recupera els scripts antics vinculats a producció. CDD evita duplicar peticions de capçalera.

pagina.TITOL és opcional i només es mostra com a encapçalament visual quan la pàgina té bàner, segons original/web/Page.php. SEO és independent (head/meta); DEV continua noindex.

## Alternatives

Es rebutgen capçaleres copiades en cada controlador i la recuperació de mostrarPagina.min.js amb dependències legacy de www.prisma.cat. No es permeten GTM ni scripts de producció, ni s'obren els gates de PAY o de formularis.

## Traçabilitat

Implementació: web/app/inc/PublicPrismaShell.php; web/public/js1619773569/public-prisma-shell.js; quinze controladors WEB; public-prisma-cdd-shell.js. Manifest web runtime: sif/config/pay-domain-deployment.json. Proves: web/tests/public_prisma_shell_test.php i public_prisma_shell_contract_test.cjs. Desplegament: documentacio/07-operacio-i-desplegaments/WEB-DEV-CAPCALERA-COMPARTIDA-2026-11-02.md.

## Límits

La capçalera i els seus recursos són uniformes en el codi; cal validar 200 HTTP, responsive, fonts, footer i navegació al servidor. La càrrega del footer depèn de la taula events de web_dev; en fallada manté links legals. No s'ha efectuat FTP, SQL ni activació al hosting. El login històric del header no s'activa automàticament: requereix aprovació de la seva integració.
