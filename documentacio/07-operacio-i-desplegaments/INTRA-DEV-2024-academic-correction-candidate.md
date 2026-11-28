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

## Conciliació PENDING — candidat de lectura (28/11/2026)

`pendingEvidenceQuery()` i `inspectPending()` permeten investigar una intenció concreta PENDING mitjançant ID de matrícula, DNI autoritzat i operation_id de 32 caràcters hexadecimals. Consulta preparada SELECT, comparació NULL-safe de bytes, estat, data, actor històric i motiu antic/nou. Només retorna un codi d'evidència, no el text ni l'actor. No hi ha endpoint ni canvi d'outcome.

| Evidència | Interpretació operativa (no resolució) |
| --- | --- |
| MATCH_NEW | El snapshot coincideix amb el candidat nou; no acredita qui ha escrit ni descarta ABA. |
| MATCH_OLD | Coincideix amb l'anterior; no acredita que l'UPDATE no s'hagi aplicat mai. |
| CONTEXT_CHANGED | Estat, data o actor ja no coincideixen; revisar circuit de baixa/canvi. |
| DIVERGED | Motiu diferent dels dos snapshots; revisar historial. |
| AMBIGUOUS_INTENT | Antic i nou iguals; journal inconsistent. |
| MISSING_OR_IDENTITY_MISMATCH | Matrícula absent o identitat no coincident; investigar sense exposar dades. |

Si no hi ha una intenció PENDING per l'operació i matrícula indicades: 404. La lectura no bloqueja ni estabilitza writers legacy. Un operador autoritzat ha de verificar la traça privada i evidència independent abans de decidir; si és insuficient, mantenir PENDING. No marcar APPLIED/CONFLICT, repetir l'append ni desbloquejar per coincidència textual. Encara cal aprovar el procediment i política d'accés/retenció, dissenyar resolució auditada i verificar identificador estable de matrícula (el journal no conserva DNI). No connectar al modal abans de l'autorització. Les comprovacions de contracte SQL són preparades, no executades; pendent MySQL real, ACL i escenaris de fallada/concurrència. Cap DDL, canvi de dades, activació o deploy.

## Continuació: editor DEV connectat (28/11/2026)

Implementació candidata de MOTIU_BAIXA amb modal propi, acció separada de les dades personals. El control només es genera per C/X amb data de baixa i `INTRA_DEV_ACADEMIC_CORRECTION_ENABLED=1`; amb permís WRITE el client el mostra. Els dos POST es protegeixen també al servidor: host DEV, sessió, READ+WRITE, origen i CSRF, llista exacta de camps, ID+DNI, actor de sessió. No hi ha GET mutador. `academic_correction_fields` obté valors exactes del WEB, exigeix auditoria InnoDB i cap PENDING previ. El client mostra el motiu actual amb text escapable, envia només nota i snapshot, evita doble clic, ignora respostes obsoletes, no reintenta resultats desconeguts i rellegeix l'alumne després de l'èxit. `academic_correction_save` utilitza l'append auditada i el CAS existents. No canvia estat/data/actor de baixa ni pagament.

El flag NO s'ha configurat ni activat; l'esquema continua sent proposta no executada. Cal aprovació de semàntica, privacitat/retenció i operativa de conciliació, SQL MySQL real, PHP lint/preflight, HTTP ACL i revisió visual abans d'habilitar-lo. L'inspector PENDING continua sense ruta; resolució manual auditada encara no implementada. La resta dels nou camps requereixen els circuits específics: no s'han retirat, no es declara tancada #2024. El document anterior descriu fases prèvies, no l'estat del nou editor.

Proves sobre els blobs de la branca: contracte estàtic 94/94 PASS; fixture asíncrona 184/184 PASS en V8 amb dobles Node/jQuery, inclosos snapshot obsolet, doble clic i error 503. No és execució Node nativa, PHP, MySQL ni navegador. Preflight ampliat als dos fitxers PHP del candidat, pendent executar. Sense main, DDL, dades, deploy, flags ni Actions.
