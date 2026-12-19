# #2008 — Baixa de curs transitòria: accés contextual preparatori

**Estat: candidat parcial, DRAFT / NO GO.** Base de treball #1956 @ `efbf7eab4f03fcc0a5690fc8c7e9725d142995b5`. No implica activació, desplegament o canvi de flags.

## Procedència i límits

- Original: `original/intranet/js/alumnes-mostrar-alumne.js` (handler `.donar-baixa`, `mostrarModalDonarBaixa`, motiu i opció de no enviar correu), `original/intranet/ajax/alumnes/mostraModalDonarBaixa.php` i `confirmacioBaixa_DonarBaixa.php` (GET antic; no es recupera). El connector no ha retornat el blob complet del gran renderer `original/intranet/Intranet.php`: cal acabar l'inventari del cos de les funcions originals.
- #1956: renderer sanititzat, ACL, CSRF, POST, modal acadèmic únic i invalidació de peticions antigues. El botó original es reemplaça amb una classe diferent; no es reactiva el controlador legacy.
- #1357 ja fusionada: `EnrollmentCancellationWorkflow`, `EnrollmentCancellationEndpoint`, `EnrollmentCancellationAcademicService`, `EnrollmentCancellationRuntime`, pàgina i JS canònics. Reutilitzar les peces validades, no duplicar el motor de fase 2 #2004. El motor existent exigeix economia/fiscalitat prèvia i InnoDB per a la baixa acadèmica; verificar-ho en l'entorn transitori, no saltar-ho per MyISAM.
- #747 fusionada: servei canònic de bloqueig PAY, deute posterior a baixa i callbacks tardans. No crear una segona invalidació ni donar per extingit el deute. Consultar DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 i DEC-UC006-FUSIO-2026-10-27-03 del registre.
- #2006 és propietària del modal de pagament; #2007 del canvi; #2024 de correccions acadèmiques. No afegir aquí editors d'estat, lector monetari duplicat, canvis de curs ni decisions de devolució.

## Implementat en aquesta candidata

POST de només lectura `cancellation_context` amb els mateixos controls de DEV, sessió, READ, origen, CSRF i permís WRITE explícit. Identificador i DNI seleccionat, comprovació exacta i fila única. Reutilitza ENROLLMENT_SQL i les funcions d'escapament, dates i render de l'actual lector acadèmic. Mostra context de matrícula i baixa històrica si existeix; el text d'estat WEB no és prova d'economia ni de retirada d'accés. El modal compartit es tanca i invalida en navegar; no s'activa l'editor personal des de la vista de baixa. Confirmació deshabilitada per disseny; no fa crides SIF, PAY, Moodle o SMTP, no desa observacions, no genera casos ni altera factures/cobraments. El botó només apareix a partir d'un control original admès i amb ACL d'edició; pendent verificar el markup real de totes les files.

## Següent delta de desenvolupament (no és acceptació)

| Cas | Frontera segura pendent |
| --- | --- |
| Sense cobrar, sense factura | Confirmar que no hi ha cobrament, intenció en curs, factura o fracció i que el bloqueig PAY és efectiu abans del tancament acadèmic. |
| Parcial o total | Llegir assignacions SIF i projecció WEB; documentar procediment manual autoritzat amb titular, referència, import i conciliació. |
| Factura abans de pagar | No inferir absència d'efecte fiscal de zero cobrat; conservar original, classificar i rectificar quan pertoqui. |
| Deute i despeses | Preservar el deute exigible i determinar retenció/despeses segons política aprovada, sense CHARGE fictici. |
| PACK/GRUP/tercer | Atribució i abast inequívocs, pagador i titular verificats; mantenir bloqueig si no es poden reconciliar. |
| Callback tardà, reintent, fallada Moodle/correu | Reutilitzar gates i traça existents; recuperar la mateixa operació, mai reenviar o duplicar diners. |

No es declara aprovat cap procediment manual nou. Pendent validar què es pot habilitar independentment del motor complet, recuperació dels controls de motiu/observacions, opció de notificació, connexió segura amb revocació i conciliació i tancament acadèmic, i revisar contracte de la PR #1956 i inventari viu #1965 abans d'integrar.

## Proves ajornades expressament

No executades en aquest desenvolupament: PHP lint i regressions, contractes JS i races, HTML real de la icona, HTTP ACL/CSRF/IDOR (inclòs ID/DNI aliè, valors malformats, READ sense WRITE), DEV/PRE MySQL històric, concurrència canvi/baixa/cobrament, idempotència, callback tardà, Moodle i notificacions, reconciliació de tots els casos de la matriu. No substituir aquestes proves per lectura de codi. Sense merge a main ni flags/DDL/FTP.

## Continuació 11/12/2026 — reconciliació #1956 i lectura del pagament/PAY

Base actualitzada a #1956 @ `e4d358944c8fb1e3d13a2f82ab222ce832341a3e`, conservant els cinc commits anteriors de #2113 com a primer pare. S'incorporen els vuit commits del pare, inclosa #2006: el modal de baixa consumeix `IntranetEnrollmentPaymentReader::read` exactament com el modal Informació. No hi ha nou ledger, càlcul de pendent per diferència o inferència de zero cobrat. SIF exigeix FULL; l'absència d'evidència directa no acredita absència de cobrament.

El lector de context deriva IDPAG i comprova tipus I, un únic membre, cap regal vinculat, no USOC i model buit abans de delegar la consulta de l'enllaç CURS a `SifPaymentLinkAdminService::previewOriginalCourseLink`. Aquest servei ja exigeix ACL pròpia de revocació i verifica ID+IDPAG amb SIF. Es mostra només un estat de lectura (bloqueig registrat, no consta, o no verificable). No reutilitzar-lo com a autorització de baixa, no inferir que un enllaç és cobrable; no generalitzar a PACK/GRUP/REGAL/USOC. Consulta no atòmica entre WEB i SIF; el circuit d'execució ha de revalidar totes les fonts i els callbacks. No s'ha modificat el SIF ni el servei de revocació.

### Paritat original contrastada (blob b4b3ee742c705d823f79533bdf295a61484daf4b)

- Renderer original `Intranet.php` L6722: icona `baixa-ID`, text material `cancel`; per estats exclosos `donar-baixa-hide no-disponible`. Es reemplaça només l'acció exacta i no es reactiven els handlers legacy.
- L9114–9178: modal amb any/mes/curs, A PAGAR/PAGAT/PENDENT, motiu i opció de no enviar correu. Es recuperen any/mes/curs/aula i controls de motiu i notificació deshabilitats. Imports provenen del lector compartit, sense calcular deute pel delta de projeccions.
- L9179–9450: retirada Moodle actual/antic i perenne per inscrit 1; tutor si curs no acabat o fins a 15 dies després, resguard Secretaria; notificació alumne opcional. L'original prometia traspàs del PAGAMENT íntegre si hi havia import, que no és prova de disponibilitat o titularitat del saldo. No recuperar aquest text automàticament; revisar contracte de notificació existent #1357 i política #1991, preservar el tractament excepcional PROMOJUL 2023 com a històric, no com a regla genèrica. Sense enviaments nous.
- S'ha versionat l'URL del JS per evitar que el navegador conservi el comportament anterior.

### Inventari viu

AL-012 (Donar de baixa la inscripció): MAIN — circuit canònic #1357 present, gate vigent; #2008/#2113 — candidata parcial de consulta contextual, POST READ+WRITE+CSRF, PAY ACL independent, confirmació bloquejada; QA/DEV/PRE/PROD NV. Següent pas: flux transitori amb revocació/conciliació, política de procediment manual i retirada acadèmica. L'inventari viu de main (203 funcionalitats, #1965) encara no existeix a la branca pare #1956; no copiar-lo sencer ni substituir-lo amb una versió antiga. Aplicar aquesta actualització AL-012 en reconciliar amb main; preservar totes les altres files.

No s'han executat proves, segons instrucció. No merge a main ni flags, DDL, SMTP, FTP o desplegament. La confirmació continua bloquejada. Pendent validar l'execució i recuperar les decisions de notificacions; els controls de motiu i notificació encara són només visuals.


## Continuació 11/12/2026 — acord #2177, preparació del modal

Contrast de `codi-drive/intranet-actual/Intranet.php` (blob f947489d69d48b21199bab7afab1e0b41dbbd992, L9431–9481 i L9629–9880) i dels dos AJAX de baixa: es manté motiu, casella de correu, imports llegats, retirada Moodle i avisos. El confirmador de la còpia Drive és POST amb CSRF i guards però encara invoca `confirmaBaixa_modalDonarBaixa` directament. No es promociona aquest executor ni el GET de lectura. El text original que promet el traspàs íntegre no és vàlid com a autorització de fons.

Candidat de modal: esborrany exclusivament local amb motiu, observacions actuals escapades i noves observacions, casella de no enviar correu a alumne, conservar diners per defecte, sense pagament, devolució total/parcial i revisió econòmica. Import parcial orientatiu, sense validació d'import, no persistit. Estats diferents de 0/1/M deshabiliten el fieldset. No hi ha formulari de submit, handler nou, ni endpoint nou. Tancar/navegar descarta els camps. La confirmació continua bloquejada. El límit de 1500 caràcters és només una proposta de UI, no límit de persistència aprovat.

Reutilització prevista: `EnrollmentCancellationAcademicService::complete` ja fa baixa X i PERENNE X, data/motiu/actor i traça, amb transacció InnoDB i retirada Moodle actual/antic; no modifica PAGAMENT. `EnrollmentCancellationWorkflow` exigeix ECONOMIC_FISCAL_APPLIED (o estat posterior) abans de l'acadèmica; no saltar aquesta precondició ni activar el motor complet. Cal un handoff transitori durador i autoritzat que verifiqui i bloquegi PAY i callbacks, classifiqui deute/cobertura i titularitat i protegeixi diners abans d'invocar el servei acadèmic; #2178 és propietària de reserva i cua de retorn. No crear un segon ledger. Revisió fiscal de retencions/bestretes pendent. PACK parcial després de baixa general; preservar la decisió de descompte PACK, sense generalitzar CURS.

Prova de render preparada: `intranet/tests/test-cancellation-transitional-draft-render.php` (opcions, escapament, estats, absència de submit). **No executada.** Pendents proves i acceptació conjuntes. AL-012: afegir al registre viu, quan existeixi a la branca reconciliada, el delta d'esborrany editable local i dependències #2177/#2178, mantenir NV en QA/DEV/PRE/PROD. El fitxer d'inventari de main continua absent a la branca, no s'importa tot el fitxer ni es modifiquen altres files. Sense merge, flags o desplegament.

## DEC-INTRA-2008-20261213 · AL-012 · Modal de baixa

Acord de la responsable del 13/12/2026, #2008 i #2177. Manté la lectura POST protegida de #2113, el botó filtrat, la matrícula, l’històric, el pagament FULL i PAY. La informació econòmica prové de la mateixa lectura autoritzada de #2006. La projecció WEB és orientativa. Si falla, no es pressuposa zero. No es pot inferir una rectificativa de FACTURA_RELACIONADA ni descartar-la si manca. PENDENT VALIDACIÓ FISCAL.

Es conserva PAGAMENT a origen amb les condicions acordades. El retorn autoritzat total o parcial necessita expedient i reserva comuna de #2178. El romanent parcial es conserva i només l’import efectivament retornat redueix PAGAMENT. En revisió, bloquejar els fons fins a decisió. Amb zero no s’ofereixen devolucions. Abans d’executar cal revalidar imports, titularitat, fraccions, deute, factures prèvies, enllaços i pagaments tardans. Cap cua alternativa a #2181. PACK parcial, GRUP, USOC i pagadors tercers no s’executen.

La casella només exclou el destinatari alumne. Resguard i Inscripcions mantenen còpia independent. Tutoria en estat 1 fins al quinzè dia inclòs, amb còpia a Resguard. L’alternativa de suprimir totes les còpies perdria traça. En comptes de duplicar HTML en JS, Template.php carrega els dos fitxers privats de secretaria/baixa-curs amb els marcadors originals. MailSMTPComvive comparteix la signatura sense obrir SMTP. Previsualització amb dades de sessió i curs. Sense emetre documents, enviar, persistir observacions, fer reserves ni reactivar el POST antic.

Base 674cefb3. Cal conciliar els punts comuns de consulta.php, pàgina, lector i JS amb #2112 i #2179 abans d’integrar. Mantenir l’ordre del workflow existent i l’actualització WEB/Moodle, data, actor i motiu acumulat quan es connecti l’execució. El procediment manual només s’ha de fer pel circuit controlat amb evidència i conciliació, mai reenviant el formulari antic.

Provat localment en PHP 8.3 WASM, Node amb jsdom i Chromium amb Bootstrap 5.3.3 a 390 i 1200 px, matrícula fictícia. Reproducció amb php intranet/tests/test-cancellation-transitional-draft-render.php --html | node intranet/tests/cancellation-modal.cjs (jsdom extern). Sense BD, dades reals, SMTP, SIF, PAY ni Moodle. No desplegat. Mantenir NO GO fins a acceptació conjunta.

Reconciliada amb #1956 a 61f09b17 (quatre commits posteriors a e4d35894). La projecció del modal es manté indisponible si algun mètode queda en revisió. No s'obre gestió de pagador dins l'esborrany. Es preserven el lector i la navegació del pare per a la consulta habitual. Continuen pendents les proves d'integració amb #2179, #2112 i #2181.

## 13/12/2026 · Execució transitòria parcial #2113 · DEC-INTRA-2008-20261213

Base e0d4b458. Contrast amb #1956 61f09b17, #2112 73d265f2, #2179 ac140761 i #2181 007ee044. No incorpora aquelles branques ni un motor alternatiu. Conserva el POST de Consulta alumne, els permisos de lectura i edició, el CSRF i el bloqueig del mutador antic.

**Preparat, sense activació.** Només DEV. Migració candidata WEB a intranet/database/migrations/2026_12_13_002008_cancellation_web_dev.sql. Cal verificar permisos i motor InnoDB, configuració existent de connexions WEB i Moodle, API signada de baixa i PAY. L’adaptador del modal requereix SIF_ENROLLMENT_CANCELLATION_UI_ENABLED i INTRA_CANCELLATION_2008_DEV. No habilitar sense acceptació conjunta. No s’ha modificat configuració. Es mantenen SMTP real, AEAT i operativa de producció fora de les proves.

El registre per matrícula conserva la decisió, actor, motiu, observacions, preferència d’avís, imports en cèntims i identitat SIF reutilitzable. És una preparació, sense efectes de reserva. Només el mateix actor la recupera. No s’envien observacions al SIF. Canviar la decisió invalida la confirmació anterior. Una diferència d’origen requereix revisió. No eliminar la fila per desbloquejar una incidència.

**Execució implementada per al cas individual simple.** Sense cobrament, evidència directa, fons, factura ni fraccions. Validació WEB i SIF, comprovació PAY, decisió SIF sense import ni efecte fiscal, baixa acadèmica amb traça i retirada Moodle actual/antic i perenne. No s’esborren A_PAGAR ni PAGAMENT. PAY exigeix DATA_BAIXA abans de WITHDRAWAL. El bloqueig verificat precedeix l’ACK acadèmic i la comunicació. Entre el commit WEB i la confirmació PAY hi pot haver una incidència. Reprendre des d’Informació de la matrícula amb el mateix actor i petició. Si hi ha cobraments tardans, canvi d’actor, divergència del deute o pagament bancari pendent, conciliar a PAY/SIF abans de continuar. No donar per vàlida la baixa només perquè WEB marqui X.

**Avisos.** #2008 afegeix al mateix outbox SIF Resguard i Inscripcions i, si escau, tutoria i còpia a Resguard. La supressió només afecta l’alumne. No hi ha dades fiscals en el missatge a tutoria. COMPLETE indica finalització del circuit i registre de notificacions, no lliurament SMTP. Falta connectar i provar el consumidor QA dels codis INTRA_BAIXA_ALUMNE i INTRA_BAIXA_TUTOR amb les plantilles de Template.php, inclosa la correspondència del missatge canònic de l’alumne. No executar un segon enviament des del navegador.

**Revisió manual, sense autoritzar automàticament.** Amb diners, fraccions, factura prèvia o cobertura incerta aturar a REVIEW, contrastar titular i import per lot, verificar deute i documentació fiscal, obtenir evidència de rectificació o classificació quan pertoqui i crear/reutilitzar reserva comuna #2178 abans de permetre la continuació. La ruta pending-refunds.php de #2181 encara no publica reserve() per al productor. No usar RETURN com a sol·licitud ni NO_RETURN per conservar saldo. No rebaixar PAGAMENT abans del retorn acreditat. PACK, GRUP, regal, USOC i pagaments compartits requereixen procediment específic. No hi ha alliberament automàtic ni confirmació d’aquests casos. PENDENT VALIDACIÓ FISCAL.

Proves locals PHP 8.3 WASM, SQLite adaptant únicament els locks i funcions MySQL de prova, Node/jsdom i Chromium amb Bootstrap 5.3.3. Fitxers cancellation-command.php, cancellation-academic-replay.php, test-cancellation-transitional-draft-render.php, cancellation-modal.cjs, cancellation-command-dom.cjs (HTML amb --commands), sif/tests/cancellation-2008-notices.php. Pendent E2E amb comptes DEV, MySQL 8 i concurrència, Moodle, PAY, SIF i transport QA. NO GO.

### 13/12/2026 · Tutoria i reserva des del SIF

Per a INSC CURS 0 no es necessita tutor. Per a 1 es comprova l’edició i només s’exigeix un tutor únic amb nom i correu vàlid fins al final del dia 15 posterior a DATAF, hora de Madrid. La preferència de l’alumne no anul·la aquest avís.

EnrollmentCancellationReservation::reserveApproved rellegeix i bloqueja el cas SIF, contrasta actor, matrícula, petició, estat i hash de la previsualització i delega a reserveCancellation de #2181. Es reutilitza UUID_CASE com a identificador estable. KEEP i NO_PAYMENT no generen expedient. REVIEW immobilitza tot l’import sense autoritzar retorn. La devolució parcial només reserva l’import sol·licitat. Sense escriptures de pagament, crèdit ni factura.

**Encara sense crida des de confirmació.** El coordinador SIF ha de validar la decisió i l’efecte fiscal amb dades actuals, aportar lots acreditats, titularitat i permisos, i persistir l’identificador amb la decisió en la mateixa transacció. Fer rollback davant qualsevol error. No passar-hi decision_json del navegador ni invocar-ho a la previsualització. Mantenir REVIEW i els interruptors desactivats fins a integrar i validar aquestes dependències.

Prova aïllada cancellation-2008-reservation.php amb PendingRefundCases i PendingRefundCasePolicy de #2181 e6b5db39 i TransitionalEnrollmentFundAvailability de #2182 2ce3d1d9. En absència d’aquestes classes indica SKIP. SQLite, bloqueig simulat i lectura de lots substituïda. Verificats els cinc casos, reintents, imports incoherents, matrícula i hash divergents i excés sobre el saldo disponible. Pendent MySQL concurrent i integració completa de les dues branques. NO GO.

### 14/12/2026 · Consumidor QA de notificacions #2008

Substitueix el pendent de desenvolupament del consumidor indicat més amunt. Només per a baixes individuals NO_PAYMENT confirmades, sense efecte fiscal, WEB en X i fase COMPLETE. Els esborranys anteriors sense context de correu requereixen tornar a preparar abans de confirmar. Una baixa ja aplicada sense context requereix revisió manual. No es recrea ni es reenvia automàticament.

El modal i la cua comparteixen Template.php, assumpte.php, alumne.php, tutor.php i MailSMTPComvive::signatura. WEB desa la signatura de l’operador, dades d’edició, comiat, nom de tutoria quan toca i hash de nom, cognoms, correu i grup de l’alumne. El context privat no es retorna amb resume ni es passa a SIF. Es verifica el hash abans de compondre el missatge. No incloure observacions internes en cap plantilla.

Execució privada amb els dos paquets germans intranet i sif disponibles al mateix entorn CLI, configuració acadèmica WEB de DEV i SIF de DEV. Cap endpoint públic. Si els paquets estan separats o només hi ha FTP cal un executor privat autoritzat amb ambdós paquets. No copiar credencials a la carpeta pública.

- Amb INTRA_CANCELLATION_2008_QA=1, php sif/scripts/run-cancellation-qa.php --dry-run UUID valida un sol avís. READY no reclama la fila.
- Per a --send-qa calen també INTRA_CANCELLATION_2008_QA_SMTP=1, SIF_NOTIFICATION_SMTP_ENABLED=1, SMTP configurat i SIF_DEV_SMTP_TEST_RECIPIENT. Només s’adreça a aquesta bústia QA. El rol figura a l’assumpte de prova.
- NotificationOutboxDeliveryService controla els intents i NotificationPhpMailerTransport el transport. SENT indica acceptació SMTP. SENDING o AMBIGUOUS_REVIEW requereixen conciliació amb el proveïdor abans de qualsevol reintent. FAILED_PRE_SEND requereix revisar l’origen. No modificar els estats manualment.

Proves locals PHP 8.3 WASM, SQLite i jsdom. intranet/tests/cancellation-qa-mail.php utilitza el productor i la cua SIF amb transport simulat. 14 avisos entre les quatre combinacions, còpies, canvi de dades, destinació incorrecta, imports parcials, prova sense enviament, reintent i timeout. Validació real de MySQL, concurrència, permisos, desplegament privat i SMTP QA pendent. Cap activació. #2181 e6b5db39 i #2182 2ce3d1d9 segueixen en branques obertes. Les baixes amb diners segueixen en revisió.

### 14/12/2026 · Revisió fiscal i control del saldo complet

En preparar una baixa en REVIEW, el modal separa la proposta de les operacions efectives, mostra números i totals d’originals i rectificatives i assenyala discrepàncies de saldo, fraccions, atribució, cobertura i documents múltiples. No exposa identitat fiscal ni UUID. Recuperar un esborrany no substitueix una comprovació actual. La referència de WEB no acredita emissió. El lector SIF admet totals negatius en rectificatives vinculades i manté la validació sense signe en factures originals, pagaments i saldos.

El mètode intern reserveTransitionalInTransaction de l’executor SIF rellegeix el cas i la situació econòmica, comprova el hash vigent i reutilitza la validació fiscal UC-74. Abast limitat a una única factura pagada íntegrament, una única rectificativa total per diferències ja emesa, atribució exclusiva i lots directes de la factura original. Aquesta cobertura total és una limitació tècnica del subcas, no una decisió fiscal general ni l’import de la devolució. PENDENT VALIDACIÓ FISCAL.

Després de reserveCancellation, el lector compartit comprova dins la transacció que el pagament complet coincideix amb el saldo acreditat, que no hi ha proteccions ni reserves alienes i que queda exactament la part a conservar. S’aplica també en KEEP i reintents. El coordinador ha d’aportar l’aprovació causal bloquejada, titularitat i permisos verificats, persistir decisió i reserva juntes i revertir la transacció sencera davant qualsevol excepció. No connectar directament els camps del navegador. Aquest mètode no confirma cap retorn, no genera factura, no modifica PAGAMENT i no autoritza la fase acadèmica.

Prova local amb les classes de cua de #2181 b1fdb86b i disponibilitat de #2182 2ce3d1d9 injectades únicament a la prova. PHP 8.3 WASM, SQLite, repositoris fiscals, lectura de lots i locks simulats. Serveis de lectura de baixa, validació UC-74, reserva i disponibilitat reals. Cas de 90 € amb reserva de 30 € i resta de 60 €, imports negatius de rectificatives, cobertura insuficient, rebut aliè, aprovació absent, reserves prèvies, canvis de saldo i rollback. Proves de modal, avisos i recuperació local correctes.

Pendent de connectar el coordinador d’aprovació i l’emissió fiscal, persistir la decisió transitòria final amb les referències de reserva, completar avisos de baixes pagades amb evidència SIF i validar MySQL, concurrència i entorns. Mantenir REVIEW per a baixes amb diners o factures. NO GO.

### 14/12/2026 · Persistència conjunta, recuperació i avisos de baixes pagades

applyTransitional és l’entrada interna per a una aprovació de servidor ja acreditada, limitada al subcas de rectificativa total per diferències anterior. TransactionRunner agrupa validació fiscal, reserva de #2181, comprovació del saldo de #2182 i recordDecision amb la revisió del cas SIF. Es persisteixen imports en cèntims, referències fiscals, hash dels lots, vincle amb la preparació WEB i identificador de la reserva (nul en KEEP). Un reintent idèntic recupera el resultat. Canviar la decisió provoca conflicte. Cap moviment REFUND, CREDIT ni reducció de PAGAMENT.

Recupera la preparació consulta status amb l’actor autenticat. Per a una decisió INTRA_2008, el SIF comprova la situació fiscal i la reserva actual, inclosos origen, lots, saldo reservat i estat. La Intranet contrasta l’empremta de la matrícula i de la preparació, decisió i avisos. APPROVED és només un estat de resposta, sense canvi de l’enumeració WEB. Confirmar torna a verificar el cas abans de continuar amb el circuit acadèmic, Moodle, PAY i ACK. No executar el camí NO_RETURN amb saldo. Si hi ha divergència o la devolució ja s’està tramitant cal conciliar abans de continuar. SIF i WEB no comparteixen transacció.

Els quatre tractaments de pagament reutilitzen la cua, Template.php i la signatura. El hash del pla vincula cada avís a la decisió i a la preparació. Tutoria no rep dades econòmiques. No s’ha activat cap transport. Els dos controls addicionals SIF_CANCELLATION_2008_PAID i INTRA_CANCELLATION_2008_PAID estan apagats per defecte. Conservar-los apagats.

**Pendent per habilitar.** No hi ha encara un productor operatiu que invoqui applyTransitional amb l’aprovació de servidor, evidència de titularitat per rebut, proteccions i permisos efectius. No assumir-los a partir de DNI, del destinatari fiscal o del navegador. La lectura d’aprovació ha de coordinar els bloquejos amb WEB. Pendent emissió fiscal automàtica, traça operacional completa, conciliació de casos especials i validació real concurrent i entre entorns. No exposar cap callable per HTTP. NO GO.

Proves amb PHP 8.3 WASM, SQLite i jsdom. Versions #2181 b1fdb86b i #2182 2ce3d1d9 carregades només en proves, amb lots, connectors fiscals i bloquejos simulats. Fallada induïda en inserir la revisió amb rollback de la reserva, replay sense segona revisió, rebuig de canvis de saldo i d’estat, comprovació d’identitat, recuperació DOM, 19 avisos pagats addicionals amb invalidació de preparació i regressió dels 14 avisos sense pagament. Sense MySQL ni SMTP real.

### 14/12/2026 · Evidència comercial i preparació WEB bloquejada

Revisió de #2181 c6aef55d, #2182 7fd14a4c, #2112 93aa71a5 i #2179 7824f968. Només s’han modificat fitxers de baixa. El gestor del pagador no acredita titularitat econòmica. La cua de #2181 calcula kept_at_origin_cents a partir de la devolució parcial. No recalcular-lo al productor.

L’entrada interna applyTransitional ara requereix una connexió WEB independent, la matrícula, un lector d’aprovació de servidor, un lector d’obligació comercial i un lector d’evidència per rebut. Comparteix el bloqueig intra-cancel-2008 amb la Intranet. WEB manté bloquejades la preparació en REVIEW i la matrícula mentre el SIF processa la decisió. Allibera WEB sense escriptures. El lector compara l’aprovació amb l’actor, matrícula, IDPAG, imports, estat, hashes, motiu i avisos. Rebutja àmbits compartits, fraccions, regals, USOC i manca de permisos de gestió o decisió segons el cas. El hash de decisió incorpora l’empremta del titular, l’estat, el preu i els permisos. Les decisions de versions anteriors no s’han de reproduir amb nous hashes sense conciliació.

Es reutilitzen verifiedOwner i protectedAmount de TransitionalEnrollmentCommercialEvidence. La lectura completa de #2182 admet TIPUS_INSC nul o buit i la Intranet de baixa requereix I. El lector propi de #2008 manté el filtre I per a la preparació WEB. No s’han canviat les regles de #1986. En matrícula activa la protecció ha de coincidir amb el preu vigent. La reserva de baixa requereix que el saldo estigui alliberat abans de la fase acadèmica. Per tant, el cas ordinari amb preu positiu continua en revisió. No simular X, anul·lar el preu ni substituir l’evidència per zero.

Proves locals PHP 8.3 WASM, SQLite i jsdom. Classes compartides reals carregades només a les proves. Simulats rebuts, prova comptable, obligació, dades fiscals i bloquejos. Verificats rebuig d’obligació activa de 90 €, protecció zero divergent, titular aliè, IDPAG compartit, dades WEB modificades i permisos absents. Cas sintètic de preu zero acreditat amb cobrament de 90 €, reserva de 30 € i 60 € a origen, rollback i replay. No és acceptació del cas habitual. Regressions de modal, recuperació i avisos correctes.

Pendents de coordinació amb #1986 i #2177 la representació de l’individual i l’alliberament acreditat en el moment de la baixa. Falten els proveïdors operatius d’aprovació, obligació i titularitat i la invocació al servidor amb aquests proveïdors, emissió fiscal automàtica, traça operacional i validació real DEV. Mantenir els controls apagats. NO GO.

### 14/12/2026 · Resolució de les dues incompatibilitats amb #2182

Actualitza la limitació anterior sobre tipus I i preu actiu. Dependència en branca #2182, commit 8bee5bf0. No desplegar #2113 aïlladament. La preparació WEB reutilitza lockedIndividual per llegir els imports i validar IDPAG sota bloqueig. Es mantenen les exclusions específiques de baixa. Sense els mètodes compartits, no s’habilita la reserva.

Per al subcas individual amb rectificativa total ja emesa, el lector d’aprovació de servidor ha de proporcionar release, independent de la prova del preu vigent. Vegeu cancellationProtection al contracte #1986. Es comprova en recuperar l’aprovació i en llegir els lots. La revisió SIF incorpora release_hash per impedir que un reintent canviï la referència de l’autorització. Una rectificativa o un import introduït a la Intranet no supleixen l’autorització. No hi ha canvis en el preu actiu, PAGAMENT ni l’estat WEB en reservar. No es pot utilitzar l’alliberament en un traspàs.

Prova conjunta amb #2181 c6aef55d i #2182 8bee5bf0. Matrícula I activa, A_PAGAR i PAGAMENT de 90 €. KEEP sense expedient, REFUND_TOTAL amb 90 € reservats, REFUND_PARTIAL amb 30 € reservats i 60 € conservats i REVIEW amb 90 € bloquejats sense autoritzar retorn. Es comproven també aprovació absent, preu falsament zero, retenció, import o factura divergents, reintent, rollback i no modificació de WEB. PHP WASM i SQLite amb evidències, rebuts, repositoris fiscals i bloquejos simulats. Proves de regressió del modal i avisos correctes.

Els mètodes de les dues branques són compatibles en aquesta prova. Falten els proveïdors operatius de l’aprovació i l’alliberament, obligació i titularitat i la seva invocació al servidor. Queden pendents l’emissió fiscal automàtica, traça operacional, casos especials i validació conjunta DEV. Sense canvis de flags, merge ni desplegament. NO GO.

### 14/12/2026 · Traçabilitat de la decisió transitòria

Amb #2182 8bee5bf0 i #2181 c6aef55d es mantenen la lectura individual I, l’alliberament específic acreditat i la part conservada a origen. Cap canvi als fronts compartits. La lectura de crèdits de #2146 no acredita el titular del rebut d’una baixa.

La decisió transitòria utilitza OperationalEventRepository i EnrollmentCancellationEventRepository dins la transacció de la reserva i la revisió. El registre associa matrícula, actor, correlació, factura, rectificativa, decisió i reserva. L’import sol·licitat figura al detall operatiu en cèntims. RETURN_AMOUNT i CREDIT_AMOUNT queden a zero, sense UUID_REFUND_PAYMENT ni UUID_CREDIT. COMPLETED a operational_event descriu l’operació econòmica del SIF. No certifica la baixa acadèmica, el retorn bancari ni l’enviament dels avisos.

La recuperació comprova la vinculació dels dos esdeveniments, els camps i els hashes d’abans i després. Una decisió antiga sense aquesta traça necessita conciliació. No reconstruir esdeveniments a partir del saldo actual. Proves de rollback, reintent únic, alteració de hash, import de retorn improcedent, traça incompleta i quatre tractaments superades amb els dos repositoris reals, SQLite, PHP 8.3 WASM i connectors simulats. Pendent validar l’esquema MySQL real, incloses les restriccions de les columnes de tipus de decisió.

Bloqueig d’activació. Cal una font autoritzada de servidor per validar la decisió i l’alliberament de l’obligació i una prova independent del titular de cada rebut. No deduir-la del gestor del pagador ni del destinatari fiscal. Per al subcas sense rectificativa prèvia falta l’emissió fiscal i la vinculació amb UC-74. Sense aquestes fonts no s’ha connectat el formulari a cap emissor ni a un proveïdor simulat. PENDENT VALIDACIÓ FISCAL. Sense activació o desplegament.

### 15/12/2026 · Acord de conservació i estats independents

La proposta KEEP segueix sent la primera opció, però KEEP i REFUND_PARTIAL exigeixen documentar l’acord, les condicions i la referència de l’evidència a les observacions internes. Validació al modal, al POST i al lector WEB bloquejat abans de l’aprovació SIF; els esborranys antics sense observació requereixen completar-la. No implica validar la titularitat, l’acord ni la cobertura fiscal: es mantenen els proveïdors independents pendents, l’alliberament acreditat i els controls OFF. No s’envien les observacions al correu ni a la cua com a dades de visualització. No s’introdueix cap taula de devolucions nova.

El modal diferencia proposta, autorització de devolució, decisió pendent i baixa acadèmica registrada. COMPLETE no implica REFUND, traspàs ni resolució fiscal; PAGAMENT es manté fins al moviment efectiu conciliat. #2181 c6aef55d manté reserveCancellation i la reserva per lot; #2113 conserva l’adaptador existent i el motor acadèmic canònic. Sense canvis al controlador d’Estat dels cursos.

Proves de regressió ampliades; no executades en aquesta intervenció. Pendents els proveïdors operatius, conciliació de callbacks PAY tardans i integració amb anul·lació massiva (propietat del seu front), acceptació dels casos amb factures prèvies, múltiples, fraccions, PACK/GRUP, USOC i pagador tercer, verificació MySQL/HTTP/Moodle i SMTP QA. El cas amb factura prèvia sense pagament continua REVIEW. NO GO. Cap canvi de flags, merge, desplegament ni emissió.

### 18/12/2026 · Connexió de la revocació PAY original (#2113)

La confirmació conserva l'ordre SIF econòmic/fiscal autoritzat → commit de baixa WEB → revocació PAY → retirada Moodle → ACK acadèmic SIF → cua d'avisos. `WITHDRAWAL` requereix DATA_BAIXA registrada; no es substitueix per ADMIN_INVALIDATION. Es manté el servei compartit de #747, ACL independent, IDPAG derivat del servidor i exclusió de PACK/GRUP, REGAL i USOC.

El marcador WEB vincula també l'IDPAG original per als nous casos del circuit #2008. Un reintent amb una altra identitat no arriba al servei PAY. Les baixes en curs amb marcador anterior sense IDPAG requereixen conciliació manual; no reescriure el marcador. Les baixes completades no es reobren.

Després del commit WEB es desa BLOCKING_PAY i s'invoca blockOriginalCourseLink amb l'actor, matrícula, IDPAG i WITHDRAWAL. S'exigeix una resposta de bloqueig positiva i una lectura posterior de la mateixa identitat amb link_blocked estrictament true. Si falla qualsevol verificació, no es retira Moodle ni es confirma la fase acadèmica ni es generen avisos. Recuperar la mateixa baixa revalida el marcador i repeteix el bloqueig canònic idempotent; no es dona per bo un bloqueig aliè. No es modifica el servei compartit ni es crea cap API, taula, moviment o nou enllaç.

Afegida prova de regressió a cancellation-academic-replay.php: error durant el bloqueig o lectura posterior, WEB ja desat, cap Moodle, reintent idempotent, IDPAG divergent, observacions no duplicades i PAGAMENT intacte. Proves preparades, no executades en aquesta intervenció.

L'ordre continua sent distribuït, no atòmic entre WEB i SIF: si PAY troba un resultat bancari pendent, la baixa WEB queda registrada i cal conciliar-lo abans de continuar. La conciliació de callbacks tardans i la verificació real de concurrència MySQL/PAY continuen pendents. Sense activar flags, merge, desplegament ni comunicacions. DRAFT / NO GO.


### 18/12/2026 · Callbacks Redsys tardans — #2113

Contracte existent: DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 i registre de decisions (conciliació/REVIEW, mai amagar un pagament confirmat), #747 integrada. Abast tècnic: worker canònic CURS de DEV. La recepció signada existent ja manté la notificació i la incidència idempotent REDSYS_CALLBACK_LATE_AUTHORIZED quan la intenció revocada rep una autorització. No es modifica el callback HTTP, el contracte del rebut ni l'emissor fiscal.

Si el callback està validat i en cua abans del bloqueig PAY, RedsysCancellationCallbackFence rellegeix ID, IDPAG, INSC CURS i DATA_BAIXA al WEB sota el mateix mutex intra-cancel-2008 que la baixa i la seva aprovació. El mutex abasta el processador ordinari i la projecció posterior. X o DATA_BAIXA informada impedeixen liquidació normal: 409, INCIDENT pel worker existent, evidència signada conservada, conciliació manual per DS_ORDER. No generar cap altra factura, CHARGE, retorn, crèdit, correu de cobrament ni projecció WEB; si el cobrament ja estava confirmat, conservar-lo i conciliar qualsevol projecció incompleta. No reinterpretar l'ordre antiga com a WITHDRAWN_COURSE_DEBT, que té autorització i intent independents. Una contenció del mutex és transitòria (503, RETRY segons política existent). No es modifica la revocació #747 ni el motor/reserves #2182/#2181.

Prova focal preparada: php sif/tests/cancellation-2008-redsys-late.php (PDO simulat). No executada. Cal verificar MySQL 8 amb connexions WEB de PAY i Intranet al mateix servidor físic, bloqueig concurrent, signatures i evidència real, worker INCIDENT/reintents, i la conciliació d'un CHARGE ja confirmat. Pendent tractament definitiu de fons tardans a Gestió de devolucions després de contrastar titularitat, imports i situació fiscal. El camí CLI manual issueFromValidatedNotification no queda cobert per aquest adaptador; no usar-lo com a alternativa a la cua. PACK/GRUP/USOC, altres escriptors acadèmics i entorns fora DEV no coberts. NO GO. Cap canvi de flags, merge, desplegament o operació fiscal.

Si el bloqueig PAY ja ha detectat una notificació d'una intenció PENDING, no convertir-la automàticament en CANCELLED ni donar per completada la baixa. L'INCIDENT és una obligació de conciliació, no una confirmació de revocació ni resolució econòmica.

## 18/12/2026 · AL-012 — Estat consolidat per a l’inventari viu

Tall documental: #2113 @ 4d5a4bd0. Aquesta secció substitueix la proposta de fila anterior, no els acords ni l’històric de proves.

| Camp | Actualització AL-012 |
| --- | --- |
| Funcionalitat | Donar de baixa la inscripció |
| MAIN | Circuit canònic #1357 i revocació #747; gate vigent |
| Candidata | #2008 / #2113 — DRAFT / NO GO |
| Implementació parcial | Modal protegit, preparació persistent, cas individual NO_PAYMENT, recuperació, revocació PAY verificada, retirada Moodle, ACK i outbox; consumidor QA de correu; barrera de callbacks CURS tardans |
| Amb diners | REVIEW; reserva i decisió internes condicionades a aprovació de servidor, evidència fiscal i titularitat; #2181 i #2182 pendents d’integració i acceptació |
| Validació | Proves locals històriques amb simulacions; regressions PAY i callbacks del 18/12 preparades però no executades; QA/DEV/PRE/PROD NV |
| Pendents | Proveïdors operatius, conciliació de cobraments tardans, fraccions i casos especials, validació fiscal, MySQL concurrent, HTTP, Moodle i SMTP QA |

Conservar PAGAMENT fins al moviment efectiu conciliat; COMPLETE no acredita devolució ni lliurament SMTP. L’opció de no enviar correu només exclou l’alumne. Mantenir flags apagats, mode transitori i servei compartit de devolucions, sense reactivar el confirmador legacy. No duplicar els fronts #2112, #2179, #2181 o #2182.

Aplicació a l’inventari viu #1965: substituir exclusivament la fila AL-012 quan es localitzi el fitxer canònic i es reconciliï amb main. No importar una còpia completa ni modificar altres files. En aquest tall no s’ha verificat la ubicació del fitxer canònic ni s’ha modificat l’inventari viu. Cap prova nova executada, canvi de codi, flag, merge ni desplegament.


## 19/12/2026 · Integració selectiva a QA

Origen #2113 @ `ee6aeac0347ab8ac4283342c83ac804b6ad3d8a5`; destí `integration/qa-2112-course-change-20261218` sobre `fc047dde52b637f9e432825e1811519703ffa8f8` (incloses FAC044, UC028 i el guard de replay UC071). Conciliades les accions de consulta, el lector de pagament, els controls del modal i la classe Template.php canònica. L'accés de canvi de curs i de baixa coexisteixen, sense restaurar handlers legacy; es preserven la validació d'ACL, les quatre pestanyes, el pagador V2, IDPAG i el transport compartit. S'ha actualitzat exclusivament la fila AL-012 de l'inventari viu i incorporat la decisió original.

Validació local: PHP 8.5.13 WASM, 33 fitxers PHP amb lint correcte, 8 regressions de baixa amb resultat explícit OK (inclòs SQLite amb guards reals i altres dobles del test), més 4 scripts de reutilització/casos FAC044. Adaptats dos fixtures perquè carreguin TransactionRollbackState i el projector compartit amb l'autoload existent i esquema sintètic SQLite; cap canvi de política de reserves. Node --check de dos JS i dos fixtures DOM correcte; DOM no executat (jsdom / Chromium operatiu no disponibles). Avisos de deprecació SQLite de PHP 8.5 en proves, no errors funcionals.

DRAFT / NO GO: manca prova MySQL8 concurrent, HTTP, Moodle/SMTP QA, fence i proveïdors operatius, conciliació de pagaments tardans i validació fiscal dels casos amb diners. Mode transitori, cap saldo comercial, flags sense canvi, migració versionada però no executada, main i entorns intactes.

## 19/12/2026 · AL-012 — auditoria de les nou mancances i candidata incremental

Base inspeccionada `main@10a4802b6bc063ffb198e9cda31eddd5d6757362` (inclou #2202, #2203, #2204 i #2207; les PR individuals poden continuar obertes). Encàrrec de Meriem: revisar i completar proveïdors, tres decisions pagades, factura prèvia, Redsys tardà i FAC044, PACK/GRUP/USOC i comunicacions. Decisions vigents DEC-INTRA-2008-20261213, DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01, #2177/#2178, DEC-INTRA-FAC044-DIRECT-ORIGIN-2026-12-19-01 i DEC-INTRA-FAC044-ACREDITACIO-2026-12-19-01. No s'infereix una decisió fiscal nova. **PENDENT VALIDACIÓ FISCAL / NO GO operatiu.**

| Requisit | Codi trobat i delta | Estat i límit |
| --- | --- | --- |
| Proveïdors d'autorització | EnrollmentCancellationWebApproval i TransitionalEnrollmentSignedEvidence verificaven proves però no tenien productor operatiu d'aprovació. Nova entrada privada applyCurrentApprovedCancellation amb tres signatures separades, claus RSA independents, prova del mateix parell comercial/comptable, vinculació al cas i plans exactes, expiració i reread de rebut i certificat UC090/#2179 sota locks. Runner apply-cancellation-2008-approved.php amb bases DEV fixades. | Candidata de connexió del consumidor; **no** emissor real de proves. Pendent autoritat/ACL vigents Apartats i Rols, procediment de signatura/custòdia, provisionament i connexió operativa verificats. |
| Conservar diners a matrícula original | applyTransitional + reserveApproved + traceMatches: KEEP sense reserva, REFUND, CREDIT o modificació de PAGAMENT; exigeix conciliació completa, titularitat i acord de retenció documentat. | Implementació interna present; nou consumidor es limita al subcas fiscal ja aprovat, pendent integració i QA. |
| Devolució total | REFUND_TOTAL reserva la totalitat a FAC044, mateixa transacció que decisió i traça; UC028 és únic escriptor del retorn efectiu. | Parcial operatiu: autorització i retorn són fases diferents. No afirmar retorn confirmat sense justificant, settlement i projector. |
| Devolució parcial | REFUND_PARTIAL reserva estrictament la part seleccionada; romanent a l'origen, traça i acord de retenció. | Mateixos pendents de prova fiscal, autorització i UC028; cap saldo comercial. |
| Factura anterior al cobrament | EnrollmentCancellationSnapshotService marca factura prèvia; l'executor pagat només admet una factura íntegrament pagada amb una rectificativa total per diferències ja emesa i UC074 aprovada. | Casos no cobrats/ parcialment cobrats, múltiples documents i decisions fiscals diferents continuen REVIEW. No generar rectificativa ni anul·lar deute per defecte. |
| Redsys durant/després | SIF case applied + WEB X/DATA_BAIXA sota intra-cancel-2008. Nou guard del worker també comprova estat SIF ECONOMIC_FISCAL_APPLIED, ACADEMIC_REVIEW_REQUIRED, ACADEMIC_APPLIED, COMMUNICATION_QUEUED o COMPLETED encara amb WEB actiu. Error de lectura SIF = 503; aplicat = 409 i incidència existent. | Codi candidat DEV i prova simulada PASS; conciliació efectiva i prova concurrent MySQL/HTTP encara pendents. No modificar DS_ORDER, CHARGE o factura. |
| Connexió Redsys tardà amb FAC044 | Ingrés signat REVIEW/INCIDENT abans o després de la baixa es conserva; FAC044 reserveApprovedDirectRequest ja admet només EXCESS/DUPLICATE acreditat amb CHARGE real i lot únic. | No hi ha productor complet per al tardà. No crear un cas FAC044 a partir d'una notificació o import per si sols. Primer reconciliar cobrament real, propietari, deute i fiscalitat; reutilitzar cas existent. |
| PACK, GRUP i USOC | Hi ha serveis previs de baixa USOC i contractes PACK/GRUP i mass cancellation, però IntranetCancellationCommand, WebApproval, revocació i guard #2008 exclouen aquests canals. | No operatiu en transitori; mantenir REVIEW. No generalitzar CURS ni fraccionar imports per percentatges arbitraris. |
| Comunicacions | Outbox + IntranetCancellationQaMail + Template originals, els avisos pagats tenen plan_hash. Nou processPending i modes batch --dry-run-pending / --send-qa-pending limit 1..50, només SIF COMPLETED i pendents vençuts; cada fila reutilitza claim i recheck. | Candidata QA exclusiva, sense SMTP real. Els controls de lliurament original no s'han activat. No confondre COMPLETE amb SENT. |

### Connexió privada (candidata, controls OFF)

El runner d'aprovació no accepta imports, nom d'actor, parts, grants ni proves en arguments CLI. Selecciona la sol·licitud de baixa original, l'actor i la matrícula; obre només sif_dev i web_dev. El mateix fitxer privat `sif/private/cancellation-evidence/<sha256(request_id)>.json` té sis claus de text: quote, quote_signature, owners, owners_signature, approval, approval_signature. El publicador extern autoritzat ha de mantenir el mateix fitxer .lock estable (LOCK_EX en publicació/retirada), ruta privada no simbòlica i reemplaçament atòmic; el consumidor LOCK_SH durant l'execució. Cada document signat conserva context, proof, issued i expires; signatura RSA/SHA256 del domini `SIF/DEV/CANCELLATION/1/<ROLE>\n` més JSON exacte. APPROVAL utilitza una tercera clau distinta i proof.actor_name, proof.plan i proof.evidence_pair_sha256 = SHA256(quote JSON + byte NUL + owners JSON). La prova de cada lot inclou també tots els ancoratges del certificat/coverage/operació i eventual managed_approval que llegeix CourseTermsFundEvidence::verifiedReceiptReader; un certificat revocat o no coincident roman REVIEW. No es creen claus privades, no es signa des de PAY, no es dedueix la titularitat del destinatari fiscal/OTP/DNI. El productor ha d'acreditar permís vigent des d'Apartats i Rols i concessions exactes abans de signar; l'assignació individual/conjunta pendent no es dona per acordada.

Variables privades candidates: `SIF_CANCELLATION_2008_PAID=0`, `SIF_CANCELLATION_2008_SIGNED_APPROVAL=0`; claus públiques `SIF_DEV_ENROLLMENT_OBLIGATION_PUBLIC_KEY`, `SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY`, `SIF_DEV_ENROLLMENT_APPROVAL_PUBLIC_KEY` amb prefix base64: i DER SubjectPublicKeyInfo en una línia (el carregador INI no permet salts de línia). Cap valor real al repositori. L'ús de la tercera signatura i els responsables que emeten les proves són una composició tècnica candidata, **pendent d'aprovació/provisionament operatiu**, no una nova concessió. Després de QA i autorització expressa, un executor privat pot cridar `php sif/scripts/apply-cancellation-2008-approved.php REQUEST ACTOR ID_INSC`; davant resultat incert recuperar l'estat i no generar una altra sol·licitud. Sense crear un endpoint públic ni habilitar CLI al hosting.

Per comunicacions, l'executor QA carrega ara la connexió WEB de lectura canònica de PAY i no requereix el compte writer acadèmic; concedir només les lectures necessàries del journal i matrícula al compte autoritzat. Alias privats de PAY `SIF_CANCELLATION_2008_QA_ENABLED`, `SIF_CANCELLATION_2008_QA_SMTP_ENABLED`, `SIF_CANCELLATION_2008_QA_PAID_ENABLED` (OFF per defecte/absents; conflictes amb variables INTRA es rebutgen). Els modes `--dry-run-pending 20`, `--send-qa-pending 20` fan servir la mateixa cua original; el segon segueix exigint destinatari QA configurat i SMTP. Les files amb fallada es reporten per comptador sense dades personals; es preserven SENDING i AMBIGUOUS per conciliació. Mantenir OFF, cap enviament.

### Evidència, límits i pass següent

PHP 8.5.13 WASM local: lint correcte de 9 fitxers PHP nous/modificats; `sif/tests/cancellation-2008-redsys-late.php` OK (substituts PDO, estats SIF, errors de lectura, transacció vella, replay i altres canals intactes), `sif/tests/cancellation-2008-signed-approval.php` OK (RSA sintètic, 10 comprovacions, claus distintes, plans/digest divergents, caducitat, PROD); `sif/tests/cancellation-2008-qa-batch.php` OK (SQLite sintètic, filtre, límit, dry run, context no coincident, gate). Proves no acrediten MySQL, signers/ACL, publicació real, autorització de retorn, transport, Moodle o E2E. No s'ha executat cap script amb una base real ni s'han activat flags. El reader signat no substitueix els responsables de #2179/#2182 ni V5.

P0: productor real d'aprovació amb ACL vigent de Secretaria/Gestió, obligació i titularitat independent, exclusió persistent de tots els escriptors (manual, banc, altres canals), resolució de divergències i acreditació fiscal; classificar la notificació tardana amb justificant independent abans d'admetre a FAC044. P1: factura prèvia/no cobrada i cobertura parcial; contractes i orquestració específica PACK/GRUP/USOC i QA comunicacions. No canviar IDPAG, PAGAMENT abans del retorn efectiu, o crear saldo/compensació, ni tocar Template.php. Validar funcionalment al hosting abans de qualsevol activació.

### 19/12/2026 · Continuació AL-012: conciliació individual i pont privat FAC044

Implementació incremental de la mateixa candidata, sense modificar els emissors de diners ni el receptor FAC044. `CancellationLateReceiptHandoff` utilitza la custòdia real `redsys_signed_callback_evidence`, notificació, intenció CURS, cas SIF i journal WEB originals sota els mutex DS_ORDER i intra-cancel-2008, bloqueig FLOW i transaccions separades amb identitat física sif_dev/web_dev comprovada. El diagnòstic fa rollback a ambdues sessions (inclòs l'eventual INSERT IGNORE del FLOW); no escriu moviments ni incidències.

Abast inicial deliberadament limitat al CURS individual, IDPAG no compartit, WEB X i baixa COMPLETE amb únic cas SIF COMPLETED; exclou USOC, REGAL i abasts compartits. Una incidència REDSYS_CALLBACK_LATE_AUTHORIZED ha de coincidir amb intenció i rebut signat, sense ser anterior a la preparació de baixa; per a cua VALIDATED s'exigeix l'INCIDENT de fence durant/després de baixa, amb identificadors de notificació/intenció exactes. No es confon una autorització expirada genèrica amb una baixa. Un únic rebut signat exactament coincident, import en cèntims, resposta autoritzada, EUR, terminal, versió i hash són obligatoris. Les discrepàncies no es reparen automàticament.

- `SIGNED_RECEIPT_NOT_RECONCILED`: el repositori canònic de rebuts no troba un CHARGE; no es registra diner ni es crea FAC044.
- `RECONCILED_CHARGE_REQUIRES_DECISION`: coincidència exacta del CHARGE CONFIRMED REDSYS, DS_ORDER, IDPAG i import. No equival a excés ni duplicat; encara requereix prova econòmica/fiscal i petició independent.
- `reserve()`: amb gate privat explícit i controls FAC044 vigents, revalida petició del productor, lligada a request_id de baixa, DS_ORDER, payload hash, UUID_PAYMENT, matrícula i actor. Delega íntegrament a `PendingRefundCases::reserveApprovedDirectRequest` i a les lectures compartides de protecció i titularitat. FAC044 comprova els lots, assignació a factura/línia, concessions, existència de cas previ inclòs tancat, i reserva/idempotència. El receptor no confirma cap REFUND; una discrepància amb cas existent requereix revisió. No es crea una classe nova de devolució LATE ni s'infereix EXCESS/DUPLICATE. És un consumidor privat, no un productor d'acreditació ni un endpoint públic.

Diagnòstic dirigit en entorn DEV: `php sif/scripts/inspect-cancellation-2008-late-receipt.php ID_INSC DS_ORDER` (només CLI privada; retorna estat i import, sense sobre signat ni dades del pagador). No s'ha executat sobre dades reals. `SIF_CANCELLATION_2008_LATE_HANDOFF=0` absent/OFF; no activar, ni els controls FAC044. El productor ha de proveir la petició persistent real, autoritat d'Apartats i Rols + concessions, prova de titularitat i deute/fiscalitat; no s'ha decidit modalitat conjunta/indistinta de Gestió/Secretaria. No modificar la notificació REVIEW ni passar-la a VALIDATED per forçar un cobrament. El conciliador que registra el CHARGE i la projecció WEB fins ACK sobre una autorització encara no registrada són pendents. També queden fora els incidents genèrics/retired-key sense notificació canònica, rebuts amb més d'un abast, i casos acadèmics encara en curs. Caldrà validar tots els escriptors comuns, i no equiparar aquest mutex DEV amb el fence transversal complet.

Validació local PHP WASM 8.5.13: lint correcte de 3 fitxers PHP nous; `cancellation-2008-late-handoff.php` 55 comprovacions OK incloses proves amb PDO simulat i repositoris canònics, ordre dels mutex, dues transaccions, rollback, contenció, BD equivocada i gate OFF. Regressions `cancellation-2008-redsys-late.php`, `cancellation-2008-signed-approval.php` i `cancellation-2008-qa-batch.php` OK. No prova reserva FAC044 real, MySQL 8, concurrència real, HTTP o credencials d'entorn. NO GO operatiu, sense merge, activar ni desplegar. Decisions respectades: DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 i DEC-INTRA-FAC044-DIRECT-ORIGIN/ACREDITACIO-2026-12-19-01.


### 20/12/2026 · AL-012 — coherència de l'esborrany, recuperació i maqueta v4

Base de la #2211 `bd3aa0326353194dcb3410ca207d26f1b3831db7`, 2 commits per davant i 0 per darrere de main `10a4802b6bc063ffb198e9cda31eddd5d6757362`. Fent servir l'HTML aportat Baixa-de-curs-v4.html (SHA-256 889ebad87d49358d3b088dd4762307fd291013f03ee163df8e4bd0943f6fac87) i el cos original de baixa a la còpia Drive, es conserva el circuit contextual i s'aplica el delta següent:

- prepare retorna el mateix esborrany normalitzat que resume; només els vuit camps d'operador, no context privat de correu o notificacions. El resum de confirmació mostra motiu, observacions, decisió i preferència de correu; sense esborrany vàlid no ofereix confirmació. Errors de transport en confirmació deixen recuperació de la mateixa petició, no una nova edició; bloqueig d'edició al servidor abans de canviar el journal en fases d'execució.
- El lector WEB i l'aprovació SIF contrasten la integritat de decision_json amb input_hash, reconstruint l'ordre explícit original del contracte #2008 (MySQL JSON reordena claus). No es canvien els hashes històrics, IDPAG ni el mecanisme de reserva V5. Els esborranys inconsistents es rebutgen i requereixen conciliació.
- Delta v4: deute pendent explícit en euros, límit parcial, resum de confirmació, esborrany consultable encara que no s'enviï a l'alumne, avís independent a Resguard/Inscripcions i tutoria, dues columnes de mètriques sota 410px. La proposta de devolució o immobilització no promet una reserva abans de l'aprovació; no s'incorpora la simulació, ni la rectificativa automàtica de l'HTML.
- Intranet original: la retirada de Moodle actual/antic i accés perenne, límit de 15 dies per avisar tutoria, motiu acumulat i avisos es conserven al circuit existent. La promesa legacy de traspàs no és una autorització de fons. La promoció excepcional juliol 2023 no s'aplica a noves baixes ni es reprodueix automàticament.

| Cas | Estat d'implementació i prova restant |
| --- | --- |
| Sense pagament/factura | READY individual si evidència autoritativa zero i altres exclusions; verificar PAY, X, Moodle, ACK i outbox amb MySQL/HTTP. |
| Pagat parcial / complet | Proposta i validació exacta dels cèntims; REVIEW sense aprovació. Pagat parcial, fraccions i cobertura prèvia complexa no s'executen per hipòtesi. |
| KEEP / REFUND_PARTIAL / REFUND_TOTAL / REVIEW | Esborrany, acord quan hi ha retenció, integració de reserva existent amb aprovació; PAGAMENT es manté fins retorn acreditat. Falta productor real i ACL. |
| Despeses de gestió i imports pendents | Deute explícit; no s'anul·la, no s'aplica recàrrec arbitrari. Requereix evidència de condicions i classificació fiscal acreditada. |
| Facturació i V5 | Previsualització/revisió d'invoices i classificació; no es mou diner ni s'emet rectificativa des del modal. Reutilitzar FAC044/UC028. |
| Acadèmia / Moodle / historial | Orquestració i traça existents; no es confon COMPLETE amb retorn o correu enviat. |
| Errors / reintents / duplicats | Guarda journal + resum, ticket lligat a digest, recuperació després de resposta incerta; proves de concurrència MySQL pendents. |

PROVAT: Node --check de baixa-curs.js, cancellation-command-dom.cjs i cancellation-modal.cjs (3/3); 18 comprovacions pures JS d'import i missatge de decisió amb Node vm. PREPARAT, no executat: regressions PHP cancellation-command.php, cancellation-2008-intent-digest.php, cancellation-2008-reservation.php, test-cancellation-transitional-draft-render.php; regressions DOM ampliades per confirmació i resposta incerta. No hi ha PHP executable ni Chromium funcional en aquest workspace (Playwright no troba el binari); no s'afirma validació del render PHP/DOM real ni E2E. No s'han executat BD, SMTP, Moodle ni accions de GitHub.

**PENDENT DE DECISIÓ** modalitat indistinta o conjunta de Gestió/Secretaria (DEC-INTRA-FAC044-ACREDITACIO-2026-12-19-01), i contracte/provisionament del productor persistent de proves. **PENDENT VALIDACIÓ FISCAL** per cobertura de factura prèvia, despeses i retenció; no extrapolar el subcas autoritzat. PACK/GRUP/USOC i conciliador tardà CHARGE/ACK segueixen amb els seus propietaris i en REVIEW. Cap canvi d'ACL, motor monetari, devolucions V5, fitxers generals Consulta alumne, flags, merge o desplegament. NO GO operatiu.

**Continuació 20/12:** el consumidor SIF rellegeix sota la transacció WEB la mateixa projecció ordenada de IntranetCancellationCommand::SOURCE i contrasta el source_hash original abans de la reserva. Això evita una decisió econòmica aplicada mentre una identitat, edició, recepció de correu o altra dada de la matrícula ha divergit, encara que preu i PAGAMENT coincideixin. El runner privat alinea la lectura PDO nativa i zona UTC amb el preparador WEB. Fallada de lectura o discrepància = REVIEW, no s'aprova per inferència, no es modifica cap camp WEB. Ampliada la regressió de reserva amb canvi DNI, aula, correu, perenne i motiu. `node intranet/tests/cancellation-2008-contract-no-db.cjs` PASS paritat de projecció ordenada i 18 casos JS; PHP no executat, MySQL i ACL pendents.
