# UC-090 · Preu aprovat, prova privada i circuit de concessió de Secretaria

**27/10/2026 · PR #1295 DRAFT / NO-GO operatiu.** Aquest lot amplia [dossier 18](18-font-preu-original-f1-2026-10-27.md) i la decisió de client `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01` sense alterar factures, cobrar o executar diners.

## Nou codi del SIF

**1. Font de preu posterior aprovat.** `LateDiscountPostpaymentApprovedPriceReader` exigeix una fila prèviament aprovada de `uc090_postpayment_approved_price`, específica del `REQUEST_ID`. Compara matrícula, CHARGE, tipologia, norma/ref/versió aprovades, l'hash del preu original F1, import original i reducció/descompte explícit en cèntims; comprova que `before - reduction = after`, actor, data UTC, moneda EUR i fingerprint immutable. **No** pren un preu del navegador ni del catàleg WEB mutable. Casos amb descomptes anteriors, factures compartides, F2 i rectificacions no es calculen amb aquesta via.

**2. Verificador documental privat.** `LateDiscountPostpaymentReviewedProofReader` exigeix una fila `uc090_postpayment_reviewed_proof` aprovada, del mateix request, norma, preu i revisor, amb tres comprovacions explícites d'elegibilitat, retroactivitat i beneficiari. Només després de validar els camps i el fingerprint comprova la **mida, hash i MIME dels bytes reals** usant el verificador de custòdia, sense tornar documentació privada per HTTP. `LateDiscountPostpaymentApprovalSourceFactory::withApprovedPriceAndPrivateReview()` connecta el servei `DiscountEvidencePrivateStorage::verifyPrivate()` ja existent; no hi ha una segona custòdia.

**3. Reintents de concessió.** `LateDiscountPostpaymentVerifiedDecisionReader` ja no genera una data d'aprovació nova a cada reconsulta quan el source és un preu revisat; conserva el temps UTC més recent de les comprovacions privades de preu i document. Això evita canviar el hash de la mateixa concessió després d'un ACK perdut.

**4. Endpoint real de concessió.** `sif/public/api/late-discount/approve.php` és intern, HMAC obligatori, POST, amb `SIF_ENV=development` i `SIF_UC090_APPROVAL_DEV_ENABLED=1` (OFF per defecte), rols aprovats explícits i grants revocables per expedient. L'entrada conté només `action`, `intake_request_id`, `approval_id` i `approval_request_id`: no preu, rol, causa, document, IBAN o persona fiscal. La matrícula i el CHARGE s'obtenen del SIF, es bloquegen i es revaliden dins una transacció.

- `action=preview`: revalida norma, font de preu, prova i permisos, retorna només la reducció comercial i la regla, fa ROLLBACK de la transacció de lectura i **no registra una concessió**.
- `action=approve`: amb la mateixa revalidació, utilitza `LateDiscountPostpaymentApprovalJournal::recordFromIntakeWithCoverage()` per registrar concessió, cobertura N:M i vincle d'intake **atòmicament**. Resultat `COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW`; ni factura fiscal modificada ni ordre de diners.

**5. Intranet de Secretaria.** Pàgina `uc090-aprovar-descompte.php`, AJAX separat, client HMAC fixat a PAY-DEV, `UC090SecretaryApprovalAccess` amb sessió, rols i CSRF independents de l'intake i JavaScript de dues fases. Mostra import original, nou import i norma **procedents del SIF**; exigeix confirmació explícita. El JavaScript rebutja que una previsualització asíncrona d'un expedient anterior autoritzi uns identificadors editats. Reintents amb UUID de negoci estables.

## Preflight DEV abans d'habilitar cap acció

El codi nou queda OFF per defecte en tots dos canals. Per poder fer proves funcionals en el futur, comprovar selectivament les migracions UC090 en ordre, especialment `000090`/concessió, `000091`/cobertura, `000093`/intake, `000094`/enllaç, `000095`/normes i grants, `000096`/preu i `000097`/revisió. Comprovar FKs, InnoDB/utf8mb4, permisos de DB per taula i connexions amb `sif_dev`; no executar DDL des del navegador.

A **Intranet DEV**: `SIF_ENV=development`, `SIF_UC090_APPROVAL_DEV_ENABLED=1`, `SIF_UC090_APPROVAL_SECRETARY_ROLES` configurat expressament, sessió real i token CSRF. A **PAY-DEV**: `SIF_ENV=development`, `SIF_UC090_APPROVAL_DEV_ENABLED=1`, `SIF_UC090_APPROVAL_ROLES` autoritzat, HMAC intern existent i custòdia privada de `sif/config/discount-evidence.php` ben aïllada de `public/`. En cap cas deixar valors actius per defecte a PRE/PROD.

**Dependència funcional prèvia a l'endpoint:** files aprovades per una font autoritzada en les taules de quote i evidència (no emplenar-les arbitràriament des del navegador), i grant revocable `UC090_APPROVE_POSTPAY` per l'actor. Si falta algun element, `preview` i `approve` han de fallar tancats. Cal provar l'ACK perdut i el reintent amb els mateixos identificadors, i no confondre l'absència d'una resposta HTTP amb denegació o èxit.

## SQL: preparat, no aplicat

- `sif/database/migrations/2026_10_27_000096_uc090_approved_price.sql`: font per expedient de preu explícit aprovat en cèntims, FK al request i a la norma versionada, amb restriccions de suma exacta, moneda i estat.
- `sif/database/migrations/2026_10_27_000097_uc090_private_review.sql`: revisió documental per expedient, referència privada, digest/MIME/mida, revisor i lligam amb el preu i la norma; cap document ni nom original en una taula fiscal.

No s'han inventat quanties, percentatges, regles ni seeds. Les taules han de ser propietat de fonts amb permisos de DB estrictes.

## Proves i SHA

[Evidència del lot](../../05-proves-i-evidencies/UC-090/2026-10-27-aprovacio-comercial-endpoint-local.md): **26 PASS del preu + 18 PASS del justificant privat + 12 PASS del client HMAC**, tots executats sobre fitxers exactament coincidents amb els seus blobs GitHub. **8 PASS addicionals de replay temporal** en variants preparatòries locals (no classificar-los com a regressió byte-idèntica de tota la branca). 13 lints PHP locals PASS i node --check PASS. Proves amb PDO simulat, sense MySQL8/FPM/hosting.

## Mancances de desenvolupament i NO-GO

**Aquest nou endpoint no funciona com a procés de revisió complet fins que s'implementi la creació autoritzada de les files de preu aprovat i revisió de justificants.** Amb les taules buides o sense prova física, l'aprovació falla tancada. No s'ha activat ni intentat cap concessió a DEV; no insinuar que Secretaria ja pot aprovar automàticament qualsevol cas. El cas simple F1 i sense descompte previ és l'únic recorregut de preu nou tractat.

Segueixen pendents les fonts/guards per **CURS/PACK/GRUP amb múltiples factures/beneficiaris**, conciliació liquidable per pagador i fraccions (**P0-C**), classificació i correcció fiscal propietària UC074/005 (**P0-D**), consentiment real del pagador, executor UC028/029/105, notificació/outbox i recuperació global (**P0-E**), així com la propagació dels guards d'enllaços PAY/WEB (**P0-B**). 

`main` també ha avançat respecte d'aquesta PR. No fusionar l'arbre antic sobre els nous checkouts de UC020b/130/088 sense reconciliació selectiva. **Cap merge, FTP, DDL aplicada, flag activat, AEAT, SMTP, Redsys, devolució ni crèdit.**
