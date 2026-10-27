# UC-006 — compleció del desenvolupament ordinari, 27/10/2026

Continuació de l'encàrrec explícit «acaba la implementacio». Es conserven les
quatre correccions i l'evidència del [primer tall](15-auditoria-implementacio-2026-10-27.md).
**Desenvolupament ordinari completat localment, sense desplegament.**

## Lliurament funcional

La pàgina canònica `intranet/alumnes-baixa-sif.php` permet introduir una inscripció,
consultar-ne la fotografia econòmica/fiscal SIF, decidir la destinació dels fons
i completar la baixa acadèmica. La consulta d'alumnes incorpora un enllaç sota
la flag existent. La nova pàgina funciona amb el seu JS propi, sense els assets
legacy absents de la consulta general.

El mateix controlador serveix `ajax/alumnes/sifBaixa.php` i
`confirmacioBaixaSif_DonarBaixa.php`: POST, flag exacta, sessió revalidada,
permís vigent de consulta/edició, origen, AJAX i CSRF abans de crear el runtime.
El navegador no tria actor, rols o request ID. JSON limitat a 16 KiB i camps
permesos explícits. Les dades econòmiques continuen sent responsabilitat del SIF.

`EnrollmentCancellationWorkflow` conserva una petició per inscripció a la sessió.
En reobrir una baixa aplicada, recupera la decisió original i no reemplaça el
snapshot pels fons ja consumits. La confirmació acadèmica verifica que el cas
SIF correspon exactament a la petició i inscripció; el motiu coincideix amb la
decisió econòmica aplicada. Una revisió econòmica/fiscal bloqueja l'acadèmic.

La pantalla congela la decisió després del primer èxit econòmic, evita clics
simultanis i no reutilitza un preview d'una altra inscripció. La rectificació
completada envia tant l'UUID de factura rectificativa com la classificació UC074.

## Acadèmic, Moodle i recuperació

`EnrollmentCancellationAcademicService` utilitza un compte WEB independent i
només modifica `INSC CURS`, `PERENNE`, data, actor, motiu i observacions de baixa.
**No modifica A_PAGAR, PAGAMENT, IDPAG, factura, destinatari ni deute.**
Es reutilitzen el lock d'origen `uc013-academic-source:<ID>` i l'adaptador canònic
`UsocMoodleCourseWithdrawal` per retirar l'accés als **dos** campus, incloent el
curs perenne quan correspon. No s'utilitza l'OR legacy que podia ometre el segon
campus després d'un èxit al primer.

La baixa WEB grava, dins d'una transacció InnoDB, un marcador amb hash de
petició/actor/motiu/identitat acadèmica i els dos indicadors d'accés originals.
Un reintent recupera aquests indicadors després que `PERENNE` i `INSC CURS`
hagin passat a X. Un altre actor, motiu, petició o identitat provoca conflicte.
Marcadors corruptes/duplicats es rebutgen. Si es perd la resposta del SIF després
del commit WEB, no es tornen a actualitzar els camps acadèmics; la retirada
Moodle és idempotent i es reprèn amb la mateixa identitat.

Un error de Moodle es registra com a `ACADEMIC_REVIEW_REQUIRED`, sense comunicar
la baixa com a completada. Després de confirmar l'acadèmic es passa a comunicació;
un reintent en `ACADEMIC_APPLIED`, `COMMUNICATION_QUEUED` o `COMPLETED` no torna
a tocar WEB/Moodle.

El finalitzador SIF bloqueja ara el cas **abans** de llegir-ne l'estat, amb
`TransactionRunner` des del començament del comandament. Dues peticions
simultànies no creen dos esdeveniments acadèmics ni dues notificacions.

## Compensacions i compatibilitat històrica

El defecte econòmic pendent era usar UUID_CREDIT com a referència d'un rebut únic:
la segona aplicació legítima del crèdit xocava amb la claim del primer pagament.
`CreditCompensationReceiptIdentity` genera `COMP|SHA256(credit|applicationKey)`.
L'UUID del crèdit continua a les relacions de saldo i als lots de procedència.
La verificació d'assignació comprova aquesta relació, amb el pagament bloquejat.

Per un pagament històric trobat amb la **mateixa clau idempotent**, el servei
conserva el provider_ref antic igual a UUID_CREDIT i compara el payload original.
No reescriu claims/pagaments antics ni relaxa la unicitat global de rebuts. La
prova MySQL crea el format històric, el reintenta sense consumir saldo i aplica
després una operació nova independent.

## Reconciliació de les 18 fallades

| Grup anterior | Resolució |
| --- | --- |
| 11 fixtures sense transacció | BEGIN/COMMIT explícits als muntatges de fons i conciliació. El fence UC020b continua exigint transacció real. |
| 4 expectatives d'auditoria | Resultat `REJECTED` per 409/422 d'acord amb `PaymentActionAttempt`; es conserven les assertions de rollback i absència d'efectes. Els errors tècnics continuen `FAILED`. |
| Compensacions independents | Identitat per aplicació i compatibilitat històrica descrites més amunt. |
| Refund/claims | La prova comprova la claim canònica `BANK_REFERENCE` i el UUID exacte del pagament reutilitzat. L'alias `BANK_REF` continua admès pel lector existent. |
| Incidència legacy | La comprovació estàtica apunta a l'expressió `.request()` ja existent, en lloc d'un `openIncident()` eliminat. |

El test del client intern carrega ara `intranet/SifInternalApiClient.php`, no
la còpia de contrast: així el nou test d'integració executa el client canònic,+cURL, HMAC i endpoints SIF reals en HTTP loopback.

## Procedència i dependències revisades

| Destí | Origen o patró revisat | Dependències/acció | Prioritat i evidència |
| --- | --- | --- | --- |
| `intranet/js/alumnes-baixa-sif.js` | JS de baixa a `codi-drive/intranet-actual/` | Promoció adaptada: URL fixa, AJAX, petició congelada, concurrència de clics, classificació fiscal i recuperació | P1; cinc escenaris de Chromium |
| `EnrollmentCancellationWorkflow.php` i endpoints | Flux de referència dels dos AJAX legacy | Reimplementació de la coordinació amb els helpers canònics; sense includes de credencials legacy ni unserialize genèric | P1; HTTP i SIF/MySQL |
| `EnrollmentCancellationAcademicService.php` | `Intranet::aplicaBaixaAcademicaSif` i servei acadèmic USOC existent | Adaptació PDO amb locks i marcador durable; reutilitza el writer Moodle revisat | P1; WEB i dos campus MySQL sintètics |
| `EnrollmentCancellationEndpoint.php` | `LegacyInvoiceReadContext`, autorització i actor existents | Reutilització de sessió/ACL, cap nova política de rols | P1; 23 comprovacions HTTP |
| `EnrollmentCancellationRuntime.php` i plantilla | Patró de pins de connexió acadèmica existent | Configuració explícita per canal, sense comptes ocults ni connexions a `codi-drive` | P1; pins i límits de DEV/TEST |
| `alumnes-baixa-sif.php` | Nova entrada canònica | Depèn només dels helpers canònics, el JS de baixa i les connexions declarades | P1; nova pàgina autònoma |

El manifest d'evidència inclou SHA-256 dels fitxers modificats/nous i dels
antecedents de contrast. No s'han modificat `original/` ni `codi-drive/`.

## Validació final

PHP 8.4.24, MySQL 8.4.13 local i Chromium. Totes les dades són sintètiques.

| Ordre | Resultat |
| --- | --- |
| `php sif/tests/run-uc006-tests.php` | **184 PASS / 0 FAIL** |
| `php intranet/tests/uc006-endpoint-http-test.php` | **23 PASS / 0 FAIL** |
| `node intranet/tests/uc006-cancellation-browser.test.cjs` | **5 PASS / 0 FAIL** |
| Deu runners dirigits de replay, diners, escola, UC027, auditoria i UC013 | **PASS**, detall en logs |
| Lint de tots els PHP nous/modificats, sintaxi JS i `git diff --check` | **PASS** |

La suite principal inclou una prova de dos processos amb connexions MySQL
independents sobre el mateix cas, i un flux amb client Intranet signat → API SIF
real → crèdit/WEB → error Moodle → recuperació dels dos campus → una notificació.
Els tests de navegador intercepten la xarxa amb dades sintètiques; els tests
HTTP de la frontera d'Intranet simulen sessió/DB d'autorització. La sessió real
de hosting, Moodle/Redsys/AEAT reals i la xarxa entre hosts no estan verificats.

CI UC006 prepara les tres BDs acadèmiques sintètiques i executa també les
proves HTTP i de navegador. No s'ha executat ni afirmat CI remot en aquesta sessió.

[Logs i manifest final](../../05-proves-i-evidencies/UC-006/2026-10-27-completion/).

## Configuració i qualificació d'entorn

Plantilla: `intranet/config/uc006-cancellation.env.example`, amb flag **0**.
Calen les credencials de sessió/ACL existents, el client HMAC i els rols autoritzats
al SIF. Sota DEV el writer ha d'apuntar a `web_dev`, amb compte diferent dels
comptes fiscal i de lectura. Els dos campus tenen pins explícits i identitats
de servidor/base diferents; no s'endevinen noms ni secrets.

El writer WEB necessita SELECT dels camps consultats i UPDATE exclusivament dels
camps acadèmics indicats. Moodle necessita els permisos del writer existent
per `mdl_user_enrolments` i `mdl_role_assignments`. Els tres esquemes han de
permetre transaccions; cap migració de hosting s'ha executat.

Per reproduir la suite, a més de `sif_test*` i `sif_legacy_test`, crear **només en
MySQL local descartable** `sif_test_uc006_web`, `sif_test_uc006_moodle` i
`sif_test_uc006_moodle_previous` i donar-hi permisos a l'usuari de proves.
El fixture verifica `SIF_ENV=test`, localhost i el nom real abans del DDL.
Els tests hereten `PHPRC` per mantenir les extensions dels subprocessos.

**Límits preservats:** el circuit ordinari admet afiliació USOC explícitament
classificada `AFFILIATE_DISCOUNT`, però rebutja finançament d'entitat o model
ambigu; aquests tenen circuit propi. No s'activa l'assumpció de deute escolar
F-03 ni es dona per qualificada la matriu transversal #702. El NO-GO d'aquestes
variants i la **PENDENT VALIDACIÓ FISCAL** que els pertoqui continuen vigents.

DOCUMENTAT i IMPLEMENTAT en arbre local; PROVAT localment segons aquesta matriu;
VERIFICACIÓ de hosting i DESPLEGAMENT pendents. Cap flag operativa habilitada,
FTP, cobrament, correu real, canvi de deute o emissió fiscal executats.
