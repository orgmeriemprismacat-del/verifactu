# UC-020b — Registre signat WEB→SIF només en estat pendent canònic

**Data:** 24/10/2026 · **PR propietària:** [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973), sense merge, DDL, FTP o flags · `main@175bb506144a2b13223f310a83e5a79e8eb4536f`.

## Defecte real de contracte

`UC020bWebStageClient::verifiedResponse()` admetia qualsevol `status` amb format `[A-Z_...]` que no estigués a una llista tancada d'estats de pagament. Una operació SIF ja **REJECTED, CANCELLED o FAILED**, amb `payment_enabled=false`, podia ser presentada al navegador com `SIF_OPERATION_STAGED`; això confonia un resultat de negoci no vàlid amb un staging confirmat. El `SensitiveDiscountPendingCommercialStager` també admetia un `pending_status` configurable arbitrari no present a la denegació, malgrat que l'únic estat de staging documentat i utilitzat pel runner era `PENDING_VALIDATION`.

La correcció aplica la política actual **fail-closed**: qualsevol altre estat ha de ser aprovat explícitament en el futur abans de ser admesa la seva semàntica; no es tradueix automàticament a staging vàlid.

## Codi modificat al propietari

- `web/inc/UC020bWebStageClient.php@9c95f40a8f40f0fd5f604091c539b1ba8611577d`: exigeix exactament `status === PENDING_VALIDATION` a més de UUIDv4, ID i receptor d'inscripció exactes, `idempotency_reused` booleà, `sif_case_created/payment_enabled/fiscal_authorized=false`.
- `sif/src/Service/SensitiveDiscountPendingCommercialStager.php@b4d658e0ed4d349d7aecfa2e685bc779d8cac878`: refusa qualsevol valor de `pending_status` diferent de `PENDING_VALIDATION` des del constructor, abans d'efectes o transaccions SIF. Aquesta limitació no aprova per si mateixa cap catàleg ni rol.
- `sif/public/api/discount-sensitive/stage-pending.php@9f880345c9b94e376fa54407e679874a23f74c06`: comprovació final per HTTP 200 exigeix també estat pendent canònic, `id_insc` igual al request, `subject_party_key='INSCRIPCIO:'+id`, replay booleà i les tres garanties de no cobrament/fiscalitat. Un resultat inconsistent falla tancat i no surt com a OK.

## Proves

- `web/tests/uc020b_web_stage_hmac_pure.php@6665700264029b9e856a6f8853572873da32a3d5`: negatius afegits per `REJECTED/CANCELLED/FAILED/PENDING_PAYMENT/PENDING_REVIEW`.
- `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php@cec144e0bc2df5417fb43469869d8e76908c8b12`: aquests mateixos estats no es poden seleccionar com a `pending_status` de l'operació comercial.
- `web/tests/uc020b_stage_status_parity.test.cjs@9771b65e4e6c167f8a983449830ad1c7e001cf4d`: contracte de paritat WEB/servei SIF/endpoint, **14/14 PASS V8** sobre sis blobs exactes de GitHub amb imports Node simulats.
- **PHP natiu parcial:** executable aïllat amb el mètode `verifiedResponse` transcrit del blob propietari, 13 casos sintètics (positiu, replay, estats no aprovats, flags), **13/13 PASS**, PHP CLI 8.4.24 i lint PASS. Aquest harness aïllat NO és l'execució completa de la classe de transport signat ni té hash Git certificat.

**NO EXECUTAT nativament després del canvi:** el runner PHP complet `uc020b_web_stage_hmac_pure.php`, el FakePDO complet, les transaccions MySQL, API HMAC, retries de xarxa, Redsys, factura o proves WEB→PAY→SIF. No presentar els 14 PASS estructurals com a E2E.

## Encara pendent

Catàleg documental TIPUS 5–8 i regles d'elegibilitat, permisos i retenció UC116, autoritat del consentiment privat, `payment_fence` real intercanal, integració final sense regressions i proves d'entorn — [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). Els flags de staging continuen OFF i aquesta PR segueix DRAFT. Cap merge, migració, FTP o desplegament.
