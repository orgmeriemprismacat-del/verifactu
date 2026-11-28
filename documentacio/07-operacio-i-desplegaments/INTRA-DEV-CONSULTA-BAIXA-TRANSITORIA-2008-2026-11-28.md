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
