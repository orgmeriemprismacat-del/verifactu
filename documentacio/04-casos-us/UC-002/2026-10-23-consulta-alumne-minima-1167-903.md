# UC-002 · Consolidador mínim de Consulta alumne (#1167 + #903)

**23/10/2026 · Base:** `main@c93dc4a40ee109f51be5fca9a50ab543662e6cc3`. **Estat:** candidata independent, NO-GO d'entorn i de cobrament. Decisió `DEC-UC002-CONSULTA-ALUMNE-MINIMA-2026-10-23-01` al registre canònic.

## Abast selectiu i propietat

- **Cerca d'alumnes intacta.** `intranet/alumnes-mostrar-alumne.php` continua referenciant el mateix `/js/alumnes-mostrar-alumne.js`; ni el cercador ni altres apartats canvien. Aquest JS, però, encara és absent a `main`: #1130 en conté la promoció com a candidata DRAFT, amb dependències legacy no resoltes; aquesta PR **no restaura** el monòlit ni `Intranet.php`.
- **#1167, bytes d'origen exactes:** `uc002-legacy-modal-guard.js` i el test associat. Un listener de captura talla els controls econòmics i submit amb Enter/requestSubmit abans del codi llegat. Els antics dos endpoints `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` ja són HTTP 410 a main i **no s'han modificat**.
- **#903, consumidor adaptat:** `uc002-legacy-modal-consumer.js` conserva validadors estrictes de resposta SIF, POST només lectura, CSRF i cap ruta de cobrament. El canvi limitat és muntar el panell **dins la modal ja carregada** a `shown.bs.modal`, amb ID llegit de `#id-insc`, sense crear cercador de nom/cognoms alternatiu. Ofereix `Consultar SIF` i enllaç separat `/alumnes/pagaments/`. No llegeix imports antics del DOM.
- **#903, gate backend intacte:** `Uc002LegacyModalPageTag.php` és opt-in (`SIF_UC002_LEGACY_MODAL_READ_ENABLED` OFF per defecte); `uc002ModalConsulta.php` manté 503 predispatch. El workspace `/alumnes/pagaments/` també manté 503. **No afirmar consultes reals o pagaments possibles** encara.
- No inclou cap classe de persistència, `efectuarPagament.php`, outbox, SIF writer, WEB writer, factura, correu, SQL/DDL ni `original/` / `codi-drive/`.

## Comportament esperat i proves

1. La cerca preexistent roman sense modificacions i el modal s'emplena amb el seu flux quan #1130 estigui integrat de forma segura.
2. `editar`/`save`/`send`, recordatori i submits econòmics: cancel·lació abans d'Ajax; servidor 410 com a segona barrera.
3. Un modal amb `#id-insc` vàlid podrà prémer `Consultar SIF` via POST + CSRF (en aquest tall rep **503 intencional**), o seguir l'enllaç al workspace (destí ara **503**).
4. Una resposta SIF incompleta, duplicada, mutable o d'una altra matrícula es rebutja; cap reintent automàtic, escriptura, reserva de cobrament o notificació.

**Evidència a executar a la branca:** `node --check` dels dos JS; `node intranet/tests/uc002-legacy-modal-guard.test.cjs`; `node intranet/tests/uc002-legacy-modal-ui.test.cjs`; `php -l` dels PHP nous i pàgina. **Pendent:** navegador real amb cerca/modal #1130, sessió+permisos+CSRF+HMAC, tests MySQL8, GET HTTP 410, POST HTTP 503, navegació i comprovar zero writes en WEB/SIF. No activar flags, no integrar #903/#1130 sencers, no fer merge o desplegament com a resultat d'aquest dossier.
