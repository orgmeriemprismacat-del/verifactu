# UC-002 · Revisió de dependències, SAVE_SEND i proves ajornades

**Data:** 23/10/2026. **Base de contrast:** `main@cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. **Candidata revisada:** PR #1218 (HEAD d'entrada `b46de478848d5e1731d9323090dbafb7ae5a7c01`), amb #903 propietari del cobrament, #1167 propietari del modal de notes i #1231 propietari de Consulta alumne mínima. **Estat:** revisió de codi/SHAs; cap execució MySQL/HTTP; encara NO-GO.

## 1. Validacions ajornades expressament per la responsable

**Decisió de planificació del 23/10/2026:** no insistir durant la implementació en les proves que l'entorn actual no pot executar. Es reprenen **quan es validin conjuntament els casos d'ús**, separades del desenvolupament de funcionalitats. Seguiment executable i checklist a [issue #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239):

- 18 suites reals de #1218 (13 PHP + 5 Node) en checkout complet;
- preflight i proves de SIF/WEB sobre MySQL8 amb concurrència, locks, idempotència, postcommit i ACK/COMMIT ambigu;
- validació HTTP i funcional de sessions, rols, CSRF, HMAC, navegador, GET 410 i POST 503, abans de qualsevol cutover.

**AJORNADES ≠ PROVADES**; cap suite no s'ha fet passar fictíciament. El runner i el self-test sintètic existents continuen disponibles, però no substitueixen MySQL/HTTP. No aplicar `TestDatabase::fresh()` a DEV/PRE/PROD: fa migracions i TRUNCATE i exigeix un `sif_test*` aïllat autoritzat. Aquestes tres tasques queden a la fase de VALIDACIÓ, no com a funcionalitats de programació per defecte.

## 2. Matriu de les UC relacionades — codi disponible vs integració

| Dependència | Codi i SHA contrastats | Què queda de desenvolupament/integració (fora de les proves ajornades) | Bloqueja el cobrament UC-002 d'una F1/A **ja emesa**? |
|---|---|---|---|
| **UC-004**, factura abans de cobrar | #822 fusionada a main. `sif/public/api/factures/before-payment.php@75e2fb5d...` manté 503 predispatch; main i #1218 comparteixen base fiscal | El cutover d'emissió de factura anticipada i documents és un altre subflux, no convertir-lo en un nou writer UC-002 | **No**: una F1/A existent es cobra sense reemetre. **Sí** per emetre una factura nova abans del cobrament |
| **UC-023**, fraccions i primera F1 manual | #929 + #1228 → #1235 DRAFT. `sif/public/api/payments/installment.php@d186d114...` i `ManualFirstFractionCanonicalIssuer.php@c03d9fda...` presents byte-idèntics a #1218/#1235 i absents/parcials a main | La primera F1 manual sense cobertura té emissor atòmic privat en branca, però **cap pantalla/endpoint UC-002 operatiu l'invoca encara**. Connexió de revisió humana/banc de #1238 és altra candidata. El cobrament d'una fracció contra factura existent ja té ruta dedicada, sense GO | **No** per CHARGE ordinari sobre F1/A existent; **sí** per primera F1 manual o fracció sense factura |
| **UC-047**, resum postcommit llegat | #946 DRAFT: `LegacySyncRepository.php@845b9175...`; `main` i #1218 continuen amb `050ebcdc...` | Integració selectiva amb consumidor/journal i manifest/worker d'altre front (#976); preservar revisions i historial sense convertir el resum en nova factura o cobrament | **No** per SIF CHARGE en el tram #903; **sí** per sincronització general al llegat en l'abast UC-047 |
| **UC-058**, outbox de notificacions | #969+#1020+#1220 → #1221 DRAFT: worker CURS `process-course-notification-outbox.php@9c3c0325...`; #1218 conserva el worker de main `191537d9...` | Integració del worker CURS/inspector, manifest, templates i activació SMTP sota gates propis. No sobreescriure el worker de #1218 amb #1221 sense conciliació. `COURSE_PAYMENT_CONFIRMED`/rebut manual ≠ correu d'acord `SAVE_SEND` | **No** per COMMIT del cobrament; pot condicionar l'avís posterior, no el dret a crear el CHARGE |
| **Consulta alumne / modal de lectura**, #1231 / #1130 | #1231 té 11 paths; 9 són SHA idèntics a #1218, dos (`Uc002LegacyModalPageTag.php`, `uc002-legacy-modal-consumer.js`) difereixen per **composició opt-in de notes** a #1218. `uc002ModalConsulta.php@91be85be...` continua 503 | El cercador original complet `intranet/js/alumnes-mostrar-alumne.js` manca a main i #1218; existeix a #1130 però arrossega dependències legacy. #1231 inclou ruta mínima segura basada en cerca de document UC116 i accés al workspace; no restaurar tot el monòlit | **No** per API SIF/CHARGE; **sí** per reproduir exactament tota la UI original de Consulta alumne |
| **Passar pagaments / TPV**, #1233 | Issue #1233, decisió #1234, UI/política #1236 i handoff humà→F1 #1238 (tots sense GO). #916 és diagnòstic TPV, no liquidador | Falta **muntar la pantalla activa**, consulta d'entitats i snapshot fiscal confirmat; l'evidència humana no és una firma bancària. No duplicar aquest front a UC-002 | No pel cobrament web ordinari; condiciona la via manual/transferència que fa servir aquesta pantalla |

**Nota d'abast:** les PR indicades continuen obertes; una implementació en #946, #1221 o #1238 **no** és automàticament part de #1218 ni de main. No fusionar-les en bloc; coordinar per consumidor i rutes compartides.

## 3. Revisió exacta del modal SAVE_SEND de notes

**Font #1167 composta a #1218:**
- `Uc002LegacyPaymentNoteCommand.php@6b41a24e...`: parser pur `SAVE`/`SAVE_SEND`, només `pagobs` i `comfraccio`, matrícula exacta, UUIDv4, límit de text, prohibició de camps econòmics.
- `Uc002LegacyPaymentNoteRepository.php@4b860289...`: UPDATE de **notes WEB només**, relectura de hash, comandament immutable/idempotent, outbox de l'intent en un mateix COMMIT. `Uc002LegacyNoteHeldIntentPolicy.php@fe021de8...` cancel·la intents obsolets i limita duplicats de la mateixa versió.
- Migració `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql@d42fd0ab...`: **NO aplicada**; outbox amb `STATUS` únicament `HOLD_POLICY` o `CANCELLED`, sense email ni contingut de notes, no és una cua enviable.
- `Uc002LegacyNoteHeldOutboxInspector.php@f3d7dae8...`: inspecció de retenció sense `claim`, SMTP ni mutacions.
- `Uc002LegacyNoteHttpActionPolicy.php@6e3af45f...`: **403 explícit** si `SAVE_SEND` s'intenta per HTTP. `uc002ObservacionsPagament.php@d8ac6c1b...` continua **503 incondicional abans d'executar cap política**. L'editor JS `uc002-legacy-note-editor.js@333612be...` mostra només PREVIEW, SAVE i INSPECT_SAVE; no existeix botó funcional nou SAVE_SEND. Dos GET monetaris antics continuen 410.

**Dictamen sense equívoc:** `SAVE_SEND` és **preparació tècnica per enregistrar una intenció retenida**, **NO implementació completa de «Desar i enviar»**. El SAVE de notes té l'editor i writer en branca, però tampoc està actiu.

### Pendents reals de codi i decisió per a SAVE_SEND (issue #1237)

**DECISIÓ POSTERIOR ACORDADA (23/10/2026; supera només el pendent sobre destinataris):** [DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01](../../../00-control/01-governanca/DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01.md) fixa **l'alumne de la inscripció i Secretaria** com a destinataris conjunts; [DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02](../../../00-control/01-governanca/DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02.md) exigeix les **dues adreces vàlides**, obté les dades de Secretaria **des de la BD de la intranet via `getauthSecretaria()`**, i reserva la resolució i la pantalla al front d'intranet. La signatura del mètode i el correu d'alumne requereixen comprovació allà, no un segon lector SIF. Continua **PENDENT DE DECISIÓ/IMPLEMENTACIÓ DE PANTALLA** la política de correu mancant o coincident, plantilla i contingut d'acord, confirmació, privilegi d'actor, estat visible davant notes desades però avís retingut/fallit, reintents i ACK. No inferir-los del pagador fiscal, `$_GET`, DOM o UC-058.

**Després de la decisió cal implementar** un consumidor **específic d'outbox d'acord de notes** amb selecció segura de destinatari **al servidor**, versió de plantilla, snapshot actual, permís explícit, procés `claim`/enviament/reconciliació idempotent i estats finals auditable; i llavors UI `SAVE_SEND` amb confirmació i resultats diferenciats `NOTES_SAVED`, `NOTIFICATION_HELD`, `SENT/FAILED/AMBIGUOUS`. Caldrà versió/migració nova controlada perquè l'outbox actual només admet HOLD/CANCELLED. No duplicar `MANUAL_COURSE_RECEIPT` ni `COURSE_PAYMENT_CONFIRMED`.

**Continuar retenció 403/503 i cap SMTP**: les dues decisions aprovades no completen la política d'enviament. La implementació d'adreces i UI s'ha de tractar en el front de pantalla d'intranet, sense reobrir aquí el writer de notes; l'outbox específic, confirmació i reintents només podran canviar amb contracte propi i acceptació. La issue [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) conserva el seguiment; #1167 és propietària de notes, #1218 només integradora, #903 del cobrament.

## 4. Conclusions i següent treball de codi

1. **Cobrament sobre F1/A existent**: desenvolupament compost #903→#1218; les proves reals s'han **ajornat** a #1239. No inventar nous defectes ni traslladar verificació ambiental a la fase de codi.
2. **Primera F1 manual i UI completa**: continuar als fronts UC-023/#1238 i Consulta alumne/#1130, amb punts de connexió explícits; no absorbir tot UC-023 ni restaurar el monòlit.
3. **UC-047 i UC-058**: independents i encara en candidata; cap barreja silenciosa de treball amb el cobrament ni l'outbox de notes.
4. **SAVE_SEND**: destinatari doble i exigència de correus **ja acordats** en les dues DEC del 23/10; l'acció d'enviament **no està implementada** i correspon al front d'intranet i a #1237. El `SAVE` independent resta preparat en branca; no confondre'l amb un correu lliurat.

**Estats:** DOCUMENTAT en #1218; font revisada per SHA; cap prova d'entorn executada en aquest tall; implementacions de tercers no són main; cap merge, flag ON, DDL, FTP, SMTP o CHARGE nou.


## 5. Addenda de conciliació GitHub · 23/10/2026 (sense tall d'activació)

**SHA consultats en aquest tall (abans del commit documental):** `main@cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`; #903 HEAD `34b1f6907ce37698620e2a2b7a8b9590fe3537fe`; #1167 HEAD `96b319c7cc716678da5d4279ee8ac2fe0febbc0e`; #1218 HEAD d'entrada `d9db0eef57a1a5b62270f80ac50be0982c251daf`. Els SHA de branca són un tall, no prova de `main` ni autorització de merge.

**Comprovacions de blobs seleccionats #903 → #1218:** idèntics `PaymentService.php@b6696210`, `Uc002ManualInvoiceScopeGuard.php@f19f36d4`, `Uc002WebPaymentProjectionRuntime.php@a0ccb476`, `Uc002PostcommitAckGuard.php@90c9973e`, `recover-uc002-web-payment.php@9971325d` i `PaymentEnrollmentFundAllocationService.php@f18d67e8`. **Excepció deliberada:** `PaymentRepository.php` de #903 `4071b452` difereix de la candidata #1218 `7a8b7511` per l'extensió additiva UC-023 (validació de `INSTALLMENT_PAYMENT` davant rectificació amb `FOR UPDATE`, normalització de tipus i guard `CHARGE`), no per una substitució del writer #903. No extrapolar aquests 7 fitxers a tota la PR.

**Comprovacions de blobs seleccionats #1167 → #1218:** coincidència literal de `Uc002LegacyPaymentNoteRepository.php@4b860289`, `Uc002LegacyNoteHttpActionPolicy.php@6e3af45f`, `Uc002LegacyPaymentNoteCommand.php@6b41a24e`, `Uc002LegacyNoteSaveInspector.php@52a1ea00`, `uc002-legacy-note-editor.js@333612be`, `uc002ObservacionsPagament.php@d8ac6c1b` i `DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02.md@d41abb31`.

**Conclusió d'abast:** cap defecte de mirall en aquests fitxers justifica un nou escriptor de cobrament o d'observacions; la resta de proves d'entorn segueixen ajornades a #1239, i el codi pendent de `SAVE_SEND` pertany al front d'intranet. Cap canvi funcional, SQL, 503/410, flags, correu, `main`, FTP ni pagament real en aquest commit.
