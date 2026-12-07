# UC-106 · Journal d'intents d'alta i revisió operativa

**Continuació en la mateixa PR propietària #990**, a partir del HEAD `08c400e4e46245624f2dd14488b4af8942273926`; main reconsultat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. No es crea una implementació de writer competidora. #998 conserva la consulta d'estat CURS; no se'n copien els fitxers.

## Regla i abast

DEC-UC106 manté matrícula/IDPAG originals, sense caducitat acadèmica ni reserva de plaça. DEC-IDPAG exigeix número durable abans d'SMTP/INSERT: no se n'altera l'ordre. DEC-UC107 determina duplicat acadèmic independentment del pagament. Llegits AGENTS, registre, protocol i els dossiers vigents.
El canvi implementa traça i recuperació **operativa assistida**, no reemissió automàtica de correus, nova matrícula, nou DS_ORDER o pagament.

## Implementació connectada

- `Uc107EnrollmentWriteScope` conserva el mutex i el predicat de #990. En el store mysqli de producció crea `Uc106EnrollmentAttemptJournal`; els dobles offline poden injectar el contracte de journal.
- Després del precheck sota lock i abans d'IDPAG/SMTP, crea STARTED en **connexió nova no persistent** WEB, amb autocommit i taula InnoDB. No comparteix la transacció de l'alta: la traça inicial sobreviu a rollback/pèrdua de la connexió del writer.
- Els tres writers ordinari/USOC/TALLER criden `noteIdpag()` immediatament després de reservar el número i abans d'altres efectes. Un IDPAG reservat sense matrícula continua consumit.
- Després del COMMIT, `confirmPersisted()` rellegeix la matrícula en connexió independent i contrasta ID, IDPAG i hash acadèmic/schema; només llavors registra PERSISTED i allibera el mutex. No equipara una fila no visible a un commit confirmat.
- `release(Throwable)` registra REVIEW_REQUIRED fins i tot si el lock ja estava alliberat: així una fallada d'efectes posteriors conserva ID_INSC/IDPAG confirmats. Si falla també el journal, es conserva l'error primari i el secundari; si falla l'unlock, es conserven les tres causes.
- Tots els constructors MailSMTPComvive dels tres writers comproven `enviat()`. False/desconegut provoca revisió i no un token d'èxit. Es conserva el **mock explícit de DEV** amb marcador intern DEV_SMTP_MOCK_NOT_SENT; mai es presenta com a entrega real. SMTP acceptat tampoc prova recepció a la bústia.
- Es conserva el text de #988 a l'alta ordinària i es retira una promesa equivalent de plaça al correu USOC.

No es captura el missatge/stack de l'excepció ni el contingut del correu. El journal desa només ID opac, hash acadèmic amb schema, estat, ID_INSC/IDPAG si són coneguts, classe d'error i dates UTC. Són metadades vinculables protegides, **no dades anònimes**.

## Model preparat, no aplicat

`web/database/migrations/2026_10_16_course_enrollment_attempt_journal.sql` és una migració WEB additiva, sense USE fix ni dades d'alumnes/fiscals. Estats STARTED/PERSISTED/REVIEW_REQUIRED; IDPAG pot estar reservat abans de disposar d'ID_INSC.
No s'ha executat contra cap BD. El runtime comprova InnoDB i falla abans d'IDPAG/SMTP si no pot obrir la traça: **desplegar el writer requereix preparar primer aquest esquema**, amb autorització separada. No activar cap flag automàticament.

## Recuperació implementada i límit explícit

`web/scripts/review-enrollment-attempt.php --read-only` és CLI privat, 404 fora de CLI. Rep per stdin JSON amb exactament dni/curs/any/mes; no posa el document en arguments, URL ni logs. Usa connexió de només lectura i retorna els darrers 20 intents més fins a dues matrícules actives de la mateixa clau. No retorna nom/correu/document/token, no escriu, no envia correus, no crea enllaços ni autoritza pagament.

Per l'operador amb accés autoritzat al runtime privat:
1. Identificar l'intent per la mateixa persona/curs/edició i contrastar IDPAG reservada i matrícula actual.
2. Una única matrícula activa implica revisar **aquesta mateixa ID/IDPAG**, mai donar-ne d'alta una altra.
3. STARTED o REVIEW_REQUIRED no acrediten rollback, absència d'SMTP ni pagament; contrastar WEB, journal, SMTP i, si existeix intenció, estat/callback SIF.
4. El programa retorna sempre may_retry=false i payment_authorized=false. Cap reenviament o nou càrrec automàtic. Un intent sense matrícula pot haver consumit número i enviat un correu abans de fallar.
5. Si es perden també les connexions del journal, STARTED queda com a evidència pendent; no es transforma en èxit. Si el procés mor sense catch, el mateix STARTED obliga a reconciliar.

La consulta autenticada de V1 ja present a intranet és **preview**, i els handlers antics guardar/enviar pagament són 410. No s'han reactivat. Una UI autenticada nova per reemetre un handoff al comprador **no queda implementada per aquesta eina**; es manté com a dependència UC-014/019. Aquesta contribució tanca la manca de journal connectat, no inventa un flux automàtic d'identificació del comprador.

## Proves i procedència

**Executat PHP CLI 8.3.6:** `php web/tests/uc106_enrollment_journal_no_db_test.php`: **39 PASS / 0 FAIL**, classes reals de journal/scope amb mysqli i store simulats que no poden connectar a una BD. Comprova seqüència STARTED→reserva→PERSISTED→REVIEW, connexions noves, retenció d'identitat, manca de reserva, mismatch acadèmic, InnoDB, schema, SMTP false, mock DEV, falla de journal, cleanup i preservació de tres errors. No prova autocommit, durabilitat física ni concurrència MySQL.
Lints PHP dels set fitxers runtime/test afectats PASS. CLI sense --read-only retorna exit 2 abans de carregar config/BD. Proves funcionals UC-107 prèviament diferides no s'han avançat.
NO EXECUTAT: MySQL, migració, SMTP real, dos POST simultanis, HTTP, navegador, Redsys, AEAT/PDF/QR ni E2E/hosting; continuen ajornats fins al final del desenvolupament.

Procedència: els tres writers i scope són **ADAPTATS sobre els blobs de #990**, no copiats de main antic/original/codi-drive. Journal, migració, prova i script són nous. Original/codi-drive intactes; no es restaura mutació fiscal ni transport retirat.

## Coordinació i sortida

- #990 conserva un únic front de writers i la documentació d'UC-107; aquest increment només completa la seva traça/error.
- #998 conté l'estat caducat CURS, encara en branca al tall.
- #967/#976 són responsables del manifest de release: cal incorporar, juntament amb els tres helpers UC107 ja pendents, **inc/Uc106EnrollmentAttemptJournal.php**. No s'edita un manifest competidor. L'eina CLI no pertany al DocumentRoot públic.
- Integració, migració/configuració, prova de paquet i comprovació d'entorn són dimensions separades. Aquest journal no prova handoff públic recuperat, exactly-once SMTP ni settlement econòmic.

**SUPERADA PER aquest increment de #990** la manca de journal connectat que constava a les auditories anteriors, només en branca i per aquests tres writers. La recuperació assistida és implementada; l'emissió segura d'un nou enllaç/UI segueix pendent al front de handoff. **UC-106 encara no s'ha de declarar acabada globalment.** Sense merge, desplegament, FTP, DDL executat ni flags.



## Reconciliació posterior UC107 a la mateixa candidata

**SUPERADA PARCIALMENT PER** [08 · replay privat i escriptors compartits](../UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md) la manca de retorn al navegador que posseeix l'intent original. El journal operatiu, migració, CLI read-only i comprovacions SMTP d'aquest document es conserven. El nou rebut vinculat a nonce/payload és una responsabilitat diferent, no un journal alternatiu de l'operació.

Els writers fan acquire del mutex, inspeccionen el replay privat i només després dels guards creen el rebut i startJournal; noteIdpag i persisted en connexió independent es mantenen. Un replay no crea un segon intent operatiu ni envia correus. PACK/GRUP preserven els seus journals de producte i afegeixen rebuts pendents per component, sense traces individuals UC106 incompletes. Els 39 PASS d'aquest document corresponen al commit e71f09b...; no s'han reexecutat sobre el nou head, respectant les proves UC107 ajornades. No acredita identitat civil, migració aplicada, SMTP real, merge o hosting.

