# Estat dels cursos — recuperació de comunicacions (mode transitori)
 
Base main: 3860acf49451fcc1dcce4e624056d8f04dd1e237. PR independent i no desplegable.
 
## Inventari i contrast
 
- original/intranet/Intranet.php: 19271–20170; codi-drive/intranet-actual/Intranet.php: 19831–20730; intranet/app/Intranet.php: 19879–20778. Mateixes 16 instanciacions actives de MailSMTPComvive, cinc models. No executar el mètode: barreja correus, baixes i altres mutacions.
- JS original i codi-drive idèntics (2a519e129dce66ce02599c5119da2f6fbc19cf0c), POST antic cursos/desarCanvisEstatEnviarMsg.php. No recuperar aquest endpoint.
- Template.php original i codi-drive idèntics (d808303992d2ce84977463ed4575b82623406f88); main utilitza IntranetPrivateTemplatePath. Conservar el consumidor Template.php. La plantilla anular-curs.php de main i codi-drive (3d638f15c0f765b1190b6703fff49e5bd8bfa5ba) no conté l'aclariment de l'original (a25d64fb0837f191f114b04ef79fabf167a0c5da); es restaura aquest últim, només com a candidat subjecte a aprovació.
 
| Model | Assumpte | Destinataris i Reply-To |
| --- | --- | --- |
| PENDENT tutor | Curs {títol} pendent de començar ({mes}/{any}) | resguard -> tutor corporatiu; tutor corporatiu -> Secretaria |
| ACTIU tutor | Inici curs {títol} pendent de començar ({mes}/{any}) | resguard, Suport, Suport Informàtic, tutor corporatiu i personal -> Secretaria |
| ACTIU alumne | mateix assumpte; resguard amb sufix DNI | resguard i alumne -> Secretaria |
| ANUL·LAT tutor | Anul·lació del curs {títol} ({mes}/{any}) | resguard, Suport i Suport Informàtic -> tutor corporatiu; tutor corporatiu i personal -> Secretaria |
| ANUL·LAT alumne | mateix assumpte; resguard amb sufix DNI | resguard i alumne -> Secretaria |
 
Emissor de tots: Secretaria (getAuthSMTP_Secretaria), firma operador i departament via mailer compartit. No consultar credencials des del planner. Resguard original resguard.secretaria@formacio.prisma.cat; codi-drive/main resguard.secretaria@prisma.cat. Suport: suport@prisma.cat; Suport Informàtic: suport.informatic@prisma.cat. gestio@prisma.cat i telèfon 972 21 75 65 figuren al cos d'anul·lació, no com a destinataris SMTP. Confirmar aliases, identitat i permisos Workspace amb responsable de la migració. No inferir el From nou.
 
PENDENT: tutor real aula A, perfil tutor i estat 1, nom diferent de PENDENT. Pocs inscrits, edició, dia de decisió; alumnes es notifiquen en l'apartat Avís cursos pendents (enllaç antic mal format prisma.catcursos); no duplicar-lo. El text afirma alumnes avisats abans de fer-ho: requerir evidència o aprovar un text alternatiu. Corregir datai/dataI a la font de dades coordinadora.
 
ACTIU: origen PENDENT o ANUL·LAT al legacy, no autoritzar reactivació per aquesta PR. Tutor com anterior, avís revisió prova formulari; alumnes via buscarInscrPendentCursByCursInsc, inscCurs=0. Variables: nom, cognoms, DNI, correu, telèfon, curs, data d'inici, obertura lectures/mediateca, activitats a les 10, import abonat, mètode, total, pendent, ID_PAG/tipus G per ruta plural. El legacy genera token propi i reutilitza variables de pagament sense reinicialitzar; no fer-ho. El planner només accepta imports acreditats en cèntims i deixa placeholder de URL. El coordinador/servei canònic confirmarà enllaç segur, pagador i import. No reconstruir token.
 
ANUL·LAT: tutor com anterior; alumnes via buscarInscrCursByCursInsc, inscCurs=0; snapshot abans de baixa, validació final posterior. Plantilla Template::getTemplate_Secretaria_AnularCurs_Alumne(dates,pagament): NOM_ALUMNE, COG_ALUMNE, DNI_ALUMNE, CORREU_ALUMNE, TEL_ALUMNE, PAY_ALUMNE, METHOD_PAY, DATAI, TITOL, EDICIO_MES, MES, ANY; dates futures o a concretar. Pagat: canvi 25%, ajornament i sol·licitar devolució; impagat: canvi sense oferta i ajornament. Text legacy assumeix motiu poques inscripcions i opció del 25% pel simple fet de tenir import pagat; no és una regla econòmica autoritzada. Oferta exclusiva acumulable només per curs individual segons coordinació; revisar també limitació mateixa data, inscripcions impagades, PACK/GRUP, USOC, pagador tercer, múltiples cobraments, devolució i dades bancàries. La plantilla recuperada encara no resol l'elegibilitat; bloqueig CONTENT_APPROVED/CANCELLATION_POLICY_APPROVED fins a aprovació de variant per cas. No prometre una devolució executada ni mantenir matrícula activa quan és baixa. No demanar informació bancària a qui no és titular. El tutor només pot afirmar que alumnes avisats amb evidència.
 
## Contracte d'integració pendent (no activar)
 
CourseStatusCommunicationPlanner::preview és pur, sense I/O SMTP/BD, sense ruta pública. Només snapshot canònic del servidor amb ACL/CSRF i confirmació en el gestor de transicions; mai dades POST sense verificar. El snapshot ha de fixar operation_id immutable, edició, origen/destí, versió, tutors, matrícules afectades, identitat destinatari, dates, resultats econòmics acreditats i evidències. Evitar PII en logs; vista prèvia només usuari autoritzat, no retornar els envelopes crus a navegador. Configuració mail des del component Workspace compartit. Un canvi de dades invalida la confirmació i obliga a nova vista. No suposar que preview és confirmació. delivery_enabled=false sempre.
 
El coordinador és l'autoritat de transicions i commit. El pas postcommit ha de ser recuperable des del seu registre durable; no invocar el planner des del mètode legacy ni crear una segona cua. Referències de main: sif/src/Repository/NotificationOutboxRepository.php, sif/src/Service/NotificationOutboxDeliveryService.php, NotificationMailTransportInterface.php. Confirmar amb l'adaptació global que la cua admet comunicacions no fiscals, sense FK fiscal fictícia, i plantilla/receptor/sender/reply-to/signatura amb snapshot; no obrir connexió SIF directament des de la pàgina. No modificar Mail.php, MailSMTPComvive ni transport. El consumidor final ha d'enviar únicament per passarel·la compartida autoritzada; no existeix aquest wiring a la PR.
 
Handoff: després de commit i confirmació explícita, verificar totes les dependències del missatge, resoldre enllaços amb entorn correcte, congelar contingut i destinació, calcular hash destinatari amb mecanisme compartit, i registrar enqueue amb clau estable (operation_id, edition_id, model, entitat, mailbox normalitzat). Reutilitzar resultat per mateix payload; conflicte de contingut amb mateixa clau -> REVIEW. No deduplicar resguards d'alumnes diferents. No persistir passwords, tokens de pagament ni PII a logs. Resguard amb DNI en assumpte és legacy, pendent aprovació privacitat i identificador alternatiu.
 
Registre per missatge: identificador operació, clau, template/version, rol, hash de destinatari, estat, intents, timestamps, referència proveïdor, error sanititzat, dependències i auditoria. PENDING -> SENDING amb claim atòmic -> SENT només ACK acceptació transport (no equival a lectura); FAILED/REVIEW, CANCELLED si obsolet. Reintent només de fallada certament anterior a acceptació i segons política comuna, amb backoff i límit; ACK perdut/SENDING amb resultat desconegut -> REVIEW sense reenviar automàticament. Reconciliar cada destinatari independentment i no repetir SENT. Tutor amb afirmació d'avís alumnes: dependència per conjunt complet, inclosos errors parcials; no resoldre amb una simple confirmació de baixes. PENDENT circuit separat. Cap actualització AVIS_TUTOR/CORREU_PENDENT_INICI fins acord amb coordinador sobre evidència/estat.
 
DEV/TEST/PRE: bloqueig per defecte a frontera transport compartit; captura local sense SMTP o sandbox explícit autoritzat, reescriure envelope To/CC/BCC/Reply-To i From segur, sense remetre dades reals, links PROD ni PII al sandbox. No enviar a adreces reals ni a aliases/grups Workspace des de DEV. Entorn desconegut -> bloqueig. En aquesta PR no hi ha transport, worker, cron, enqueues ni correus reals. No habilitar manualment fins a validar proteccions comunes i dependències. No incloure SMTP en constructor.
 
## Proves i acceptació
 
Fixture offline intranet/tests/test-course-status-communication-planner.php amb example.invalid: 2/5/7 per tutor/alumne segons model, Reply-To, omissió tutor pendent, selectors ACTIU, pagament zero després de pagat, escape HTML, placeholder enllaç, deduplicació, adreça invàlida i bloqueig d'entrega. Executar php -l als PHP afectats i php intranet/tests/test-course-status-communication-planner.php amb PHP 8.5 abans d'integrar. Pendent proves reals de passarel·la amb fake transport: concurrència, crash postcommit, ACK perdut, resguard parcial, reintents, canvi de destinatari, entorn no configurat, bloqueig DEV, aliases. No executades durant aquesta PR.
 
## Decisions obertes / responsables
 
- Secretaria: aliases From/resguard, Reply-To intern, correu personal tutor, destinació suport, DNI a assumpte, firma i circuit avís alumnes PENDENT.
- Coordinació acadèmica: motiu anul·lació, dates obertura, avís formulari, alumnes efectivament notificats, reactivació d'edició anul·lada.
- Gestió: text oferta exclusiva i elegibilitat, pagadors tercers, mètode de pagament acreditat, canvi/devolució no automàtics, canal segur dades bancàries.
- Responsable Workspace: API/port comú, configuració rols, identitat autoritzada, sandbox, resultats i reintents. No duplicar Mail.php.
- Gestor estat: contracte de snapshot, confirmació, registre postcommit, versió i reconciliació. Cap canvi acadèmic/econòmic en aquesta PR.
 
La PR és un candidat de recuperació de continguts i planner de previsualització, no una implementació completa del lliurament. No merge ni desplegament fins a tancar aquestes dependències.
