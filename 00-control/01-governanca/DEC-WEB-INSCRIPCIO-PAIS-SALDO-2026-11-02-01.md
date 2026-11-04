# DEC-WEB-INSCRIPCIO-PAIS-SALDO-2026-11-02-01 — Distribució de camps i simulació de saldo

**Data:** 2026-11-02  
**Estat:** ACORDADA per sol·licitud de revisió visual de la responsable.  
**Abast:** UI WEB de cursos, afiliats, packs i tallers; només curs ordinari inclou la previsualització de saldo.  
**Lliurament:** implementat en branca; proves HTTP, navegador/viewport i desplegament pendents.

## Problema i criteri

El país emissor del document apareixia sol a una fila, amb una etiqueta llarga sense ancoratge de posició. El mòdul de saldo de demostració mostrava el checkbox i l'etiqueta de l'import desplaçats: les regles generals ` .prisma-container label ` utilitzen posicionament absolut per als inputs flotants i afectaven controls que no són inputs flotants.

* **Escriptori (a partir de md):** la fila comparteix tipus de document (3/12), número (3/12), país emissor (2/12) i telèfon (4/12).
* **Correcció de maquetació 03/11/2026:** la distribució anterior es trencava a WEB-DEV perquè `estructura.min.css` no inclou la classe responsive `.col-md-2`. La classe `prisma-issuer-column` afegeix exactament `2/12` d'amplada al breakpoint `min-width: 768px`, només als formularis d'inscripció; en mòbil manté `col-12`. Les quatre pàgines invaliden la memòria cau de `inscripcio.min.css`. Sense tocar el comportament del saldo ni el JavaScript.
* **Precisió aprovada 03/11/2026:** per DNI/NIF o NIE, país emissor `ES` automàtic i de només lectura; per passaport o document estranger, el país es fa editable i es buida l'`ES` inicial si cal. Els quatre scripts WEB ja mantenen aquest comportament, i s'afegeix la seva regressió a les proves de presentació.
* **Mòbil:** cada camp ocupa l'amplada completa, en ordre accessible. L'etiqueta abreujada «País emissor» té el detall del format al `title`; conserva el `id`, el catàleg de països i l'estat `readonly` d'ES per DNI/NIE.
* **Saldo:** l'antic fieldset decoratiu es substitueix per una secció accessible amb títol, simulació identificada, saldo, checkbox clicable, quantitat visible només quan se selecciona, resum i advertiment. CSS restringit a `#credit_saldo_bloc` restitueix etiquetes en flux normal i alinea imports i caixa.
* Cap canvi de JavaScript, valors, dades fiscals, API, enviament, selecció de descomptes ni càlculs de crèdit. Es conserven IDs dels selectors de `mostrarInscripcions.min.js` i el gate `CourseRegistrationDevActivation::previewFromEnvironment()`.

## Seguretat i abast de la simulació

Els **35 € són ficticis**, sense lectura de saldo real ni càrrec, compensació o factura. La previsualització continua bloquejant la inscripció si el checkbox és actiu. Aquesta decisió **no habilita saldo real, UC-111 ni cap flux SIF/PAY**, i no altera el límit ja acordat per al checkout.

## Traçabilitat

* PHP: `web/app/InscripcioCurs.php`, `InscripcioCursAfiliat.php`, `InscripcioPack.php`, `InscripcioTaller.php`.
* CSS i cache: `web/public/css1619773569/inscripcio.min.css` i quatre `pagina_inscripcio*.php`.
* Contractes estàtics: `web/tests/registration-form-layout-no-db.cjs`; regressió existent `web/tests/course_credit_preview_test.cjs`.
* Pendent validar: 320/375/768/1024/desktop, DNI/NIE i document estranger, estat del checkbox i import, i CSS efectiu a WEB-DEV després de pujar els fitxers corresponents.
