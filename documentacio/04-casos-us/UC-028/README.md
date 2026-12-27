# UC-028 — Registrar una devolució

**27/12/2026 — Revisió de bloquejos DEV FAC-044:** [decisió i evidències](../../05-proves-i-evidencies/INTRANET/2026-12-27-fac044-bloquejos-dev.md). Paquet efectiu PAY/WEB generat localment; compatibilitat de migració UC116 i conservació només amb propietari natiu. Mode transitori, flags intactes. MySQL 8 real i acceptació DEV pendents; no es modifica el contracte fiscal o econòmic.

**ESTAT VIGENT — DESENVOLUPAMENT COMPLET A MAIN.** PR [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390) fusionada a `main@fdd153e718d26932e68f174e4d3a111dc6ae79c6`, amb comprovació dels blobs i de l'arbre integrat. [Certificació postmerge](08-verificacio-integracio-main-2026-10-28.md). Els estats «en candidata», «no merge» o «no complet» que figuren en l'històric són **SUPERATS PER aquesta verificació**, no descriuen el codi actual. Proves d'entorn/acceptació i activació continuen pendents a #1396; **DESPLEGAT: NO**.

**VIGÈNCIA — SUPERADA PER [dossier 07](07-tancament-desenvolupament-2026-10-28.md):** el bloqueig #903 de REFUND indirecte s'ha resolt dins el seu front propietari i el mateix hunk s'ha promocionat a #1390. **DESENVOLUPAMENT COMPLET EN CANDIDATA**; la certificació A MAIN exigeix verificar la fusió. Els estats «encara no complet» posteriors són història. Proves d'entorn ajornades a #1396.

**Auditoria nova: 28/10/2026.** Baseline revisada: `main@ebc252d5fbe687741405b14262c1feddb821b272`.
**Continuació de desenvolupament: PR #1390, sense merge.** El canal general,
la font acreditada i el seu productor independent, la proposta/confirmació,
el registre amb N trams, el consum de saldo i la comunicació recuperable ja
tenen implementació i proves pròpies en candidata.

**Estat històric (SUPERADA PER dossier 07): DESENVOLUPAMENT ENCARA NO COMPLET.** Queda una dependència de
codi demostrada en el repositori compartit propietat de #903: els consumidors
futurs encara rebutgen una sortida REFUND de procedència indirecta. UC028
detecta aquesta incompatibilitat i desfà tota la confirmació. No es confon
aquesta mancança amb les proves d'entorn ajornades a #1396, ni es dona la UC
per acabada perquè el dossier o les suites locals siguin correctes.

## Contracte revalidat

UC-028 registra al SIF una devolució econòmica sobre una factura existent. No ordena el retorn al banc i no acredita, per la sola existència de `payment_transaction.ESTAT=CONFIRMED`, que el banc l'hagi executat. La classificació fiscal i una eventual rectificativa són UC-074/005; registrar el retorn no emet factura, número fiscal, hash o registre AEAT.

El canal general exigeix una atestació independent de la sortida real, el
beneficiari i els orígens. Persisteix un `REFUND`, assignacions `INVOICE_REFUND`
agregades per factura i N sortides/consums exactes. Un crèdit monetari es
consumeix sense crear un segon `REFUND_EXIT` sobre la inscripció ja debitada
per `CREDIT_CREATE`. La procedència pot seguir traspassos o compensacions fins
al CHARGE original; la nova sortida indirecta té el bloqueig compartit indicat.

Una referència/clau reutilitzada exigeix coherència econòmica i de prova. El
canal auditat conserva `REQUESTED` i el resultat terminal; els efectes
econòmics i el terminal correcte comparteixen transacció. Un error de
procedència no pot deixar una devolució parcial encara que el consumidor
capturi l'error i confirmi altra feina.

Fonts aplicades, sense nova regla de negoci o fiscal: [AGENTS](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), entrades «Fase 5» de 05/06 i «Fase 11 devolucions manuals» de 12/06, `DEC-UC086-IMPLEMENTACIO-2026-10-26-01` i [UC006/T006-06 i gate 4](../UC-006/03-proves-evidencies-i-gates.md). El rebuig de Redsys sense font autoritativa ja existeix al consumidor de canvi de curs de main.

## Desenvolupament nou de la continuació

- Eina offline independent d'atestació, lector/verificador i custòdia privada
  immutable. PAY només rep claus públiques, atestació i justificant; no signa
  la prova que ha d'acreditar ni executa el banc.
- Entrada Intranet `/alumnes-devolucio-sif.php`, AJAX POST i API HMAC PAY
  `/api/payments/refund-registration.php`, amb rols, sessió/ACL, origen i CSRF.
- Workflow amb `preview_refund`, `confirm_refund`, `refund_status` i
  `queue_refund_notice`, cas/hash/TTL, autorització de servidor, errors i
  recuperació del mateix resultat després d'un ACK perdut.
- Una transacció per al retorn complet: N factures/inscripcions, titular i
  consentiment, procedència monetària, consum de crèdit, claims, journal,
  event operatiu i terminal. Preserva altres pagadors i evita consum duplicat.
- Lectors additius dels productors canònics CourseChange i Cancellation:
  vinculen els moviments sense scopes i els crèdits `BILLING_PARTY` amb el
  cas aprovat, la decisió, les factures i els efectes. El dret econòmic sobre
  cada UUID de crèdit procedeix de l'atestació, mai del NIF fiscal. Les
  empremtes de les fonts consumides queden fixades al resultat `COMPLETED`.
- Outbox postcommit, contacte verificat, plantilla mínima, worker privat
  exclusiu i recuperació de transport sense repetir diners o correus amb
  resultat incert. Abans del claim i abans del transport es comproven el
  rebut complet, totes les assignacions, claims, procedència i empremtes;
  el transport s'executa fora de la transacció de lectura.
- Manifest additiu PAY/Intranet amb dependències i frontera pública/privada;
  eina de signatura fora dels canals. Plantilles inertes, cap DDL nou.
- Reproducció executable del bloqueig #903/#739 i proposta acotada per al seu
  owner, no aplicada al fitxer compartit.

## Correccions inicials que es conserven

- `ManualRefundService`: la sortida de fons i la procedència passen al callback `afterPersist` de `PaymentService`, dins els savepoints existents de creació i reús. Es respecta la transacció/connexió del consumidor i es reutilitza `TransactionRunner` quan el servei posseeix la transacció. `BEGIN`/`COMMIT` no confirmats no retornen èxit ni provoquen una repetició automàtica.
- `ManualRefundActionService`: l'entrada manual rebutja `method=REDSYS` amb 409 dins el gateway auditat, perquè no té lector d'evidència autoritativa del proveïdor. Una referència o un booleà no el substitueixen. També rebutja el replay manual Redsys: cal consultar/reconciliar el moviment existent, sense crear una altra clau per esquivar el rebuig. El builder i el servei intern continuen disponibles per a consumidors que verifiquin l'evidència.
- Prova i runner UC-028 nous; els tests d'integració que porta #1338 es preserven. No s'editen `PaymentService`, `TransactionRunner`, el repositori de fons ni els executors propietat d'altres PR.
- Dossier, recorregut, procedència, dependències i evidència abans/després. Cap promoció del writer llegat.

## Dossier

- [Auditoria, recorregut, recuperació i pendents](01-auditoria-recorregut-2026-10-28.md).
- [Matriu de consolidació i comparació amb origen](02-matriu-consolidacio-2026-10-28.md).
- [Proves, logs, SHA i límits](../../05-proves-i-evidencies/UC-028/2026-10-28/README.md).
- [Desenvolupament, matriu de cobertura i bloqueig de codi](03-desenvolupament-recorregut-complet-2026-10-28.md).
- [Comunicació i recuperació](04-comunicacio-recuperable-2026-10-28.md).
- [Font acreditada, rutes i operació](05-font-acreditada-i-operacio-2026-10-28.md).
- [Procedència monetària i compatibilitat compartida](06-procedencia-monetaria-2026-10-28.md).
- [Compleció i extracció del front propietari](07-tancament-desenvolupament-2026-10-28.md).
- [Certificació postmerge a main](08-verificacio-integracio-main-2026-10-28.md).
- [Proves de la continuació, manifests i publicació](../../05-proves-i-evidencies/UC-028/2026-10-28-development/README.md).
- [Productor independent i proposta al front #903](../../../tools/uc028/README.md).
- [Execució de l'encàrrec de compleció](../../../00-control/01-governanca/EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02.md).

## Vigència de la documentació anterior

Es conserven la [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-028.md) i l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-028-registrar-devolucio.md); no s'han promocionat íntegrament.

**SUPERADA PER `EXEC-UC028-AUDITORIA-CONSOLIDACIO-2026-10-28-01`, només en els punts revalidats:** la descripció del nucli com a incapaç de registrar sortides per inscripció, comparar el payload idempotent o limitar el consum als lots de la mateixa factura: aquestes peces existeixen a main i s'han rellegit. També queda superada l'afirmació que només hi ha classes sense cap consumidor: CLI, baixa, canvi de curs i cancel·lació USOC tenen wiring identificat.

**SUPERADA PARCIALMENT PER `EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02`, en
branca:** la manca de codi del canal general d'operador/recuperació, font
acreditada executable, proposta versionada i notificació general. La lectura
de procedència indirecta i el consum monetari de saldo també tenen codi propi.

**SUPERADA PARCIALMENT PER la continuació dels lectors de productors:** l'absència
de lector UC028 per a canvis ordinaris i cancel·lacions ja acreditats. Es
reutilitzen els productors actuals sense editar-los. Això no completa altres
consumidors compartits ni crea bindings o drets que no constin a les fonts.

**No superats:** compatibilitat de la sortida indirecta amb #903; limitació
separada del consumidor `CREDIT_CREATE` amb scope davant traspassos ordinaris
sense scope, reproduïda fins i tot sense retorn previ (#739/#927); defectes
específics #905/#1295; classificacions fiscals o vinculacions no acreditades;
prova bancària/dades/identitats reals i qualificació d'entorn. La instrucció
genèrica de la fitxa històrica sobre «emetre factura
abans de cobrar si no existeix» no s'aplica a UC-028: aquest servei exigeix
factura existent i no crea una venda per registrar una devolució.

## Estats separats

| Dimensió | Estat d'aquest lot |
| --- | --- |
| DOCUMENTAT | Sí, abast revalidat i fonts fixades. |
| IMPLEMENTAT A MAIN | Nucli i consumidors enumerats al dossier; les correccions d'aquest lot encara pertanyen a la candidata. |
| IMPLEMENTAT EN BRANCA | Correccions inicials i recorregut nou descrit als dossiers 03–06; proposta d'adaptació #903 sense aplicar al fitxer owner. |
| DESENVOLUPAMENT COMPLET GLOBAL | No. El lector dels productors està implementat; el bloqueig compartit #903 continua reproduït i no és només QA. |
| PROVAT | PHP natiu amb PDO/transport simulats i navegador HTTP loopback amb sessió/SIF sintètics. Recompte, ordres i límits a l'evidència. |
| DEPENDÈNCIA REPRODUÏDA | FAIL del consum posterior a REFUND indirecte, tant a main com al cap revisat de #903; el guard UC028 impedeix confirmar-lo. |
| CI REMOTA | Resultat del SHA publicat a l'evidència. La primera publicació va tenir 14 workflows FAIL / 18 jobs sense passos; cap PASS inferit. |
| VERIFICAT AL HOSTING | No; SQL, locks, HTTP entre hosts i proveïdors pendents. |
| DESPLEGAT | No. Sense merge, FTP, migracions, flags ni serveis externs. |

La [issue #1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396)
recull exclusivament la validació posterior a la publicació i a l'accés d'entorn.
La dependència de codi té traça separada a
[#739](https://github.com/orgmeriemprismacat-del/verifactu/issues/739) i al dossier 06.
