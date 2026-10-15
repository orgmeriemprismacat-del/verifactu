# UC-072 — auditoria de codi i consolidació limitada del recorregut de baixa

Data: 2026-10-15. Estat: PARCIAL / NO-GO funcional ni de desplegament.
Base fixada: main d2ce24affc851bea13b449323e6aaa77aab842ba.
Abast: UC-072, integració indispensable amb UC-027, UC-074, UC-005, UC-006 i UC-095 en les fases de baixa. No s'ha auditat la resta de cada UC.

## Fonts i autoritat

- Governança: AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3), registre-decisions.md i PROTOCOL-DECISIONS-2026-10-11.md. Aplicar DEC-PAY-DEUTE-ENLLAC-2026-10-12-01 i DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01: baixa acadèmica i revocació d'enllaç no esborren per si soles el deute de la inscripció d'origen.
- Fitxa històrica: documentacio-pendent-validacio/06-fitxes-funcionals/uc-072.md (blob d2790f48acdc6ee45ddf86cc2b5e6b9bb74b7ed2); NO convertir el seu estat de disseny en prova d'execució. La fitxa UC-027 i els diagrames antics queden com a antecedents.
- Dossier transversal ja canònic: documentacio/04-casos-us/UC-027/00-evidencia-fiscal-baixa-2026-10-10.md; complementar, no substituir. Els registres que deien que els guards no estaven connectats queden SUPERATS PER les integracions #593 i #599 i la reconciliació del 12/10.
- #197 fusionada: orquestrador UC-027/072. #591, #593 i #599 fusionades: guards i connexions runtime. #516 tancada sense merge directe; els seus deltes de guard es van promocionar selectivament, no el tancament funcional.
- #905 (OPEN/DRAFT, head 35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0) modifica EnrollmentCancellationExecutionService i tracta el REFUND Redsys sense evidència autoritativa. Aquest lot NO toca aquest executor ni competeix amb la seva correcció. #815 (tancada sense merge) conserva antecedents UC-005/013/074 i baixa USOC; no atribuir-li integració.

## Recorregut verificat per lectura de main

1. Entrada PAY/SIF: POST /api/enrollment-cancellations/manage.php; exigeix signatura InternalApiAuthenticator, actor i rols configurats. Accions preview, status, execute, academic, communicate i finalize. Preview comprova identificador, request_id i motiu; status comprova titularitat de l'actor.
2. Preview: EnrollmentCancellationPreviewService obre/reutilitza el cas a enrollment_cancellation_case i resol l'estat amb EnrollmentCancellationSnapshotService: InvoiceReadRepository, factura_linia, pagaments confirmats/assignacions i enrollment_fund_movement. Persisteix snapshot i hash. Una previsualització canviada pot refrescar-se abans de l'execució; no es poden reutilitzar cegament imports del client.
3. Execute: EnrollmentCancellationExecutionService comprova actor, snapshot vigent i decisions del validador. PENDING/REVIEW_REQUIRED no avança l'acadèmic. Amb factura emesa, NO_FISCAL_EFFECT requereix decisió UC-074 explícita; RECTIFICATION_COMPLETED requereix vincle R, tipus/mode i classificació compatible. Diverses factures no es resolen per atribució suposada. Registra segons el cas REFUND confirmat, credit_balance, transferència de compensació o sortida NO_RETURN; hi ha claus d'idempotència per moviment. Persisteix operational_event, enrollment_cancellation_event i canvi d'estat del cas en la transacció prevista.
4. Academic: EnrollmentCancellationFinalizeService només accepta la fase posterior a ECONOMIC_FISCAL_APPLIED; rep resultat de baixa llegada/Moodle del canal. Si cal reconciliar accessos, ACADEMIC_REVIEW_REQUIRED impedeix comunicar i permet reprendre sense repetir economia.
5. Communicate/finalize: a partir d'ACADEMIC_APPLIED crea o suprimeix la notificació a notification_outbox amb template_code ENROLLMENT_CANCELLATION_RESULT i versió v1, després COMPLETED. Reintent sobre comunicació no ha de repetir Moodle; la presència a outbox NO acredita lliurament SMTP, plantilla operativa ni destinatari efectivament resolt.

IMPORTANT: la via real de l'operador NO està acreditada al directori canònic intranet/ajax/alumnes. El seu SifInternalApiClient ja té manageEnrollmentCancellation, però els endpoints sifBaixa.php i confirmacioBaixaSif_DonarBaixa.php, i el JS alumnes-baixa-sif.js, són a codi-drive/intranet-actual, no als noms equivalents de la intranet canònica. L'origen original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php pren dades GET i executa la baixa llegada directament. No restaurar-lo ni presentar els fitxers de codi-drive com a publicats.

## Errors, recuperació i límits materials

- Identitat/signatura/rol, request_id, actor o payload invalidat: 401/403/422 o conflicte, sense alternativa fiscal llegada.
- Canvi de snapshot, classificació UC-074 absent o contradictòria, R no vinculada, multi-factura sense atribució: 409 / revisió. Hi ha guards integrats, però encara no hi ha productor de NO_FISCAL_EFFECT al FiscalCorrectionClassifier canònic: el seu mètode classification() retorna només RECTIFICATION al tall revisat.
- Source fingerprint només present, sense revalidació bajo lock; R compatible no prova causalitat exacta amb aquesta baixa, imports fiscals ni AEAT final. No autoritzar cap GO per aquest motiu.
- Amb return_amount positiu, la declaració refund_confirmed del formulari no equival a prova bancària Redsys: defecte específic assignat a #905; afegir prova negativa d'absència de writes i d'avanç acadèmic en MySQL.
- ACADEMIC_REVIEW_REQUIRED: inspeccionar estat de matrícula i Moodle; comunicar només després de conciliació. Una fallada d'outbox no autoritza repetir ni el registre econòmic ni la baixa d'accés.
- La baixa no extingeix automàticament un deute de la inscripció original ni l'autorització de cobrament; revisió amb UC-006 del deute, enllaç i callback tardà.
- Cal verificar actuacions USOC, GRUP i PACK sobre fons compartits per participant, preus parcials, sèries fiscals, relació R sobre R i destinataris. L'error d'atribució no s'ha de resoldre assignant a una persona l'import complet d'una factura col·lectiva.

## Inventari selectiu de fitxers

| Fitxer o família | Classificació al tall | Justificació |
| --- | --- | --- |
| sif/public/api/enrollment-cancellations/manage.php | ADAPTAT en aquesta branca | API existent a main; el parser is_numeric acceptava valors decimals/exponencials que acabaven truncats o reinterpretats |
| sif/src/Service/EnrollmentCancellationInputValidator.php | NOU / ADAPTAT en branca | Parser estricte de ID_INSC, sense tocar executor ni efectes fiscals |
| sif/tests/run-uc072-input-boundary-pure.php | NOU en branca | 15 casos de parsing i rebuig, sense BD |
| sif/src/Service/EnrollmentCancellationPreviewService.php i EnrollmentCancellationSnapshotService.php | JA CONSOLIDATS | Lectura canònica de factura/fons i snapshot |
| sif/src/Service/EnrollmentCancellationExecutionService.php i EnrollmentCancellationDecisionValidator.php | JA A MAIN; EXECUTOR RESERVAT | Guards connectats via #593/#599; #905 treballa sobre executor |
| sif/src/Service/CancellationNoFiscalEffectEvidenceGuard.php i CancellationRectificationEvidenceGuard.php | JA CONSOLIDATS | Incorporació #591 i wiring posterior |
| sif/src/Repository/EnrollmentCancellationCaseRepository.php, EnrollmentFundMovementRepository.php, AcademicEconomicStateEventRepository.php | JA CONSOLIDATS | Journal, conciliació de fons i estat; no equival a E2E |
| sif/src/Service/EnrollmentCancellationFinalizeService.php i NotificationOutboxRepository.php | JA CONSOLIDATS | Fases acadèmica i d'outbox, lliurament real pendent |
| intranet/SifInternalApiClient.php | ADAPTAT HISTÒRIC I JA CONSOLIDAT | Inclou gestió de baixa i altres noves API; diferent de codi-drive perquè incorpora millores canòniques |
| codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php; confirmacioBaixaSif_DonarBaixa.php; js/alumnes-baixa-sif.js | PENDENT PROMOCIÓ / ADAPTACIÓ | No existeixen sota les rutes canòniques; depenen de sessió, CSRF, Moodle, UI i guard USOC absents o no qualificats al canal |
| codi-drive/intranet-actual/LegacyUsocLifecycleGuard.php i dependències | PENDENT DETERMINAR | No copiar sense revalidar reader USOC i integració SIF; no solapar amb UC-005/013 |
| original/intranet/ajax/alumnes/confirmacioBaixa_DonarBaixa.php | SUBSTITUÏT COM A DISSENY DE REFERÈNCIA | GET llegat amb mutació acadèmica directa; no és ruta acceptable per a nova baixa SIF |
| documentacio-pendent-validacio/06-fitxes-funcionals/uc-072.md | HISTÒRIC CONSERVAT | Requereix revalidació de totes les afirmacions, no migració textual directa |
| documentacio/04-casos-us/UC-072/00-auditoria-consolidacio-baixa-2026-10-15.md | NOU en branca | Dossier de vigència concret per la UC-072, complementa el dossier UC-027 |

## Correcció independent d'aquest lot

L'entrada preview acceptava is_numeric i feia cast a int: exemples 1e2 i 2.7, que no són identificadors enters canònics, passaven. S'afegeix parser pur i el helper HTTP el crida. Manté enters PHP, strings decimals amb zeros inicials i límit PHP_INT_MAX; rebutja floats, exponentials, booleans, blancs, signes, zero i overflow amb 422. Sense canvi de taules, flags, fiscalitat, pagaments o rutes públiques.

Aquesta correcció és un enduriment de contracte ja vigent, no una nova decisió funcional. No autoritza activació ni promoció de handlers llegats.

## Proves i gates

- PASS LOCAL LIMITAT: PHP 8.4.24, lint del parser i del runner; 15/15 casos purs PASS en un harness mínim reconstruït amb autoload i excepció compatible, sense connexions ni dades.
- REVISIÓ ESTÀTICA: el helper HTTP utilitza el parser nou; fitxers d'intranet i serveis traçats per lectura del commit base.
- NO EXECUTAT: lint del fitxer HTTP sencer contra un checkout complet, suite integrada del HEAD/PR, unitàries de cancel·lació existents, MySQL, AJAX real, Moodle, outbox/SMTP, Redsys, AEAT, HTTP signat, preproducció i regressió E2E. El resultat del harness local no és una execució del repositori remot sencer.
- Exemples de comandes posteriors: php -l sif/public/api/enrollment-cancellations/manage.php; php sif/tests/run-uc072-input-boundary-pure.php; php sif/tests/run-cancellation-no-fiscal-effect-pure.php; executar la suite d'integració de baixes NOMÉS en BD descartable i autoritzada.
- Configuració pendent: rols SIF_ENROLLMENT_CANCELLATION_PREVIEW_ROLES / MANAGE_ROLES, URL i secret intern per entorn sense publicar-los, connexions SIF/WEB/INTRA separades, drets intranet, SMTP de prova, Moodle sandbox, estat real de migracions 000035/000036/000037. No deduir-ne cap activació per trobar una plantilla.

## Pendents abans de donar la UC per tancada

1. Finalitzar o reconciliar #905 sense tocar els seus fitxers des d'aquesta branca; provar REFUND Redsys amb evidència externa verificada o mantenir 409.
2. Dissenyar amb aprovació explícita el productor NO_FISCAL_EFFECT, el lock/revalidació de fingerprint i equivalència causal/material de R amb baixa. PENDENT VALIDACIÓ FISCAL.
3. Fer un port selectiu, no una còpia, dels adaptadors d'intranet i dels accessos Moodle, guard USOC, pantalla, sessió/CSRF i mètodes d'alta/baixa; verificar el tall de la via legacy quan s'activi la ruta SIF.
4. Proves MySQL descartables de PENDING, rectificativa, factura impagada, pagaments parcials, deute després de baixa, ingressos compartits, concurrència, reintents, fallada acadèmica, notificacions i recuperació d'outbox.
5. Test de configuració i dades DEV/PRE amb evidències de permisos, migracions i integració. No fer FTP, merge, migracions ni activacions sense ordre expressa.

Estat de lliurament: DOCUMENTAT en PR / enduriment CODIFICAT en branca / proves pures PARCIALS / E2E NO VERIFICAT / DESPLEGAT NO. La UC-072 roman OBERTA.
