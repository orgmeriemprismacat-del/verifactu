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

## Continuació: revisió administrativa de PENDING i semàntica de mailing (28/11/2026)

- Conciliació implementada a la branca: POST `academic_correction_pending` i `academic_correction_review`, formulari en el modal, actor de sessió i READ+WRITE/CSRF/origen/DEV. Llista privada explícita de revisors amb `INTRA_DEV_ACADEMIC_CORRECTION_REVIEWERS` (array JSON d'actors; buit/absent/invàlid denega), addicional al permís existent. No s'ha concedit cap permís.
- L'auditoria proposada incorpora `identity_mac` HMAC-SHA256 d'ID de matrícula i document exacte, sense document en clar. `INTRA_DEV_ACADEMIC_CORRECTION_AUDIT_KEY`: clau aleatòria estable de 32 bytes en hex, custodiada fora del repositori; absent/invàlida denega el flux. No rotar/destruir sense procediment de reidentificació i preservació dels pendents. Comparació binària de document; una discrepància històrica de caixa/espais necessita verificació, no associació automàtica. No és prova de continuïtat davant reutilització d'ID+document ni anonimització del journal.
- Només un operador autoritzat amb evidència independent pot registrar `REVIEWED` per MATCH_NEW/MATCH_OLD. Es conserva operador, codi i referència privada no personal; la referència és una declaració de l'operador, no validació automàtica de l'evidència. UPDATE condicional del journal, amb reavaluació de context i valor, lock comú amb l'editor; mai UPDATE de la matrícula ni repetim l'append. No converteix la coincidència en APPLIED; DIVERGED/CONTEXT_CHANGED/AMBIGUOUS/identitat discrepant continuen PENDING. Casos sense evidència es mantenen bloquejats. Cal aprovació de l'operativa, revisors, retenció i clau. SQL és encara proposta, cap DDL/flag executat.
- Mailing: contrastats originals CURS blob 2c730d9193ff36b698d341e329a8f77273e3f089 (558–560, 638–648), PACK 817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1 (469–471, 562–572) i BESCANVIA 34c4a2bbd479fd8a3a682c0c3415aed52e90d360 (479–481, 528–538), i canònics CURS 303ff881fc3ea66901434e91e11957c91f8cdd9d (1065–1067, 1254–1265), PACK e442ae9ce921fdcecc2740efdd03c4b1a29aa688 (884–886, 1052–1061), BESCANVIA 959111bc26ccd041b3749138759f545267c787d4 (474–476, 787–796), UC020bPendingEnrollmentWriter f7edcbd5337e956468daa3516f8aa0287cc40097 (536). Registred=X, Yes=1, resta=0. El flux legacy amb 1 consulta i insereix si manca a mailing; X és subscripció existent en aquell moment, 0 no acceptació a la matrícula, no baixa global. Lector mostra valor i descripció; desconeguts romanen visibles sense inventar significat. No s'ha implementat alteració del consentiment ni de la subscripció; falta revisar tots els consumidors i l'acció de correcció històrica amb prova independent.
- DATA_INSC afecta també detecció d'inscripcions en els darrers 30 dies, notificacions amb DATEDIFF>3 i ordre de matrícula més antiga/recent (original Intranet.php b4b3ee742c705d823f79533bdf295a61484daf4b línies 118, 176, 790–794, 947). No canviar directament sense validar els fluxos. INSC CURS i PERENNE lligats a baixa/canvi i Moodle; CERTIFICAT/GENERAT a resultat acadèmic; OBS CERT a journal de PDFs; DATA_BAIXA/QUI_BAIXA a atribució històrica. Cap eliminació de funcionalitats ni decisió d'ajornament definitiu.
- Proves PHP CLI 8.4.24 sobre els mètodes purs extrets del blob de la branca (empremta de l'extracció 259ac60219b3e0d9f0af9938c9686d138a9e3f14 i prova exacta aeed68c746d703f0419c72d38a2eb09644ae4a86): **58/58 PASS**, sintaxi dels fragments purs i prova correcta. No s'ha executat el fitxer de classe complet ni la persistència mysqli.
- PR #1956 avançada a bb56f9e3da9fccb580c3438e19d9c2b0e0793999: conciliació a [70132d72](https://github.com/orgmeriemprismacat-del/verifactu/commit/70132d724c3b6609155f4d8bb7f3a6620a4935f4), conserva 14 fitxers no superposats i resol els cinc compartits (lector acadèmic amb callback de pagament, endpoints de cerca/matrícula i conciliació, JS de tipus i editor, contracte estàtic, preflight); ajust de fixture i versió JS. Després de la conciliació: **101/101** contractes estàtics i **202/202** regressió asíncrona amb V8/dobles Node/jQuery. Cap prova de BD, HTTP, Dompdf o Moodle real. Sense main, deploy, DDL, dades, flags ni Actions. #2024 OPEN, #2072 DRAFT / NO GO.
