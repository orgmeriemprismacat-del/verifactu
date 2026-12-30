# Finestra del 31 de desembre de 2026 · Europe/Madrid

**Recomanació actual: mantenir la intranet i el web productius amb els seus escriptors actuals.** La incorporació de [l'eina incremental DEV](../../sif/private/migration/incremental-dev/README.md) al repositori és una entrega de codi. La finestra de 00:00 a 23:59 té 1.439 minuts. No hi ha encara un temps acreditat per als dos entorns. No hi ha cap execució programada.

## Separar els entorns

| Entorn | Dades i funció |
|---|---|
| DEV de treball | Conservar web_dev, gestio_dev, intra_dev i sif_dev amb les proves. Mantenir la intranet de desenvolupament en aquest entorn. No netejar proves per data, ID, DNI ni número de factura. |
| Assaig aïllat | Restaurar en servidors separats amb identitat pròpia i noms lògics DEV. Per assajar el delta, utilitzar còpies dels destins corresponents. Per avaluar la futura càrrega neta, partir dels esquemes validats i de dades de producció autoritzades. No enviar correus ni contactar amb Moodle, Redsys o AEAT. |
| Producció | Mentre no es faci el canvi, mantenir WEB a gestio, INTRA a intranet_prisma i PAY a factures. El destí WEB futur és web. web_pre aporta només estructura validada. Gestió històrica continua a gestio. No restaurar web_dev, gestio_dev o sif_dev sobre producció. No traslladar claus, comptes, flags, cues, proves ni UUID des de DEV. |

Referència de [transició de WEB](../05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Els noms documentats requereixen comprovació física. L'aplicador és exclusiu de DEV i rebutja producció. Cal un circuit productiu diferenciat, amb dades i cobertura extretes de l'entorn productiu i comprovació d'identitats. No canviar els pins per forçar-lo. El delta de DEV no serveix per estimar una càrrega inicial de web. Una base buida tampoc no és un tall incremental anterior.

## Revisió del període

L'origen guardat és del 28/10. Els destins WEB i GESTIÓ disponibles són del 07/11. L'estructura SIF del 12/11 té 169 taules davant les 95 del 28/10. Entre altres canvis hi ha cobertura, titularitat de fons compartits, reserves i projeccions. WEB passa de 68 a 73 taules. S'afegeixen els rebuts i intents d'inscripció, les fotografies de preu ordinari i USOC, les peticions pendents UC020B, camps de document a inscripcions i respGrups i el model USOC a inscripcions. GESTIÓ manté 14 taules en els dos bolcats. Són estructures exportades, no una certificació del servidor actual.

La revisió dirigida també considera #2333 (GESTIÓ històrica), #2358 i #2491 (substitucions i arrels), #2434 i #2549 (titularitat i procedència) i #2531 (admissió d'anul·lació). Aturar l'assaig davant reserves, anul·lacions en curs o titularitats que requereixen els serveis especialitzats. No inventar esdeveniments comercials ni copiar taules tècniques.

Cal comparar els dos mesos per clau i valor, incloent modificacions i baixes. Els historials de dos talls no poden distingir un canvi revertit ni una alta ja eliminada entre tots dos. Si això importa calen logs del període. Els 374 possibles ponts del contrast anterior no són una ordre d'alta ni un recompte de desembre. Congelar i exportar per separat la cobertura SIF i els ponts WEB del mateix tall. Els destins antics no eren simultanis amb l'origen. Acreditar la línia base abans d'acceptar canvis.

## Capacitat i temps

L'historial privat de C51 del 08/11 conté 22 entrades. De 11:22:20 a 12:20:02 CET hi consten 19 lots d'aplicació, 1.891 cobraments nous, 1.891 arrels i comprovació final del conjunt de 1.991, que ja incloïa 100 anteriors. Durada observada 3.462 segons, amb esperes del programador incloses. La mitjana efectiva és de 1.966 altes/hora per aquell procés. Un rebut individual de 100 mostra cinc segons de procés, que no inclou les esperes. A la mitjana completa, 500 cobraments serien uns 15 minuts i 2.000 uns 61. No sumar aquests minuts com si fossin comprovats per al migrador actual.

Un segon escenari il·lustra el risc d'una càrrega inicial. Si calgués fer 560.303 operacions una a una i es disposés de 16 hores netes, caldria sostenir 9,73 operacions/s abans de sumar factures, pagaments i conciliacions. És un llindar, no una previsió. La capacitat exigida depèn de l'estat real de cada destí.

Obtenir durades representatives per taula i per operació en clon, amb esperes i comprovació del panell. Separar còpies, restauració provada, exportació, transferència, revisió humana, càrrega, proves i possible retorn. Per a etapes successives sumar els temps de tots dos entorns sense duplicar tasques comunes. Reservar un marge i temps suficient per al retorn. Sense temps de restauració i assaig complet, no donar llum verda.

## Horari orientatiu, condicionat als controls

- 00:00–02:00. Còpies, verificació de recuperació, inventari i captura coherent. Si no es pot garantir la continuïtat, mantenir el servei actual.
- 02:00–08:00. Contrast de talls, resolució de col·lisions i mesura de lots en clon només amb autorització posterior. Cap canvi de trànsit.
- 08:00–14:00. Assaig complet del volum pendent i prova funcional. Contractar una inscripció de CURS, PACK i GRUP en entorn aïllat. Verificar referències, confirmacions i callbacks de prova, cobrament duplicat, consulta, factura manual, baixa i devolució. Comprovar que no hi ha efectes externs.
- 14:00. Decisió. Sense ruta productiva validada, escriptors auditats, cobertura, retorn provat i validació de les funcions imprescindibles, ajornar el canvi públic. La comprovació de DEV sola no és suficient.
- 14:00–20:00. Només amb autorització posterior i previsió compatible. Controlar escriptures antigues, conservar callbacks i reintents, capturar el delta final i conciliar abans de commutar. Un únic escriptor per operació. No mantenir dues intranets escrivint en còpies divergents.
- 20:00–23:59. Reserva orientativa de 239 minuts. Si restaurar i conciliar exigeix més temps, avançar el límit. Si ja hi ha operacions noves no restaurar cegament un bolcat anterior. Preservar el diari, aturar noves escriptures i conciliar cobraments, factures i callbacks abans de reprendre el servei. Cap reemissió.

L'alternativa de continuïtat és preparar la còpia i provar-la sense moure el trànsit públic. Un cop completada la intranet nova, repetir el delta des del darrer tall coherent i decidir el canvi de servei amb mesures fresques.
