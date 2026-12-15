# Estat dels cursos — gestor de transicions DEV (DRAFT / NO-GO)

Base main 3860acf49451fcc1dcce4e624056d8f04dd1e237. Fonts originals contrastades: codi-drive/intranet-actual/Intranet.php::desarCanvisEstatEnviarMsg_PreviIniciCursos, ajax/cursos/desarCanvisEstatEnviarMsg.php i js/cursos-previ-inici-cursos-estat-cursos.js; la còpia a intranet/app/Intranet.php manté el patró. El GET legacy accepta estatAnt del navegador, executa SMTP abans/durant mutacions, actualitza curs.ESTAT (1/P/0), cursos, aules i baixes; JS presenta èxit sense esperar els AJAX. No reutilitzar l'executor ni la ruta GET.

## Frontera

- IntranetCourseStateCommand: POST JSON same-origin DEV, X-Requested-With, sessió revalidada, READ+WRITE sobre /cursos/previ-inici-cursos/estat-cursos/ (ACL normalitzada o ROLS_EDITAR legacy), CSRF course_state. Actor només de sessió. No HTML d'error legacy.
- IntranetCourseStateManager: cap SMTP, Moodle, PAY o SIF directe. PDO WEB DEV, transacció InnoDB, SELECT FOR UPDATE de l'edició real (ANY, MES, CURS; identitat exacta, una fila), journal immutable de preparació i registre d'ACK per pas. Un únic active_key per edició. Confirmació revalida estat, generació (última operació confirmada) i pla complet, inclosa versió de política; 15 min per confirmar. Reintents d'una confirmació ja registrada no creen un altre treball. No es pot iniciar una operació nova mentre n'hi hagi una en REVIEW/WAITING/RUNNING. L'operació només es tanca amb tots els ACK i ESTAT final real.
- SQL candidata explícita per web_dev: journal i log de passos a la mateixa transacció que curs. No aplicar. Verificar índex únic real d'edició, tipus/col·lacions, triggers absents, InnoDB de TOTES les taules participants, permisos mínims, backup i bloqueig de tots els escriptors (incloent altes WEB, canvis manuals, callback i processos legacy). La comprovació de tres engines no és un schema guard complet.
- Tota política per defecte OFF (registre de handlers buit); la llista de parelles candidates no constitueix aprovació de negoci. ACTIU→PENDENT, PENDENT→ACTIU, ACTIU/PENDENT→ANUL·LAT candidates. ANUL·LAT→ACTIU/PENDENT, estats desconeguts, no-op i alias ANUL·LAR no s'executen. Reactivació exigeix política explícita nova, sense reobrir baixes.
- Límits de format any 20xx, mes MM, curs 1–40 alfanumèric/guió/underscore són conservadors; contrastar inventari real abans de publicar. No normalitzar silenciosament. Si hi ha cardinalitat divergent o edicions no representables: bloqueig.

## Contracte HTTP privat (sense ruta pública ni factory en aquesta PR)

Totes les crides POST amb CSRF i ACL WRITE, inclòs status. El controlador de la pantalla emetrà token amb IntranetMutationCsrf::token('course_state') un cop autenticat. El gateway futur llegeix màxim 8193 bytes, passa cos a IntranetCourseStateCommand::run i transforma errors coneguts a JSON minimitzat, Cache-Control no-store; errors inesperats a 503 sense SQL ni secrets. Factory privada amb connexió PDO autoritzada i registre de polítiques explícites; mai noms de classe ni actor des del client.

1. prepare: {action, edition:{any,mes,curs}, from,to,reason}. Retorna operation_id, estat PREPARED, resum, origen/destí i caducitat. No modifica curs, no envia avisos. Repetir prepare pot crear un altre esborrany sense efectes; confirmar-ne un invalida els altres per generació.
2. confirm: {action,edition,operation_id,confirmed:true}. Confirma EXACTAMENT el pla preparat per l'actor original, no accepta imports, llistes de matrícules ni nou destí. Persisteix RUNNING abans de qualsevol pas.
3. resume: {action,edition,operation_id}. Un únic pas acotat cada petició. Retorna RUNNING/WAITING/REVIEW/DONE i progrés; no recarregar ni mostrar èxit si no és DONE. Mateix id durant tota la recuperació.
4. status: {action,edition,operation_id}. Consulta el mateix journal. Només actor original amb ACL vigent; recuperació per un altre operador requereix política d'autorització i auditoria específica (no inventada aquí). El client ha de retenir l'ID original; no reenviar una nova confirmació per substituir un ACK perdut. Perdent l'ID després de confirmar, cal operativa supervisada de recuperació, no crear una altra operació.

## Contracte de handlers

IntranetCourseStateHandler::policyVersion() identifica codi/política immutable durant l'operació. plan(PDO, command) és lectura pura determinista amb camps revision (SHA-256 de totes les precondicions), steps (noms únics, ordre estable, <=32), summary (recomptes no sensibles), manifest immutable minimitzat. Planifica amb el mateix PDO i lock d'edició; el handler ha de comprovar també dates, aules, tutela, inscripcions, admissió i altres precondicions segons política. No dades personals ni tokens al manifest/resum; referències internes només quan imprescindibles. Cada pas ha de verificar la pertinença i l'estat esperat propi, no només el curs ESTAT.

advance(PDO,command,plan,step,key) pot escriure dades WEB transaccionals o una intenció durable local; no pot iniciar/confirmar transaccions, fer DDL, SMTP, crides remotes ni escriure en una altra connexió. L'ACK DONE només amb efecte o recepció acreditada, WAITING si pendent, REVIEW si ambigu. Un error llançat desfà el pas i el seu ACK; el journal anterior roman actiu. Els resultats WAITING/REVIEW queden registrats; resume ha de reconciliar el mateix pas, no tornar a fer un efecte incert. El worker específic haurà de deduplicar per SHA-256 operation_id+step; si necessita subpassos, afegir identitat estable de matrícula/canal/lot i journal propi. No marcar com DONE només perquè s'ha encolat la feina; cal ACK final de l'efecte definit. No executar SMTP directament ni prometre retorns.

El lock WEB i active_key serialitzen consumidors d'aquest gestor, NO tots els escriptors externs: cadascun ha de respectar el fence d'edició i els locks canònics. La generació detecta ABA de les operacions del gestor; un escriptor legacy extern encara pot provocar ABA. Aquest és un bloqueig d'activació, no una garantia assolida. Handlers i workers han d'aportar preflight, fence comú amb WEB/PAY, conciliació i proves reals. L'operació queda activa davant d'una fallada; no hi ha expiració que alliberi reserves ni compensació automàtica. No permetre tancament manual arbitrari.

## Coordinació

- ACTIU/PENDENT: el xat propietari implementa handlers d'aquesta interfície, sense copiar l'antic executor; defineix efectes sobre curs/cursos/aules, tutors, alumnes, Moodle, admissió i enllaços; només intencions/ACK de notificació. La pantalla i la consulta es mantenen en fronts separats. No hi ha handler inscrit en aquesta branca.
- ANUL·LAT: #2188 és el productor, #2113 el motor acadèmic; #2181 expedients/reserves; #2182 disponibilitat/fence/conciliació; #2177 política fiscal. Adaptar com a treballadors/handoffs amb el mateix operation_id i claus estables, sense invocar el servei acadèmic que obre la seva pròpia transacció dins advance(). Primer fence, després manifest d'inscrits, handoffs durables i ACK independents de baixa/PAY/fiscal/notificació. Si el manifest canvia abans del confirm, tornar a preparar. No duplicar expedients, reserves, motor econòmic o emissor fiscal. No tocar PAGAMENT fins moviment real. No saldo, compensació, rectificatives ni AEAT.
- No reactivar mostrarMain.php, no modificar el JS, Intranet.php o controladors d'altres PR. La pantalla serà qui coordini els POST i espera d'ACK. Cap ruta pública, factory, flag o desplegament.

## Proves i criteris NO-GO

Suite candidata intranet/tests/intra-course-state-contract-no-db.php (validació identitat, parelles, pla, clau de pas, origen/mètode i cos HTTP). No acredita sessió, SQL o concurrència.

Proves MySQL8 en BD descartable i HTTP autenticat pendents:
- Dos operadors confirmen la mateixa edició, amb ordres oposades: únicament un active_key; cap segon efecte. Confirmació obsoleta/expirada i manifest alterat no muten. Operació ja DONE retorna el resultat original.
- Crash abans/després de confirm, error enmig del pas i ACK perdut després de commit: mateix id i pas; cap duplicat. WAITING i REVIEW mantenen fence. Versió de política diferent bloqueja.
- Handler local falla després de modificar una fila: rollback tant del canvi com del log. Handler extern: receipt duplicat o incert no duplica efectes; no avançar a DONE.
- Provar actor diferent, sessió revocada, CSRF absent, ACL READ sense WRITE, GET/PROD/cross-origin, edició absent/duplicada, estat no reconegut, MyISAM, triggers, taula absent, casing, altres escriptors i canvi ABA.
- Anul·lació amb #2188/#2181/#2182/#2113: altes concurrents, callbacks tardans, parcialitats, reserves existents, factures sense diners, PACK/GRUP/USOC. Pendent acceptació conjunta, no assumir funcionalitat operativa.
- PHP 8.5, lint del checkout, schema guard complet, prova amb dades sintètiques, UI i recuperació supervisada pendents. No canviar main, ni DDL, flags, SMTP, AEAT o desplegament.
