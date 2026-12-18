# Propòsit
Preservar el context de treball disponible a ChatGPT per facilitar continuïtat entre agents. Snapshot de memòria, no auditoria del codi: els estats històrics poden haver canviat. Les PR i el codi són la font de veritat de l'estat implementat.

## Decisions vigents i prioritats (18/12/2026)
- Mantenir mode transitori i devolucions V5. No duplicar motors, writers, projectors ni registres. No merge ni desplegament en les tasques d'integració en curs.
- Secretaria sempre ha de poder efectuar canvi de curs; no exigir consentiment addicional del pagador ni revalidació del consentiment sota bloqueig. Això no elimina titularitat econòmica ni traçabilitat.
- Si l'alumne ha pagat, els diners són seus; si ha pagat una entitat, són de l'entitat. Diferenciar alumne, pagador, titular dels diners, deutor i destinatari fiscal. Deute de l'alumne o de l'entitat segons responsabilitat acreditada.
- #2112 canvi de curs: completar execució acadèmica, matrícula destí, tancament origen, Moodle, pagaments PAY pendents, comunicacions, interfície, recuperació. Connectar #2179, #2181, #2182. Integrar anul·lacions massives FAC044 / lockedCourseCancellation() / massCancellationPlan() / UC-028.
- #2113 baixa econòmica: integrar motor compartit #2182; revisar incompatibilitats pendents. Baixa sense pagament o conservant diners sense compromisos previs permesa; bloquejar devolució anterior pendent de projecció, reserva aliena activa o expedient anterior incompatible.
- #2179 gestor pagador: acreditar titularitat amb fonts independents, pagaments de tercers, empreses, tutors, múltiples cobraments, devolucions, traspassos i USOC. Assumpció del deute i revocació d'enllaç de pagament; mantenir Template.php original. Publicar contractes per #2112/#2181/#2182. Auditar escriptors directes PAGAMENT.
- #2180: retorns externs, baseline, PREPARE, recover, ACK, conciliació, recuperació de confirmacions interrompudes; propietat de connexions i bloquejos compartits; connectar #2181/#2182; contracte #2180#issuecomment-7788773213.
- #2181: expedients devolucions V5, connexió UC028 i anul·lacions massives amb #2112, reserves pròpies consumides mitjançant #2182; no alliberar reserves anticipadament. Conciliació i resolucions econòmiques.
- #2182: writer compartit de traspàs sobre reserva pròpia, consum atòmic, conservació romanents per lot, traçabilitat CHARGE original, concurrència i exclusió reserves alienes, idempotència, recuperació, contractes d'integració, reutilitzar projector existent. No consentiment del pagador com a precondició del canvi.
- Bloqueig transversal cobraments PAY i recuperació integral UC-028 → FAC044 → WEB.
- Treball paral·lel proposat amb Claude: auditoria PHP 8.5, proves unitàries workers, seguretat WEB/INTRANET, interfícies/modals, Moodle, escriptors PAGAMENT, SQL/índexs, auditoria independent sis PR prioritàries. Separar branques i responsabilitats.

## Arquitectura SIF
pay.prisma.cat/sif autoritat fiscal central: numeració, hash chain, registre, cua AEAT, documents, relacions. issueInvoice() únic creador de factura; registerPayment() només moviments econòmics. Seqüència fiscal única amb SELECT FOR UPDATE; idempotència obligatòria, DS_ORDER deduplicador, mínim 3 retries, cua Redsys durable i worker/dispatcher CURS/PACK/GRUP/REGAL/USOC; persistir UUID_FACTURA/UUID_PAYMENT. Duplicats i callbacks tardans a REVIEW sense reemetre.
Taules: factura, factura_linia, factura_rectificacio, factura_documents, fiscal_sequence, fiscal_chain_state, fiscal_queue, factura_registres, payment_transaction, payment_allocation, credit_balance, fact_rels, errors_verifactu, redsys_notifications.
Objectius: immobilitat, integritat, traçabilitat, hash, rectificatives, registre AEAT. Rectificatives S/I; F3 no ofertada. EXEMPT amb reason; rectificatives hereten classificació. PDF/QR AEAT TEST/PROD, UTF-8, 30–40 mm, custòdia privada immutable.

## Regles econòmiques i fiscals
- Cada pagament confirmat genera factura nova si no existeix factura prèvia; si existeix, assignar-hi cobrament. Fraccions anteriors no bloquegen següents; permetre fraccionament amb curs iniciat.
- Exempció art. 20.Uno.9 LIVA indicada; anticipada abans d'inici, ordinària després (decisió de projecte a contrastar normativament).
- PACK/GRUP: 1 CHARGE per rebut, N assignacions, factura pel descobert; multireceptor pendent en snapshot octubre.
- ID_PAG únic per inscripció, compartit PACK/GRUP, reserva amb lock, necessari SMTP inicial. Corregir max(idpag)+1 a Intranet.php i equivalents.
- Dades fiscals mínimes: DNI, nom fiscal, adreça, població, província, país (Espanya per defecte).
- Descomptes tipus 0 REGAL (pausat), 1 Alumne, 2 Carnet Jove, 3 Jornada, 4 Afiliat USOC, 5 Discapacitat, 6 Família nombrosa, 7 Monoparental, 8 Violència de gènere, 11–99 Promocions; acum i percentatge.
- Docent novell UC-111/116/117: saldo promocional parcial, caducitat, concessió única, preferit postpagament.
- USOC afiliat descompte ordinari; curs finançat: alumne 10€, entitat resta, validació secretaria; model ENTITY_FINANCING i assignacions SIF a revisar.
- Casos prioritaris: canvi curs, baixes, despeses gestió, factura prèvia, fraccionat, duplicat Redsys, reintents DS_ORDER, transferència multif factura, empresa/responsable paga, descompte posterior, promocions, pack dues línies, grup, morositat, pendent superació curs, PDF/QR, errors AEAT/PDF, operacions informatives.

## Entorns (snapshot octubre, revalidar)
PAY dev/test/pre/prod; web-pre; intranet-pre. PAY-DEV DocumentRoot /htdocs/public; privats fora public, .htaccess bloqueja extensions sensibles. BD SIF sif_dev/test/pre, prod factures; INTRANET intra_dev/pre, prod intranet_prisma; WEB web_dev/pre, prod gestio; auxiliar gestio_dev. sif_dev esquema complet; web_dev/intra_dev inicialment buides. Certificat AEAT DEV preproducció validat navegador fins 17/11/2027, aeat-check.php OK. Dompdf i qrencode disponibles DEV; PHPMailer sol·licitat. Limitacions històriques: FTP sense SSH/CLI, GitHub Actions sense crèdit, Redsys proves no activat. No donar per vigent sense verificar. Previsió normativa anotada octubre sobre ajornament fins 2028 no confirmada aquí: verificar BOE/AEAT.

## Històric UC i PR (octubre, no estat actual)
- UC-003 Redsys asíncron #340, 7 tests unitaris OK, integració #267 pendent aleshores.
- UC-014 compra curs #105, PDF/QR #188, emissor adreça #523, exempcions/rectificatives #501/#526.
- UC-017 regal implementat main, verificació pendent aleshores; REGAL/TALLER/JORNADA pausats.
- UC-020 alumne #54 integrat; read model econòmic pendent aleshores.
- UC-071 canvi curs #391 UUID_CHANGE/UUID_EVENT.
- UC-006/010 devolucions/TPV cadena procedència i duplicats.
- UC-011 històric E_FACT vs EMESA_ABANS_COBRAMENT; inventari migració.
- Intranet: fitxa econòmica alumne, analitzador TPV, passar pagaments, canvi/baixa, consulta original↔rectificatives.
- UC-002 #1218 cobrament factura existent: assignacions factura/inscripció, idempotència, ACK, recuperació, projecció postcommit. Mantenir 503 fins acceptació conjunta; no esperar UC-023 per subflux independent.
- Consulta alumne #1167/#903: mantenir cerca, impedir GET econòmics antics, modal/workspace sense tocar cobraments ni restaurar intranet antiga. Modal antic consumidor #1214 pendent aleshores.
- SAVE_SEND: alumne i Secretaria via getauthSecretaria(); adreça addicional pendent de decisió aleshores.
- UC-023 F1 manual: emissor dins mateixa transacció CHARGE/assignacions, font bancària/comptable autoritzada; ManualFirstFractionAtomicHandoff coordinador no emissor. Confirmació explícita passar pagaments TPV/banc amb comanda/referència i opció dades facturació.
- UC-047/058 #1220/#969/#1020; altres UC relacionats 004,008,009,015,016,020,036,044,049,053,054,078,081,087,088,101,111,112,116,128.
- Conciliar #944 amb #852/#942/#945/#856 multireceptor; #1096 UC112, #1109 UC111.
- Validació històrica pendent 18 suites reals, MySQL8, HTTP/funcional.
- P1 històrica WEB+SIF: curs/pack/grup Redsys→SIF, factura manual intranet, PRE HMAC/intenció/callback/worker/PROCESSED. Després panell SIF, dashboard, exportacions AEAT, versions/declaració responsable, cua/retries, registre AEAT, mode auditor.

## Organització
Targetes Trello petites per feina, incidències i millores, sense perdre acreditació. Redistribuir tauler 4 Intranet a 4a/4b/4c/4d segons responsabilitat. Revisió setmanal dimarts. Planificació preferida: dl/dc/dj VeriFactu, dt reunions/correccions, dv màrqueting. Seguiment diari de novetats oficials AEAT/BOE.
 
## Ús del snapshot
No interpretar peticions de continuació com a evidència de feina completada. Abans d'implementar, contrastar PR, contractes, tests i dependències reals. No inclou credencials, dades personals ni informació aliena al projecte. No és una exportació literal de tots els xats ni de memòria interna inaccessible.
