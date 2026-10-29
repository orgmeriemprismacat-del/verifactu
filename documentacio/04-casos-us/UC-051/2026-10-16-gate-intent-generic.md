# UC-051 · Tancar la via genèrica de creació d'intents Redsys

**Tall del codi:** main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8 (16/10/2026).
**Abast exclusiu:** frontera d'entrada de noves ordres, no callback, worker ni tractament fiscal.
**Decisions vigents:** DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01 i DEC-FRAC-2026-10-11-01/05. S'aplica una frontera tècnica ja definida; no s'aprova cap política nova de facturació o devolució.

## Defecte observat a main

L'endpoint intern signat POST /api/redsys/intents/create.php comprovava HMAC i rols configurats. Per a PACK invocava RedsysPackPaymentIntentService, però per a CURS, USOC_ALUMNE, GRUP o REGAL delegava directament a RedsysPaymentIntentService::create amb dades aportades per l'actor intern. Aquesta via podia evitar els preflights autoritatius dels serveis de canal: saldo SIF per inscripció, intents anteriors sense resoldre, snapshot de pagador, revocacions, elegibilitat i cobertura comercial. El risc existeix **quan s'autoritza un actor a aquesta ruta genèrica**; no és una ruta pública anònima ni s'ha demostrat que la incidència hagi passat al banc.

El receptor UC-051 valida i deduplica per DS_ORDER, no impedeix per si mateix que dues DS_ORDER vàlides de la mateixa inscripció quedin VALIDATED. El worker CURS comprova després imports confirmats, serialitza per inscripció i pot rebutjar una segona liquidació, però una segona autorització bancària podria requerir conciliació sense haver generat una segona factura.

## Correcció selectiva

1. sif/public/api/redsys/intents/create.php: després d'autenticar l'actor i normalitzar SOURCE_TYPE, exigeix RedsysGenericIntentSourceGuard abans d'instanciar el servei de creació. Error 422 per tipus prohibits; no s'insereix cap nou intent.
2. sif/src/Service/RedsysGenericIntentSourceGuard.php: només permet a aquesta ruta genèrica PACK i WITHDRAWN_COURSE_DEBT, que conserven els seus controls ja existents. No elimina les seves autoritzacions addicionals ni activa cap flag.
3. CURS i USOC_ALUMNE continuen pel servei /api/redsys/course-intent.php; GRUP per /api/redsys/group-intent.php; REGAL per /api/redsys/gift-intent.php. La selecció del canal no deriva del client no fiable.
4. sif/tests/run-uc051-generic-intent-source-no-db.php: casos purs de permisos de font i una comprovació estructural de la connexió a l'endpoint, sense configurar BD ni fer peticions HTTP.

**Conservació:** els reintents legítims de PACK, els pagaments fraccionats vàlids i la via separadament condicionada de deute de baixa no es canvien. No es toca la deduplicació per DS_ORDER, la custòdia signada, el retorn bancari, ni cap handler/worker. Cap devolució ni rectificativa automàtica.

## Traçabilitat i fonts

- Main: RedsysCoursePaymentIntentService, RedsysCourseSifBalanceGuard, RedsysCourseSettlementHandler, RedsysCallbackService, RedsysSignedCallbackEvidenceRepository; no han estat modificats per aquesta PR.
- Codi-drive: codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php (blob 81b6a19ce97c2f03a161fc4fe894abb2c1cc044b) crida el servei dedicat de CURS. La versió canònica WEB té millores i no és restaurada literalment.
- Original: original/web/realitzaPagamentAutomatic.php (blob 16400aaf2cd450391629a27af55cbbd1011a5bed) és callback antic amb escriptura fiscal legacy, no un homòleg fiable de l'endpoint genèric. **Substituït** com a autoritat fiscal; mai promocionar-lo.
- Fitxa històrica UC-051 i UML a documentacio-pendent-validacio: conservar, no promocionar literalment. Les afirmacions antigues sense caducitat / duplicat sempre reencuat queden **SUPERADES PER** el receptor integrat #660/#698 i les decisions esmentades.
- Document canònic UC-051 en PR #917 **encara no integrat**: documentacio/04-casos-us/UC-051/2026-10-15-auditoria-callback-redsys.md. Aquest annex enllaça, no el duplica.
- Dependències d'altres fronts: #960 (RedsysPaymentIntentService i regressions, obert), #919 (health de cua), #852 (assumpció escolar), #938 (USOC), #933 (IDPAG); no modificar els fitxers d'aquests fronts.

## Proves i límits

**Revisió estàtica:** s'ha comparat la branca canònica contra originals i el codi-drive acotats; es constata la ruta genèrica de bypass per inspecció. **Runner pur PHP 8.4.24:** 10/10 PASS executat amb còpies byte-idèntiques als blobs publicats: endpoint 6509dc1ab6992e3318d3a03dfc6dd5106f45c9b7, classe 5094e460c066267700684370f57664d29baa756e i runner 50d794a2c8d746849ffdba312e51391f107713e3 (SHA confirmats amb git hash-object). **PHP -l:** PASS als tres fitxers. **Control negatiu:** endpoint previ blob 5cb65378b29414193b3838c38bc632db09faf798, 9/10, 1 FAIL a la prova de wiring, exit 1 com s'esperava. Cap prova HTTP real, HMAC real, MySQL, dues sessions, processament bancari, AEAT, SMTP, PDF ni hosting. El runner comprova wiring textual; no demostra que l'endpoint complet respongui correctament amb un actor autenticat. La reproducció del bypass és estàtica, no una operació bancària real.

**Proves d'entorn posteriors:** verificar esquema/credencials i rol explicitament configurat; HTTP signat amb CURS/USOC_ALUMNE/GRUP/REGAL ha de retornar 422 sense nous intents; PACK segons configuració conserva la ruta especialitzada; WITHDRAWN_COURSE_DEBT continua sotmès a flag DEV/TEST. Verificar dues DS_ORDER autoritzades sobre la mateixa inscripció, dos workers en MySQL 8, journal/incidència durable, zero segona liquidació econòmica/fiscal i conciliar el segon càrrec bancari. No executar tests destructius sobre sif_dev o dades reals. Cal verificació de desplegament/flags independent.

**Qualificació:** DOCUMENTAT I IMPLEMENTAT EN BRANCA. PROVAT OFFLINE PARCIAL. NO VERIFICAT E2E / NO DESPLEGAT. UC-051 continua PARCIAL / NO-GO PRE/PROD. No és un GO de cobrament bancari ni de conciliació automàtica.


## Reauditoria i execució ampliada

[Contrast del main ac7ca979, recorregut, classificació de fonts i proves del 16/10](2026-10-16-reauditoria-main-i-proves.md): endpoint complet aïllat 17/17 PASS; control negatiu contra main 10 FAIL esperats; signatures 10/10 i UC-063 offline 36/36. La referència anterior a #960 oberta queda SUPERADA PER aquesta reauditoria: PR font tancada, contracte DS_ORDER/EUR/terminal ja observat al main revisat. Guard #968 i dossier #917 continuen en branca. Cap merge, BD, flags o desplegament; NO-GO d'entorn preservat.
