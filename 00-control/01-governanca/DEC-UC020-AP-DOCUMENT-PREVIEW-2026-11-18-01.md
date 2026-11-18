# DEC-UC020-AP-DOCUMENT-PREVIEW-2026-11-18-01 — Invalidar la consulta d'Alumne PrisMa en editar el document

**Data:** 18/11/2026 · **Origen:** incidència comunicada per la responsable: el formulari indica «Alumne PrisMa» en provar una persona que no ho és. **Estat:** acordada com a correcció de paritat de la interfície; comprovació de dades reals pendent.

## Contrast amb el codi original

- El formulari original segueix `original/web/js1619773569/mostrarInscripcions.min.js` → `original/web/ajax/calcularPreu.php` → `original/web/inc/buscarAlumnePrisMa.php`.
- L'històric original i el canònic `web/app/inc/buscarAlumnePrisMa.php` reconeixen pagament positiu, curs regal o `GENERAT=1`, i exclouen `INSC CURS=D/M`. L'original conservava una branca `FACTURA_RELACIONADA != NULL` que no pot ser certa en SQL; no hi ha una diferència efectiva d'elegibilitat que justifiqui eliminar `GENERAT=1`.
- `web/public/ajax/enviarInscripcio.php` i `web/app/inc/CourseRegistrationPriceGuard.php` revaliden historial i tarifes abans de persistir `TIPUS_DESC=1`. Cap regla d'elegibilitat, tarifa, descompte, pagament o emissió fiscal no es modifica en aquesta correcció.

## Defecte d'estat detectat

El preu anterior queda visible en editar el DNI/NIE o passaport: la cerca només es desencadena a `change/blur`, no a cada `input`; la pantalla conserva `tipusPreuAplicat=1`, el preu antic i el modal fins que acaba la nova consulta. Canviar de tipus de document substitueix el camp i deixa temporalment el mateix resultat. Amb document buit o invàlid, el càlcul es marca invàlid però la UI no es neteja. Un AJAX en curs pot tornar amb un document que ja no figura al formulari fins que es crea una nova versió de la petició.

## Correcció aprovada

1. Quan es comença a editar `#nif` o `#pass`, o es canvia el tipus de document, invalidar la versió del càlcul anterior, esborrar `TIPUS=1` i l'import autoritzat del navegador, i ocultar el modal anterior.
2. Mostrar el preu **base, només orientatiu**, amb el text «descompte pendent de verificar»; si no hi ha preu base, mostrar «pendent de verificació». La confirmació ha de seguir bloquejada perquè `uc020PriceCalculationValid=false`.
3. Continuar verificant el nou document a `change/blur` mitjançant el mateix `calcularPreu.php`, amb preu i dret derivats del servidor. Un document buit o invàlid també ha de netejar l'estat antic.
4. Actualitzar la versió del recurs `mostrarInscripcions.min.js` a `web/public/pagina_inscripcions.php` perquè el navegador no serveixi l'antic JS després del desplegament.
5. No alterar `original/`, `codi-drive/`, els serveis SIF/PAY, la BD ni els crons.

## Proves i límits

**IMPLEMENTAT:** codi en branca `fix/uc020-ap-document-stale-preview-20261118`, PR pendent d'obrir.

**COMPROVACIÓ SINTÈTICA EFECTUADA:** sintaxi del JS complet compilada en motor V8 i execució aïllada de la nova funció amb preu 120 i previ tipus 1: versió incrementada, import anterior `NaN`, tipus 0, càlcul invàlid, preu base renderitzat. La lògica del test versionat `web/tests/uc020_ap_document_stale_preview_no_db.cjs` ha superat **28 assercions** en V8 amb substituts de les APIs de Node i fitxers del commit (sense `node` real). Execució nativa Node sobre checkout encara pendent.

**PENDENT:** execució Node del test versionat sobre un checkout, MySQL 8 real, navegador (DNI A elegible → DNI B no elegible → buit / canvi NIE / passaport), fonts de dades i HTTP WEB-DEV, FTP/Comvive i verificació PRE. **No és prova que el DNI concret comunicat sigui realment no elegible**: si el servidor continua retornant `TIPUS=1` després d'un nou document complet, cal inspeccionar en mode lectura l'històric `inscripcions` del document corresponent i comprovar quin registre satisfà la política original. No registrar documents reals en logs ni a GitHub.

**DESPLEGAMENT:** no efectuat. Cap merge a `main` per la sola creació de la PR.
