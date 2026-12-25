# CUR-010 · Concurrència WEB i propietaris especialitzats (25/12/2026)

Estat: **candidat de codi**, mode transitori preservat. No s'activa cap flag i no s'executa DDL, operació real, correu ni desplegament.

## Frontera durable

El propietari privat DEV reclama el marcador de l'edició en WEB sota el lease SIF existent abans de crear l'arrel i congelar el cens. La barrera de fila compartida pels triggers obliga els escriptors anteriors a acabar abans de congelar el cens i exclou els posteriors. El marcador és un mirall del request original; no és un segon journal ni una autoritat fiscal. Només l'absència acreditada de l'arrel o la prova terminal del ledger SIF permeten alliberar-lo. Un error/reinici parcial conserva l'exclusió; la recuperació és del request original, no crea una arrel nova. La composició continua exigint les ACL i gates existents.

La candidata `web/database/schema-candidates/2026_12_25_cur010_admission_fence_dev.sql` cobreix inserts, updates, deletes directes sobre inscripcions i canvis de curs/edició; protegeix dades acadèmiques, identitat i econòmiques, no autoritza mutacions fiscals. L'excepció acadèmica UC006 es vincula al journal de la baixa original. Accés privat al marcador: SELECT de les dades necessàries, UPDATE limitat a CUR010_ADMISSION_REQUEST i EXECUTE de la funció de prova; mai concedir TRIGGER/DDL al procés. La funció verifica presència, tipus de triggers i motor, no el hash del seu cos ni els grants. El DBA ha de verificar cossos/definers i precedència dels triggers existents, índex únic d'edició, col·lacions, columnes i grants reals (incloent finalitzador), comptes sense privilegis d'eludir l'exclusió i arrels pendents abans d'instal·lar. No aplicar-la a PRE/PROD com si fos una migració aprovada. Les insercions noves en edicions anul·lades també queden bloquejades; cal qualificar els imports històrics.

Ingressos natius del mutex SIF: bescanvi REGAL (incloent reconciliació de l'entrega), execució d'anul·lació USOC, canvi de curs USOC amb origen/destí, emissió de factura d'entitat USOC, canvi del pagador GRUP. Es conserva el replay terminal validat pel propietari original. Els checkouts/callbacks originals CURS, PACK, GRUP i USOC alumne, cobrament entitat i cobraments transitoris ja protegits no es reimplementen.

## Propietaris especialitzats i límits

El lector de fets diferencia PACK, GRUP, USOC, REGAL i vinculació compartida ambigua. El planificador retorna SPECIALIST_REVIEW_REQUIRED, sense convertir-los en UC006 ordinària ni resoldre el root per inferència. Els fills ordinaris independents encara poden avançar. El resultat mostra el propietari que requereix revisió.

| Supòsit | Handoff de negoci pendent |
| --- | --- |
| PACK | Atribució exacta al participant/línia, aprovació de repricing/deute/devolució i política del rebut compartit; ACK acadèmic, FAC044 i comunicacions del fill. |
| GRUP | Atribució i decisió econòmica del participant en rebut compartit, titularitat/pagador, efecte sobre altres participants; ACK del fill i comunicacions. |
| USOC | Autorització de cadascun dels dos pagadors (alumne/entitat), rectificació o devolució exactes i ACK acadèmic/FAC044 al root. L'endpoint existent no substitueix el productor/handoff massiu. |
| REGAL | Acreditar dret consumit, comprador vs beneficiari i vinculació fiscal original; decisió explícita sobre reactivació del dret o devolució; ACK del fill i comunicacions. No inferir el tractament pel preu zero. |

No es considera complet el circuit d'anul·lacions especialitzades. No es declara que tots els escriptors concorrents estiguin qualificats: resten escriptors sobre altres taules (p. ex. regal), cascades/DDL/TRUNCATE, integracions Moodle i processos directes fora del perímetre, permisos reals i revalidació del postcommit de cada propietari.

## Validació

Proves PHP de fake PDO: barrera abans del cens, crash/orfe/recovery/lease perdut; locks natius i canvi de la matrícula; classificació dels especialistes i no bloqueig dels fills independents. Lint PHP i JS. MySQL 8 real no executat: provar dues connexions escriptores independents, commit anterior/entrada posterior, canvi origen/destí, bloqueig de marcador, rollback, deadlock/retry i recuperació del request original, grants diferenciats, garantia del journal i finalitzador, amb flags OFF fins a acceptació expressa. HTTP autenticat, cues FAC044, Moodle i SMTP reals NV.

