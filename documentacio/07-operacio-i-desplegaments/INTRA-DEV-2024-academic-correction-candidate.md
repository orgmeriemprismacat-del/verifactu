# #2024 — proposta de correcció històrica auditada (28/11/2026)

**IMPLEMENTAT PARCIALMENT EN BRANCA / PENDENT DE DECISIÓ / NO CONNECTAT / NO-GO.** Base exacta PR #1956: 81eaf06373c10085041312de242d6a3f0b1334f0. No s'ha recuperat l'UPDATE dels 22 camps ni s'ha habilitat una ruta. No s'ha retirat cap funcionalitat de manera definitiva.

## Evidència nova

- Original Intranet.php blob b4b3ee742c705d823f79533bdf295a61484daf4b: línies 1042–1045, canvi escriu C i baixa X (també PERENNE=X); 1143–1144, morositat usa un altre writer; 7714–7814, dades de baixa llegides per la pantalla de canvi; 8632–8636, MOTIU_BAIXA concatena motiu anterior, codi destí i text de canvi. No es pot tractar com una nota ordinària ni sobreescriure'n la història.
- Original web/ajax/inscripcio_mailing.php blob 3af3ab8e0216fea0c5778c71266e8df35497d86d, línies 24–26: valors mailing_consentit i mailing_no_consentit. No prova el mapatge a INSC_MAILING; prova que el consentiment existeix al flux. Pendent traçar persistència/baixa i sincronització. Dos blobs mailing legacy no descodificables UTF-8 amb el connector.
- DATA_INSC afecta ordre de fitxa general, dates relatives i consulta de canvi. No aprovar canvi manual indiscriminat.
- CERTIFICAT/GENERAT: acció coordinada acadèmica, conservar OBS CERT. DATA_BAIXA i QUI_BAIXA: data i actor de l'acció històrica, no substituir en editor genèric; conservar correcció específica pendent de disseny i autorització.

## Implementació candidata acotada

IntranetAcademicCorrectionCandidate: pla i persistència proposada per afegir una rectificació textual al motiu d'una baixa o canvi ja registrat C/X, amb data vàlida. Preserva exactament el prefix històric, actor, data, estat i camps econòmics. Condició UPDATE compara estat/data/motiu/actor anteriors amb NULL i bytes exactes. Valida longitud, charset, nota no buida, ID i DNI; no accepta columnes lliures.

Auditoria proposada: taula InnoDB separada (SQL només en aquest dossier, no migració activa). Intent PENDING confirmat en autocommit abans de tocar MyISAM; resultat APPLIED o CONFLICT després; bloqueig d'operació concurrent per matrícula i PENDING sense resoldre. En cas de fallada després de l'intent, no declarar rollback ni reintentar automàticament. El protocol no és una transacció atòmica entre engines; cal conciliació operativa privada i revisar privilegis/retenció de dades personals. No posar motius, DNI ni excepcions SQL a logs públics. El journal conserva old/new i actor; no inclou DNI.

## Pendents i aprovacions

- Aprovar semàntica de rectificació textual (append), permís, retenció i esquema; definir conciliació manual de PENDING que no assumeixi APPLIED només perquè coincideix el text.
- Contrastar consumidors WEB/mail i l'esquema físic DEV. Revisar interacció amb writers legacy i possibles transicions ABA. El lock no els coordina: el CAS redueix el risc però no prova concurrència distribuïda.
- Connectar editor/modal i endpoint només després de decisió: POST, READ+WRITE, sessió, CSRF i mateix origen; actor autenticat no proporcionat pel client, snapshot exacte, relectura i error 409. No mostrar un botó encara inoperatiu. L'auditoria dels camps personals de #1956 també resta pendent.
- Resoldre els altres nou camps amb els seus circuits (baixa/canvi #2007/#2008 i #2003/#2004; certificats, Moodle i mailing). Cap camp es declara suprimit.
- Prova pura preparada; no executada. Cal PHP, SQL, concurrència real MyISAM/InnoDB, fallada abans/després UPDATE, recuperació, ACL, UI i paritat. Sense Actions, migració, merge a main ni deploy.
