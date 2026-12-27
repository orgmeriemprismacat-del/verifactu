# Consulta alumne — reestructuració dels components V12 (27/12/2026)

## Petició i fonts

Meriem demana refer la interfície i tancar els pendents del circuit, integrada a main en mode transitori i sense activar flags. Seguiment de DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 i del shell comú. Referències de la conversa: Consulta-alumne-DEV-v3 (1)(2).html, Info-alumne-dev-v3(1).html, Canvi-de-curs-v9(4).html, Baixa-de-curs-v4(4).html i Consulta-alumne-Pagador-v2(5).html. Comparació amb els renderitzadors i els IDs originals. No es copia cap dada de mostra dels HTML al runtime.

## Implementació

- Fitxa personal: estructura nativa dels camps després de sanejar el fragment llegat. Graella de cinc columnes adaptativa, capçalera del nom i accions existents, ID ocult preservat; manteniment de tots els camps, fins i tot els no previstos. La recuperació WEB de només lectura adopta la mateixa estructura visual sense donar permisos d'edició.
- Consulta informació: el PHP construeix els grups de les quatre pestanyes (curs, identificació/contacte/adreça/perfil, inscripció/certificat/seguiment/baixa i quatre grups de pagament). El JS selecciona grups explícits en lloc de reordenar camps per etiquetes; conserva el camí antic per a desplegaments mixtos. Les accions de canvi queden a Curs, no a les vistes de pagador o diners.
- Factures: un únic auxiliar contextual per a l'acció de fila i Pagament/Gestió de diners. Si UC007 no està preparat, usa la lectura documental seleccionada només amb els gates de lectura vigents. També en cas de manca de projecció WEB; aquesta lectura torna a validar el context matrícula/DNI. Sense obrir rutes 503 deliberadament ni afegir accessos de descàrrega no autoritzats.
- Gestió de diners: composició de sis indicadors, panells d'acció/expedients i altra matrícula, historial i controls de traspàs existents. Les sis magnituds globals romanen no acreditades si no hi ha una font global canònica. Els imports FAC044 per expedient continuen visibles, sense sumar-los ni convertir-los en disponible. Les opcions de conservar/devolució/decidir duen a l'expedient obert; els traspassos usen les propostes autoritzades existents.
- Gestió del pagador: targetes d'entitat, responsable, dades fiscals i abast; un sol títol d'entitat, títol del modal coherent i restitució en tornar. Mateixa previsualització, tiquet i recuperació del propietari PAY.
- Baixa V4 i Canvi V9: color acordat #486aa9, contrast de les mètriques i capçaleres, URLs de cache busting; lògica econòmica i acadèmica vigent intacta. Shell/menú comú conservats. No es reintrodueix el breadcrumb ni la capçalera redundant.

## Prova local i límits

- Node: 34/34 proves (incloses 94 comprovacions del contracte de seguretat DEV), més exercici del selector d'accés de factures amb gates presents/absents i ID invàlid.
- PHP WASM 8.5.13: lint dels cinc fitxers PHP d'aplicació modificats; 51 comprovacions de Consulta informació, DOM real sense BD de fitxa normal/recuperada i Pagament, 16 comprovacions de recuperació, contracte de notes: PASS.
- Les fixtures de Chromium continuen sense executar-se perquè el binari no és disponible en aquest executor. No s'ha comparat el render real píxel a píxel, ni verificat DEV autenticada, MySQL, campus, SMTP, PAY o SIF. No inferir que els 503 de hosting hagin desaparegut.
- NO GO operatiu: la disponibilitat monetària global no s'acredita per la consulta UC042 ni per sumar expedients; manca un contracte de lectura del propietari que cobreixi totes les arrels, proteccions, reserves i consums. Les accions econòmiques sense expedient compatible no executen moviments. Els terminals especialistes i escriptors externs no són modificats per aquesta PR; les seves verificacions pendents continuen.
- Cap flag nou ni activat, cap escriptor ni permís ampliat, cap mutació de dades reals, cap desplegament.

La consulta base i els canvis visuals no exigeixen activar cap flag. La lectura contextual econòmica usa SIF_UC042_ECONOMIC_UI_ENABLED i SIF_STUDENT_ECONOMIC_READ_ENABLED si ja són actius. El visor integral UC007 i PDF UC080 continuen subjectes als seus gates i ACL; FAC044 i els escriptors acadèmics/PAY als seus. La qualificació física i el cutover són independents.
