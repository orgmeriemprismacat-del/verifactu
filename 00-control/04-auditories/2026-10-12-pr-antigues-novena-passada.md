# Novena passada de PR antigues — checkout, PACK/GRUP i lifecycle

DEC-PR-HYGIENE-2026-10-12-01, main observat `c149564cd3dfd30f94e11d99b3670d48b515d5a1`. Fonts retirades administrativament, no declaració d'absorció completa ni de descart funcional. Branques, commits i tots els blobs de **151 rutes font** preservats.

| Font | Seguiment obert | Continuació |
|---|---|---|
| #227 | #728 | main via #684/#660/#698; seguiment runtime Redsys #211/#721 |
| #216 | #729 | #271 per navegador gp2; main workers PACK/GRUP; #211/#721 Redsys |
| #658 | #730 | main via #665/#671/#672/#687/#701; #713 propietaris; #711/#719 manuals |
| #629 | #731 | main via #664/#673; #711/#719 manuals compartits |

[Manifest de fonts i comparacions](historic/PR227-216-658-629-fonts-2026-10-12.json).

## Evidència de blobs

| Font | Rutes | Idèntiques | Absents | Diferents |
|---|---:|---:|---:|---:|
| #227 | 68 | 0 | 20 | 48 |
| #216 | 53 | 5 | 18 | 30 |
| #658 | 18 | 2 | 10 | 6 |
| #629 | 12 | 5 | 0 | 7 |

Mapatge de codi-drive/web-actual i pay-prisma-cat-canvis-verifactu a web/ només per contrast. Hi ha fonts duplicades per ruta canònica; no són dos fitxers a recuperar automàticament. L'absència de path no acredita absència funcional global; la documentació pot estar reorganitzada. #684/#701/#664/#673/#698 consten fusionades, sense inferir PASS de l'entorn.

## Troballes i criteris

### #227 → #728

68 rutes font contrastades amb main, mapant ambdues carpetes codi-drive WEB/PAY a web/: 0 idèntiques, 20 absents, 48 diferents. Hi ha dues fonts per algunes rutes canòniques: cal triar/reconciliar, no copiar totes dues.

#684 consta fusionada i el contracte canònic descriu recuperació SELECTIVA de #227: token curt, BD autoritativa, hosts i reintents. No prova absorció íntegra de #227.

- CourseCheckoutToken és font tant a arrel PAY com a web/inc: el path inc i CourseCheckoutTokenTest antic són absents. Mapar el token actual de checkout i les proves sense duplicar classes ni aprovar TTL d'enllaç comercial implícitament.
- Revisar AES-256-GCM/purpose/expires_at dels enllaços de pagament i confirmació, productors, TTL UC014 obligatori, compatibilitat v1/cutoff i reemissió. Cookie/303 de #700 no resol caducitat ni autenticació dels enllaços antics.
- web/doit.php i enviarInscripcio2.php no són al path canònic inspeccionat; mapar rutes actives i dependències abans de recuperar. No activar callback o checkout econòmic legacy.
- Mantenir exclusió mútua/DS_ORDER/intenció reutilitzada, host/gateway/callback del mateix entorn, autoritat fiscal #655 i els guards actuals de primer callback REVIEW/caducat. No restaurar RedsysCallbackService antic damunt #660/#698.
- Deltes de fallback legacy named lock/dedupe num_comanda/engines transaccionals/correu postcommit s'han de revisar només pel drenatge existent. No pressuposa UNIQUE(num_comanda).
- Concurrència MySQL, E2E Redsys, tokens alterats/caducats/cross-purpose, doble clic, drain/cutover i configuració privada d'entorn pendents. Fonts documentals antigues poden tenir rutes reorganitzades.

### #216 → #729

53 rutes: 5 idèntiques, 18 absents, 30 diferents a main canònic. Les dues fonts PackPaymentGate són idèntiques al path canònic; tres tests unitaris també ho són. No implica que tot gp2 sigui promocionat.

- Les fonts BrowserTokenExchangeAuthorization, GroupedPaymentAccessToken, GroupedPaymentLegacyCompatibility són absents a web/inc inspeccionat; mapar amb helpers a l'arrel/web i dependències de #271. Preservar HMAC de domini+IV+ciphertext abans de decrypt i token nou amb exp; no recuperar el gp2 inicial sense caducitat damunt la política posterior de #271.
- Productors PACK/GRUP, confirmacions, POST→cookie→303, cookies creuades, legacy allowlist/cutoff i reemissió han d'anar a web/, no codi-drive. MostrarDescompteGrup/pagina_descompte_grup i prova boundary estan absents als paths canònics observats.
- Worker dirigit per DS_ORDER: contrastar claimByDsOrder, recoverStaleLockByDsOrder, runOneForDsOrder i --ds-order amb els workers actuals. Recuperar proves que una execució dirigida no consumeix/reclama jobs aliens ni invalida fencing.
- verify-redsys-pack-preproduction --execute/diagnostic-process exigeix decidir ruta d'execució compatible amb l'accés FTP i entorn de proves; no presentar ordres CLI com una prova ja feta.
- No restaurar handlers de factura completa, tracking send_page_view=false ni URLs productives fixes. Política PAY actual elimina loaders; PACK/GRUP segueixen cobertura fiscal real, un CHARGE i N assignacions.
- Browser/SMTP/outbox/MySQL/E2E, callbacks reintentats i parcial/mixt pendents. #271 es conserva oberta com a candidata de promoció selectiva, vinculada a #726.

### #658 → #730

18 rutes: 2 idèntiques, 10 absents, 6 diferents. EconomicPaymentDistributionPlannerTest i run-economic-payment-distribution-pure són idèntics. #701 consta fusionada; les peces de #658 no es consideren equivalents només pel títol.

- GroupedInstallmentDiscountAllocationPlanner i RedsysFullInvoiceAmountGuard són absents als paths originals. Mapar prorrateig de brut/descompte/cobertura fiscal nova amb SharedInstallmentFiscalLineBuilder i policies actuals, sense restaurar planificador paral·lel.
- Recuperar casos límit dels tests/runner absents: mixt 30+20, parcial sobre preemesa, cèntims/subcèntims/notació científica, descompte acumulat i capacitat per línia. Comparar resultats, no noms de classes.
- Guard temporal que bloquejava primer GRUP parcial només correspon al camí legacy de factura completa. No reinstal·lar-lo com a bloqueig global damunt l'opt-in DEV/TEST atòmic de #701. PRE/PROD i flag apagat mantenen els guards actuals.
- Diagnòstic readonly group_partial_intents absent: revisar esquema i utilitat abans de recuperar; cap execució DDL/refund.
- Contracte economic-payment-distribution i dossier històric absents poden aportar requisits/traça: reconciliar amb contracte canònic i issues pendents, no tornar a presentar #627/#629 com a estat antic immutable.
- Titularitat autoritzada #713, projecció WEB multifactura, rollback, concurrència i E2E encara pendents. Ni #658 ni aquest arxiu acredita fraccionament verificat/desplegat.

### #629 → #731

12 rutes: 5 blobs idèntics, 7 diferents, cap absent. Afegits del patch íntegrament presents (comparació de línies normalitzades, no test) en CourseChangeFundReconciliationService, EnrollmentCancellationFundReconciliationService, ManualInstallmentPaymentPayloadBuilder i run-money-trail-pure; diagnostics, ManualRefundPayloadBuilder, MoneyTrailGraphPolicy i dues proves són blobs exactes.

- EnrollmentFundMovementRepository actual reconcilia totes les factures del UUID_PAYMENT i locks/allocation/tipus/import/lot. Manté refús d'atribució parcial i reconstrucció restringida a un únic participant/producte amb descomptes explícits; el codi antic només comptava línies/participants. No sobreescriure el repository modern per obtenir igualtat textual.
- Cal provar equivalència funcional de reconstrucció històrica, no duplicació, replay, lots aliens, línies de descompte i cobraments multifactura amb el repository actual i fixtures adaptades.
- EnrollmentFundReconciliationAttributionTest té fake SQL modernitzat: revisar que conserva tots els casos antics i cobreix noves queries.
- ManualInstallmentPaymentPayloadBuilderTest antic inclou testInstallmentAmountNeverRoundsAThirdDecimal i testInstallmentExactCentIsPreserved amb 1.005/0.004/40.999/1e3/0.01. Aquestes línies no apareixen literalment al fitxer actual; localitzar cobertura equivalent en altres tests o recuperar-la selectivament.
- El text de proves no present no demostra absència de cobertura global. No heretar PASS de #629 ni marcar equivalència completa sense execució.
- E2E canvi→baixa→compensació→devolució amb un UUID_PAYMENT/N factures/N lots, titularitat i beneficiari, rectificatives/UC074, concurrència MySQL i projecció WEB pendents. #711/#719 actuals preservades.

## Verificació i preservació

Abans de tancar fonts: issues oberts i manifest versionat, rellegir head/branch originals; després: CLOSED, no MERGED, mateix head. Candidates actives #271/#697/#696/#703/#711/#713/#719/#725 preservades. #711 ha evolucionat durant l'auditoria i no se'n toca el codi ni el head.

DOCUMENTAT: sí; comparació de SHA i afegits textuals #629 feta. PROVAT/VERIFICAT funcionalment: no per aquesta passada. No DDL, pagaments, flags ni desplegament. El tancament d'una font no tanca la seva UC o els nous issues.
