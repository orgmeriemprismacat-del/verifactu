# WEB-DEV · UC-087 · validació del país emissor (03/11/2026)

## Error observat
Al formulari de curs, es mostra reiteradament «Indica el país emissor del document (dues lletres)» amb el valor MA, codi ISO de Marroc que el catàleg acadèmic accepta. A main, el país només es revalidava quan canviava el número del passaport, i l'avís del país apareixia sobre el número, cobrint altres camps. Si faltaven les metadades del catàleg HTML, el formulari mostrava igualment un error enganyós sobre l'entrada.

## Correcció acotada
Els quatre formularis CURS, USOC, PACK i TALLER validen el país en input, change i blur, i amaguen l'avís mentre només s'escriu la primera lletra. L'error del país apareix sota el seu propi input i el del número continua separat. Si falten metadades, l'avís explica la incidència i la validació falla tancada. El catàleg PHP, els tipus documentals, la classificació acadèmica, el número, DNI/NIE amb ES readonly, les matrícules i PAY/SIF no canvien.

## Fitxers a pujar conjuntament a WEB-DEV
- htdocs/app/: InscripcioCurs.php, InscripcioCursAfiliat.php, InscripcioPack.php i InscripcioTaller.php.
- htdocs/public/js1619773569/: mostrarInscripcions.min.js, mostrarInscripcionsAfiliats.min.js, mostrarInscripcioPack.min.js i mostrarInscripcioTaller.min.js.
- htdocs/public/css1619773569/: inscripcio.min.css.
- htdocs/public/: pagina_inscripcions.php, pagina_inscripcio_afiliats.php, pagina_inscripcio_pack.php i pagina_inscripcio_taller.php.

Els dos assets han incrementat el paràmetre de versió. No s'han de publicar les carpetes privades del repositori ni tornar a copiar tot el WEB.

## Regressions i pendents
Executar Node: web/tests/uc087_issuer_live_feedback_no_db.cjs, web/tests/uc087_student_document_browser_pure.cjs i web/tests/uc087_document_event_lifecycle.cjs. Executar PHP: web/tests/uc087_student_document_no_db.php si hi ha runtime disponible. Verificar al navegador: passaport complet amb MA/ma, ZZ, país incomplet, passaport curt, canvi cap a DNI/NIE i retorn a passaport, i absència de solapament a mòbil/escriptori. L'edició GitHub i les proves sintètiques no acrediten desplegament FTP, HTTP real, PHP/MySQL o matrícula completa.
