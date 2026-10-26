# UC-013 — implementació del circuit vigent i comprovació integrada

26/10/2026. Encàrrec explícit: continuar fins a implementar tot el cas d’ús. Aquest tall completa els buits de canal detectats després de reconciliar les proves: baixa acadèmica canònica, formulari de resolució per pagador i productor/consumidor de comunicació del canvi de curs. Aplica les decisions vigents de finançament (10 EUR alumne, resta entitat), exactitud monetària, tarifa contractual aprovada, aprovació UC-074 i emissió UC-005 separades.

**Estats diferents:** implementació en branca i proves locals sintètiques segons l’informe final; cap integració a main, activació, migració de bases reals o desplegament implícit. PENDENT VALIDACIÓ FISCAL dels supòsits reals. La variant de quotes zero i la resolució automàtica d’excessos sense decisió expressa continuen rebutjades; no s’ha inventat una regla per aquests supòsits pendents.

## Matriu de recorregut implementat

| Acció de la fitxa | Entrada i implementació canòniques | Contracte / límit |
|---|---|---|
| A01–A02: sol·licitud WEB | `web/pagina_inscripcio_afiliats.php`, `web/ajax/enviarInscripcioAfiliat.php`, `UsocFinancingTariff` | ENTITY_FINANCING separat d’afiliació ordinària; tarifa vigent i quota congelada a servidor. L’import del navegador no fixa la tarifa. |
| A03: validar/denegar | Pantalla `alumnes-validar-descomptes.php`, controlador `uc019-secretaria.js`, API i serveis UC-019/SIF | Sessió i rols acreditats, CSRF, journal durable, comprovació COMMITTED; comunicació separada. |
| A04: quota alumne | Checkout PAY, intenció USOC, callback signat, worker i projecció específica | Factura i assignació de 10 EUR; cap suma de cobraments d’entitat per IDPAG; recuperació sense duplicats. Avís de quota pròpia, sense afirmar que tot el curs està liquidat. |
| A05: consulta | Panell de l’alumne i `alumnes-usoc-financament.php`, proxies HMAC | Enllaç contextual a l’expedient amb ID/IDPAG, permisos de lectura i escriptura independents. |
| A06: factura entitat | Formulari de finançament i `UsocEntityInvoiceService` | Receptor explícit i quota aprovada. Emetre factura no inventa cobrament. Recuperació després de factura emesa/cas pendent. |
| A07–A08: ingrés i reconciliació | Formulari, `UsocEntityPaymentService`, `UsocCaseReconciler` | Ingrés bancari comprovat, import exacte i idempotència; només FINANCING_RECONCILED amb els dos pagadors conciliats. |
| A09: baixa | Formulari nou, `execute_cancellation`, servei fiscal/econòmic existent i `UsocCancellationAcademicService` | Decisions expresses per pagador; rectificar requereix referència UC-074 vàlida. Registrar retorn no ordena transferència. El tancament acadèmic només segueix una resolució SIF COMPLETED del mateix actor. |
| A10: canvi de curs | Preparació, tarifa, reserva, Moodle, handoff, aprovacions per pagador, execució i avís | Sense copiar PAGAMENT ni diners d’entitat a l’alumne; destinació pendent d’activació separada. Excés pendent visible, sense devolució automàtica. |

Els documents fiscals, permisos de consulta, emissió/rectificació i custòdia de pagaments reutilitzen el nucli existent. La creació d’una factura no equival a acceptació AEAT, lliurament d’un PDF o activació acadèmica: aquests estats i els seus consumidors continuen independents.

## Comunicació del canvi de curs

La pantalla ofereix preparar l’avís com a opció explícita. El destinatari es resol al SIF a partir del checkpoint propietat de l’actor i les dues matrícules WEB; només retorna un hash, no l’adreça. Si les adreces discrepen, exigeix revisió. L’input de l’execució incorpora el destinatari explícit i la cua es confirma amb el resultat final del canvi.

`UsocCourseChangeNoticeComposer` prova que el missatge és una de les notificacions del resultat COMPLETED, amb clau, matrícula origen/destí, IDPAG, curs, destinatari i handoff concordants. El worker privat existent consumeix només la variant `usoc=true` del template COURSE_CHANGE_CONFIRMED. El canvi de curs genèric continua fora d’aquest consumidor, tant per lot com per UUID. Es comprova la font una altra vegada després del claim. Si el destinatari canvia, no s’envia; si el transport deixa un resultat incert, SENDING no es reenvia automàticament.

El missatge confirma el canvi acadèmic, sense adjuntar factures ni afirmar una devolució o liquidació econòmica. Reutilitza el transport privat: dry-run per defecte al CLI, opt-in SMTP independent, QA de DEV i protecció PRE/PROD. Cap correu real enviat en aquest treball.

## Baixa acadèmica i formulari

El formulari presenta decisions fiscals i econòmiques independents, sense seleccionar automàticament el tipus fiscal ni inventar una aprovació. Accepta les referències d’aprovació del circuit UC-074 i les dades dels retorns comprovats; el backend existent en verifica causa, import i procedència per pagador. El frontend conserva només la referència de recuperació. Després d’una resposta incerta exigeix consultar estat; una resposta d’una altra matrícula no habilita el tancament. Un resultat conegut permet preparar una altra baixa de manera expressa.

El nou adaptador acadèmic reutilitza `UsocMoodleCourseWithdrawal` i les connexions amb pin de base del runtime acadèmic. Requereix gates/rols propis i resolució SIF COMPLETED, CANCELLATION, REQUEST_ID i ACTOR_ID concordants. Comprova InnoDB i els dos esquemes Moodle. Usa el mateix lock d’origen que el canvi de curs i la projecció del cobrament.

El motiu acadèmic queda congelat abans de les retirades. Es retiren l’edició i l’aula oberta quan correspon, es revalida l’origen sota lock i només aleshores es tanca WEB amb `INSC CURS=X`, `PERENNE=X`, DATA_BAIXA, QUI_BAIXA i MOTIU_BAIXA. Aquest estat i els camps provenen de `updInscBaixaCurs` del codi original; no s’ha copiat la classe legacy sencera. Es preserven PAGAMENT i les dades fiscals. El marcador final permet reintent del mateix request/actor/motiu sense repetir efectes; un motiu diferent requereix revisió.

El panell contextual enllaça ara amb l’expedient canònic preidentificat. Es retira la referència a un JavaScript de lifecycle absent del canal canònic. Els nous controls són independents i desactivats per defecte:

- `SIF_USOC_CANCELLATION_UI_ENABLED=0`.
- `SIF_USOC_CANCELLATION_ACADEMIC_ENABLED=0` i rols explícits.
- Els gates SIF d’execució, UC-074 i UC-005 mantenen el seu contracte anterior.

Preflight nou: `php intranet/preflight-usoc-cancellation-academic.php`. Només comprova configuració/esquema; no crida SIF ni modifica matrícules o Moodle.

## Fitxers, dependències i evidències

El manifest PAY incorpora `UsocCourseChangeNoticeComposer`; el preflight d’intranet inclou els nous adaptadors i JS. Les dependències compartides són `NotificationOutboxDeliveryService`, `NotificationPhpMailerTransport`, el worker/composer privats i el runtime acadèmic amb `UsocInput`. L’origen de la baixa és el SQL original verificat; els canvis viuen exclusivament als canals canònics. `original/` i `codi-drive/` romanen intactes.

[Informe final integrat](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-implementacio-integral.json) amb ordres, resultats i hashes: **36 ordres PASS, fonts estables; bateria USOC de 52 fitxers, 300 PASS / 0 FAIL**. Bateria USOC completa, proves de notificació/claim, frontend de baixa i canvi, HMAC de destinatari, esquema acadèmic sintètic, paquet declarat, frontera HTTP i regressions compartides. Les proves amb DOM/PDO/transport simulats es distingeixen de MySQL/HTTP locals reals; no s’extrapolen a hosting, correus o campus reals.

## Fora de l’acreditació local

El desenvolupament no autoritza posar-lo en marxa. Resta verificar configuració/grants, dades reals i recorreguts d’entorn, revisar la classificació fiscal dels supòsits reals i autoritzar el desplegament. Els tractaments no definits (quotes zero o resolució automàtica d’excessos) es mantenen bloquejats. No es declara verda la suite SIF global ni desplegat el cas d’ús.
