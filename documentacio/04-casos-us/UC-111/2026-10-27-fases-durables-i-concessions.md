# UC-111 #1109 — fases durables de Secretaria i concessions

27/10/2026 (Europe/Madrid). Continuació de `b82a23e77` amb main
`1232ce6906fa06949d88aa495093e66599af4a8a`, sense noves fonts o regles comercials.
[Encàrrec i restriccions](../../../00-control/01-governanca/DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03.md).

## Problema corregit

Després d'integrar els cinc fronts, encara hi havia camins que ignoraven un
retorn fals de PDO. Un BEGIN fallit podia deixar continuar escritures fora de
la transacció pròpia; un COMMIT fals podia donar una resposta positiva de fase
durable, notificacions en cua o concessió. El projector i el productor de
notificacions només refusaven una transacció SIF aliena, sense comprovar WEB.

Ara journal, projector, productor de notificacions i servei de concessions
comproven BEGIN i COMMIT, també en replay. Comproven cada prepare/execute abans
d'interpretar les files o confirmar la fase. No depenen exclusivament de
PDO::ERRMODE_EXCEPTION. Les lectures que exigeixen un únic resultat rebutgen
duplicats. El journal exigeix una fila afectada en INSERT/UPDATE i conserva
els seus locks i condicions d'estat previs.

Les fases que observen WEB rebutgen una transacció aliena oberta abans de
llegir o obrir la transacció SIF. Aquesta comprovació de PDO no substitueix
Performance Schema ni proves d'aïllament/repetibilitat en MySQL real. No s'ha
afegit cap SET, COMMIT o ROLLBACK a WEB.

Un COMMIT fals o una confirmació perduda sempre produeixen error, mai èxit.
Si PDO informa que la transacció ja és tancada no es fabrica un rollback.
Un intent de rollback no demostra que un commit incert no s'hagi produït:
cal consultar/reconciliar la font amb una connexió vàlida abans de reintentar.
No s'afegeix cap reintent automàtic ni s'altera el recovery de stage/ACK.

## Concessions i dependència compartida

`NovicePromotionGrantReconciler` comprova prepare/bind/execute de la selecció.
Un error tècnic 503 es compta com error, i un conflicte 409 com conflicte. Si
un candidat deixa la connexió dins d'una transacció, el lot s'atura abans del
candidat següent i la CLI informa que no s'ha completat. El servei de concessions
només pot recuperar un guanyador de la restricció UNIQUE després d'un rollback
confirmat; un altre origen continua impedint una segona concessió a la persona.

`NotificationOutboxRepository`, compartit amb altres UC, comprova la lectura i
l'INSERT i exigeix cardinalitat única de la clau d'idempotència. Es preserven
el contracte, la normalització, el payload, el tractament de duplicats SQLSTATE
23000 i l'absència de SMTP. La suite incorpora les regressions existents UC019
de notificacions i límit de request, i UC002 de comprovants manuals. El doble
UC019 ara representa també fetchAll() per al mateix conjunt de resultats, sense
canviar cap asserció de negoci.

No hi ha fitxers nous de runtime per afegir al manifest PAY: totes les classes
corregides ja hi figuren. L'inventari de les 73 fonts conserva els blobs previs
i registra els tres destins de dependències corregits després de la integració.

## Proves executades

[Ordres, stdout i blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-27-fases-durables-i-concessions-offline.txt).
Contenidor sense xarxa, fonts i binaris només lectura. Suite única completa,
exit 0 amb el main indicat:

- **156 lints PHP**; **27 runners WEB**, **15 SIF UC111**, **9 Intranet**, **1
  portal**, deu regressions PHP compartides i tres contractes Node.
- Nou runner real de journal/projector/outbox/servei i reconciliador de
  concessions: **726 comprovacions PASS** amb PDO simulat. Inclou aprovar i
  denegar, creació i replay, cada fallada de prepare/execute, BEGIN fals,
  COMMIT fals amb transacció oberta o tancada i confirmació perduda, CAS sense
  fila, fonts ambigües, WEB/SIF aliens oberts, guanyador concurrent simulat i
  interrupció del lot després d'un rollback fallit.
- Regressions compartides: UC019 outbox **16 PASS**, límit de request **6 PASS**,
  UC002 comprovant manual **45 PASS**. S'executen amb el repositori outbox real.
- Es reexecuten els **132 mètodes de domini/unitat**, stager **54**, composició
  HMAC **63**, lector recovery PAY **65** i tota la resta de suites anteriors.
  Storage **11 PASS / 0 SKIP**, amb cursa de fitxers sintètics en dos processos.
- `bash -n`, parseig YAML del workflow i comprovació de blobs/inventari executats.

No sumar les comprovacions repetides com a cobertura independent. El primer
runner nou passà 656 comprovacions; s'amplià a 726 amb COMMIT fals ja tancat i
recuperació de guanyador. La primera suite ampliada fallà en el doble UC019 que
no admetia fetchAll(); corregit i repetit el conjunt complet amb exit 0.

## Estat i límits

DOCUMENTAT / IMPLEMENTAT / PROVAT OFFLINE al perímetre indicat. La CI remota
del nou HEAD s'ha de consultar després de publicar; no s'infereix PASS dels
resultats locals. Les proves PDO no simulen un servidor MySQL ni acrediten
durabilitat, deadlocks o competència entre dues connexions reals.

Els cinc fronts integrats continuen amb una sola implementació canònica.
Secretaria HTTP conserva el **503 incondicional**, i els gates segueixen OFF.
Qualificació de BD/Performance Schema/índexs/permisos, rols i claus, arrels
privades, límits/retenció, HTTP/TLS entre dominis, CLI positiva amb BD i cutover
segueixen pendents. Cap DDL, desplegament, SMTP, Redsys, concessió, factura,
operació fiscal real o merge a main. HOSTING / E2E / DESPLEGAT: no.

La resolució d'identitat, preu i IVA de #1173 es manté: DNI/NIE complet,
snapshot original del calculador servidor i EXEMPT/0.00/E1 aprovats. Aquesta
continuació no reobre les regles del saldo ni demana una altra dada comercial.
