# EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41

**Data:** 04/11/2026, Europe/Madrid. **Estat:** ACORDADA la continuació de
la preparació completa i les proves locals; confirmat posteriorment R1 per
diferències per a baixes/anul·lacions amb retorn acreditat i la custòdia
exclusiva a GESTIO-DEV de les 121 factures SL de 2015, excloses de SIF.
Altres criteris fiscals pendents no queden aprovats.
**Font:** responsable del projecte, després del diagnòstic global de C40:
«POT SER QUE EN EL NOU DUMP QUE TE PASSAT HI HAGI NOVES FACTURES JA QUE EL
SISTEMA SEGUEIX FUNCIONANT. CONTINUA AMB AQUESTS PENDENTS I CONSULT'AM EL
QUE NECESSITIS».

## Abast i correcció de la conclusió anterior

L'encàrrec continua sent preparar tot el traspàs WEB/GESTIO/INTRA/SIF,
preservant el treball de #1410 i la propietat independent d'UC011/#870.
El paquet C40 de 65 absències GESTIO i 64 inputs ordinaris SIF és un
subconjunt; no resol tot el pendent històric SIF. **SUPERADA aquesta lectura
com a conclusió global de completitud**, no els resultats tècnics del lot C40.

El reconciliador propietari revisat, executat sense BD sobre els quatre CSV,
classifica 63.977 casos de backfill de claims, 494 absències en revisió
documental i una discrepància de components de numeració. Els 65 casos C40
estan dins dels 495 sense vinculació històrica per ID. Fora del lot hi ha
429 absències classificades i una discrepància; això no aprova 430 imports.
Els claims tenen un mecanisme canònic ja implementat: no són factures noves.

## Sistema original actiu i talls temporals

La responsable assenyala que el sistema original continua funcionant. Les
sis versions aportades continuen sent les identificades a GitHub i Drive;
els paquets de revisió posteriors no són dumps nous. Les dates documentals
del SIF aportat arriben al 12/10; les 65 C40 són del 13–28/10. Els altres
430 casos són anteriors, entre 2015 i setembre de 2026. Cal distingir
increment recent de buits històrics sense atribuir una causa no acreditada.

Data d'emissió, data d'exportació, ID màxim i `GENERADA` no són marques
fiables de modificació. El legacy pot modificar camps de registres existents
sense `updated_at`. El procediment final ha de comparar PK i contingut
complet amb exports coherents i tall d'escriptura; un delta només per ID/data
no acredita completitud. C37 conserva l'autoritat aprovada dels originals
només dins l'abast no fiscal. No habilitar UPDATE sobre factures històriques.

## Preparació completa amb les eines existents

Ampliar el mateix productor de material amb un perfil opt-in que cobreixi
els IDs originals sense enllaç o claim històric SIF explícit. Vincular-lo al
handoff tècnic existent amb SHA extern, les quatre fonts CSV, els dos
snapshots originals declarats i la igualtat de totes les identitats amb el
material original. Conservar els defaults C40 i la còpia administrativa
separada al mateix motor. No crear un reconciliador o writer fiscal nou.

El perfil produeix un inventari de buits d'identitat, no declara absència
material o elegibilitat: les exclusions antigues, coincidències alternatives
i numeracions incoherents es conserven en revisió. Reutilitzar el
reconciliador UC011 per qualificar-les; no deduir IDs de grups, NIF, noms
o fragments de claus idempotents. Una clau amb contingut diferent no es
sobreescriu. Els JSON ordinaris continuen sent inputs del builder existent,
amb actor PROCESS, HISTORICAL/NO_VERIFACTU i cobrament UNKNOWN.

**SUPERADA PER l'[aclariment posterior SL](#exclusió-sl-de-sif-i-custòdia-a-gestio-dev),
només quant a les 121 SL de 2015**, la formulació inicial «Les 121 factures SL
i els casos descrits antigament com duplicats no reben una aprovació o
exclusió fiscal nova per aquesta decisió. Acreditar la regla o consultar-ne
el tractament; conservar originals i identificadors».
Els casos descrits antigament com duplicats continuen pendents d'acreditar
o consultar, sense aprovació ni exclusió nova. Les dates documentals de
pagament posteriors a l'emissió requereixen revisió de
classificació/cobertura; no són dates invàlides ni permeten inventar
`INSCRIPCIO/ORIGIN` o posar un flag fals per passar els guards.

Els contextos de baixa es contrasten mitjançant les relacions documentals
explícites i es conserven tots els membres i candidats. No convertir
`FACTURA_RELACIONADA`, un grup de negoci, en FK a `factures.id`. El motiu de
negoci confirmat no tria automàticament tipus R1–R5 o mode fiscal ni prova una
devolució bancària executada. La classificació exigeix el criteri acreditat
que es concreta al punt R1 per diferències; altres supòsits continuen en revisió.

## Exclusió SL de SIF i custòdia a GESTIO-DEV

**Aclariment C41-SL-GESTIO-ONLY, ACORDAT EXPRESSAMENT el 04/11/2026 per la
responsable.** En resposta a la consulta sobre les 121 factures SL de 2015,
la responsable indica literalment: **«AQUESTES FACTURES LES IGNOREM PER AQUEST SISTEMA. LES DEIXEM NOMES A GESTIO-DEV»**.

**Regla i abast:** aquestes 121 factures originals queden excloses de la
projecció/importació a SIF i es conserven només a `gestio_dev.factures`, amb
els identificadors i valors originals. L'exclusió ha de figurar expressament
als inventaris i recomptes del perfil complet; no eliminar-les del material
original ni presentar-les com a factures importades a SIF. L'acord es limita
a aquest conjunt SL de 2015: no s'estén a futures factures SL, a altres
emissors ni als casos descrits antigament com duplicats.

**Motiu i alternatives:** la responsable escull conservar aquest històric
fora del sistema SIF. Queda superada, per a aquestes 121, la proposta de
mantenir pendent una consulta d'emissor/tractament fiscal per importar-les.
No inferir NIF emissor, IVA, exempció, base/total o arrodoniment a partir del
receptor o d'una plantilla ASSO. No s'aprova cap criteri fiscal SL nou.
També es descarten importar-les automàticament, esborrar-ne la custòdia
GESTIO o ampliar l'exclusió sense una altra decisió expressa.

**Evidència de custòdia:** comparació offline repetida amb el lector de dumps
existent i el contracte original de 24 columnes: 121 IDs únics d'origen i
121 IDs únics a GESTIO, 121 registres coincidents, 2.904 camps literals
exactes, cap absent, divergent o ID duplicat dins el conjunt. Per tant, als
snapshots aportats no cal copiar ni actualitzar aquestes 121 files. Això
no acredita l'estat actual del hosting ni garanteix exports futurs: el
procediment de tall haurà de repetir la comprovació sobre les fonts noves.
Es conserven fora de Git els originals, els casos i els comprovants privats
anteriors; el canvi de decisió no en reescriu l'històric.

**Traçabilitat i estat:** ampliació de la mateixa C41 a la continuació de
#1410; productor `prepare_uc011_material_handoff.py`, comparador existent
`reconcile_administrative_invoice_history.py` i dependència UC011/#870.
DOCUMENTAT en aquesta branca, pendent d'integració; la implementació de
l'exclusió explícita i la requalificació dels perfils afectats són passos
posteriors. La comparació de custòdia està executada offline, sense connexió
a BD. No s'acrediten aplicació a DEV, verificació del hosting ni desplegament;
el writer propietari, els guards i el ledger es conserven.

## Criteri R1 per diferències confirmat expressament

En preguntar «Per a les rectificatives de baixa/anul·lació amb retorn de
diners, teniu validat el criteri fiscal R1 per diferències?», la responsable
respon: **«Sí, tenim validat R1 per diferències per a aquests casos»**.
La pregunta explicava que es conserva l'import rectificat negatiu, sense
executar devolucions ni reemetre factures. Aquesta és la font expressa del
criteri, no una aprovació deduïda d'un signe, data o plantilla.

Aplicar R1/DIFERENCIES només als casos que acreditin aquest supòsit de
negoci i l'original que es rectifica, amb els imports originals conservats.
No estendre-ho a tota sèrie R ni inferir anul·lació íntegra de qualsevol
import negatiu. Conservar la comprovació de rectificacions prèvies,
originals múltiples, identitats, emissor i cobertura: divergències o proves
insuficients continuen en revisió. La confirmació d'anul·lació íntegra del
cas documentat al suplement C40 no s'atribueix a tots els altres casos.

Preparar els inputs amb les eines UC011 existents i procedència real de
la política i del motiu documental. Cap revisor HUMÀ inventat, segona
emissió, pagament o devolució executada per aquesta preparació. El criteri
no activa circuits fiscals ni elimina els preflights del propietari.

## Identitats, dependències i versions

Les 81 files amb DNI de format no qualificat ja existeixen al WEB aportat
amb els mateixos ID/DNI, i el transport conserva tots els literals. El
preflight propietari les aïlla per ID original; no són 81 persones acreditades
ni files absents. Tancar el dubte de transport no aprova netejar, agrupar o
inventar identitats fiscals. La qualitat d'identitat es manté en revisió.

La correcció de lineage UC011 es prepara contra la font propietària exacta,
amb patch i proves privats per a revisió: no es copia un importador a #1410
ni es modifica unilateralment #870. Una qualificació del builder pur no
qualifica el writer, els nous CLI ni totes les seves dependències. No adoptar
un HEAD nou només perquè sigui més recent.

Consolidar a la branca de treball el tall de main revisat conservant tots
dos historials, la nova decisió INTRA i totes les fonts immutables. La
separació INTRA `public/app` continua sent staging, sense autoritzar cutover.
Requalificar les evidències afectades; no reescriure els talls C39/C40 ni
reutilitzar els seus SHA com si fossin els de C41.

## Assaig complet i excepcions ja aprovades

Restaurar còpies descartables de les quatre BD, amb tots els registres i
valors originals, abans del DDL canònic. Reutilitzar els executors existents
per a estructura, UPDATE, INSERT, còpia administrativa, pauses, represa i
doble replay. Registrar comptatges, exclusions, FK i comparació de valors;
un assaig parcial o un ZIP íntegre no acrediten el recorregut complet.

**Es mantenen les excepcions expresses ja aprovades d'EXEC17 i EXEC20.**
La responsable ja va autoritzar els cinc noms de triggers dels passos
15/16/18 i les set substitucions atòmiques de CHECK dels passos
38/78/80/84/85/86/87, exclusivament en MySQL8 aïllat `migration_lab_*` amb
socket/UUID/versió verificats. El 76 continua sent no-op acreditat.
No cal tornar a demanar aquesta mateixa aprovació. Les formulacions generals
de «cap DROP» dels resums posteriors no són una revocació expressa d'aquells
acords delimitats. No ampliar noms, fonts, vectors o àmbit; cap DROP TABLE,
TRUNCATE, altres DROP, seeds, GRANT/REVOKE o registre manual del ledger.

MigrationRunner conserva ordre contigu, lock, guards, preflight i registre
natural després del postflight de cada fitxer. Restaurar una còpia íntegra
del ledger original de snapshot no és marcar manualment passos nous.
Les proves de laboratori no autoritzen SQL a DEV/producció.

Els exports reals del laboratori conserven noms físics i procedència.
Ampliar de manera acotada els parsers existents per llegir l'exportador
oficial, amb proves dels formats antics i nous; no fabricar DDL, reescriure
dades o modificar reports per obtenir PASS. El postflight de laboratori ha
d'explicitar mapatge físic i UUID declarat, mantenint en false la certificació
de servidor/hosting, autoritat d'aplicació i estat global de migració.

## Lliurament i límits

Versionar codi, contractes, guia i agregats. Conservar dumps, deltes, casos,
patchs de dades, payloads i evidències personals fora de Git i de carpetes
públiques. Congelar i comprovar pins abans/després de cada assaig; separar
les proves C40 de les C41. Les classificacions READ/quarantena aprovades a
C40 no es tornen a presentar com a decisions pendents.

Cap SQL, incloses lectures, sobre les BD reals; cap factura històrica
modificada/reemesa, cobrament o devolució nous, registres AEAT o hashes
fiscals nous, activació, desplegament o merge a main. DOCUMENTAT,
IMPLEMENTAT i PROVAT LOCALMENT s'acrediten separadament de l'aplicació i
del resultat efectiu al hosting. No declarar tot migrat amb revisions obertes.
