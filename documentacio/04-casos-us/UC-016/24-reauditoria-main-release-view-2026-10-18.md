# UC-016 · Reauditoria main, release i lectura WEB · 18/10/2026

> Revalidació d'un tall nou. NO FUSIONADA, NO DESPLEGADA, NO-GO. Aquest dossier és additiu als anteriors UC-016/00–23, i no eleva informes històrics a proves vigents. Sense merge, rebase, FTP, DDL, flags, cobrament o SMTP real.

## SHA i àmbit revisats

- main primer tall: bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653; segon tall: 055e37d75ff5981290f998a5560f0a9eaeb0a670 (única diferència documental UC-051).
- Integradora #1099, branca integration/uc016-consolidacio-selectiva-20261017: codi funcional HEAD 92dfb9366ba7e1fa32a3842f26ed23dea2d465fc; checker de release afegit en commit 2f74519bfd8656d820adc1f9144a1b7bab2e15af.
- Fronts verificats: #1078 bd599284b7afc9398840087c688266c7e233ce80 (vista); #1051 fbb3cb753d50af5eaabb5178d861399e1e628e77 (checkout); #1006 c3110fd765cde45e94e69dc89c88db987eaab5d7 (retorn PACK); #1017 3ae9ff4e3689fe8f97bdbf068f701740d552077b (notificació GRUP); #856 622a653e53f15e000f0f438577165c8aa4d9c9ab (F-01 defensiu); #976 38e48a361abfd6bcb6b14ed5e82d83d6de8bba34 (nucli i manifest).
- Fonts: AGENTS.md, registre i protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01. No s'inventa política fiscal.
- Perímetre: UC-016 GRUP ordinari WEB→PAY→SIF, retorn segur, rebuts i peces PACK només quan comparteixen ruta o release; exclosa UC-006 escola i UC-016a/b.

## Recorregut observat en codi, amb errors i recuperació

1. La vista web/PagamentGrupAutomatic.php presenta inscripcions actives TIPUS_INSC G i les seves quantitats A_PAGAR/PAGAMENT ja calculades. Suma per IDPAG; no recalcula descompte_grups ni atribueix receptor fiscal des del navegador. També mostra PACK amb el marcador històric PACK|ID_PACK validat.
2. web/pagina_efectuar_pagament_grup_automatic.php només accepta POST. Host/Origin, callback signat, configuració i GroupBillingScopeReader s'avaluen abans de la intenció. Aquest lector imposa IDPAG canònic, un sol tipus G/P, fins a 2.000 matrícules actives, saldo/quantitat en cèntims sense sobrecobraments i un responsable de grup. Error SQL, origen aliè, import o tipus ambigu deneguen checkout.
3. GroupBillingConfirmation valida el pagador declarat i nonce; SifRedsysGroupIntentClient crea/recupera una intenció SIF signada. Es confronten DS_ORDER, UUID_INTENT, SOURCE_ID, IDPAG, saldo/import, terminal, moneda i billing. No es construeix ordre bancària de time() ni es fa un SELECT legacy arbitrari posterior a la intenció.
4. El callback vàlid entra a sif/public/api/redsys/callback.php i la cua/worker SIF. Persisteix intenció, notificació, CHARGE real a payment_transaction, payment_allocation, factura i relacions, outbox dins transacció i projecció WEB postcommit. Si WEB falla després del commit, reconciliar contra el mateix SIF, sense CHARGE/F1 duplicats. El callback WEB V1 només custodia REVIEW.
5. Retorn navegador opac groupview a sessió PAY; PayGroupStatusClient consulta HMAC a sif/public/api/redsys/group-status.php amb UUID_INTENT, i RedsysGroupPaymentStatusService només llegeix. La #1099 distingeix clau UUID absent de NULL explícit (NULL invàlid és 422). URLOK/URLKO no representen CONFIRMED.
6. GroupPaymentNotificationService produeix GROUP_RECEIPT_CONFIRMED. NotificationMailComposer més GroupReceiptMailPolicy rellegeixen import CHARGE/IDPAG/ledger congelat i resolen l'email del RESPONSABLE_GRUP amb hash; només rebut, sense PDF ni dades dels alumnes. Desacords es revisen, no s'envia nou correu o cobrament automàtic.
7. F-01 multireceptor fiscal: SharedSingleRecipientWorkerBoundary continua denegant combinacions no suportades. Un CHARGE real pot requerir N factures, però falta productor de consentiment per inscripció, executor i validació fiscal. No confondre diversos alumnes amb diversos receptors fiscals.

## Classificació i procedència de fitxers

| Fitxer o capa | Estat |
| --- | --- |
| RedsysGroupPaymentIntentService.php @74e7e2d9, RedsysGroupInvoiceService.php @fd222319, GroupPaymentNotificationService.php @56b71c99, SharedReceiptWorkerBridge.php @372d83d2, SharedSingleRecipientWorkerBoundary.php @9bf79b82, process-redsys-callback-queue.php @8d05b398 | JA CONSOLIDATS a main: mateix blob Git a #1099; no duplicar. |
| web/inc/GroupBillingScopeReader.php, PayGroupReturnContext.php, PayGroupStatusClient.php, pagina_efectuar_pagament_grup_automatic.php i endpoint group-status.php | ADAPTATS en #1099 de #1051/#1006 i contracte SIF; no fusionats a main. |
| web/PagamentGrupAutomatic.php, Template.php, plantilles grup/pack i inputText.php | ADAPTATS en #1099 de #1078; no fusionats, defecte de lectures més avall. |
| GroupReceiptMailPolicy.php i NotificationMailComposer.php | ADAPTATS en #1099 de #1017; worker SMTP privat de main preservat. |
| sif/config/pay-domain-deployment.json | PENDENT RECONCILIACIÓ amb main; propietat del release/manifest #976 i fronts UC-051/069. |
| Executor N factures legítimes / un CHARGE i consentiment fiscal per inscripció | ABSENT/NO HABILITAT; #856 és defensiu. |
| codi-drive/web-actual/PagamentGrupAutomatic.php @36f0ad92 i original/web/PagamentGrupAutomatic.php @172d1d17; main @b872b289; #1099 @62805015 | REFERÈNCIES HISTÒRIQUES contrastades; diferència de blobs no implica incorrecció. |
| codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php @dc9f6b99; original/web @340b05b7 | SUBSTITUÏTS per ruta SIF signada; no restaurar legacy. |
| codi-drive/web-actual/realitzaPagamentGrupAutomatic.php @1bf57764 i original/web @4e78c6f7 | SUBSTITUÏTS per main web/realitzaPagamentGrupAutomatic.php @240bb671, només REVIEW. |

## FAIL de contracte de release: main no és subconjunt de #1099

Main i #976 actual tenen blob manifest EXACTE 2baaa37e0c4ff285035df63fb8f01d74091ce966: 963 SIF / 124 WEB / 673 WEB-runtime. #1099 usa blob 7d11e0bcc3fd004e3fe70ccf84e201dc295a975b: 961 SIF / 124 WEB / 674 WEB-runtime. Falten a la candidata SET rutes del main actual:

- src/Service/RedsysSignedCallbackReviewService.php (UC-051).
- src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php.
- src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php.
- src/Service/InvoiceBeforePaymentFiscalConfirmation.php.
- src/Service/InvoiceBeforePaymentFiscalConsentGate.php.
- src/Service/InvoiceBeforePaymentProvinceInput.php.
- src/Service/InvoiceBeforePaymentRecipientInput.php (UC-069).

La candidata afegeix cinc SIF legítims (public/api/redsys/pack-status.php, PackReturnFiscalProjectionPolicy.php, PackReturnReceiptStatusPolicy.php, RedsysPackPaymentStatusService.php, GroupReceiptMailPolicy.php) i un WEB-runtime (inc/GroupBillingHandoffPolicy.php). Cal una UNIÓ real sobre main, no substituir cap dels manifestos ni inventar que hi ha codi executable només pel nom a la llista. No tocar manifest abans de reconciliar les fonts i el builder --require-complete.

**Test NO MUTADOR publicat al mateix front:** sif/tests/uc016-main-manifest-union-check.cjs, blob 54d2c2b64b023632b62d01a6be18d6515241af97, commit 2f74519bfd8656d820adc1f9144a1b7bab2e15af. Compara dos manifests JSON fixats i informa rutes perdudes; --strict retorna exit 1 quan falta qualsevol path de main. Usar amb un main.json obtingut de SHA fixat; el test no llegeix entorns ni altera Git o BD.

## Defecte pendent del front propietari #1078, no competitiu

A #1099 web/PagamentGrupAutomatic.php @62805015407faf50e3e25160ccb706633efa2c7e, __getPriceOriginal() (línies 766–804) no comprova execute/fetch, preu absent o ID_PREU no inicialitzat. __searchNameCourse() (810–829) no diferencia SELECT fallit, fila inexistent o títol buit. A mostrar() (643–655) la consulta multicurs ignora fallades de bind/execute/store i el fetch fals pot acabar el bucle sense indicar error. Afecta la vista informativa, no constitueix una autorització fiscal.

Prova que s'ha d'afegir al propietari #1078: amb mysqli fals simular edició absent, preu vigent absent, execute fals, fetch fals a mig curs i títol absent; tots han de rebutjar render sense valor antic ni formulari de pagament. No s'han editat aquests fitxers a l'altre front ni s'ha creat un patch competidor. La base econòmica continua sent l'A_PAGAR congelat de cada inscripció i la revalidació SIF.

## PASS, FAIL i NO EXECUTAT

- PASS REAL, Node.js amb font byte-idèntica al blob publicat: node --check i node sif/tests/uc016-main-manifest-union-check.cjs --self-test: 8 assercions. Dos vectors sintètics CLI addicionals: absència de 2 paths -> --strict exit 1 esperat; unió corregida -> exit 0 esperat.
- PASS estàtic contra blobs GitHub: #976 manifest idèntic a main; main↔#1099 detecta exactament set paths SIF main-only, cinc candidate-only i un web-runtime candidate-only.
- FAIL de contracte de compatibilitat release per la candidata #1099. No és una fallada de PHP/Redsys executada.
- NO EXECUTAT: strict sobre els dos manifests complets muntats en un checkout, suites PHP/Node completes de la #1099, builder físic --require-complete, MySQL8 i dues connexions, HTTP i navegador, Redsys TEST/callback/cua, SMTP sink, PDF/QR/AEAT, DEV/PRE/PROD. No convertir PASS històrics d'altres SHAs en proves actuals ni jobs CI sense passos en test real.
- Configuració i operació posteriors: claus internes HMAC en privat, WEB/PAY/SIF domains, callback exactament al PAY adequat, flags de settlement i SMTP OFF fins autorització; verificar dades, locks, consentiment i permisos en entorns separats. Cap DDL, migració, FTP o flag.

## Estat de desenvolupament

Implementació del nucli GRUP a main: PARCIAL; compatibilitat WEB/PAY/retorn i mail a #1099: EN BRANCA; manifest: NO RECONCILIAT; lectura de vista #1078: DEFECTE PENDENT; multireceptor F-01: ABSENT i pendent criteri fiscal, no simplement pendent d'E2E. El selector comercial de fraccionament GRUP segueix pendent de criteri explícit. La regla general antiga de factura única per IDPAG de #240 queda SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01. Històric preservat. **UC-016 NO TANCADA; NO-GO de merge i entorns.**
