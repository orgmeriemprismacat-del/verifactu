# DEC-CUR010-UC006-AUTORITAT-ARREL-2026-12-28-01

Data: 28/12/2026. Abast sol·licitat per Meriem: revisar el circuit d'anul·lació fins al final i trencar el bucle de retests, mode transitori, integració main, sense activar cap flag. Correcció tècnica de composició/autorització; no és una nova decisió fiscal ni modifica cap permís individual.

## Evidència i diagnòstic

DEV: OWNER_STEP · PREVIEW_UNAVAILABLE_OR_EXECUTION_BLOCKED · OWNER_PREPARE_CANONICAL_HANDOFF · matrícula 124553 · EnrollmentCancellationWorkflow.php:74 · ref 6f5d308484a4bb63. El workflow ja arriba a l'API UC006 i rep una resposta que no acredita l'operació. La línia compartida no identifica l'HTTP ni la causa PAY exacta. La revisió del codi identifica dos salts d'autoritat redundants per a la baixa massiva: l'API de baixa individual requerint llista de rols d'UC006 independent; la revocació/consulta original del pagament requerint ACL d'administració manual d'enllaços. El propietari CUR010 ja verifica ACL, arrel/actor, cens, lease i admissió. No es pot inferir que el primer 409 actual fos necessàriament un d'aquests permisos.

## Resolució

- El coordinador INTRA aporta exclusivament el context privat scope/lease del propietari actiu per a les crides UC006 i enllaç CURS. Sense camps del formulari ni credencials noves. PAY comprova independentment l'ACL real de l'estat de cursos, MySQL DEV, els dos locks, marcador d'admissió, arrel i digest, child ordinari, referència original, journal WEB i estat/fase. L'enllaç comprova també IDPAG i només WITHDRAWAL després de baixa X. Cap accés a especialistes via UC006. Autorització individual sense context conserva l'ACL i la configuració anterior.
- La preparació, recuperació, decisió i ACK acadèmic/avisos utilitzen els mateixos executors existents. Execute genèric només zero amb la decisió exacta; pagats sempre per l'aprovació UC006 especialitzada, gate existent, conciliació, rectificació i reserva FAC044. No ampliar grants FAC044: conservar la seva ACL real. L'autoritat de la baixa de lot revalida la ruta CUR010, no la d'un formulari individual; només si falta nom opcional al perfil s'utilitza l'identificador autenticat real al registre privat, no una signatura fictícia. Les notificacions individuals del fill segueixen suprimides.
- Error segur de PAY amb acció, HTTP, origen de la condició (no ensure/guard compartit), log i diagnòstic Developer. Només un 404 tipus CASE_NOT_FOUND és absència segura del cas; errors i conflictes econòmics no són ACK ni es reintenten a cegues. Sense nous flags, SQL, cron, moviments ni bypass de controls fiscals.
- Alternativa descartada: afegir rols ficticis, activar gates, canviar ID de petició, forçar baixa o assumir resolució de fons sense proveïdor.

## Evidència, estat i FTP

IMPLEMENTAT: 14 fitxers runtime (10 INTRA, 4 PAY), prova nova de 27 contractes de frontera, 16 suites PHP, Node i lint PHP locals PASS; prova específica de la composició, rebutjos d'identitat, fase, cens/circuit, zero vs pagat, revocació i comunicació. MySQL/HTTP i E2E DEV, SMTP, FTP, CI completa, PRE/PROD NV; no s'han fet anul·lacions de prova reals ni moviments. Desplegar PAY primer amb els quatre fitxers, després el bloc INTRA complet; recuperar únicament l'arrel original. No es declara GO operatiu fins a verificació DEV.
