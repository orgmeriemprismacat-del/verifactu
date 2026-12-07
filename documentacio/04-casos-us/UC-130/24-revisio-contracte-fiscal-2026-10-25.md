# UC130 — Revisió tècnica del contracte econòmic i fiscal

**25/10/2026 · PENDENT VALIDACIÓ FISCAL.** Aquesta revisió contrasta el codi amb les decisions aprovades; no és un dictamen tributari, una aprovació de nous criteris ni una acceptació de hosting. Baselines revisades: Intranet #1315 `8f7c49766acf0c1ea45522c6a5a39a377bcc7893`; owner #1318 `db2767a536730a82b06190e569e83c56f39a90d8`, sobre #976. Tot en PR, no main ni desplegament.

## Regles i fonts

- [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): cobertura sense duplicació, deute separat del temps acadèmic, preu/descompte/fracció, titularitat dels diners i separació devolució/rectificativa.
- Decisions UC130 -03/-04: confirmació conjunta comercial; primer cobrament confirmat, encara que sigui d’un cèntim, tanca tot l’editor. Factura sola, PENDING o estat incert requereixen revisió. Devolució no reobre el grup.
- [Consum canònic -06](../../../00-control/01-governanca/DEC-UC130-CONSUM-OWNER-2026-10-25-06.md), [gate transversal UC006](../UC-006/08-gate-transversal-cicle-economic-2026-10-12.md) i [cobrament compartit manual](../UC-006/2026-10-12-manual-shared-lifecycle-review.md). Els owners mantenen la seva autoritat; aquest increment no substitueix els circuits manuals, de baixa o rectificació.

## Contrast de codi

| Invariant | Font revisada i resultat tècnic |
|---|---|
| Proposta comercial sense DML fiscal | `CommercialRepository` escriu exclusivament les taules `uc130_*`; la confirmació publica membres/preus i journal dins la transacció comercial. No hi ha UPDATE de factura, CHARGE ni A_PAGAR des d’aquest repositori. |
| Import comercial ≠ històric WEB | `Uc130CourseCheckoutContext::load` conserva `legacy_contract_total` i reemplaça A_PAGAR només en la còpia en memòria del snapshot. `CourseLegacyPaymentSyncService` projecta PAGAMENT a partir del contracte SIF congelat; no reescriu A_PAGAR. |
| Cèntims, fraccions i saldo | El grant exigeix enters positius; l’owner conserva `FRACCIONAT` i comprova el saldo SIF. `checkout_request_id` i import original queden congelats; el replay no recalcula una ordre cobrada com si fos una fracció nova. |
| Identitat i receptor | `Uc130BillingConsentService` normalitza amb la política fiscal existent, data de servidor, caducitat de 1.800 s i replay sense renovar timestamps; torna a validar grup/versió/membres/preus. Destinatari i pagador es conserven separats. El snapshot comercial exigeix un receptor únic per subconjunt. |
| IDPAG compartit | `Uc130CourseReceiptScope` exigeix prova immutable de grup/versió/receptor i atribució exclusiva completa dels fons del sibling abans d’excloure’l del saldo d’una matrícula. IDPAG no és identitat del grup ni prova d’un cobrament individual. |
| Emissió i cobrament | El consumidor delega a `RedsysCoursePaymentIntentService`; callback/worker canònics creen els moviments i factures. Un intent, launch o retorn del navegador no acredita cobrament. El codi nou no introdueix un emissor ni un writer de CHARGE alternatiu. |
| Descomptes, gratuïtats i famílies alienes | TIPUS_DESC diferent de zero, promoció congelada, IDPAG absent/zero o línia gratuïta seleccionada es rebutgen abans del nou intent. GRUP/PACK preexistent exigeix reconciliació del seu owner. UC130 no es declara compatible amb totes aquestes variants pel fet de passar el cas ordinari. |
| Devolució, compensació, canvi i baixa | L’editor manté el latch del primer cobrament. La projecció UC130 rebutja reversions/fons no atribuïts i deriva a reconciliació; no produeix automàticament una rectificativa o un nou deute. L’alta acadèmica arxivada/M no es confon amb una baixa real. |

## Limitació conservadora de classificació: factura compartida

**OBSERVACIÓ REPRODUÏDA; NO ÉS UN DEFECTE FISCAL DEMOSTRAT NI UN GATE NOU.** `LegacyCommercialSources::enrollmentCoverage` tracta qualsevol `payment_allocation` CHARGE/COMPENSATION confirmada i positiva d’una factura com a prova CONFIRMED de cada matrícula relacionada amb aquella factura. Aquesta consulta no llegeix l’atribució de `enrollment_fund_movement`. La branca posterior de rebuts directes sí compara la font de la matrícula, però una confirmació prèvia del bucle de factura ja preval.

Reproducció PHP8.4 sobre el mètode real amb PDO dobles: factura compartida A+B, rebut directe exclusiu de B, scope comercial només A. Amb assignació de factura de 0,01 € el resultat és LOCKED; sense aquella assignació és REVIEW. No s’ha llegit cap moviment atribuït a A. No permet una escriptura fiscal ni obre edició indeguda. El lector aplica un bloqueig conservador de l’obligació compartida sense certificar una atribució individual del cobrament. La regla -04 protegeix membres i obligacions; una factura compartida pot representar una obligació comuna. El PDO doble no decideix aquest contracte econòmic.

Punt de revisió amb l’owner: explicitar quan la factura és una obligació comuna del scope i quan l’atribució individual dels lots és imprescindible. No canviar LOCKED per REVIEW ni alterar el latch sense aquest contracte, perquè es podrien canviar les garanties de -04. Un REFUND no ha de revertir el bloqueig històric quan el cobrament protegit sí estava confirmat. L’observació delimita el significat del resultat; no autoritza una relaxació ni una política nova.

Fixture de diagnòstic local: `/workspace/work/uc130-fiscal-reader-shared-invoice-review.php`, PHP real i PDO dobles, sense DB/HTTP/SMTP. La revisió no ha modificat cap fitxer de producció. Si una revisió posterior de l’owner precisa aquest contracte, cal enllaçar-ne la decisió i les regressions des d’aquest apartat. No registrar aquesta observació com un defecte actual corregit o com una exigència fiscal nova.

## Evidència executada en aquesta revisió

`php sif/tests/run-uc130-fiscal-projection-pure.php`, sobre el checkout owner indicat, PHP8.4.27 i Docker sense xarxa: **18 PASS / 0 FAIL**. Executa els mètodes reals de projecció/builder/status amb PDO dobles: 75,01 davant WEB80, augment comercial 125,02, parcial, font/IDPAG/ordre/import alterats, fons compartits, sibling d’altra versió/receptor i resultats de worker malformats.

La prova de classificació compartida anterior reprodueix les dues sortides i l’absència de consulta d’atribució. És un diagnòstic de l’estat actual, no una certificació de l’atribució ni una prova que el bloqueig conservador sigui incorrecte.

Les proves MySQL prèvies versionades —15 casos consumer, cinc fraccions, 58 comprovacions de bridge per variant i 125 del runner complet— **no s’han repetit en aquesta revisió**. La seva evidència es conserva als dossiers21/22 i JSON associats. No s’han executat servidor de hosting, banc, AEAT, SMTP o DDL/grants operatius.

## Fronteres d’acceptació i casos postcobrament del circuit propietari

| Cas | Comportament actual / comprovació pendent |
|---|---|
| Pacte 75,01 €, històric WEB80 | El pacte comercial 75,01 ja està aprovat dins el contracte UC130; el payload ordinari en pren el preu congelat i conserva WEB80 com a procedència. Aquesta diferència no crea una exigència d’autorització fiscal nova ni s’interpreta automàticament com un descompte fiscal -4,99. Els descomptes especialitzats i la seva presentació continuen en el seu owner. La revisió no certifica per extensió l’exempció de totes les activitats. |
| Dues fraccions 40,01 + 35,00 = 75,01 | La fixture MySQL anterior comprova dues ordres i dues factures, suma exacta 75,01 i primer snapshot immutable. L’acceptació d’entorn ha de contrastar el caller real i la política ja vigent; no s’introdueix una aprovació fiscal per cada fracció. El començament/final del curs no origina un cobrament fictici. |
| Factura prèvia 50, ja cobrada 20; rebut nou 50 | DEC-FRAC exigeix no duplicar els 30 ja coberts i resoldre els 20 no coberts pel planner/emissor propietari. Les 18 proves pures d’aquest increment no acrediten aquesta combinació UC130 ni el flux manual compartit. |
| Rebut 75,01 i retorn parcial 25 | Preservar CHARGE, assignació i factura originals; REFUND i rectificativa són fluxos diferents. UC130 manté l’editor bloquejat i exigeix reconciliació abans de nou checkout; no es declara resolta tota la família de devolucions. |
| Canvi de pagador individual a escola després d’un cobrament | Conservar qui va aportar els diners i el receptor de cada factura. Un consentiment nou o un canvi d’empresa no reescriu els snapshots emesos ni autoritza tornar diners a un tercer. Rectificació/traspàs/deute residual corresponen als owners UC006/016/021/023 i a validació fiscal específica. |

Aquesta llista separa els casos ordinaris aprovats dels límits postcobrament i de les proves encara no acreditades; no imposa una aprovació comptable nova per cada rebut ni altera el consentiment comercial ja aprovat. El tancament fiscal i operatiu s’ha de basar en el resultat del caller real, les dades, les relacions i la política vigent, no en el nombre de proves verdes ni en la completitud del paquet de fitxers.

## Contrast posterior del candidat reconciliat

S’ha revisat independentment també el delta UC130 sobre #1099: es conserven els guards documentals UC116 del camí CURS, la detecció manual i el dispatch ordinari de projecció, el creador GRUP amb UC088 i sis components del contracte UUID. Les noves esperes/restauracions només modifiquen variables de sessió, sense commit/rollback ni política monetària. La revisió de les còpies idempotents comprova quatre casos reals del helper. Defaults d’espera8s al candidat/5s al principal, per adquisició i no com a termini global. Sense bloqueig material detectat. El dossier23 i els seus JSON registren les noves proves MySQL/HTTP/bridge del candidat, posteriors a les baselines de la primera revisió; no s’amplia l’acceptació fiscal dels casos especialitzats.
