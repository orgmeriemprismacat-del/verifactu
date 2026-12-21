# CUR-010 · Conciliació UI i consulta (15/12/2026)

Candidata d'integració sense modificar main ni les branques de #2189 i #2191. Pares exactes: #2189 ce2337c82eab295ecc40f9dfdff554cbfc95d1a6, #2191 396a9b40a946147e8304e2128178a7b4b840fe54. Decisió transversal DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 (#2196, pendent main).

- Es conserva el shell compartit i el carregador mostrarMain.php de #2189; es promocionen els cinc fitxers nous de #2191 sense reescriure'ls.
- Conciliació manual limitada a mostrarCursos_PreviIniciCursos() dins d'Intranet.php i la fila CUR-010 de l'inventari: mètode de presentació i lector únic coexisteixen. Lector, selectors, recomptes, guarda REGAL i endpoint GET pertanyen a #2191.
- Proves preparades: intranet/tests/test-course-status-ui-no-db.php, test-course-status-no-db.php i test-course-status-integrated-contract-no-db.php. Revisió estàtica de signatures/contractes; execució PHP 8.5, MySQL, ACL, navegador i HTTP pendents. No executar Actions.
- No s'inclouen els executors de #2188/#2193/#2195 ni comunicacions #2194. Botó de desar deshabilitat; cap mutació GET, SMTP, DDL, flag, AEAT o desplegament. La branca és només per revisió conjunta i QA; les PR originals segueixen independents.
- Quan s'integri #2191, conciliar #2189 sobre main reproduint el mateix canvi limitat de mètode i inventari; verificar de nou abans de qualsevol merge/desplegament.

Tercera iteració: prova conjunta de lectura i previsualització; afegits exclusivament els cinc blobs propietaris exactes de #2193 7df56a4978a406d8dade996afea31115a571232f i #2195 415004ab487b8c37110e4e094df593e3af730309 necessaris per al bridge de lectura. No equival a integrar completament aquestes PR ni els seus executors. Conservar les PR independents; eliminar la còpia temporal quan s'integrin els propietaris. Prova test-course-status-preview-bridge-no-db.php preparada; validació runtime ajornada. Confirm bloquejat.


Quarta iteració: connexió CUR-002 exacta des de CUR-010, commit a99997d70a2dc391af982784af3f42d49c0b9bdf. Conserva el lector #2191 i bridge de preview, afegeix ruta pròpia i ACL de detall; no s'activa cap edició. Prova test-course-detail-no-db.php preparada; QA real pendent.


## Actualització de QA conjunt · 15/12/2026

Tall de referència: #2191 b67280db4251f6bd887eaf8c355855b0d229289b, #2189 a99997d70a2dc391af982784af3f42d49c0b9bdf, #2193 cfacc278f9ad0ffc7e504bee4da9e5e5992d5763 i #2195 415004ab487b8c37110e4e094df593e3af730309. Es manté la decisió #2196 (pendent d'integració a main). Només es modifiquen fitxers a la branca conjunta; no s'han fusionat les PR ni activat gates.

- 1e1e0d90: dossier de #2191 amb decisions de regals, entitats, PAGATS i ajornament de l'avís de conciliació; blob exacte b8a25c4c51f3388c102815f27790fb5f01d2e0b6.
- 89cc5774: prova de recomptes actualitzada, blob 83a8db220817b875399e8144521214bfe10f9676.
- 13b1b0d6: CourseCancellationPreview de #2193, blob 34306b75f546410cc4eb883cace8f6c7aa0b2038; filtre original INSC CURS=0, 1/M/desconeguts REVIEW, X/C preservats.
- a6c01ab4: prova pura d'anul·lació, blob f2284e664f2389790c9f621ca98306af7df9e899. Lector de cursos, UI, bridge i manager sense canvis.

### Evidència executada

PHP CLI 8.4.24, còpies locals dels fitxers GitHub verificades amb git hash-object (coincidència exacta dels cinc blobs), sense credencials ni BD:
- PASS: php -l dels cinc fitxers; CourseStatusReader.php (2bb315239d26d436e51419ebdc3cb4b0f2c3da04), test-course-status-no-db.php (83a8db220817b875399e8144521214bfe10f9676), CourseCancellationPreview.php (34306b75f546410cc4eb883cace8f6c7aa0b2038), CourseCancellationPreviewView.php (8d9e733294b0fadad7b6a634b612de2cd78450b8) i test-course-cancellation-preview-no-db.php (f2284e664f2389790c9f621ca98306af7df9e899).
- PASS: php intranet/tests/test-course-status-no-db.php (32 crides a check, incloent filtres, estats, ordenació, escapament, regal i entitat; els predicats SQL són comprovacions textuals, no execució MySQL).
- PASS: php intranet/tests/test-course-cancellation-preview-no-db.php (15/15 asserts sobre filtre, evidència WEB no autoritativa, confirmació 503, snapshot, duplicats, imports i escapament).
- PASS: 18/18 comprovacions estàtiques de contracte sobre blobs exactes de la branca: lector i vista, GET/DEV/sessió/ACL, projecció WEB no autoritativa, dispatcher compartit, noms dels filtres i rutes AJAX, botó deshabilitat, simulació local, preview-only JS, autorització bridge, transacció READ ONLY, bloqueig confirm, filtre 0, preview no executable, gateway POST. No equival a executar els controladors ni a prova HTTP.

### GO/NO-GO per blocs

| Bloc | Estat | Pendent |
|---|---|---|
| Consulta #2191 + UI #2189 | Candidata a QA de lectura; NO-GO desplegament | PHP 8.5, MySQL8 i esquema/dades acreditades, ACL, HTTP, navegador i CUR-002; execució de la resta de suites no-db |
| Preview opcional #2193/#2195 | Candidata de lectura, sense execució | Mateix runtime, ACL WRITE/CSRF/origen, compte SELECT, revalidació d'edició; decidir si es mostra o només resum posterior. No fer-lo obligatori |
| ACTIU/PENDENT #2192/#2195/#2194 | NO-GO | Ports compartits, ACK notificacions, PAY/OTP/IDPAG, Workspace, concurrència |
| ANUL·LAT #2193/#2188/#2195 | NO-GO | Clau comuna d'expedient/reserva #2181/#2182, seqüència reserva/baixa #2113, fiscal #2177, PAY/callbacks, projector, Moodle, recuperació i notificacions |

No introduir journal ni DDL propis de CUR-010: la traça correspon als serveis compartits segons #2195. El confirm actual del gestor encara espera fingerprint; abans d'activar escriptures cal separar la confirmació funcional habitual i la revalidació interna de la previsualització visual opcional. No s'ha modificat aquest contracte perquè no s'han integrat executors. No merge a main, no merge de PR, no FTP, no Actions, no SMTP, no moviments ni AEAT.

## 21/12/2026 — Conciliació amb main vigent (supera el no-merge del tall del 15/12)

Autorització expressa DEC-CUR010-INTEGRACIO-2026-12-21-01. Main 5f778a38d5c65d3c91083eb7c7ab9a515e831b9d, QA 4b36a6f2296ac8c072359c68e488996d76c46533, ancestre 3860acf49451fcc1dcce4e624056d8f04dd1e237: 402/18 commits. Es recuperen els blobs exactes dels 41 fitxers de la candidata i versions corresponents a main/ancestre; SHA Git verificat. Tres vies dels vuit fitxers compartits: set sense conflicte, un conflicte documental CUR-010 reconciliat preservant #2188/FAC044, CUR-002 i resta d'inventari. 33 incorporacions absents a main. No substitució en bloc dels fitxers compartits. Es conserva el codi nou de main de totes les altres àrees.

Garanties addicionals: mètode legacy desarCanvisEstatEnviarMsg_PreviIniciCursos retorna error 503 abans de les connexions o SMTP; adaptador històric de lectura només DEV; GET de resultats rebutja origen cross/same-site; títol d'error CUR-002. Preview no executable, confirm bloquejat, cap wiring de writer ni modificacions al SIF, PAY o WEB.

**Provat en PHP WASM 8.5.13 (CLI), sense credencials ni BD:**
- 32/32 fitxers PHP amb lint correcte.
- 6/6 suites: test-course-status-no-db, test-course-status-ui-no-db, test-course-status-integrated-contract-no-db, test-course-status-preview-bridge-no-db, test-course-cancellation-preview-no-db i test-course-detail-no-db.
- Contracte integrat ampliat: mètode legacy fail-closed, origen, 5 rutes públiques amb comprovació positiva i rebuig de PROD, ruta arbitrària, HTTP i DocumentRoot privat (25 asserts de frontera).
- 2/2 JS amb node --check (Node 24.24.0).

**Límits:** CLI WASM no és runtime PHP del hosting. No MySQL 8, ACL real, HTTP, navegador, SMTP ni proves end-to-end d'altres àrees. No es completen #2192/#2195/#2193/#2188/#2194; no hi ha fiscalitat nova ni activació. GO integració de codi; NO GO operatiu/FTP/desplegament. Les PR propietàries continuen obertes fins a conciliar els seus pendents.
