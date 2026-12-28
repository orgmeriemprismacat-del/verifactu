# DEC-CUR010-CONCURRENCIA-FAMILIA-2026-12-28-01 · Continuació del servei PHP compartit

**ACORDADA expressament per Meriem el 28/12/2026:** «acaba d'adaptar tots els escriptors llegats i els circuits PACK, GRUP, USOC i REGAL al servei centralitzat PHP i elimina la dependència dels triggers i les rutines SQL. integra-ho amb el main, en mode transitori, sense flags ni simulacions.»

Continua DEC-CUR010-CONCURRENCIA-PHP-2026-12-28-01. No modifica la política econòmica, ACL, connexions, mode transitori ni autoritat HMAC. No s'autoritza cap DDL, flag, GRANT o desplegament.

## Implementat en aquest increment

- INTRA `withCommercial`: amb els locks de totes les edicions ja adquirits, verifica el marcador exacte de l'arrel i l'absència de marcadors de les edicions germanes (inclòs orfe sense arrel SIF), abans i després del pas.
- PAY: mateix control a cada checkpoint del lease comercial (consum HMAC i coordinador intern). Una edició germana amb marcador o sense pare verificable no pot participar en aprovació, ACK o reserva FAC044. No adopta cap altra arrel.
- Escriptor acadèmic especialista INTRA: comprova marcadors i pare amb FOR SHARE dins la transacció abans de bloquejar la matrícula, i comprova ownership del mutex lifecycle al mateix PDO; conserva journal, prova d'aprovació, mutació CAS i readback.
- Escriptor directe d'identitat `IntranetStudentIdentityWriter`: amb la barrera DEV existent, resol l'edició de la matrícula, obté el mutex canònic abans de la transacció i revalida el scope amb la fila bloquejada abans de l'efecte. OFF no afegeix operacions. No canvia cap trigger d'identitat ni l'autoritat de correcció.
- Correcció de captura Throwable del readiness natiu PAY (namespace).

## Límit explícit: NO GO sense triggers encara

La inspecció del catàleg `intranet/app/Intranet.php` troba 50 línies amb UPDATE/INSERT/DELETE de les taules inscripcions, curs, regal o respGrups. No equival a 50 escriptors operatius independents; alguns estan bloquejats o substituïts. Cal qualificar els call sites i transaccions concretes. Exemples: `insertRegInscCanvi`, `updEdicioCursos`, `updEstatCurs`, `updInscDadesPersCerca`, `updInscDadesPersInfo`, `updPujadaAO`. Els wrappers mysqli antics retornen statements executables i exposen la connexió pública; no són una frontera transaccional universal. Resten portals, scripts/crons, projeccions d'identitat vinculades i escriptors físics externs. No es pot provar exclusió de SQL manual amb el compte compartit mitjançant un GET_LOCK PHP.

No es retira el readiness de triggers/rutines ara, ni es declara disponible l'anul·lació sense aquestes garanties. Alternativa descartada: fer passar readiness només per existència del marcador/taules o bloquejar totes les mutacions legacy globalment mentre hi hagi una arrel pendent (regressió no autoritzada). La retirada exigeix inventari tancat, adaptar els escriptors efectius i confirmar operació amb dues sessions reals de MySQL, recuperació i replay abans de treure la protecció física. No instal·lar automàticament els triggers contra la preferència de Meriem.

## Evidència

Lint PHP WASM dels fitxers canviats; contractes locals de marcador PHP, família comercial PAY, HMAC, ingress especialitzat, compatibilitat i fence: PASS. Fixtures de contracte no són execucions de negoci ni acreditació física. Prova unitària de gate OFF/ON només en procés local, cap canvi de runtime. MySQL real, HTTP, Moodle, SMTP i desplegament DEV/PRE/PROD NV.
