# FAC-044 · Matriu operativa DEV (27/12/2026)

**Finalitat:** preparar els escenaris reals de l'aplicació, no una mostra. Complementa el lot de vuit del 25/12 i els casos visuals de només lectura; no modifica ni reaprofita cap d'ells. Estat: scripts candidats i revisió estàtica; **cap matrícula, CHARGE, expedient, rectificativa ni REFUND confirmat a DEV per aquesta PR**. Els flags i els propietaris de cada operació es mantenen íntegres.

## 1. Preparació (phpMyAdmin, tres connexions diferents)

1. Desplegar la versió de codi de #2443 i la resta de dependències de FAC-044 a INTRA/PAY/WEB DEV amb el procediment habitual. Verificar sessió, actor, rutes DEV, BDs `web_dev`, `intra_dev` i `sif_dev`. Confirmar que els transports TPV/AEAT, email i comunicacions són de proves, sense fons ni destinataris reals. No canviar flags, secrets ni permisos. Si algun gate existent no permet l'operació, registrar-lo i deixar el cas pendent.
2. Executar [10](10-web-preflight-operatiu.sql) a **web_dev**. Triar una edició ordinària activa amb tarifa vigent; per canvis/anul·lació, una altra edició activa sense matrícules alienes, amb un destí acadèmic vàlid disponible. Si no n'hi ha, preparar només ORDINARY; no anul·lar una edició compartida ni crear/canviar el catàleg per SQL. Confirmar schema InnoDB, seqüència i triggers, mode estricte i pausa coordinada dels escriptors legacy MAX+1. Si no hi ha garanties de transacció, fer altes amb el circuit WEB natiu, no forçar l'SQL.
3. Obrir una connexió nova a **web_dev**, pegar [15](15-web-preparar-matriu-operativa.sql) amb `@confirm_preflight=1` i els ID_CURS exactes. Seleccionar `@segment='ALL'` (24), `'ORDINARY'` (18) o `'CANCELLATION'` (6). Els segments es poden preparar per separat una sola vegada. No introduir valors de mostra a @edition. Executar tot en una importació: el terminal només confirma si l'assignació de seqüència i les files noves coincideixen; si no, ROLLBACK. No reutilitzar IDs antics, no resetar AUTO_INCREMENT ni l'IDPAG. Si error o connexió perduda, 16 abans de decidir, no repetir a cegues. `committed=1` i la relectura de 16 acrediten només les matrícules impagades, no expedients operatius.
4. [16](16-web-verificar-matriu-operativa.sql) a WEB: guardar ID/IDPAG i el JSON `sif_manifest`; abans d'anul·lar, tornar a verificar 0 matrícules alienes a l'edició C i 6 del lot. Els DNI QA44M… i correus example.invalid són **localitzadors de proves, no identificacions fiscals autoritzades**. Per identificar l'alumne/destinatari amb el flux natiu usar una identitat de proves DEV autoritzada de forma independent; no inventar un NIF, beneficiari o acreditació per superar controls. Si el flux no admet el localitzador, completar l'alta/identitat real de proves pel propietari abans del pagament i guardar de nou ID/IDPAG. No convertir una matrícula de prova en un alumne real.
5. Cada cobrament s'obté pel productor natiu DEV: checkout Redsys de proves amb notificació signada i processada, o font bancària/comptable DEV autoritzada per Passar pagaments/Factura manual. Per factura prèvia, emetre F1 nativament abans de cobrar i assignar-hi el cobrament. No registrar un pagament manual basat només en el número de comanda, ni reemetre factura ja existent. Un import al WEB no acredita per si sol el CHARGE del SIF.
6. Crear expedients per la baixa/anul·lació, petició acreditada de Devolucions, Consulta alumne o productor especialista, amb el motiu del cas i autorització real de l'operador/proveïdor. No fer INSERT de `pending_refund_case`, `pending_refund_access`, `payment_transaction`, `factura`, lots o journal. Per cada expedient anotar UUID/cas, versió, IDPAG, factura(s), import acreditat i resultat; no reutilitzar una mateixa arrel per casos independents.
7. [17](17-sif-verificar-matriu-operativa.sql) a **sif_dev**: posar el login exacte a @actor, pegar el JSON de 16 a @manifest. Resultat `manifest_ok=1`. Relectura nativa al modal per a ACL efectiva, comprovació de reserva, cobertura fiscal i ACK. Els SQL no doten d'autorització ni certifiquen la transferència. Per especialistes, [18](18-sif-verificar-cas-especialista.sql) amb UUID real, un per execució. No fer JOIN entre servidors.
8. Registrar prova de justificants només quan existeix retorn de proves **realment acreditat** per la font independent UC028: arrel/titular, import/data/referència, factura i fitxer hash verificat. La gestió avançada «Importar una prova signada» admet el fitxer JSON preparat al servidor privat amb nom original. No fabricar una signatura ni arxiu de prova per passar el verificador. Si no hi ha evidència, mantenir el cas pendent i provar les accions no bancàries que siguin autoritzades. No ordenar devolucions al banc ni confirmar fons reals.

### Incidències d'execució phpMyAdmin (#1267 i #1172)

El preflight de DEV aportat el 27/12 confirma les sis taules InnoDB, `inscripcions.ID AUTO_INCREMENT` i el mode SQL buit. Les consultes a `information_schema` han retornat buit amb `DATABASE()`; 10 i 15 ara fan servir el nom explícit `web_dev`, sense treure el guard de connexió DEV. El preparador 15 declara `utf8mb4_unicode_ci`, normalitza les variables de text (també les extretes de JSON) i força mode estricte només en aquesta connexió, restaurant el `sql_mode` inicial al final.

En la segona incidència, phpMyAdmin va mostrar `SELECT ... INTO ... WHERE @ready=1 AND @ordinary=1 LIMIT 0,25`, sense el filtre exact d'edició. El preparador deixa de fer SELECT INTO de curs, tarifa o seqüència: primer compta la coincidència exacta; després obté la fitxa escalar amb `FOR UPDATE`, valida el codi retornat i manté el bloqueig escalar de la seqüència. **Cap LIMIT 1 per triar un curs arbitrari.** Preflight informa `ordinary_matches` i `cancellation_matches`; cada segment seleccionat exigeix 1. No s'ha rebaixat cap comprovació de reserva, duplicat, cardinalitat, edició aïllada ni COMMIT.

Importar el fitxer sencer en una sola connexió/transacció dedicada (no executar SELECTs aïllats ni permetre interrupció/reprendre amb una sessió diferent). Si l'intent anterior ha fallat, revisar 16 abans de repetir; si hi ha files o resultat incert, no crear un altre lot. Les edicions de main continuen buides i `@confirm_preflight=0`: emplenar els codis exactes ja verificats i confirmar l'aïllament i la pausa dels escriptors legacy. Si les metadades no són visibles o la connexió no permet garantir atomicitat, no forçar: aturar o usar l'alta nativa.

**Evidència:** errors DEV reals comunicats, canvis revisats estàticament i test `fac044-matriu-operativa-static.py` PASS; reexecució MySQL física encara no verificada. Cap canvi de runtime, dades bancàries, permisos ni flags.

## 2. Els 24 casos independents del lot WEB

Els estats de la columna «punt d'entrada» són **objectius del productor natiu**, no estats escrits per SQL. Imports calculats de la tarifa i dels fons efectivament cobrats, en cèntims; per retorn parcial, tram estrictament positiu i menor que l'import disponible. Si el productor no acredita el punt d'entrada, no fer la prova d'acció.

| Codi | Punt d'entrada natiu | Acció a provar / resultat esperat |
|---|---|---|
| O01 | Curs pagat Redsys, retorn total autoritzat i REFUND DEV ja registrat independientment | Vincular retorn existent per TPV, justificant i referència pròpia del retorn; sense segon REFUND. Historial/PDF i ACK. |
| O02 | Curs pagat Redsys, baixa i retorn autoritzat, prova UC028 independent encara no registrada | Registrar retorn acreditat total TPV, previsualitzar i confirmar; una única sortida idempotent i ACK. |
| O03 | Curs pagat Redsys, retorn autoritzat superior a un tram real | Justificant/referència de cada tram; retorn parcial, romanent pendent; segon retorn només després d'ACK del primer. |
| O04 | Curs pagat per transferència i retorn DEV ja registrat | Vincular retorn per transferència, referència/beneficiari verificats; no duplicar-lo. |
| O05 | Curs pagat per transferència i retorn acreditat total no registrat | Registrar retorn total, carregar justificant, verificar i confirmar; historial i ACK. |
| O06 | Curs pagat per transferència, dos trams acreditats | Parcial i completada; import restant, segona prova independent i descàrrega justificant des d'historial. |
| O07 | Baixa amb retorn autoritzat, cap sortida acreditada | Marcar en tramitació, Pendent de retornar i comptadors; sense moviment monetari. |
| O08 | Baixa amb retorn autoritzat | Indicar un problema justificat; apareix Incidències. Resoldre la incidència quan `can_resolve` acreditat; no generar retorn per resoldre. |
| O09 | Baixa amb retorn autoritzat i, quan correspongui, rectificativa ja emesa | Cancelar retorn; torna pendent de decidir, mateix document fiscal i mateix romanent reservat. |
| O10 | Expedient operatiu gestionable | Afegir observació; nova anotació, mateix saldo. Cercar per alumne/DNI/curs/expedient/factura i comprovar ordenació/filtre. |
| O11 | Baixa individual pendent de decidir; fons reservats acreditats | Autoritzar el retorn pendent total; no registrar cap REFUND en autoritzar. |
| O12 | Baixa individual pendent de decidir amb lots elegibles | Autoritzar devolució parcial amb repartiment exacte dels lots; resta reservada i per decidir. |
| O13 | Baixa individual pendent de decidir i propietari de protecció disponible | Conservar els diners, només amb protecció nativa acreditada; no emetre factura ni REFUND per la decisió. |
| O14 | Baixa pendent de decidir, protecció parcial acreditada i lots seleccionables | Retornar una part i conservar-ne la resta; comprovar reserva, autorització parcial i posterior devolució acreditada si disponible. |
| O15 | F1 emesa abans de pagar, cobrament assignat pel seu circuit | Baixa/retorn; consulta F1 i rectificativa relacionada, cobertura i devolució sense una segona factura ordinària. |
| O16 | Curs amb dos cobraments/fraccions diferents realment acreditats | Lots múltiples i import parcial; comprovació del repartiment i després retorn total del romanent sense consumir una altra arrel. |
| O17 | Curs pagat i correcció fiscal successiva nativa quan correspongui | Factures relacionades, botó Veure factura, PDF autoritzat i coherència de l'original/rectificatives; no emetre documents només per omplir la llista. |
| O18 | Petició real de devolució acreditada pel productor | Estat sol·licitat/revisió quan correspongui; no autoritzar ni liquidar si la titularitat no està resolta. |
| C01 | Anul·lació completa de l'edició C, fons reservats | Marcar canvi de curs pendent, opció canvi normal (0%); verificar que no surt per una baixa ordinària. |
| C02 | Mateix productor d'anul·lació, una altra arrel | Marcar canvi pendent amb oferta exclusiva 25% si l'opció és elegible. |
| C03 | Anul·lació i canvi ja pendent | Modificar l'opció del canvi pendent; comprovar versió i observació, sense traspassar encara. |
| C04 | Anul·lació, reserva i destí amb cost inferior o romanent acreditat | Tramitar canvi de curs des de Consulta alumne nativa; traspàs i romanent reservat segons l'oferta i el propietari; confirmar traspàs mantenint romanent quan l'ACK estigui acreditat. |
| C05 | Anul·lació, reserva i destí elegible de traspàs complet | Tramitar canvi de curs; confirmar tancament conciliat després de l'ACK, no repetir el traspàs. |
| C06 | Anul·lació i pendent de decidir | Autoritzar retorn o conservar (segons motiu i protecció real); canvi disponible com a opció de l'origen, no obligatori. |

Recuperació WEB de retorn o de traspàs: provar des d'historial **només** si O03/O06/O09 o C04/C05 han quedat en `PENDING` per una incidència real de projecció després del COMMIT. No interrompre artificialment el transport, canviar files, esborrar ACK o induir errors per crear aquest estat. Si el procés ha completat correctament, marcar la recuperació «condicional, pendent de cas real»; no és un defecte del productor. Repetir confirmació amb la mateixa identitat només segons l'idempotència del circuit, sense nova comanda ni nou pagament.

## 3. Especialistes: generar amb els productors natius, no amb 15

Les matrícules O/C són individuals: no s'han d'utilitzar per fingir un PACK, un GRUP, una quota USOC, REGAL, un rebut en custòdia o arrels històriques. Cada fila següent és una prova independent amb la seva compra/recepció original autoritzada a DEV. Si no hi ha una font de prova disponible, anotar **BLOQUEJAT PER DADES/EVIDÈNCIA**, no marcar PASS. Per cada cas usar 18 i relectura del propietari.

| Codi | Productor / precondició | Prova |
|---|---|---|
| E01 | Recepció Redsys DEV amb duplicat econòmic efectiu acreditat, no simple callback repetit | Incident de duplicat; assignació/custòdia o retorn, sense duplicar CHARGE. |
| E02 | Rebut DEV amb excés real acreditat | Cas d'excés i derivació al propietari; revisar balanç exclòs fins a assignació. |
| E03 | Rebut no atribuïble realment en quarantena | Llista d'incidències, revisió/custòdia; una sola arrel, cap fals titular. |
| E04 | Custòdia atribuïble amb prova signada de titularitat i F1 pròpia/previa, segons circuit | Assignar/derivar pel propietari CURS, retorn parcial o total acreditat si escau. |
| E05 | Compra PACK DEV amb roster i pagament acreditats | Baixa/retorn selectiu d'un membre; preservar els fons, factures i ACK de la resta. |
| E06 | Compra GRUP DEV amb pagador/participants reals de prova | Baixa/retorn d'un participant o rectificativa compartida segons productor. |
| E07 | USOC alumne, cobrament d'alumne acreditat independent de quota entitat | Retorn/traspàs de l'alumne sense afectar l'entitat. |
| E08 | USOC entitat amb factura i quota nativa, decisió fiscal pendent | Previsualització i confirmació de rectificativa de l'entitat quan la causa i classificació siguin aprovades; no és saldo d'alumne. |
| E09 | USOC entitat amb resolució fiscal independent «sense efecte fiscal» acreditada | Autoritzar retorn total/parcial/zero segons resolució; zero no crea REFUND; si retorna, justificant natiu i ACK. |
| E10 | REGAL DEV amb dret i cobrament original acreditats | Retorn/assignació de romanent del dret, sense duplicar cobrament ni consumir saldo aliè. |
| E11 | Crèdit/compensació històrica real a DEV, origen i atribució fiscal conciliables | Retorn indirecte del graf i cobertura fiscal, amb mateixos UID. Si no atribuïble, bloqueig/revisió; no crear una arrel històrica ara. |
| E12 | Rebut mixt de compres diferents, assignacions fiscals prèvies parcials acreditades | Revisar arrels mixtes, assignació i devolució parcials, sense tornar a facturar o consumir la mateixa part. |
| E13 | Retorn tardà, baixa/canvi o cobrament amb incidència real d'ACK | Recuperar amb el propietari i registre canònic; no editar estats ni fabricar una fallada. |

## 4. Criteri d'acceptació i controls transitoris

- Cada escenari té evidència **abans/després**: ID/IDPAG, UUID de cas natiu, estat i versió, factura/rectificatives, CHARGE/REFUND i referències de prova (privades), lots, ACL, resultat de projecció i acció observada al modal. No publicar fitxers, claus, dades de pagament o justificants al repositori.
- Registre de resultats: `NO_PREPARAT` / `MATRICULA_IMPAGADA` / `CAS_NATI_PENDENT` / `PREPARAT_PER_PROVAR` / `PASS` / `FAIL` / `BLOQUEJAT_PER_DADES_O_GATE` / `CONDICIONAL_SENSE_INCIDENCIA_REAL`. PASS només amb execució a l'aplicació autenticada i contrast físic, no per SQL o merge.
- Només lectura (factura/consulta) pot provar-se independentment si UC007/UC080 i pins d'aprovació estan disponibles. Per escriptures: ACL d'apartats, actor, permisos de cas, HMAC, CSRF, flags transitoris existents i propietaris natius. Per UC028: importació de prova independent, custòdia privada, titularitat i límits de l'arrel. **No activar res**: si algun control no està disponible, no s'ofereix cap substitut.
- Verificar que repetir el diagnòstic no canvia res i que reexecutar una secció de 15 amb els mateixos localitzadors no crea més matrícules. No esborrar el lot amb SQL: mantenir traçabilitat i retirar únicament els accessos/test records pel procediment autoritzat després de les proves.

La preparació efectuada en aquesta revisió és el codi SQL i la matriu; el servidor INTRA DEV ha requerit sessió autenticada i no s'ha obtingut accés. No s'ha executat el lot físic ni cap operació fiscal, bancària o d'anul·lació.
