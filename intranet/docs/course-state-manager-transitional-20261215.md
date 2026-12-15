# CUR-010 — Gestor compartit simplificat (DRAFT / NO-GO)

## Rectificació 15/12/2026

Meriem confirma que no calen les dues taules candidates del gestor i que l'anul·lació massiva ja té el circuit funcional acordat. Es retira el DDL candidat i la dependència del journal genèric. No s'ha aplicat cap migració. No es proposa una altra taula ni es reobre la decisió de l'anul·lació. Substitueix el contracte inicial d'aquesta PR i el comentari inicial a #2188 en allò referent al journal propi.

Referències: #2177 (mode transitori), #2193 (impacte i contracte ANUL·LAT), #2188 (productor), #2113 (baixa acadèmica), #2181 (expedients i reserves), #2182 (motor compartit), #2112 (canvi posterior), #2180 (retorn efectiu), #2192 (ACTIU/PENDENT), #2194 (comunicacions), #2196 (arquitectura comuna).

## Operativa

Conservar la pantalla i el procediment original «Guardar canvis i enviar missatges» i els punts comuns Intranet.php / mostrarMain.php. JS i gateway públic corresponen a la integració amb #2189/#2191. Una confirmació de l'operador, no una pantalla de passos tècnics.

- ACTIU / PENDENT: POST amb sessió, ACL READ+WRITE, origen i CSRF. Una transacció WEB, relectura i bloqueig d'edició, ús de Cur010ActivationPendingEffects::stage de #2192 amb el mateix PDO i port compartit de notificacions. Comprovar estat final i commit. Si l'estat ja és el destí, no repetir la mutació ni enviar avisos; retornar ALREADY_TARGET, que no és prova d'ACK de la petició. Si l'estat difereix, STALE_EDITION, recarregar. No hi ha prepare persistent ni resume genèric. El control de reintents d'avisos correspon al circuit compartit; no reenviar a cegues, ni reclamar idempotència completa davant d'ABA o ACK perdut fins que els serveis propietaris acreditin la correlació i els fences.
- ANUL·LAT: reutilitzar la vista prèvia/fingerprint de #2193 i el circuit acordat #2188/#2113/#2181/#2182. Una confirmació per edició, amb motiu original CURS ANUL·LAT; sense decisions econòmiques individuals. Baixes acadèmiques automàtiques, diners preservats, expedients Pendents de decidir per lots acreditats, factures amb revisió independent, invalidació d'enllaços i control de callbacks tardans. #2112 resol canvis posteriors, #2180 registra retorn extern efectiu. No reobrir la matrícula, no moure PAGAMENT sense moviment real. Reutilitzar identificadors, evidències i recuperació del circuit propietari; no duplicar-los en un journal de curs. El port IntranetCourseCancellationPort ha de validar impacte i estat anterior real sota els fences canònics, garantir idempotència i reconciliar ACK amb els serveis propietaris; no hi ha adaptador real d'execució en aquesta branca. Mantenir bloqueig mentre manqui. La recuperació no depèn d'un nou circuit genèric de resume/status.
- Reactivació d'una edició anul·lada: no reactivar matrícules automàticament; l'handler acadèmic específic encara no és a #2192, per tant no s'exposa en aquesta candidata. No és una nova decisió funcional.
- Comunicacions: preparar després de confirmació, no SMTP des del gestor; delegar al circuit compartit i projectar els flags existents després d'ACK acreditat. La connexió entre l'escriptura WEB i el mecanisme comú encara no està integrada; no forçar outbox fiscal ni inventar FK, ni afegir taules d'aquest apartat. DEV sense destinataris reals.

## Contracte privat

IntranetCourseStateCommand::run: POST JSON, autentica actor des de sessió, ACL exacta READ+WRITE i CSRF course_state. Factory privada encara no publicada.

- preview_cancellation: action, edition {any,mes,curs}, from. Delega al port d'anul·lació i retorna només el resum autoritzat i el fingerprint del propietari. No efectes.
- confirm: action, edition, from, to, reason (pot ser buit; no és nova justificació obligatòria), request_id (32 hex, conservar per a la mateixa petició), fingerprint (null en ACTIU/PENDENT; SHA-256 de la previsualització en ANUL·LAT), confirmed=true. La clau de petició és correlació, no prova d'ACK ni autorització. El servei d'anul·lació ha de vincular-la al seu registre canònic; en cas d'incertesa, consultar els registres dels propietaris i no repetir a cegues.
- En ACTIU/PENDENT, el gestor usa l'estat real de curs i retorna ACADEMIC_APPLIED, ALREADY_TARGET o STALE_EDITION. El resultat acadèmic no acredita l'enviament dels correus. No assumeix que totes les escriptures externes respectin el lock.
- En ANUL·LAT el gestor retorna el resultat del circuit propietari, sense transacció WEB externa sobre operacions distribuïdes. Sense adaptador, 503.
- No hi ha cap registre ni taula propis de CUR-010. No es modifiquen Intranet.php, controlador de pantalla, codi d'altres PR o DDL de serveis compartits en aquest canvi.

## Validació pendent

La prova pura actualitzada valida identitat, parelles, mètode/origen i payload, confirmació explícita, fingerprint i absència de les ordres prepare/resume/status. No acredita sessió, SQL o execució real.

NO-GO: adapters #2192/#2194 i #2193/#2188, compatibilitat de contractes, permisos reals, InnoDB i índex real d'edició, fences amb altres escriptors, reintents i reconciliació entre sistemes, PHP 8.5/MySQL/HTTP i proves conjuntes. No s'ha executat la suite PHP en aquesta revisió. No es canvien decisions de negoci, ni es demana una nova decisió de l'anul·lació. Cap merge, desplegament, migració, flag, SMTP, rectificatives, saldos, compensacions o AEAT.
