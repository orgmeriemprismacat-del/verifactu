# CUR-010 · Conciliació UI i consulta (15/12/2026)

Candidata d'integració sense modificar main ni les branques de #2189 i #2191. Pares exactes: #2189 ce2337c82eab295ecc40f9dfdff554cbfc95d1a6, #2191 396a9b40a946147e8304e2128178a7b4b840fe54. Decisió transversal DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 (#2196, pendent main).

- Es conserva el shell compartit i el carregador mostrarMain.php de #2189; es promocionen els cinc fitxers nous de #2191 sense reescriure'ls.
- Conciliació manual limitada a mostrarCursos_PreviIniciCursos() dins d'Intranet.php i la fila CUR-010 de l'inventari: mètode de presentació i lector únic coexisteixen. Lector, selectors, recomptes, guarda REGAL i endpoint GET pertanyen a #2191.
- Proves preparades: intranet/tests/test-course-status-ui-no-db.php, test-course-status-no-db.php i test-course-status-integrated-contract-no-db.php. Revisió estàtica de signatures/contractes; execució PHP 8.5, MySQL, ACL, navegador i HTTP pendents. No executar Actions.
- No s'inclouen els executors de #2188/#2193/#2195 ni comunicacions #2194. Botó de desar deshabilitat; cap mutació GET, SMTP, DDL, flag, AEAT o desplegament. La branca és només per revisió conjunta i QA; les PR originals segueixen independents.
- Quan s'integri #2191, conciliar #2189 sobre main reproduint el mateix canvi limitat de mètode i inventari; verificar de nou abans de qualsevol merge/desplegament.

Tercera iteració: prova conjunta de lectura i previsualització; afegits exclusivament els cinc blobs propietaris exactes de #2193 7df56a4978a406d8dade996afea31115a571232f i #2195 415004ab487b8c37110e4e094df593e3af730309 necessaris per al bridge de lectura. No equival a integrar completament aquestes PR ni els seus executors. Conservar les PR independents; eliminar la còpia temporal quan s'integrin els propietaris. Prova test-course-status-preview-bridge-no-db.php preparada; validació runtime ajornada. Confirm bloquejat.


Quarta iteració: connexió CUR-002 exacta des de CUR-010, commit a99997d70a2dc391af982784af3f42d49c0b9bdf. Conserva el lector #2191 i bridge de preview, afegeix ruta pròpia i ACL de detall; no s'activa cap edició. Prova test-course-detail-no-db.php preparada; QA real pendent.
