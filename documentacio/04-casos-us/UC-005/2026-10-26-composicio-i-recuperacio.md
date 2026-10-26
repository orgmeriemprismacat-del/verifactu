# UC-005 — composició local i recuperació entre operadors, 26/10/2026

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATES / PROVAT LOCALMENT. UC-005 PARCIAL; no main ni emissió real acreditada.**

## SHA i abast

Main reconsultat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Fronts oberts, sense merge: #880 `a565d4e3c4a6a158896f66ce94ed458f298d2b63`; #1296 `a8e0cb0be880b84cdedf2fde1d108680c9a9c238`; #1322 `c16f379bd970d8293571fa31cf5cd9f857a459b0`; #1333 `756858770288101617bcbf0338956fb5245917f4`. #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` continua separat i no es modifica. Els commits contenidors de la continuació fixen les correccions noves, sense suposar-les a main.

S'ha construït una còpia temporal de prova des del pare local `0c7449ca7bbe28617bc52069cd2c8d7279f95809`, completada amb els 60 fitxers del delta del main remot i 51 fitxers runtime/tests seleccionats dels quatre fronts. Els 111 blobs rebuts s'han fixat al manifest, amb les substitucions del nou lot separades. No es fa git merge, no es publiquen els fronts en bloc, no es retoca main ni la carpeta de treball original. La còpia és evidència de prova, no candidata de desplegament. El registre de decisions de main es conserva; els acords de branca es consulten a les fonts i no se'n sobreescriu l'índex compartit.

AGENTS, registre/protocol, política R/subsanació/anul·lació del 10/10 i DEC-SIF-2026-10-12 preservats. Decisions de rols UC074 del 24/10 i d'abast/circuit comú del 26/10 consultades als seus fronts; no s'inventa una regla fiscal nova.

## Defecte reproduït i correcció als propietaris

**UC005-RECOVERY-02.** A aprova una proposta i perd la resposta de confirmació. Abans que consulti l'estat, B aprova una proposta diferent sobre la mateixa factura. `InvoiceQueryService::view` mostra correctament la decisió més recent B; el canal antic només hi buscava l'execució A i no la podia reconèixer. No s'ha alterat la semàntica del lector general ni s'ha creat un lector fiscal competidor.

- **#1296, FiscalCorrectionClassifier::proposalResult:** després de recuperar l'aprovació vinculada a la proposta/actor/factura/entorn, reutilitza `InvoiceReadRepository::findRectificationExecutionByDecisionEvent` amb l'event aprovat exacte. Retorna `execution` només si existeix evidència terminal SUCCEEDED/REUSED. Una confirmació REQUESTED no acredita emissió. La versió v1 conserva `state=APPROVED` per a l'aprovació i afegeix l'execució separada.
- **#1333, InvoiceTreatmentWorkflow::accept:** valida que l'execució coincideixi amb la decisió privada, UUID d'audit/factura i resultat terminal; passa a COMMITTED i bloqueja una nova confirmació coneguda. El decision_event_uuid continua privat. L'acceptació es fa sobre un estat provisional i només se substitueix la sessió després de validar tota la resposta: una recuperació invàlida no esborra UNKNOWN.
- **#1322:** nou runner de composició al front d'auditoria UC005, sense modificar el runtime dels altres propietaris. Requereix les peces revisades UC074/Intranet al mateix arbre; si falten, surt 2 amb NO EXECUTAT, no un PASS fictici.

La consulta de factura continua revalidant visibilitat abans de cada acció. Status no aprova ni emet. La cerca d'execució exacta no salta caducitat, política, font, HMAC, CSRF o permisos d'execució.

## Recorregut executat conjuntament

`InvoiceTreatmentWorkflow → InvoiceQueryService::view + InvoiceReadRepository + ResolvedInvoiceVisibilityPolicy → FiscalCorrectionClassifier` (proposta i aprovació real amb repositoris/audit reals sobre PDO sintètic) `→ FiscalCorrectionDecisionResolver estricte → RectificationCommandService::preview`.

S'usen respostes reals dels serveis, amb serialització JSON entre productor/consumidor. Prova de canvi de font rebutjat i preview anterior invalidat. La rectificació de destinatari manté total final 120.00 amb efecte fiscal 0.00: no és NO_FISCAL_EFFECT ni devolució.

Per a resposta perduda s'insereix una **fixture d'audit terminal** mitjançant el repositori real; no s'emet cap factura ni s'executa confirm d'InvoiceService. Després s'aprova la proposta B i es comprova recuperació d'A sense repetir confirmació. Això prova el contracte de recuperació; no certifica que el ledger o el callback fiscal complet produeixin aquella evidència de manera atòmica en MySQL.

## Resultats

| Prova local | Resultat | Límit |
| --- | --- | --- |
| Composició amb blobs publicats abans de corregir | 17 PASS / 3 FAIL | Defecte de recuperació reproduït; no deixat sense corregir |
| Mateixa composició corregida | **20 PASS / 0 FAIL** | Serveis reals, SQL i audit terminal sintètics |
| Productor UC074 de destinatari | **22 PASS** | FakePDO, font/política/actor/expiració/reús i execució exacta |
| Orquestrador Intranet | **28 PASS** | Gateway de fixture; execució mal correlacionada i REQUESTED rebutjats, UNKNOWN preservat |
| Snapshot productor/lector | **26 PASS** | FakePDO |
| Resolver estricte | **14 PASS** | FakePDO |
| Línies proxy #880 | **44 PASS** | Helpers reals, sense HTTP |
| Traspàs PDF #1322 | **8 PASS** | Bloc exacte del callback, no confirm complet |
| HTTP Intranet/HMAC | **54 PASS** | Endpoint/runtime i transport reals de loopback, SIF i identitat de fixture |
| DOM i Chromium | **15 / 18 PASS** | Fetch de fixture / navegador real amb HTTP interceptat |

Sintaxi PHP/JS i diff verificats separadament. [Evidència, manifest i logs](../../05-proves-i-evidencies/UC-005/2026-10-26-composition/). No sumar runners com si fossin casos únics. CI remota no pressupostada; les execucions anteriors fallaven sense passos executats acreditats.

**SUPERADA PARCIALMENT PER aquesta continuació** la manca de prova conjunta productor→lector→resolver→preview i la recuperació limitada a l'última decisió visible. Es conserven els talls, evidències i límits anteriors. Encara no és prova conjunta d'emissió/transacció/entorn ni integració a main.

## Causes i pendents de codi/decisió

| Tram | Estat acreditat | Pendent real |
| --- | --- | --- |
| Destinatari fiscal R4/SUBSTITUCIO | Productor, aprovació, canal i preview compostos; recuperació exacta corregida en candidats | Incorporació selectiva revisada a main; confirm complet amb BD i entorn separat |
| Diferències / ajust d'imports i altres tipus R | Builder, normalització, aprovació tècnica i executors existents; l'allowlist no acredita una proposta de negoci | Font autoritativa i càlcul del cas d'origen, regla aplicable validada i productor UC074 al seu front; no afegir imports/tipus lliures al navegador |
| R2/R5, originals no suportades, R→R, S=0 i IDOtro | Límits/flags/decisions específics preservats | No s'habiliten per l'existència d'una classe ni com a ampliació silenciosa d'aquest lot |
| UC075/076, NO_FISCAL_EFFECT i incidències | Fronts separats, no sorties d'aquest lot UC005 | Dependències del circuit comú, sense simulació d'èxit ni implementació competidora |

Baixa/canvi/economia romanen als seus UC segons l'abast acordat. Les regles jurídiques de causes pendents continuen **PENDENT VALIDACIÓ FISCAL** quan correspongui; no és un problema que es resolgui només promocionant codi-drive.

**NO EXECUTAT / AJORNAT:** MySQL real/locks/concurrència/rollback i confirm fiscal complet; hosting/sessió/ACL i HMAC real amb SIF; PDF final i QR òptic; AEAT/SMTP/banc i crash expressament ajornat. No s'executa TestDatabase::fresh perquè aplica migracions/truncats. Configuració/dades de prova de l'entorn es prepararan quan la responsable pengi el codi: gates/pins/rols, HMAC, URLs HTTPS i signed path, issuer i versió documental, original simple/mixt amb evidència congelada, actors diferenciats i resposta perduda. Cap valor secret, migració, activació, FTP, desplegament o merge en aquesta continuació.

## Main ha avançat durant la verificació final

Després de publicar el lot de composició, main observat passa a `33f16191f1d8006c94a742e011ddd04162a02a90` per merge de **#1297** (confirmat closed/merged). La integració UC-009/054 és ara **implementació integrada**, no treball només en PR. [Delta de fonts](../../05-proves-i-evidencies/UC-005/2026-10-26-composition/final-main-delta.json).

Revisió estàtica del delta c9cea286→33f16191: cap coincidència amb els 51 paths runtime/tests seleccionats de #880/#1296/#1322/#1333. Canvien `sif/config/sif.php`, inventari PAY i el worker/recuperació/reintents AEAT. La configuració rebutja ara reintents buits/zero/no decimals i màxim inferior a base abans d'obrir BD; cal conservar la configuració vàlida en la futura prova d'entorn. El worker tracta la fallada tècnica de lectura separada de corrupció fiscal i usa rellotge de MySQL en recuperació. No es replica ni modifica aquesta feina integrada.

Els **PASS de composició continuen fixats a c9cea286 + candidats**; no es reetiqueten com a execucions sobre 33f16191. El nou delta de dependències és revisió estàtica, no prova de worker, remissió AEAT o entorn. Cal revalidar la configuració i el recorregut conjunt sobre el main que s'aprovi per a incorporació; no s'ha fet merge, desplegament ni activació.
