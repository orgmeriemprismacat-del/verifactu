# WEB-DEV PACK · múltiples alumnes i 409 després d'una inscripció confirmada

**Data:** 05/11/2026 · **Estat:** codi preparat en PR, sense desplegament al servidor.
**Observació de la responsable:** el primer PACK va funcionar (IDPAG 2000001, IA 90€ i TSA 70€, 2 rebuts COMMITTED), però noves altes amb dades diferents poden tornar a mostrar un 409 genèric.

## Problema de codi reproduït sense servidor

`web/public/js1619773569/mostrarInscripcioPack.min.js` conservava `requestId` a `sessionStorage` amb la clau `uc015_pack_request_id_<idPack>` després d'un ACK correcte. No diferenciava dues **operacions d'alumnes diferents** del mateix PACK dins la mateixa pestanya: enviava el mateix RID. La validació PHP del replay, correctament, denegava la reutilització amb payload diferent abans de començar un nou IDPAG. Això és independent del control acadèmic per document/curs.

## Correcció acotada

1. La primera operació reserva RID. Si no hi ha ACK vàlid, conserva sempre el mateix RID fins a conciliació, fins i tot si es modifica el formulari: no generar nous intents silenciosos.
2. Després de resposta HTTP 200 amb token v2 vàlid, marca el RID com a **confirmat**. Conserva únicament el RID i la marca en sessionStorage; l'empremta de les dades (pot contenir valors de formulari) roman només en memòria JS, mai es desa en storage ni logs.
3. Si el navegador torna amb el botó Enrere via BFCache i les dades són idèntiques, reutilitza el RID provat per obtenir la mateixa confirmació. Si són diferents, un nou RID només es crea després de l'ACK anterior.
4. En recàrrega completa de la pàgina després d'una operació confirmada (sense empremta en memòria), el primer nou enviament utilitza un RID nou; UC107 protegeix una eventual matrícula duplicada del mateix document. Per recuperar el pagament no cal inscriure's: utilitzar `/pagaments/HASH`.
5. Per a pestanyes *anteriors* a aquesta correcció que tenen RID guardat però no la marca, el PHP només retorna `X-Prisma-Enrollment-Result: PREVIOUS_COMPLETED_REQUEST` quan ha comprovat que el RID antic té un snapshot de PACK complet (ordinal 1..N, mateix IDPAG). El JavaScript **no reenvia automàticament**: informa que les dades noves encara no s'han inscrit i permet un segon clic explícit amb RID diferent.
6. No canviar les regles UC107, els imports, les matrícules històriques, Redsys, SMTP, SIF ni l'IDPAG. Cap DELETE/UPDATE de rebuts.

## Un altre 409 pot ser un problema diferent

El missatge genèric `UC107_PACK_REVIEW_REQUIRED` no es pot atribuir a RID o duplicat sense dades reals. El PHP registra `reason` tècnica per llistat permès i `stage` de la fase (sense document, email, RID, query, tokens ni rutes):
- `ACADEMIC_LOCKS`: claus acadèmiques, coincidència real, locks;
- `START_RECEIPTS`: rebuts UC107, estats previs o estructura;
- `ALLOCATE_IDPAG` / `RECORD_IDPAG`: reserva persistent;
- `PRE_INSERT_SMTP`: creació/envio avisos de recuperació (no equival a lliurament);
- `BEGIN_TRANSACTION` / `PREPARE_INSERT` / `INSERT_COMPONENT` / `COMPLETE_RECEIPT`: persistència;
- `CENTS_CHECK` / `COMMIT` / `ACK_RECEIPTS`: conciliació final.

El log que cal localitzar a WEB-DEV després de desplegar és:
`UC107_PACK_REVIEW_REQUIRED class=... reason=... code=... stage=...`

Si no hi ha accés al log, executar **sense mutacions** `web/database/diagnostics/WEB_DEV_PACK_UC107_RECURRENCE_409_READ_ONLY_20261105.sql`. El recompte dels rebuts PACK recents per STATUS i el cursor LAST_IDPAG ajuda a identificar si ha fallat abans o després de reservar un IDPAG; els agregats no demostren per si sols el motiu exacte.

## QA abans de validar

- Executar `node web/tests/uc015_pack_multi_buyer_request_id_no_db.cjs` i les suites existents `uc015_pack_submit_retry_guard_no_db.cjs`, `uc015_pack_duplicate_alert_no_db.cjs` i `uc015_pack_uc107_409_reason_no_db.cjs` en un entorn amb Node, i `php -l web/public/ajax/enviarInscripcioPack.php`. Les simulacions estàtiques no substitueixen proves HTTP.
- Desplegar en WEB-DEV, juntament amb els assets de la mateixa revisió, `public/js1619773569/mostrarInscripcioPack.min.js`, `public/pagina_inscripcio_pack.php` i `public/ajax/enviarInscripcioPack.php`. Validar a DevTools la versió `safe-retry-20261105-path-multi-buyer-1`.
- **No repetir ara l'alta amb outcome incert.** Primer auditar rebuts/inscripcions reals; després validar un segon estudiant sintètic en una sessió de QA controlada, un sol POST, un RID diferent del primer, rebut de control per component i cap alta doble.
- Les URL PAY continuen `/packs/confirmacio/HASH` i `/pagaments/HASH`, sense `#`; la correcció d'RID no modifica el checkout privat ni la configuració de PAY-DEV.

**No-GO de funcionalitat completa:** fins a identificar els errors UC107 reals restants i verificar PAY/SIF en entorns de proves. Aquesta correcció elimina una causa de 409 reproduïble al codi, però no demostra que sigui l'única causa reportada.
