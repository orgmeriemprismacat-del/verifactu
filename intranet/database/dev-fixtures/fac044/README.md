# FAC044 · Expedients de prova SQL (DEV)
 
**La base de dades a seleccionar és `intra_dev`, no `sif_dev`.** No aplicar a PRE/PROD. Les set taules `fac044_qa_*` són un espai de proves, no registres fiscals ni de negoci. No es canvien els flags existents ni es concedeixen privilegis automàticament.

1. Pujar els fitxers `app/PendingRefundDevExamples.php` i `app/pages/gestio-devolucions.php` a INTRANET DEV (requereix les dependències de #2309).
2. A phpMyAdmin de DEV, executar [01-crear-expedients.sql](01-crear-expedients.sql) complet: crea les taules si no existeixen i insereix 17 expedients i 108 registres relacionats, amb identificadors `DEV-TEST-FAC044-20261225-*`. Reexecució substitueix exclusivament aquest lot.
3. Executar [02-verificar-expedients.sql](02-verificar-expedients.sql) (només lectura). Resultats esperats: 17 expedients; 10 lots, 48 esdeveniments, 26 documents, 17 cobraments, 5 retorns de prova, 2 traspassos de prova.
4. Obrir la Gestió de devolucions normal a [DEV](https://intranet-dev.prisma.cat/gestio/devolucions/) i l'enllaç **Expedients de prova (SQL)**. Mateix shell, cerca, filtres i detalls, amb vista de dades de prova identificada. Vista real intacta; no es barregen imports ni es crida SIF. Si la connexió no té SELECT sobre les noves taules, cal revisar només el permís de lectura d'aquestes taules amb l'administrador.
5. [03-eliminar-expedients.sql](03-eliminar-expedients.sql) elimina únicament el lot amb FK CASCADE. Conserva les taules i no modifica altres registres. El recompte final ha de ser 0.

Aquesta és QA de presentació amb dades persistides i relacionades, **no** prova fiscal real ni E2E d'escriptura. Per validar propietaris econòmics en totes les transicions cal un entorn aïllat de proves d'integració amb el graf real de cobraments, reserves i confirmacions; no inventar ACK ni registres fiscals en les taules operatives. SQL verificat estàticament, PHP WASM i projecció Node PASS; execució MySQL/HTTP autenticat/FTP pendents.
