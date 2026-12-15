# Estat dels cursos — anul·lació massiva transitòria

Refs #2177, #2178, #2181, #2182, #2113. **DRAFT / NO GO.** No desplegament, migracions, Actions, SMTP, flags ni merge. No s'ha recuperat encara la ruta DEV.

## Contrast de codi i límit del canvi

- A main la pantalla existeix a `codi-drive/intranet-actual/cursos-previ-inici-cursos-estat-cursos.php` i el JS homònim. El JS dispara GET a `ajax/cursos/desarCanvisEstatEnviarMsg.php` i mostra èxit/recarrega sense esperar les peticions. El controlador original invoca `Intranet::desarCanvisEstatEnviarMsg_PreviIniciCursos`. Aquesta funció envia avisos durant l'operació, canvia l'estat a les taules de cursos i aules, fa baixes directes `updInscBaixaCurs` i construeix el correu a partir del PAGAMENT i informació de factura legacy. No recuperar aquest executor literal ni les crides a producció.
- #2113 @ a27e4784: `EnrollmentCancellationAcademicService::complete` preserva columnes econòmiques i retira Moodle; el guard i la traça permeten replay amb la mateixa identitat. Rebutja models USOC no inequívocs: cal coordinar el circuit acadèmic específic, no saltar el guard ni duplicar el motor.
- #2181 @ c6aef55d: `PendingRefundCases::reserveDirect` és el servei comú; `reserveCancellation` fixa l'origen «Baixa» i no serveix per distingir anul·lació. El productor nou crida reserveDirect amb decision=true, que deixa DECISION_REQUIRED, cap import autoritzat i reserva per lots. #2182 @ 921be3ff aporta `TransitionalEnrollmentFundSnapshot::read/inspectInvoiceReceipts` i política de disponibilitat. Les dependències NO estan integrades a la base; el productor és deliberadament sense endpoint.
- La font independent de titularitat/protecció, cobertura històrica, fence de tots els escriptors i projecció estan pendents a #2182. No es pot convertir PAGAMENT, un DNI o una factura en prova de cobrament.

## Contracte d'integració (pendent implementació)
1. POST amb ACL READ+WRITE, origen i CSRF. Confirmació única per edició, amb motiu i recompte acadèmic; cap decisió per alumne. Identitat estable d'edició (ANY, MES, CURS; abast d'aules), versió, actor i UUID d'esdeveniment persistits. Selecció de matrícules al servidor, no des del navegador. Tancar l'admissió de noves inscripcions i intencions de cobrament abans de capturar el conjunt definitiu; concorrència amb compra, baixa individual, canvi i reactivació. No es pot reactivar una edició i esborrar automàticament baixes/expedients.
2. Journal durable per edició i matrícula, amb la mateixa identitat en cada reintent. Persistir la intenció de handoff, motiu, referències i manifest canònic de lots abans de mutar WEB. Un reintent mai regenera l'actor o el manifest a partir del saldo posterior. Registrar estats separats per handoff, baixa WEB, Moodle, PAY, fiscal i notificacions. No donar per completa una edició amb passos sense ACK.
3. Per matrícula, executar inspecció econòmica sota els locks compartits; reutilitzar expedient individual existent quan abasti els mateixos lots i la mateixa obligació, associant l'esdeveniment de curs sense canviar unilateralment decisió, import o titular. La reserva existent evita disposar dues vegades dels diners però encara manca l'API comuna de vinculació/reutilització per un origen diferent. Conflictes de cobertura o titularitat -> REVIEW durable, bloqueig de disposicions; mai crear un duplicat amb una nova clau. El productor nou només garanteix replay del mateix origen i input immutable mitjançant #2181.
4. Si hi ha lots acreditats, lliures i subjectes a decisió, guardar manifest i invocar `CourseCancellationPendingDecision::reserve` dins la transacció SIF. Si no hi ha lots lliures i hi ha una reserva existent, reconciliar-la. Si el cobrament és incert, REVIEW sense inventar import. No incloure PAGAMENT ni dades del navegador com a quantitat autoritzada.
5. Fiscal independent: inspeccionar totes les matrícules incloses les de zero cobrat. Qualsevol document relacionat exigeix classificació conservadora de cobertura; registrar revisió durable encara que no hi hagi devolució. `inspectInvoiceReceipts` només cobreix documents explícitament enllaçats; completar històriques i cobertura neta amb el lector acordat. #2181 requereix lots positius, per tant no crear expedient monetari de 0 € fictici: coordinar amb Gestió un registre fiscal/review visible sense reserva i sense inflar indicadors. No emetre R ni resoldre l'obligació fiscal automàticament; revisió humana prioritària quan pertoqui.
6. Reutilitzar revocació autoritzada PAY i guard de callbacks tardans; un cobrament confirmat tardà és un moviment real a conciliar, mai reactivar matrícula, repetir càrrec o descartar-lo. Si cal ampliar expedient, vincular el lot nou sota el mateix lock. PACK/GRUP/USOC i pagador tercer amb abast ambigu -> REVIEW; no revocar enllaços d'altres matrícules alienes.
7. Invocar servei acadèmic canònic #2113 després de handoff durable i amb guard de pertinença a l'edició; processar també matrícules amb incidència econòmica un cop existeixi bloqueig i traça segura, sense demanar decisió individual. No modificar PAGAMENT, DATA PAGAMENT, IDPAG ni factura relacionada. Recuperar estats cursos/curs/aules originals amb transacció i control de concurrència; notificacions postcommit amb clau per destinatari/canal, mantenir plantilla/avisos acadèmics però eliminar promeses econòmiques no aprovades. No enviar correu real des de DEV.
8. Resposta agregada amb baixes confirmades, expedients nous/reutilitzats, revisió fiscal, incidències i passos pendents. Esperar respostes abans de mostrar èxit; reintentar només passos pendents amb la clau original.

## Acceptació pendent (proves conjuntes, no executades)
| Cas | Resultat |
|---|---|
| Sense diners ni factura | Baixa acadèmica, cap cas monetari |
| Cobrament acreditat parcial/total, diverses fraccions | DECISION_REQUIRED per lots exactes, PAGAMENT intacte |
| Factura abans de cobrament | Baixa + revisió fiscal durable, cap import fictici |
| Reserva baixa individual existent | Vincular/reutilitzar, cap doble reserva |
| Històrica, titularitat ambigua, PACK/GRUP/USOC | REVIEW, bloqueig, circuit acadèmic adequat |
| Reintent després de commit SIF abans de WEB | Mateix expedient i manifest, recuperar baixa |
| Error Moodle/SMTP/PAY després de baixa | Recuperació del pas, no repetir moviment ni notificació |
| Doble operador / callback tardà / alta concurrent | Locks, fence i conciliació sense reactivar ni perdre diners |
| Anul·lació repetida i reactivació posterior | Identitat d'esdeveniment durable, cap reobertura implícita |
| Permisos/CSRF i petició alterada | Denegació abans d'efectes |
| Mode transitori | Cap R massiva, saldo, compensació, REFUND automàtic ni AEAT |

## Estat
Productor candidat SIF i prova pura d'identitat; encara no connectats al journal, ruta, servei acadèmic ni PAY. Cal adoptar #2181/#2182/#2113 conjuntament i definir la reutilització entre orígens i el registre fiscal sense diners. No provar sobre dades reals, no activar ni fusionar fins a PHP 8.5, MySQL8, HTTP i proves de concurrència/recuperació.
