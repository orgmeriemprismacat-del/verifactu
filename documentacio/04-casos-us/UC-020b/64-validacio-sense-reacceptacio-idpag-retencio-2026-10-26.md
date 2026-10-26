# UC020b/UC116 · Correccions de validació, IDPAG i retenció

**ACTUALITZACIÓ POSTERIOR — SUPERADA PARCIALMENT PER [dossier 65](65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md)** la manca de provider i lliurament executable, i l’antic main de referència. Codi completat/provat `9c128ec3…` sobre main `33f16191…`; aquest dossier 64 conserva la fotografia del seu SHA. La comprovació de dades antigues i les validacions físiques continuen pendents, sense decisions de negoci noves.

**Regla aprovada:** [DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03](../../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md). **Codi:** `3b7cef6d9dc2a0f739ac882c1b6697d889148bb2`, PR [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317). Base `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; candidat anterior `278fe7bfc1c5c673a645cb395a423537661fca8d`. Main reconsultat i sense canvis. No integrat ni desplegat.

La responsable confirma que l’alumne s’inscriu com sempre; la denegació aplica AP/ordinària i s’informa, sense acceptar una nova oferta. Si després no vol fer el curs, es tramita la baixa habitual. Ella concedeix i revoca els permisos; els justificants ja consten a l’origen. La retenció és de tres mesos des de la resolució, sempre, i confirma «Sí, l’últim dia del tercer mes» quan no existeix el dia homòleg.

**SUPERADES PER -03** les exigències de consentiment de preu i emissor de reconfirmació, la proposta d’altes noves amb IDPAG=0 i els pendents de decisió que repetien aquests punts als dossiers 42–63 i #1304. Els resultats d’aquells dossiers continuen acreditant només els seus SHA. No s’han deduït permisos operatius ni criteris fiscals nous.

## Correccions executables

Els blobs anterior i final de **cada fitxer** del commit, la prova assignada i l’estat real consten a [provenance-and-results.json](../../05-proves-i-evidencies/UC-020b/2026-10-26-owner-rule-correction/provenance-and-results.json). No es presenta una comparació de fonts com a prova d’entorn.

| Fitxers / correcció | Verificació executada | Estat i límit |
| --- | --- | --- |
| `web/inc/UC020bPendingEnrollmentWriter.php`, integritat del rebut, staging i recuperació | Writer **105**, integritat **33**, stager **68**; allocator invocat una sola vegada en replay, valors invàlids rebutjats | Implementat i provat amb PDO simulat. Reutilitza `ConnexioBBDDSTMT::reserveIdPag()`; no crea una altra seqüència, no MAX+1. MySQL/mysqli i seqüència física pendents |
| `SensitiveDiscountProjectionPayload`, journal, fàbrica, aplicació, coordinator, writer/verificador WEB i UI/transport Intranet | Fàbrica i serveis reals **86**, payload **30**, UI **38**, gates/transport dins de les suites | READY administratiu V2 sense reacceptació. Fàbrica passa de set a sis callbacks: s’elimina `verify_consent`. Request i grant actual es continuen comprovant; HTTP no admet `acknowledge` ni un comprovant inventat |
| `SensitiveDiscountCheckoutProvenanceReader`, guard canònic, `RedsysCoursePaymentIntentService` | Mateix flux real amb APPROVED, REJECTED→AP/ordinari; rebut/pagador/revisió/identitat alterats bloquejats | Qualifica l’origen real INSCRIPCIO amb IDPAG positiu, sense reconvertir-lo a UC116_DOC. Exigeix REVIEW i PRICE_PROJECTION DONE i rebut WEB íntegre. No és un PASS bancari ni una prova de tots els canals |
| `DiscountEvidenceCommercialProjectionPolicy/Service`, policy de checkout UC116 i `DiscountEvidenceNoticePlan` | Projector **42**, policy **25**, procedència **90**, gate **45**, notificacions **21+11+13** | UC116 nou produeix PROJECTED/APPLIED també en denegar, amb la mateixa matrícula. Compatibilitat amb traces antigues ja acceptades; cap factura emesa es revalora |
| `LegacyPrismaStudentPriceSnapshotResolver`, `DocumentaryPrismaStudentDecisionPolicy`, `PrismaStudentCourseCheckoutService` | Policy **22**, flux real amb procedència canònica i snapshot AP, casos UC116; contractes Node i lint | El fallback AP usa la projecció administrativa verificada, també sota el lock del pagament. No torna a la tarifa/historial de la data d’inscripció ni tracta UC020b com una denegació USOC. El recorregut bancari complet requereix MySQL/E2E |
| `DiscountEvidenceGrantAdminService` i CLI existent | **28** casos | La mateixa administració pot concedir/revocar les accions configurades UC020b; revocació possible amb cas resolt i fitxer eliminat. Cap grant real assignat. No s’infereixen rols de la configuració de prova |
| `DiscountEvidenceRetentionGate`, resolució, purga i `DiscountEvidenceReviewedCustody` | Retenció **37**, lifecycle **27**, guard CLI **8**, recuperació posteliminació dins de la fàbrica | 31/01→30/04 a la mateixa hora UTC; any de traspàs i frontera d’any coberts. Hold opcional o projecció pendent no allarguen el termini. Recupera DELETE_AFTER nul del model antic; dry-run sense escriptures. ERASURE/DONE amb hash i binding exactes, mai absència de bytes inferida |
| `SensitiveDiscountNeutralNotificationPlan` | Flux/outbox natiu | V2 no afirma que l’alumne hagi reconfirmat: `price_reconfirmed=false`, autorització administrativa. Encolar no és enviar correu |
| Manifest PAY i `Uc116ReleaseManifestGuard` | Guard **8**, preservació per blob | Dependències noves incloses; les entrades de main no s’eliminen. No s’ha generat ni pujat una release |

La columna històrica `CONFIRMATION_SHA256` del rebut WEB conserva el nom d’esquema; en V2 conté el digest de la revisió administrativa, **no un consentiment simulat**. El payload versionat distingeix els dos significats. No cal DDL per aplicar aquesta correcció. No es converteixen silenciosament journals antics WAITING/READY ni matrícules antigues IDPAG=0: qualsevol cas existent incompatible continua bloquejat per reconciliació abans d’activar el circuit.

Els justificants es recuperen de `original/web/PaginaDescomptes.php:268–271`: acreditacions de família nombrosa/monoparental, discapacitat del 33 % o més i violència de gènere; carnet/resolució/etc. Revisió manual i tarifes de BD, sense fixar un percentatge nou en aquest canvi. `original/` i `codi-drive/` no s’han modificat.

## Execució nativa i preservació

[Logs, ordres i metadades](../../05-proves-i-evidencies/UC-020b/2026-10-26-owner-rule-correction/README.md). PHP **8.4.27**, contenidor sense xarxa i `SIF_ENV=test`; Node **24.19.0**. Dobles només de BD/autoritats; la fàbrica usa les classes de servei reals. Lifecycle escriu/elimina únicament fitxers sintètics temporals, mai justificants d’entorn.

- Suite documental: **44/44 runners PASS**, inclosos els FakePDO; fàbrica **86**, alta WEB **105**, payload **30**, nova policy AP **22**.
- Integració nativa: **16/16 PASS**, preview **66**, saldo compost UC130 **67** i conservació **4000**.
- UC116: **12/12 runners PASS**, **355** comprovacions; no se sumen execucions repetides.
- Node: **27/27 PASS**, inclosa UI comercial **38** i resolució documental **22**. Els contractes de font s’identifiquen com a estàtics.
- Lint: **65/65 PHP PASS**. Diff sense errors d’espais.
- Tres regressions de la regla nova fallen sobre la baseline exacta `278fe7b...`: IDPAG positiu, denegació sense reacceptació i termini obligatori/final de mes. Els errors d’adaptació de fixtures dels assajos inicials es distingeixen dels defectes/regles anteriors.

De la llista protegida de 49 paths, **40 continuen idèntics a main**. Els altres **nou** són serveis UC116 modificats expressament per -03, enumerats a [preservation.json](../../05-proves-i-evidencies/UC-020b/2026-10-26-owner-rule-correction/preservation.json), amb les proves corresponents. UC107 i les promocions UC020c/d ACUM=0/1 continuen preservats. No es repeteix l’afirmació anterior de 49/49 bytes idèntics, que ja no descriuria aquest canvi.

## Pendent real per tancar el conjunt

**No queda pendent decidir els punts aclarits per la responsable:** reacceptació, titular que concedeix permisos, IDPAG a l’alta, llista nova de justificants o final de mes. «Notificació» es refereix a comunicar el resultat de la validació, no a demanar una altra acceptació. Aquest canvi no introdueix fiscalitat nova; una incidència que ja tingui factura/cobrament continua requerint el seu circuit de reconciliació.

Hi ha treball tècnic que no es pot anomenar «només validació d’entorn»:

1. La composició de producció continua exigint un provider privat concret amb sis callbacks. La plantilla versionada encara denega totes les accions; els callbacks de test no la substitueixen. Cal completar aquesta implementació amb les fonts canòniques i verificar la barrera de tots els canals. No és una decisió de negoci que la responsable hagi de tornar a aprovar.
2. L’outbox UC020b està connectat a l’aplicació, però `process-discount-evidence-notices.php` només selecciona `UC116_REVIEW_COMPLETED_ALUMNE`; no consumeix encara `COURSE_PRICE_UPDATED_ALUMNE`. Falta aquesta connexió tècnica amb revalidació de destinatari/traça i el servei de correu existent. Encolar no acredita notificació lliurada.
3. Cal determinar si existeixen dades de les versions antigues IDPAG=0/WAITING i preparar-ne la reconciliació concreta si n’hi ha. No es pressuposa que s’hagin desplegat ni s’executa una conversió massiva.

**Validacions d’entorn separades, no executades:** seqüència IDPAG/dues connexions, MySQL 8/InnoDB/triggers/grants/CAS i COMMIT reals; concurrència i matriu física de canals; HTTP/HMAC/nonce/CSRF/TLS i navegador; SMTP sink, Redsys sandbox i recorregut PAY/SIF/fraccions/factura/PDF/QR/AEAT; permisos del storage i supressió/restauració reals. No s’han executat DDL, flags operatives, merge a main, FTP ni desplegament.

**Estat:** regla DOCUMENTADA i correccions IMPLEMENTADES/PROVADES EN DESENVOLUPAMENT al SHA indicat. Conjunt de les UC **encara no tancat** pels pendents tècnics i d’entorn enumerats; PR draft revisable, sense afirmar que ja només falti desplegar.
