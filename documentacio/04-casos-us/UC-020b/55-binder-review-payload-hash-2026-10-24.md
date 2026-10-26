# UC-020b — l'import aprovat exigeix la REVIEW UC-116 íntegra

**Tall de desenvolupament:** 24/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`, **PR propietària:** [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973). **Main revisat:** `175bb506144a2b13223f310a83e5a79e8eb4536f`. Aquest codi és **en branca, no fusionat**.

## Defecte reparat

El contracte anterior de `SensitiveDiscountApprovedAmountBinder::bind` només exigia una REVIEW amb `STATUS=PENDING_PROJECTION|DONE` i comprovava alguns camps de `PAYLOAD_JSON`. **No carregava ni validava `discount_evidence_work.PAYLOAD_HASH`** abans de fixar `RESULT_DISCOUNT_AMOUNT`. Això permetia prendre com a base una revisió amb contingut canviat després de ser registrada, i no comparava el seu `actor` amb el `VALIDATED_BY` real del cas. El journal i el finalitzador sí tenien aquesta comprovació: era una divergència de contracte en la fase anterior de vinculació econòmica.

## Implementació en #973

- `sif/src/Service/SensitiveDiscountApprovedAmountBinder.php@f26dc9dc7b066999f98e451d2305088365201638`: sota lock llegeix també `PAYLOAD_HASH`; verifica `actor=VALIDATED_BY`, `content_hash` SHA-256 hex, relació exacta de `validation/operation/subject/decision`, i el SHA-256 de la serialització canònica dels sis camps de REVIEW en el mateix ordre que `SensitiveDiscountProjectionJournal::assertReview()` i `SensitiveDiscountProjectionFinalizer`. Una discrepància és conflicte **409**, abans de consultar el preu autoritatiu o d'escriure `RESULT_DISCOUNT_AMOUNT`. La validació de PHP PDO silent/excepcions publicada anteriorment segueix intacta.
- `sif/tests/run-uc020b-approved-amount-fakepdo.php@5fdabf3cb8f898bd779e5515169297664d2e5289`: les dades sintètiques de REVIEW ara es generen amb els sis camps i `PAYLOAD_HASH` com a la font d'autoritat. Casos negatius nous: hash manipulat, hash no canònic, revisor aliè, `content_hash` substituït o malformat, i incongruència entre un reviewer nou i `VALIDATED_BY`.
- `sif/tests/uc020b_approved_amount_review_integrity_contract.test.cjs@9c41e1549656d77ce6d99143dd0eaf8a7300d8ec`: assercions del contracte de codi i regressió.

## Evidència executada i límits

**PASS 17/17 estàtic en V8**, amb imports Node simulats i els quatre blobs exactes obtinguts de GitHub (#973): binder, FakePDO, journal i test. Confirma que els guards i les regressions estan versionats, **no** que el codi PHP complet s'hagi executat.

**NO EXECUTAT** després del canvi: `php -l` i `php sif/tests/run-uc020b-approved-amount-fakepdo.php` sobre aquest HEAD, MySQL/PDO real, proves de versions/replay, sessions HTTP/HMAC, WEB/SIF i conciliació fiscal. Els 16/16 V8 de l'enduriment PDO anterior no substitueixen les noves proves PHP.

La nova prova **no valida que un document personal sigui autèntic**: aquesta decisió pertany a UC-116 i als permisos/grants per cas. Només impedeix vincular diners a una REVIEW que no coincideixi amb el contingut durable aprovat. **No** habilita cobrament, nova factura, dret fiscal ni notificació.

**Pendents:** conciliació selectiva amb main i altres PR, regles documentals 5–8, política de retenció/consentiment i payment fence real (issue [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304)). No s'ha fet merge, FTP, DDL, migració, activació de flags ni desplegament.
