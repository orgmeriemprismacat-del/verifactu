# CUR-010 — Anul·lació massiva de cursos · mode transitori

**Data:** 15/12/2026. **Base:** main 3860acf49451fcc1dcce4e624056d8f04dd1e237. **Seguiment:** #1575, #2177. DRAFT / NO GO. Decisió expressa de Meriem en la tasca actual: recuperar l'anul·lació acadèmica amb expedients pendents, sense SQL que eludeixi el circuit econòmic ni motor fiscal/comercial nou; només mode transitori. La forma del journal i l'adaptació de les dependències són propostes tècniques pendents, no aprovació fiscal.

## Contrast complet de la branca ANUL·LAT

Original `original/intranet/Intranet.php:19271-19684`, referència `codi-drive/intranet-actual/Intranet.php:19831-20244`, main `intranet/app/Intranet.php:19879-20292`: 414 línies cadascuna (inclou capçalera del mètode). Main conserva la lògica antiga: 8 línies diferents de l'original, corresponents a dues connexions LegacyConnexioWeb, quatre includes (Date, dues càrregues MailSMTPComvive i Template) i dos resguards de Secretaria canviats de domini. La branca antiga no és una implementació segura encara que existeixi. La ruta pública i la pàgina privada específica no s'han localitzat als arbres public/private consultats; el dispatcher antic no es reactiva.

| Àmbit | Llegat | Candidata / resolució pendent |
|---|---|---|
| Edició | buscarCursSegEd; curs.ESTAT=0 | Lector d'impacte; canvi d'estat només pel gestor comú, amb lock i journal |
| Tutors | tutor actiu aula A; exclou PENDENT del correu | Inventari tutors per aula; confirmar aules múltiples, dedicacions i avisos reals abans d'alliberar |
| Aula | updIdCuhoAula, CUHO=13 a A | Inventari aules; confirmar semàntica 13, no tocar aules d'altres edicions |
| cursos antic | DNI_TUTOR=0, ID_CUHO=13, codi_udg buit a A | Inventari mirall antic; projecció amb estat verificat, no SQL deslligat |
| Edicions | limit-editions i dies-inscriu-cursos, per hores/codi; buscarProxEdObertInsc amb publicació, estat, rel_cuho i honoraris | Lector de dates candidates, no és oferta vàlida; reutilitzar selector de #2112, validar calendari i places abans d'oferir |
| Matrícules | buscarInscrCursByCursInsc amb INSC CURS='0'; updInscBaixaCurs X/PERENNE=X, data, actor, CURS ANUL·LAT | Preservar el filtre original 0; 1/M i desconeguts REVIEW informatiu, sense baixa automàtica; preservar X/C. Servei canònic de baixa #2113; Moodle actual i anterior, USOC específic |
| Pagaments | PAGAMENT i A_PAGAR WEB, sense ledger/reserva | Només indicadors WEB; #2182 disponibilitat per lot i titular, #2181 reserva/expedient; no modificar PAGAMENT |
| Factures | FACTURA_RELACIONADA, primera fila de factures per DATA_PAGAMENT; TPV o banc per forma de factura | Verificar cobertura neta SIF/històric, incloses factures prèvies sense diners; la factura era la font correcta al model original; adaptar al registre actual, sense inferir titularitat o disponibilitat de la sola factura |
| Correus | Tutor Prisma/personal, resguard Secretaria, Suport, Suport Informàtic; alumne i resguard per matrícula; plantilla getTemplate_Secretaria_AnularCurs_Alumne | Intencions postcommit, outbox existent; no enviar abans de confirmar ni duplicar. Destinataris DEV QA. Plantilla no afirma retorn ni notificació ja feta; no sol·licitar IBAN per correu sense circuit autoritzat |
| Oferta | Amb PAGAMENT>0, 25% altre curs mateixa data; pròximes edicions o retorn; sense diners canvi sense oferta | Preservar comunicació d'opcions, oferta exclusiva acumulable només individual segons criteri comunicat; elegibilitat i càlcul al circuit #2112, mai aquí; ratificar condició mateixa data i text de motiu |
| Transport | AJAX GET, diverses peticions, resposta agregada sense garantia de finalització | POST amb ACL WRITE, CSRF, origen i revalidació interna; conservar el desament habitual sense obligar a vista prèvia; no reactivar endpoint GET |
 
## Implementació d'aquest increment

`CourseCancellationImpactReader` només SELECT sobre PDO WEB DEV injectat amb compte de lectura; inventari d'edició, aules/mirall, tutors, edicions candidates, matrícules i pistes de pagament/factura/IDPAG. Lector no connectat al runtime ni validat contra MySQL. No acredita exactitud dels imports SIF, dates oferibles, ni identitats. `CourseCancellationPreview` normalitza dades, identifica casos i calcula fingerprint; confirmació amb relectura i 503 incondicional. Vista privada escapada amb control desactivat. No hi ha ruta ni endpoint públic afegit; el front de gestor d'estats ha de compondre'ls amb ACL READ/WRITE, POST/origen/CSRF i sessió. La branca ANUL·LAT legacy a main queda bloquejada explícitament en aquesta candidata abans de SMTP/BD; no s'han tocat ACTIU/PENDENT.

## Contracte futur de coordinació i recuperació

1. PLANIFICACIÓ INTERNA (vista prèvia UI opcional): identitat exacta de l'edició, versió, llista ordenada de matrícules, aules/tutors, riscos, evidències i fingerprint sense PII innecessària. L'acció habitual de desar els canvis constitueix la confirmació funcional; relectura sota lock de l'edició i rebuig 409 si canvia. Només si l'equip aprova la proposta visual es mostra el recompte i es demana confirmació addicional. Prohibir noves inscripcions/cobraments en curs de cancel·lació. Un journal durable del gestor comú conserva operation_id, actor, motiu, snapshot/version i identificador fill determinista CUR010 per matrícula.
2. PREPARED: per matrícula verificar procedència, reserves existents, titularitat del lot (#2179/#2182), factures prèvies o compartides i obligació fiscal. No es pot inferir absència de fons de WEB=0. Crear/reutilitzar expedient #2181 amb origen COURSE_CANCELLATION per imports acreditats i estat pendent; només fiscal si no hi ha diners i factura afectada. Ambigüitat REVIEW, no disposar de fons. Relectura i exclusió compartida amb retorns/traspassos/callbacks. No sol·licitar decisió individual durant baixa.
3. RESERVED / PAY_REVOKED: handoff durable confirmat per productor #2113, autoritat PAY revoca només enllaços/obligacions de la matrícula; enllaços compartits requereixen resolució de les altres assignacions. Callback tardà acreditat → conciliació i reserva/expedient o REVIEW, no rebutjar/ignorar diners reals. ACK perdut → status amb mateixa clau, no repetir efectes.
4. ACADEMIC_APPLIED: reutilitzar servei acadèmic canònic i checkpoints #2113 (no invocar-lo directament per saltar handoff); no escriure PAGAMENT, factures o IDPAG històric. Retirada Moodle recuperable i separada; no tornar a donar de baixa X/C sense traça. Confirmar edició/aules/mirall via gestor comú un cop protegit contra noves altes. Errors per matrícula amb estat recuperable; edició no es presenta COMPLETED fins a reconciliar tots els fills i efectes obligatoris.
5. COMMUNICATION_QUEUED: usar outbox i clau operation+recipient+template; no enviar correu si encara no s'ha confirmat efecte acadèmic. Fallada SMTP no desfà la baixa i només es reintenta destinatari pendent amb estat conegut. Explicitar si alguns alumnes resten en revisió; no dir al tutor que tots avisats fins que sigui cert.
6. COMPLETED_ACADEMIC / ECONOMIC_PENDING: independent de resolució dels expedients. #2112 permet canvi posterior d'inscripció X sense reactivar-la; #2180 registra retorn extern efectiu; #2182 projector WEB postcommit. No crear moneder, CHARGE fictici, compensacions, retorn bancari, rectificativa automàtica ni AEAT. El circuit fiscal autoritzat determina termini legal independentment de la decisió econòmica (#2177/#1989); PENDENT VALIDACIÓ FISCAL. No equiparar ajornar la mateixa edició a anul·lar-la.

El journal/locks i els adaptadors anteriors són contracte de composició, no implementats. No crear un segon journal econòmic ni una segona cua. Si hi ha resultat incert, recuperar status del propietari; no compensar a cegues. No reobrir automàticament curs ni matrícula després d'una fallada.

## Proves i gates

Prova pura preparada `php intranet/tests/test-course-cancellation-preview-no-db.php`: selecció exclusiva 0, 1/M en revisió, X/C preservats i desconegut, factura sense pagament, WEB zero, snapshot caducat, confirmació explícita, 503, duplicats, imports negatius, idempotència de clau i escapament. No executada en aquesta publicació.
Pendent conjunt: MySQL 8 amb dues sessions, captura coherent sota locks, revocació/callback concurrent, pagaments fraccionats i tercers, PACK/GRUP/USOC, retorn parcial i canvi posterior, factura prèvia, ACK perdut abans/després de reserva/baixa/projecció, Moodle parcial, resguards i SMTP QA, prova HTTP ACL/CSRF i connexions DEV. Acreditar que PAGAMENT es conserva i que no hi ha doble reserva, moviment o correu.
Totes les PR #2113, #2112, #2181, #2182, #2179 i #2180 són obertes DRAFT al tall consultat. No canviar-les. No activar flags, Actions, deploy, SMTP, DDL ni merge.

## Aclariment funcional de Meriem · 15/12/2026

SUPERADA PER aquest aclariment qualsevol proposta anterior d'ampliar el filtre original a 1/M o imposar la previsualització. L'UPDATE acadèmic SQL és legítim; no es pot executar saltant les garanties del circuit compartit. El mitjà de pagament provenia correctament de la factura al model original; cal adaptar la lectura a les fonts actuals. Mantenir el desament original (POST segur) i el pla intern de coordinació, sense modal obligatori. La vista privada i el seu confirmador són una candidata opcional NO connectada, a valorar amb l'equip. La decisió sobre si mostrar-la és PENDENT. Cap execució real habilitada.

## Increment acadèmic i conciliació de dependències · 15/12/2026

Meriem ajorna la valoració del resum visual: no és requisit de l'execució. Segueix el desament habitual, sense previsualització obligatòria. `CourseCancellationAcademicEffects::stage` recupera exclusivament els efectes locals originals `curs.ESTAT=0`, `aula.ID_CUHO=13` per A, `cursos.DNI_TUTOR=0, ID_CUHO=13, codi_udg=''` per A; no toca inscripcions, diners ni avisos. Requereix WEB DEV InnoDB, transacció externa, edició exacta, aula no compartida, cap matrícula 0 restant i prova autoritativa del handoff i fencing. Si l'estat ja és 0 no és un ACK; el propietari recupera la traça. No commiteja ni exposa endpoint. Aquest finalitzador no és el mecanisme inicial de bloqueig d'altes/PAY. Prova PDO doble preparada, pendent executar i validar MySQL. No journal ni taules noves: #2195 @415004ab ha retirat el journal genèric; els serveis propietaris han de proporcionar la traça existent.

### Incompatibilitats concretes verificades (NO GO)

| Propietari | Contracte real al tall | Conciliació necessària |
|---|---|---|
| #2188 @05c0720b | `CourseCancellationPendingDecision::originKey`: `COURSE_CANCELLATION:<event UUID>:<matricula>`; reserveDirect, parts no buides | No crear una segona reserva ni invocar-lo en paral·lel amb el mètode nou de FAC044. Adaptar productor existent, inclosos expedients fiscals sense diners. |
| #2181 @f7ad7a5b | `PendingRefundCases::reserveCourseCancellation`: edició string, clau `ANUL_CURS:` + sha256(JSON([edició,matrícula])); exigeix baixa acadèmica acreditada, data/motiu/estat fiscal; admet expedient fiscal-only | FAC044 propietari de la clau i de la reserva. Acordar identitat d'edició i reanul·lació després de reactivació; reconciliar claus i casos previs abans d'escriptures. |
| #2182 @62868dae | `TransitionalMassCancellationFundPlan::originKey`: `ANULLACIO_CURS:<edition int>:<matricula>:<event UUID>`; resolution compara el hash binari de la seva clau | No coincideix amb FAC044 ni #2188; el pla és pur/no executable. No inventar equivalència entre ID_AULA i ID edició. Alinear amb FAC044 i traça per esdeveniment. |
| #2113 @c82cf361 | `EnrollmentCancellationReservation` només productor individual BAIXA, exigeix traça operativa/fiscal abans de handoff acadèmic | Acordar ordre real de checkpoints amb #2181 (que exigeix baixa acreditada); no saltar fiscal, no invocar executor definitiu ni duplicar baixa/reserva. |
| #2195 @415004ab + #2189 @a99997d7 | Command/manager exigeixen fingerprint UI per ANUL·LAT; bridge POST de preview i desament bloquejat | Conciliar confirmació habitual i revalidació server-side sense pas visual obligatori. No tocar altres branques aquí. |
| #2194 @83bd83fd | Planner de correus preview-only amb snapshots trusted; el resguard correcte ja confirmat | Conservar destinataris i templates, no invocar SMTP ni generar URL; handoff a servei compartit postcommit i ACK real. |

Reconciliar la seqüència reserva/baixa i identitat abans d'integrar, sense autoritzar automàticament cap decisió sobre diners o fiscalitat. Tots aquests bloquejos són independents de la vista. No cap nou motor o taula.
