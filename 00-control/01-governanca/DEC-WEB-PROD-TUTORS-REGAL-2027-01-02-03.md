# DEC-WEB-PROD-TUTORS-REGAL-2027-01-02-03 · Recuperació dels cursos del docent i reserva REGAL PROD

Data: 02/01/2027. Correcció d'incidències comunicades per Meriem, dins l'abast de la recuperació original acordada en DEC-WEB-PUBLIC-PROD-2027-01-02-01 i DEC-UC017-PROD-CLAU-LEGACY-2027-01-02-01. No introdueix una política de negoci nova.

## Evidència i abast

- REGAL PROD: referència 391d396931fe994d, `RESERVATION`, `mysqli_sql_exception` 2014 HY000, RegalCurs.php:1164. La font executava un `fetch()` després de l'INSERT, abans de marcar la reserva creada. Clau legacy superada. El registre podria haver quedat escrit abans de l'error; no repetir la comanda, reconciliar per lectura.
- WEB: la fitxa docent restaurada no llegia cursos. Recuperar la relació original honoraris/rel_cuho (tutor, estat i relació activa), catàleg públic, ordre original i disponibilitat de Curs. Mostrar dades públiques escapades, evitar publicar identificadors privats i mantenir autors sense tutories sense bloc.
- PACK: referència afbda29e971e6901. El format /packs/confirmacio/v2.* coincideix amb el contracte del productor WEB i lector PAY. Pendent línia privada PAY_PACK_CONFIRMATION_FAILURE per diagnosticar l'etapa exacta; no canviar el token, l'OTP ni el checkout per conjectura.

## Implementació i límits

- INSERT verificat i tancament en finally; preservar locks, replays i controls previs. Còpia PAY privada i manifest sincronitzats.
- Fitxa docent: lectura pública i targetes amb enllaç, imatge, títol, hores, nivell i descripció. No recuperar AJAX obsolet. La targeta no reprodueix encara distintius comercials, co-tutors ni overlay de resum.
- Cap dada, secret, flag ni pagament modificat. Sense canvi funcional INTRANET o fiscal.

## Verificació

PHP 8.2 WASM: sintaxi de 55 fitxers, render de docents/cursos amb casos d'escapament, autor sense cursos, missatge de lectura fallida; lifecycle INSERT de WEB i mirall PAY amb statement simulat, èxit i errors; regressions pàgines PROD, slider, origin, contacte i llistes de persones PASS. També UC017 short key + manifest i UC107 recuperació REGAL PASS. Proves sense BD ni xarxa; MySQL/HTTP/FTP/SMTP/TPV reals pendents. No considerar desplegat.
