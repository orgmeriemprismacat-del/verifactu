# #2023 — Edició d'identitat acadèmica i coherència PAY

**Estat: PENDENT DE DECISIÓ del contracte d'edició; correcció parcial de concurrència OTP implementada en branca; NO PROVAT / NO DESPLEGAT.** No habilita DNI/CORREU ni canvia la política fiscal. Decisions de referència DEC-PAY-ACCESS-OTP-2026-11-14-01 i DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01 (a #1956). Relacionats #1764 #1120 #2006. No tancar #2023.

## Evidència de codi

- #1956: IntranetStudentPersonalEditor::fields/plan/snapshot/save aplica llista tancada, ID+DNI, última matrícula per DATA_INSC+ID per a general i UPDATE condicional compatible MyISAM. DNI i CORREU exclosos. No hi ha auditoria durable d'identitat. Afegir els dos camps al mapa sense més és incorrecte: el DNI també és el criteri de cerca i d'associació de notes/certificats.
- WEB: ExistingCoursePaymentAccess vincula accés acadèmic a USUARI, i l'enllaç de Secretaria a matrícula; no equiparar USUARI, DNI, CORREU, IDPAG. El bootstrap històric declara DNI varchar(10), CORREU varchar(80), engine MyISAM/latin1. Cal confirmar límits físics; no truncar.
- SIF: PaymentAccessOtpService::contact llegeix WEB ID+IDPAG, DNI, CORREU, NOM/COGNOMS; rebutja ordres compartides i P/G. Contacte alternatiu actiu té UUID i correu propis; historial d'autoritzacions sense activa impedeix fallback. La sessió i el repte es comparen per UUID de contacte i hash del correu, no per versió monotònica de la identitat. Si A→B→A dins la vigència del grant, el hash pot tornar a coincidir. Un DNI nou amb mateix correu tampoc invalida per si mateix una verificació anterior. No usar REVOKE genèric per corregir CORREU: revoca el pagador alternatiu i pot bloquejar el fallback.
- L'API SIF contact.php utilitzava prisma:payment-otp:{id}; request() utilitza prisma:payment-otp:CURS:{id}. A més, llegia el destinatari abans d'adquirir el lock. La correcció candidata alinea el lock CURS i torna a llegir contacte dins del lock abans de crear el repte. Si ha canviat, 409 i cap repte nou en aquella petició. No altera REGAL/TALLER ni correus de factures. No pot retirar un SMTP ja en curs; verify torna a comprovar el contacte. No resol el canvi acadèmic directe ni el cas A→B→A.

## Contracte proposat — no aprovat

| Operació | Abast i efecte proposat |
| --- | --- |
| Errada de document | Matrícula concreta, ID estable, DNI antic exacte i motiu; validar format admès i límits de l'esquema; detectar altres files amb document destí sota col·lació efectiva. Si hi ha conflicte, no fusionar automàticament: revisió d'identitat. |
| Document nou | Verificar identitat de la mateixa persona; identificar referències acadèmiques afectades; no modificar USUARI/Moodle automàticament ni factures/cobraments. |
| Fusió d'identitats | Operació separada amb abast explícit, previsualització de relacions i autorització; no és un UPDATE ordinari. |
| Correu acadèmic | Validar sintaxi i límit de BD, sense imposar unicitat global (correu compartit no equival a mateixa persona). Conservar contacte de pagador i correu fiscal. Per fallback acadèmic, revocar reptes/sessions i exigir nova verificació. |
| Pagador alternatiu | Conservar contacte i historial. Si el DNI canvia i afecta dades accessibles, exigir revisió de l'abast i revalidació, sense revocar el pagador automàticament. |

La fitxa general ha de verificar la darrera matrícula i el modal l'ID seleccionat. Després d'un canvi de DNI, rellegir per ID i nou DNI, invalidar peticions AJAX antigues, mostrar que l'històric no s'ha propagat. Mai guardar altres camps parcialment si el canvi d'identitat de la mateixa petició és rebutjat.

## Proposta tècnica de coherència

1. Una acció POST específica, READ+WRITE, sessió/CSRF/origen, actor i motiu, snapshot d'ID/DNI/CORREU i versió. No afegir els camps a l'editor genèric. Separar permisos de consulta i canvi d'identitat. No reintroduir GET.
2. Coordinar SIF i WEB amb un identificador idempotent i estat durable de canvi per matrícula/abast de pagament. Abans del canvi WEB, establir bloqueig de nous grants/reptes i revisar intents pendents. Reutilitzar locks de PAY; cal acordar el model per PACK/GRUP, no inferir autorització per IDPAG compartit. No interferir amb confirmació bancària ni amb el registre de cobraments ja rebuts.
3. Proposta de versió monotònica d'identitat/contacte acadèmic vinculada a repte i sessió, comprovada a cada lectura fiscal i inici de Redsys. Invalidar reptes pendents afectats; no reescriure snapshots ni esdeveniments històrics. El contacte alternatiu conserva la seva UUID. No restaurar autorització antiga si el correu torna a un valor anterior. No registrar OTP o documents en logs.
4. Si WEB és MyISAM, no prometre transacció distribuïda: UPDATE condicional d'una matrícula amb valors previs exactes i absència de conflictes comprovada atòmicament, o migració d'engine explícitament aprovada. Registre durable d'intent abans d'UPDATE i conciliació de resultat després; si hi ha incertesa, mantenir bloqueig d'accés i permetre recuperació idempotent. Verificar tots els writers originals per evitar bypass. Cap DDL executat en aquesta proposta.
5. Auditoria privada amb actor, ID matrícula, operació, motiu, correlació, resultat i temps UTC; snapshots antics/nous només sota permisos i retenció acordats, no PII a logs HTTP. No UPDATE de factura emesa, fact_rels, payment_transaction o payment_allocation. Si escau rectificació, via circuit fiscal propi.

## Dependències i inventari pendent

| Referència | Acció |
| --- | --- |
| DNI, ID, DATA_INSC | Cerca i agrupació; confirmar efecte de canvis sobre notes generals i grup històric. |
| USUARI, Moodle, certificats | Confirmar identitat i accessos; preservar historial, journal OBS CERT i documents emesos. |
| IDPAG, PACK/GRUP, pagador tercer | Validar relacions i abast real; mai atribuir per DNI o correu sols. |
| Factures, SIF, saldos i promocions | Inventariar consumidors i referències; no alterar originals ni reassignar drets silenciosament. |
| Notificacions, observacions, mailing | Distingir correu acadèmic futur de destinatari autoritzat, fiscal i snapshots històrics. |

La cerca de codi del connector no ha retornat resultats i no s'ha completat l'inventari dels monòlits legacy. El diagnòstic read-only de #1956 està versionat però no executat. No afirmar que aquestes dependències estan resoltes.

## Acceptació ajornada

DNI duplicat i correu compartit; canvi A→B→A; verificació antiga i OTP pendent; canvi amb pagador alternatiu; pagament en tràmit i confirmat; dues matrícules i fitxa general obsoleta; PACK/GRUP; certificat/històric; notes, saldos/promocions; fallada SIF/WEB entre fases i recuperació; concurrència SET/REVOKE/request; permisos/CSRF i absència de PII en logs; factures immutables. No executar proves ni GitHub Actions en aquesta fase per instrucció de la responsable. Cap GO, merge o desplegament.

**Pendent de decisió:** abast del canvi de document (inclosa fusió), procediment d'acreditació i conflictes, política de revalidació amb pagador tercer i intents actius, persistència de versió/auditoria i engine real. Mantenir DNI/CORREU en lectura fins a acceptació del flux.


## Continuació — candidata de versió acadèmica

La #2071 presenta conflictes i divergència (390 commits darrere al contrast); aquesta branca refà selectivament els dos canvis sobre main actual. Proposta de decisió pendent: **DEC-PROP-INTRA-IDENTITAT-PAY-2026-11-28-01**. No hi ha aprovació explícita de l'estratègia SQL/guard.

- DDL candidat manual, fora de migracions automàtiques: [PROPOSTA-2023-ACADEMIC-IDENTITY-REVISION.sql](../05-bases-de-dades/PROPOSTA-2023-ACADEMIC-IDENTITY-REVISION.sql). La revisió augmenta amb qualsevol UPDATE que canviï els bytes de DNI/CORREU; no augmenta amb altres camps ni es pot sobreescriure mitjançant UPDATE ordinari. Requereix contrast d'engine/trigger/ordre i inventari de DELETE/REPLACE/restauracions. No garanteix durabilitat transaccional MyISAM.
- Guard candidat opt-in `SIF_PAYMENT_ACADEMIC_REVISION_ENABLED=1` (NO activat). El servei llegeix la revisió amb la matrícula, conserva el correu hash i UUID d'autorització, i vincula el repte (MAC amb domini separat i sessió servidor) i grant CURS a la revisió. Amb el guard habilitat, sessions anteriors sense versió no passen; A→B→A no restaura el grant si la revisió no es reinicia. Un repte verificat amb revisió discordant es denega i, quan arriba a la comprovació de revisió, s'invalida i audita amb l'esquema SIF actual. No cal nova columna SIF per aquesta candidata. REGAL/TALLER mantenen el MAC i la semàntica previs; amb el guard actiu TALLER comparteix la lectura de la columna WEB i requereix el DDL.
- El pagador alternatiu conserva l'autorització, però ha de verificar de nou el codi quan canvia la revisió CURS; és una proposta, no decisió aprovada. No equival a reassignar el pagador ni modificar la factura.
- El guard desactivat conserva el comportament anterior. No activar editor si guard no és efectiu a tots els nodes PAY; no permetre rollback a una versió antiga del servei amb l'editor actiu. Correu ja enviat i accions que han passat el guard abans del canvi no es poden revocar retroactivament: falta coordinació amb intents actius i tots els writers. Cal revisar cada consumidor de verifiedPayer() i el límit de concurrència entre verificació i inici de Redsys.
- Pendent: editor específic en #1956, bloqueig/operació durable, auditoria, validació DNI, referències històriques, PACK/GRUP, altres canals, política d'autorització i restauracions. Sense DDL executat, sense proves, sense flags ni desplegament; no declarar resolta #2023.


## Continuació 29/11 — candidat de journal durable i desament condicional

**IMPLEMENTAT EN BRANCA / NO PROVAT / NO DESPLEGAT.** No hi ha cap endpoint de desament ni coordinador públic. No s'ha aprovat DDL, secrets, grants o activació.

- DDL candidat manual [journal SIF](../05-bases-de-dades/PROPOSTA-2023-ACADEMIC-IDENTITY-CHANGE-JOURNAL.sql): operació idempotent i esdeveniments separats. Un únic bloqueig actiu per matrícula i per IDPAG, referència UUID, actor autenticat a derivar pel futur caller, motiu HMAC (no text recuperable), HMAC de snapshots i petició, revisions i temps. El secret proposat és específic i privat, no SHA simple ni secret OTP. Permisos d'esdeveniments INSERT/SELECT sense UPDATE/DELETE pendents de configuració; política de custòdia del motiu recuperable encara oberta.
- `AcademicIdentityChangeJournal`: exigeix locks canònics `sif:uc014:course:{id}` i `prisma:payment-otp:CURS:{id}` en aquest ordre, comprova que són de la connexió. PREPARED i esdeveniment en transacció SIF, invalidació de reptes pendents en la mateixa transacció; replays exactes retornen estat i conflictes de UUID es rebutgen. Conserva pagador alternatiu i snapshots originals. Inicialment rebutja qualsevol intent Redsys conegut per IDPAG o font CURS/USOC, inclòs històric; restricció conservadora, no prova d'absència d'altres pagaments o fluxos legacy.
- `PaymentAccessOtpService` i `PaymentLinkSourceBlockGuard` consulten el mateix bloqueig durable quan `SIF_PAYMENT_ACADEMIC_CHANGE_JOURNAL_ENABLED=1`; només DEV amb guard de revisió i sif_dev. El servei d'intents ja invoca el guard sota lock de curs. No es canvien callbacks o registre de cobraments. Falta cobrir els altres callers i les operacions que ja van superar el guard.
- `AcademicIdentityWebCasWriter`: candidat intern amb segon gate `SIF_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED=1`, connexió WEB dedicada, web_dev, autocommit, mode estricte, exigeix InnoDB i presència del trigger de versió. Només una matrícula individual sense germans IDPAG, sense pagament/factura legacy segons condicions de la fila. Compara exactament DNI, correu, tipus, país, revisió i darrera matrícula si general; si canvia DNI exclou col·lisions del destí i grup històric compartit. No permet canviar classificació documental ni fusionar identitats. Encara cal validar el contracte canònic UC087 i els límits físics; la presència d'un trigger amb el nom esperat no acredita la seva definició ni l'ordre. No habilitar aquest writer sobre MyISAM ni promoure una migració d'engine sense autorització.
- Readback independent de WEB: només HMAC nou exacte i revisió esperada+1 es classifiquen WEB_APPLIED. Qualsevol altre resultat UNCERTAIN; si la connexió o el journal fallen, es conserva almenys PREPARED. No repetir UPDATE cegament ni desbloquejar per timeout. **No existeix transició a RECONCILED en el codi actual**: encara cal verificar relacions, fonts/autoritzacions, intents i completar el coordinador. Ni tan sols WEB_APPLIED desbloqueja PAY. No desactivar flags de barrera després d'iniciar operacions.
- Prova pura preparada de 22 comprovacions: `sif/tests/academic_identity_change_journal_no_db.php`, no executada. Calen MySQL concurrència/índexs/trigger, pèrdua de resposta, permisos i revisió de totes les rutes d'intent i de la col·lisió UC107. Les proves i Actions segueixen ajornades.

**Límits:** el SIF no té configuració de writer WEB per aquest flux; no ampliar els grants de la connexió de lectura. El futur coordinador ha de derivar actor i scope del servidor, validar snapshot i documents, adquirir i alliberar els locks, comprovar relacions i pagaments reals, recuperar idempotentment i aportar prova de conciliació. #2111 encara no invoca el journal. Cap escriptura de dades real, ni factures, ni desplegament. NO-GO i #2023 oberta.


## Confirmació del motor de les taules — 29/11/2026

La responsable del projecte confirma expressament el 29/11/2026: «totes les taules son innodb». Per tant, les referències anteriors a MyISAM descriuen únicament l'esquema històric i no el motor de les taules actuals. Es retira la migració de motor com a possible prerequisit de #2023; es manté InnoDB com a base del disseny i la comprovació defensiva a runtime. La confirmació de la responsable no equival a una inspecció SQL executada en aquesta sessió.

Es poden emprar transaccions locals, SELECT FOR UPDATE i rollback a WEB i SIF, amb connexions i límits transaccionals explícits. Això no converteix les dues connexions/BD en una transacció distribuïda: es manté el journal durable, la idempotència, la verificació de revisió i el bloqueig fins a reconciliació. No cal cap ALTER ENGINE. Continuen pendents el coordinador, els guards de relacions/intents, la conciliació terminal i QA. No s'autoritza cap DDL, flag ni desplegament amb aquesta confirmació.


## Continuació 11/12/2026 — coordinador intern i transacció local InnoDB

**Candidat en branca, no activable ni desplegable.** La confirmació InnoDB del 29/11 és la base del writer: inicia transacció local WEB REPEATABLE READ, bloqueja fila ID/IDPAG, exigeix una única fila modificada i comprova empremta exacta i revisió incrementada abans de COMMIT. En error fa rollback si la connexió encara té transacció i observa el resultat persistent al journal. El COMMIT incert no significa que el canvi no s'hagi aplicat. El registre durable SIF es conserva.

`AcademicIdentityChangeCoordinator` connecta els components existents. Exigeix connexions independents i entorn DEV amb gates candidats; adquireix els dos locks SIF canònics en ordre fix i els allibera inversament. Deriva IDPAG de WEB a partir d'ID de matrícula, comprova snapshot/revisió, últim ID de fitxa general, capacitat real de CORREU, matrícula individual, ordre no compartida, absència de relació de regal i pagament/factura legacy. Prepara journal abans de l'UPDATE. Si l'UUID ja existeix, verifica la mateixa petició via HMAC i observa l'estat, **mai repeteix UPDATE**, fins i tot si encara consta PREPARED. No s'exposa com a endpoint, no té caller runtime, no s'amplien permisos.

Abast candidat d'orquestració deliberadament restringit a correcció del correu acadèmic, sense canviar DNI/tipus/país; el writer genèric i la previsualització de DNI continuen pendents de connexió segura. Aquest límit de desenvolupament no és una decisió funcional de denegar definitivament edició DNI, matrícules pagades o altres productes. La proposta de motiu HMAC no és encara auditoria completa recuperable.

**Contrast amb main 11/12:** #2099 divergida (474 commits darrere al contrast inicial) i #2111 no fusionable. El guard `Uc130LegacyCheckoutOwnershipGuard` actual incorpora autoritat comercial, locks d'admissió i rang IDPAG WEB. El coordinador candidat rebutja UC130 activa, però això no demostra absència de dades comercials històriques ni autoritza desactivar UC130. Cal reconciliar el guard i la seqüència de locks amb main i confirmar tots els productors d'intents, inclosa la relectura d'identitat/grant dins la frontera d'intent: el context de curs es pot carregar abans del lock. Un readback WEB_APPLIED no acredita això. Per tant **no s'ha afegit transició a RECONCILED**, no hi ha desbloqueig automàtic ni botó Desa connectat. Calen inventari de referències complet, conciliació de pagador/UC087/UC130, credencial dedicada i QA abans d'habilitar cap write.

Prova pura ampliada amb cinc comprovacions de coordinador (27 previstes, no executades); no s'han consultat Actions. No hi ha DDL, canvi de dades, activació de flags ni merge. #2023 oberta.
