# UC-020b · L'import aprovat exigeix REVIEW íntegra i document original vigent

**Data:** 24/10/2026. **Repo:** `orgmeriemprismacat-del/verifactu` · **propietari #973**, branca `audit/uc020b-sensitive-invoice-projection-20261016`. **Main consultat:** `175bb506144a2b13223f310a83e5a79e8eb4536f`. Cap d'aquests canvis d'UC-020b ha estat fusionat o desplegat.

## Dos defectes corregits en una mateixa barrera de negoci

1. La vinculació d'`approved RESULT_DISCOUNT_AMOUNT` confiava en una fila de REVIEW sense comprovar `PAYLOAD_HASH` ni `actor=VALIDATED_BY`. [Dossier 55](55-binder-review-payload-hash-2026-10-24.md).
2. Encara que la REVIEW durable i el seu hash fossin vàlids, **no es comprovava que la fila del justificant UC116 continués `STORAGE_STATUS=READY`, `ACCESS_CLASSIFICATION=RESTRICTED`, no eliminada i amb el mateix `CONTENT_HASH`**. Una prova revisada però posteriorment esborrada/substituïda no ha de produir import de descompte vinculant.

## Implementació exacta (dins la PR propietària #973)

`sif/src/Service/SensitiveDiscountApprovedAmountBinder.php@6add66d77061cd4509bae2c301c86c7b7fd74348`:

- Reconsulta sota la transacció SIF el registre REVIEW amb `UUID_VALIDATION`, `UUID_EVIDENCE`, `STATUS`, `PAYLOAD_JSON` i `PAYLOAD_HASH`; rebutja identitats incompletes.
- Verifica els sis camps canònics de REVIEW, actor i `hash_equals` SHA-256, d'acord amb `SensitiveDiscountProjectionJournal`.
- Bloqueja després la fila `discount_evidence` per `UUID_EVIDENCE ... FOR UPDATE`, respectant l'ordre OPERATION → CASE → REVIEW → EVIDENCE. Exigeix estat READY, classificació RESTRICTED, `DELETED_AT` nul/buit, identificador consistent i hash del contingut igual al de la REVIEW.
- Només **després** d'aquestes comprovacions executa l'autorització per cas i el validador de preu autoritatiu que permet el CAS sobre `discount_validation.RESULT_DISCOUNT_AMOUNT`. Un error de lectura PDO és 503; una prova inexistent/canviada és 409. Cap autorització fiscal, factura o pagament implícit.

Regressió `sif/tests/run-uc020b-approved-amount-fakepdo.php@85b34003e379ff09ec6ce77c4cb9957390bbad17`: afegeix el document sintètic i la seva relació amb REVIEW; casos nous per hash canviat, justificants FAILED, PUBLIC, eliminats, UUID de prova aliè, UUID d'expedient incoherent, i SELECT de prova amb `execute=false`. Els tests anteriors d'errors PDO i REVIEW tamper continuen versionats.

`sif/tests/uc020b_approved_amount_evidence_integrity_contract.test.cjs@fd33ae0f4f51e0cbd6d7c4971ca2d0d2a3500554` verifica 20 invariants de contracte i de l'existència de regressions.

## Evidència i estat

**20/20 PASS** del contracte estructural en V8 amb imports Node simulats sobre blobs exactes de GitHub. L'anterior contracte de SHA REVIEW obtenia 17/17 PASS sobre el seu SHA de referència; la nova versió del binder inclou a més l'evidència original i substitueix aquell baseline parcial.

**NO EXECUTAT:** `php -l` ni el FakePDO PHP actualitzat després de la modificació, MySQL real amb locks/concurrència de dues connexions, integració UC-116, credencials/retençió privades, HTTP/HMAC, Redsys/WEB/PAY/SIF i fiscal. No declarar PASS funcional o GO a partir de les proves estàtiques.

**Recuperació:** davant d'una REVIEW o evidència no reconciliable no fixar l'import; Secretaria ha d'inspeccionar el cas/revisió i, si cal, tramitar la resolució autoritzada corresponent. No recrear documentacions privades, reassignar automàticament un descompte ni habilitar enllaços de pagament.

**Pendents de tancament global:** [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304) per a decisions 5–8, rols/grants, custòdia i retenció, consentiment, payment fence intercanal i verificacions d'entorn; #963/#1156/#1162 per la integració selectiva d'AP. Cap merge, DDL, FTP, migració, activació de flags ni desplegament.
