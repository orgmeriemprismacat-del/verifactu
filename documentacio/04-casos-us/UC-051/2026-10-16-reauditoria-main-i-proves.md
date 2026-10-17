# UC-051 · Reauditoria acotada i proves reproduïbles — 16/10/2026

**Estat: PARCIAL / NO-GO PRE-PROD.** Auditoria nova, sense heretar PASS d'altres sessions. Cap merge, desplegament, FTP, migració, accés a BD real ni activació de flags.

## Fonts exactes i estat

- `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, reconsultat al final de la revisió; manifest dels blobs inspeccionats a [evidència JSON](evidencia-reauditoria-2026-10-16.json).
- #917 OPEN/DRAFT, `88847014ed728f15c038e2f35b82086c7a3f8a96`: dossier de callback, **només en branca**. Aquest annex el complementa; no el declara integrat ni el copia.
- #968 OPEN/DRAFT, head revisat `7deb46b6aa2fad0207d41b60f05c914b98fa2f86`: guard de fonts i endpoint, **només en branca**. S'amplia aquesta mateixa PR amb proves i evidències, sense implementació competidora ni canvi de runtime addicional.
- #919 OPEN, `28b2087bebbb1fdf6fcbfce132d128a05522f8bb`: operació de cua UC-052; #852 OPEN, `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506`: assumpció escolar. No donar-les per integrades.
- #960 CLOSED/no merged al registre de la PR, head `6cd21028fd1b7fd035997df1a6920db8c3d6a7f2`. **El codi de main inspeccionat ja valida DS_ORDER, EUR i terminal** i conté les regressions corresponents. L'estat de la PR font no equival a funcionalitat absent: preval el contrast del fitxer executable actual. No tornar a implementar aquest contracte.

Llegits AGENTS.md, README de repositori/documentació/SIF, plantilla PR, registre canònic, protocol de decisions, contracte de callbacks caducats, decisions de fraccionament, fitxa i UML històrics UC-051. Decisions aplicables: **DEC-REDSYS-2026-10-12-01**, **DEC-REDSYS-REVIEW-FIRST-2026-10-12-01**, **DEC-FRAC-2026-10-11-01/05**. No s'aprova cap regla fiscal, comercial o de devolució nova.

**Divergència de branca:** al tall, #968 té 2 commits propis i queda 247 commits darrere del main revisat. L'endpoint base de main continua sent exactament `5cb65378b29414193b3838c38bc632db09faf798`; el candidat és `6509dc1ab6992e3318d3a03dfc6dd5106f45c9b7`. Guard, excepció, autoload, validador de signatures i tests de signatura contrastats per contingut. Això valida el delta selectiu, **no la integrabilitat completa de la branca**. No s'ha fet merge/rebase ni absorció d'altres fronts.

## Recorregut real i errors

| Entrada / situació | Persistència i sortida observades al codi de main | Recuperació / límit |
| --- | --- | --- |
| POST `/api/redsys/callback.php` | Valida MAC V1/V2 i merchant; lock per DS_ORDER; journal `redsys_signed_callback_evidence` en transacció independent | Signatura invàlida: error abans de custòdia fiable; error de BD/lock: resposta d'error, no afirmar recepció bancària |
| Clau V1 retirada configurada | Evidència marcada REVIEW_REQUIRED des del primer commit; incidència, sense passar al servei modern | Conciliació humana; no restaurar el callback fiscal antic |
| Primera autorització coherent, PENDING vigent | `redsys_notifications` VALIDATED i `redsys_callback_queue`, mateixa transacció del receptor | Només és encolament; no prova factura, CHARGE, PDF o correu |
| Primera autorització caducada, data malformada o estat no PENDING | REVIEW, intenció REVIEW i incidència idempotent; cap job nou | EXPIRES_AT NULL històric no caduca per si sol; no desbloquejar REVIEW automàticament |
| Denegació bancària | Notificació ERROR; cap job nou | Un altre intent amb ordre diferent requereix el preflight del canal; la denegació no genera fons |
| Replay equivalent | Repositori retorna DUPLICATE i consulta el job existent, sense recrear-lo si manca | La caducitat posterior no desfà una autorització prèviament acceptada; manca de job exigeix diagnòstic |
| Ordre absent, mismatch o contradicció | Rollback canònic i quarantena/incidència segons motiu; evidència signada anterior conservada | No autoritzar settlement ni devolució només pel fet de tenir evidència |
| Worker | `process-redsys-callback-queue.php` injecta dispatcher/handlers; lease, mateix lock DS_ORDER i `assertWorkerMaySettle` abans del processador | Reintents/incidència i resultat terminal són frontera UC-003/052; no executar worker aquí |
| Dues DS_ORDER per una inscripció CURS | Poden superar el receptor; `RedsysCourseSettlementHandler` serialitza per inscripció, recupera rebut de la mateixa ordre i compara confirmats + rebut amb contracte | No evita per si sol dues autoritzacions bancàries. Concurrència real i conciliació del segon ingrés pendents |
| POST `/api/redsys/intents/create.php` | Main: HMAC/rol i PACK especialitzat, altres fonts al servei genèric. #968: guard posterior a auth/rol, anterior a construir creador | CURS/USOC_ALUMNE/GRUP/REGAL → 422; PACK conserva dispatch; deute de baixa conserva controls propis, no s'activen flags |

Documents fiscals, assignacions, projecció WEB, correus/outbox i AEAT es resolen aigües avall pels consumidors de cada canal. **No hi ha enviament SMTP/PDF/AEAT acreditat per aquesta UC.** Els correus legacy no s'han promocionat com a notificació SIF.

## Comparació i classificació del lot necessari

| Fitxer o conjunt | Classificació | Contrast i decisió |
| --- | --- | --- |
| Endpoint callback, servei, repositoris de notificació/intenció/cua/journal, validador de signatura | Ja consolidats a main | Hashes a l'evidència; preservats íntegrament |
| Worker, lock DS_ORDER i settlement CURS | Ja consolidats a main, verificació d'entorn pendent | Traçat el wiring i guards; no implementar una segona versió |
| `web/SifRedsysCourseIntentClient.php` (`5d448ab6b97cc2a29b5bbb4fba683176072099b6`) | Adaptat | Comparat amb `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` (`81b6a19ce97c2f03a161fc4fe894abb2c1cc044b`); manté via dedicada. Diferència de contingut no prova defecte |
| `web/realitzaPagamentAutomatic.php` (`25dec43354acb7d369650c93e8800129b2ee87d4`) | Adaptat; legacy condicionat | Comparat amb codi-drive PAY (`ac472b2073243441d1a74fcc7b7eb26e115da42d`) i original (`16400aaf2cd450391629a27af55cbbd1011a5bed`); main incorpora gates i validacions. Encara té escriptures legacy quan no hi ha tall/drenatge complet: **no afirmar retirada universal** ni activar els flags aquí |
| `original/web/realitzaPagamentAutomatic.php` i callback Drive | Substituïts com a autoritat del receptor SIF | Contenen vies fiscals i correus antics; no promocionar ni copiar secrets. Original/ i codi-drive/ intactes |
| Endpoint genèric + `RedsysGenericIntentSourceGuard` de #968 | Pendent d'integració de branca | Defecte cobert per la PR existent; ampliació de proves en la mateixa candidata |
| Dossier #917 i annex #968 | Pendent d'integració documental | Històrics preservats. «Sense EXPIRES_AT» i «duplicat sempre reencuat» **SUPERADES PER** les decisions i el receptor actual |
| Nous runners i evidència d'aquesta continuació | Adaptació de proves en #968 | Endpoint complet byte-idèntic, input/auth/storage simulats; runner específic de signatures reutilitza els tests existents |

No s'ha detectat cap fitxer legacy necessari per promocionar al receptor modern d'aquest lot. No és una auditoria global de tots els callbacks de tots els canals ni del desplegament real.

## Proves executades — PHP 8.3.6

| Ordre / prova | Resultat | Què acredita |
| --- | --- | --- |
| `php sif/tests/run-uc051-generic-intent-source-no-db.php` | PASS 10/10 | Regla de fonts i wiring textual de #968 |
| `php sif/tests/run-uc051-generic-endpoint-no-db.php` | PASS 17/17 | Executa fitxer complet amb input simulat: fonts prohibides no construeixen creador; dispatch PACK/deute, rol, auth, JSON i mètode; actor autoritatiu |
| Mateix runner amb endpoint main previ | FAIL esperat: 10; PASS: 7; exit 1 | Control negatiu: detecta l'accés indegut al creador. No és una prova de càrrec bancari |
| `php sif/tests/run-uc051-signature-offline.php` | PASS 10/10 | MAC V1/V2 sintètic, merchant, tipus d'operació, normalització i rebuigs |
| `php sif/tests/run-uc063-offline.php` contra fonts del main fixat | PASS 36/36 | Recuperació/idempotència i identitat exacta amb PDO simulat; no InnoDB |
| PHP lint de fonts PHP revisades i nous runners | PASS | Sintaxi; no dependències runtime completes |

La primera execució UC-063 en la còpia parcial no tenia UuidGenerator: 29 errors d'infraestructura local, 7 PASS. S'han recuperat UuidGenerator i CourseIntentSnapshotValidator del mateix main i repetit: **36 PASS, 0 FAIL**, sense tocar el codi per fer passar assertions. No presentar els errors de còpia incompleta com a regressió del repositori.

**NO EXECUTAT:** `run-redsys-callback-review-tests.php`/MySQL, concurrència, HTTP amb HMAC real, Redsys sandbox, journal/rollback real, SMTP, PDF, AEAT, hosting i CI remota. El runner d'integració exigeix BD de test i pot reconstruir dades: es manté ajornat sobre qualsevol BD real. S'han utilitzat còpies selectives per blobs perquè el checkout Git autenticat no estava disponible.

## Pendents per tancar funcionalment

1. Revisar i integrar selectivament #917/#968 amb autorització expressa, reconciliant els fronts compartits. No considerar-les main perquè aquesta auditoria ja tingui evidència.
2. MySQL efímer autoritzat: expiració/REVIEW/denegació/replay/contradicció, journal durable rere rollback i fallades d'incidència; un únic job vàlid, sense settlement en REVIEW.
3. Dues DS_ORDER i dos workers; total cobert no duplicat, fraccions legítimes 40+60 admeses, factura prèvia reutilitzada quan correspon; conciliació del segon càrrec bancari, sense devolució automàtica.
4. HTTP real: HMAC/rols efectius, 422 de canals dedicats sense INSERT d'intents; PACK i deute de baixa amb els seus preflights, flags i errors reals. La fixture no prova autenticació criptogràfica ni els guards interns simulats.
5. Configuració posterior: merchant/terminal/claus de test, migracions i permisos existents de journal/intencions/cua/incidències/revocacions, entorn WEB→PAY coherent; revisar cutover/drenatge legacy sense activar-lo aquí.
6. E2E sandbox i comprovació de consumidors: persistència econòmica/fiscal, projecció, documents, notificacions i AEAT segons UC consumidores. No depèn només del callback.

No hi ha decisió nova pendent introduïda per aquestes proves. Qualsevol canvi de política fiscal o devolució queda fora del lot i requereix decisió/validació pròpia. **DOCUMENTAT/PROVAT OFFLINE PARCIAL; IMPLEMENTACIÓ DEL GUARD EN BRANCA; NO VERIFICAT D'ENTORN; NO DESPLEGAT.**


## Continuació de codi i reconciliació selectiva

La [recuperació de quarantena](2026-10-16-recuperacio-quarantena.md) corregeix el rollback de REVIEW quan falla la incidència i el replay que no la reparava. **SUPERADA PER aquesta continuació** la divergència de base descrita en el tall anterior: la candidata es reconcilia selectivament sobre ac7ca979, preservant el cap 1888ee0e a una branca d'arxiu. Cinc runners offline PASS; tres proves MySQL preparades, no executades. Main i els fronts propietaris no es fusionen ni es modifiquen; UC global encara PARCIAL.
