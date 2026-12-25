# Consulta alumne — paritat original/V12, increment 25/12/2026

Base inspeccionada: 5ebc66cdcde59ca0903fb5e32d7f444c2b936285; integració sobre 791f68b9b257260198335c7391bf8e63ee8d3e4b. Referències: maqueta V12 (Consulta-alumne-DEV-v3.html), original/intranet, auditories 19/12 i 22/12, correccions #2270 i #2272. No es modifica l'original ni la configuració efectiva.

| Circuit | Contrast i resultat |
|---|---|
| Cerca simple/avançada, fitxa i shell | Codi de #2270/#2272 conservat; lectura segregada i diagnòstic de MySQL. No necessita flag base. Real DEV NV. |
| Registres per estat, tots els registres, cursos/jornades | L'original emet 7 columnes visibles i una vuitena oculta (tipus de WEB). El decorador exigia 7 i feia servir l'última com accions: no inseria Gestió de diners ni normalitzava factures. Ara la cel·la s'identifica pel control d'informació canònic; comptador i plegat cobreixen totes les taules; etiqueta de regal es refresca en totes les còpies de matrícula. |
| Dades personals i matrícula | 4 pestanyes i editors limitats ja integrats; projecció d'identitat i canvi DNI/correu subjectes a ACL, flags, vinculació i evidència; #2208 no es fusiona en bloc. |
| Moodle i consulta curs | Eliminat veto basat en l'antic fitxer de config de Moodle: el connector runtime decideix. Curs, usuari i pertinença exactes; fallada independent i tancada. |
| Observacions generals | Autor i text escapats com a text; afegir/amagar segueixen les rutes POST/ACL/CSRF existents, sense ampliar grants. |
| Certificat acadèmic | Elegibilitat, previsualització i plantilla d'impressió segura amb ConnexioWeb SELECT-only; statements independents quan el cridador els tanca; writer dedicat CERTIFICATE i CAS OBS CERT intactes. L'original ofereix Digital, Paper, Sobre o Cursant el curs; no s'incorpora una nova opció d'emissió. |
| Factures, descompte, pagaments, recordatoris i pagador | Context d'ID de matrícula i gates vigents; normalització de l'acció factura encara que WEB no tingui referència; SIF/UC007 autoritzat decideix, no es pressuposa una factura. |
| Gestió de diners | Accés directe també quan falla el lector WEB de pagament; historial SIF i expedients són lectures independents. Panell FAC044 actualitzat en obrir i en retornar resultats; estat explícit quan la consulta no està habilitada. Tornar a consulta o pagament. Cap saldo ni moviment inferit. |
| Canvi de curs i baixa | Accions originals i coordinadors existents, sense reactivar escriptura antiga. Text de baixa actualitzat: no redueix l'elegibilitat a curs individual impagat; coordinador i proves d'autoritat determinen si confirmació és disponible. |
| Reserva, retorn, traspàs lliure o entre matrícules | FAC044 conserva referència exacta, reserves, pendent decisió/retorn, retorn acreditat i accés al cas. #2210 continua oberta: falta composició privada real de titularitat/consentiment/fence, històrics/banc, executor fiscal multiàmbit i qualificació. No es fusiona una branca candidata extensa ni es simula disponibilitat o autorització. |

## Validació
9 suites Node de Consulta alumne PASS (contractes i fixtures simulades). Test V12 context ajustat a les 17 crides de lectura ja presents a la base, no a una reducció artificial. El nou test de paritat incorpora fixture DOM amb Chromium+jQuery per a files reals de 8 columnes, dos grups de taules i lector parcial; prova estàtica PASS, DOM no executada perquè el binari Chromium no existeix a l'executor. PHP lint, MySQL, HTTP, Dompdf, ACL reals, SMTP i visual DEV NV. No s'ha desplegat. No s'han alterat flags, migrations, secrets, writer fiscal ni gates existents. No GO operatiu ni afirmació de paritat funcional total.

## QA DEV
Després de desplegar aquesta versió per FTP: verificar shell, cerca DNI (amb i sense journal), resultat i llistat amb tots els estats i jornades, 4 pestanyes, accions contextuals incloent factura SIF-only i Gestió de diners amb lector WEB parcial, certificats i Moodle. Les operacions de negoci es proven només amb permís, fonts reals i gates existents d'acord amb el seu circuit. Si torna un 503 de cerca, recollir la fase, errno i SQLSTATE del diagnòstic #2272. No activar un flag per solucionar una connexió SQL.
