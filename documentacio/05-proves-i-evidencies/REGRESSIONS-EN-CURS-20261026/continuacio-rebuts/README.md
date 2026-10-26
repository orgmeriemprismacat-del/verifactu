# Continuació: compensacions, Redsys i proves de rebuts

**26/10/2026 · EXEC-REGRESSIONS-EN-CURS-2026-10-26-03.**
La responsable indica «continua», mantenint l'encàrrec de reparar regressions
sobre la mateixa PR [#1338](https://github.com/orgmeriemprismacat-del/verifactu/pull/1338).

**58 fallades addicionals corregides; cap fallada nova.**
Suite global: **3.217 PASS / 144 FAIL**, exit 1.
La PR acumula **125 fallades resoltes**. Dels 270 casos inicials:
125 RESOLT / 144 PENDENT / 1 SENSIBLE_ENTORN. Aquest últim continua separat
de les reparacions de codi.

## Defectes de codi corregits

**Compensacions.** El builder conserva l'UUID del crèdit a `PROVIDER_REF`.
El repositori el reclamava com si fos un rebut extern: la segona aplicació
legítima del mateix crèdit, amb una altra clau explícita, col·lidia amb la
primera. La combinació `COMPENSATION` + `COMPENSACIO` conserva aquesta
referència interna sense crear una reserva `PROVIDER_REF`. Les reserves
`DS_ORDER` i bancàries continuen actives, igual que totes les referències dels
cobraments externs. La prova comprova dues aplicacions, replay del primer,
saldo de 40 € i absència de reserva externa del crèdit. No es canvia el límit
de saldo, la procedència dels fons ni l'autorització d'aplicació.

**Custòdia Redsys.** MySQL reordena les claus de les columnes JSON. El replay
comparava arrays amb ordre estricte i rebutjava evidències idèntiques com a
col·lisió. S'ordenen només les claus de l'envelope pla abans de comparar
estrictament claus, valors i tipus. Paràmetres signats i signatura es mantenen
com a cadenes literals. No es reescriu el journal ni cap hash. Un nou mètode
reprodueix el replay i altera, separadament, import, resposta, terminal, comerç
i signatura: les cinc col·lisions es rebutgen, la transacció queda tancada,
l'evidència original no canvia i no es crea cap pagament.

**Finalització de cancel·lació.** Quan Moodle fallava, l'etiqueta
`CANCELLATION_ACCESS_RECONCILIATION_REQUIRED` excedia `ACTION VARCHAR(30)`.
Ara s'escriu `CANCELLATION_ACCESS_REVIEW`, amb el mateix resultat
`REVIEW_REQUIRED`. La prova conserva la recuperació posterior i l'absència
de duplicats, i verifica l'esdeveniment. No hi ha migració ni consumidors de
l'etiqueta antiga al codi actual.

## Proves alineades amb els contractes actuals

| Fitxer/àmbit | FAIL→PASS | Correcció i comprovació conservada |
| --- | ---: | --- |
| BankReceiptPaymentService | 2 | Banc coherent i replay amb el mateix tipus d'assignació; negativa explícita si canvia a CLAIM_PAYMENT. |
| CourseChangeCommandService | 9 | Fons INTRANET amb provider_ref propi, sense heretar DS_ORDER 999999; consulta de devolució nova amb BANK_REFERENCE. |
| CreditBalanceService | 1 | Dues compensacions independents del mateix crèdit, sense nou rebut extern. |
| EnrollmentCancellationFinalizeService | 1 | Revisió acadèmica recuperable amb etiqueta dins l'esquema. |
| RedsysIngressRecovery / SignedCallbackEvidence | 4 | Replay del mateix JSON sense falses col·lisions; quarantena i negatives preservades. |
| ReviewedCourseReceiptSettlement | 9 | Context fiscal sintètic complet, canal vigent i checkout AP amb TYPE1/confirmació fiscal. |
| SharedReceiptAtomicSettlement | 5 | Ordres vàlides, atribució neta ordenada, owner del tram cobert i worker amb confirmació PAY/outbox. |
| UsocCancellationExecutionService | 22 | request_id vàlid/estable, línies vinculades a la inscripció 880 i documents de la versió demanada. |
| UsocEntityInvoiceService | 4 | Doble PDO amb fetchAll, classificació i quote explícits, aportació actual de 10 € i snapshots per cada lectura. |
| GroupSchoolDebtReadServiceBoundary | 1 | Tres arguments obligatoris i quart opcional allowAtomicRevocation=false. |

La columna compta fallades de proves; els tres defectes de producció anteriors
expliquen sis dels casos recuperats. La resta són fixtures/asserts desfasats.

**Repartiment compartit.** S'aplica el contracte ja vigent
`DEC-MANUAL-SHARED-ORDER-2026-10-12-01` i `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01`:
inscripcions 751=120 € i 752=80 €, rebuts 80/60/60, lots exactes
751:80; 751:40+752:20; 752:60. Es comproven aquests quatre lots, tres F1,
tres CHARGE i la cadena fiscal. La preemissió sintètica també utilitza el
builder ordenat existent. En el rebut mixt 30+20, les dues parts corresponen
a 751; els imports per factura es comproven per UUID, sense dependre de
l'ordre aleatori dels UUID generats.

El worker GRUP utilitza el normalitzador real de confirmació PAY, l'intent
immutable complet i el servei real d'outbox; el replay manté un sol avís
pendent. L'adaptador alternatiu d'owner verificat es prova separadament:
el primer rebut cobreix només 751 i l'evidència només inclou aquesta
inscripció. L'absència d'evidència continua rebutjada, amb rollback dels
efectes fiscals i econòmics. No s'activa el runtime fora del test.

**USOC.** `DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01` ja fixa l'aportació
actual de 10 €. El fixture d'emissió d'entitat utilitza preu 100 €, descompte
65 €, contracte 35 €, alumne 10 € i entitat 25 €. El doble retorna els camps
de classificació i quote que consulten els SELECT reals, amb referències
explícitament sintètiques; no afegeix província a una lectura que no la
consulta. L'adreça completa d'entitat prové de l'input explícit. Es conserven
les negatives d'import/receptor i els replays PARTIAL/PAID/REVIEW_REQUIRED.
Les factures històriques del fixture de cancel·lació mantenen els seus imports.
Els seus sis jobs PDF/QR/XML es compten per versió pròpia i sèrie R, sense
confondre'ls amb els PDF que el nucli afegeix amb una altra versió.

La taula d'inscripcions de la prova AP és real però descartable, limitada a
`sif_test` i retirada al tancament del worker: la nova connexió del lector
legacy no podia veure una taula TEMPORARY de la connexió original.
Les adreces noves són inputs sintètics explícits, sense alterar SELECTs.

## Evidència executada

| Comprovació | Resultat |
| --- | --- |
| Suite global anterior, log versionat c6d07a8 | 3.158 PASS / 202 FAIL |
| Suite global final | **3.217 PASS / 144 FAIL** |
| Selecció inicial, 13 fitxers | 78 PASS / 66 FAIL |
| Selecció final, mateixos fitxers i nou mètode | **137 PASS / 8 FAIL** |
| Fallades noves globals | **0** |
| Mètodes eliminats després de correlació explícita | **0** |
| Sintaxi PHP de l'increment | 13 PASS |

PHP8.4.27 / MySQL8.4.13, tres BDs sintètiques separades amb servidor i
esquemes `utf8mb4_unicode_ci`, com al tall anterior. Es reutilitza el log
del pare `c6d07a88e77f1b08dbe1aca9bb3372d094a73959`, verificat byte a byte
contra Git i per SHA256; no s'ha reexecutat la suite del pare.
Els hashes dels **2.310 fitxers SIF versionats** es mantenen durant la suite.

Canvi de nom correlacionat: `testReadServiceMatchesCanonicalThreeArgumentReader`
→ `testReadServiceKeepsThreeRequiredArgumentsAndRevocationOffByDefault`.
Comprova el quart paràmetre opcional existent i manté tres obligatoris.
El canvi de nom anterior de migracions també es conserva al mapa acumulat.
S'afegeix un únic mètode de protecció del journal, PASS; cap cas s'omet.

- [Comparació completa i estat actual dels 270 casos](comparison.json).
- [Suite final](full-final.log), [selecció inicial](before.log) i [selecció final](focused-final.log).
- [Fonts i hashes](source-manifest.json), [lint](lint.log), [MySQL](mysql-environment.log) i [imatges locals](runtime-images.log).
- [Ordres de reproducció](commands.txt), [runner de selecció](run-selected.php.txt) i [comparador](compare.py.txt).

## Pendents i límits

La selecció conserva vuit FAIL: conciliació BANK→CLAIM amb tipus d'assignació
diferent (1), replay manual amb canal/mètode diferent (2), rebuts CURS mixtos
amb més d'una assignació rebutjats pel guard actual UC002 (4) i E2E USOC amb
doble legacy antic (1). Cal adaptar aquests fluxos a les fronteres dels owners;
relaxar els guards no és una correcció segura. Els altres 136 FAIL globals
continuen identificats al triatge i a la comparació acumulada.

Alternatives descartades: desactivar reserves externes de cobraments,
comparar JSON amb igualtat laxa, ampliar l'esquema per una etiqueta interna,
restablir el repartiment proporcional, inferir dades fiscals no consultades
o relaxar els guards per obtenir PASS. No es pren cap decisió fiscal nova.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.**
Mateixa branca/PR #1338, dependent de #1337 i #1329; no substitueix els owners
en curs ni acredita completitud funcional de totes les UC.
**VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.**
Sense merge, migració operativa, activació, correu o banc/AEAT reals.
La suite global continua FAIL i la CI remota no és aquesta evidència local.
