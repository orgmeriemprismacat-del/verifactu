# UC-069 / UC-087 · Identitat fiscal declarada per operador, presència Unicode i recuperació

**16/10/2026 · ESTAT PARCIAL / NO-GO.** Main llegit: `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`; PR propietària #944, en branca `audit/uc069-snapshot-fiscal-20261016`. Sense merge, FTP, migracions, dades reals, desplegaments ni flags.

## Què està implementat i què no està absent

La captura V2 de `intranet/js/alumnes-genera-factura-abans-pagar.js` ja presenta `billing_country`, `billing_id_type` i `billing_id_country`, amb ES per defecte, modificable, i document independent del domicili. `intranet/SifUc004IssueRequestValidator.php` i el client HMAC propietari #852 signen aquests valors; el validador SIF V2 els conserva i `InvoiceBeforePaymentLegacyPreparationService` els inclou a `billing`, `uc004_context`, fingerprint i preview. `InvoiceBeforePaymentRecipientInput::assertConfirmed` diferencia NIF i IDOtro, exigeix procedència i delega a la barrera #942 quan estigui present.

**El codi de captura ja existeix en les candidates.** No reimplementar-lo en una quarta branca ni copiar fonts fiscals de #942 a #944. Mentre falti integrar la dependència canònica, la via internacional falla tancada. Les entrades UC004 a `main` continuen amb HTTP 503 primerenc; no retirar-lo.

## Defecte format invisible reproduït i resolt a #944

`InvoiceBeforePaymentProvinceInput` exigia `/\\S/u`, que admet camps només U+200B/U+FEFF o un control bidi barrejat amb text. A més, si faltava mbstring comptava bytes i no caràcters, amb efectes incorrectes sobre noms legítims accentuats.

- `sif/src/Service/InvoiceBeforePaymentProvinceInput.php`: longitud de caràcters amb `preg_match_all('/./us')` en absència de mbstring; comprovació de contingut significatiu Unicode i rebuig de categoria `Cf` per impedir spoofing. Commit **7633101a45fc99788038c91e138763fd60a95e18**, blob **c06ea78ba3d9269ff4889b1d742cccbc1f3d0b39**.
- `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php`: les dades ja obligatòries (nom, NIF, adreça, ciutat; CP i província ES) han de contenir caràcters significatius abans de consentir i versionar el snapshot. Commit **2f87fe8a5d675464c96426880b17350000e05f45**, blob **688275023643acfe3f191aaae71b54af56bd22a3**.
- `sif/tests/run-uc069-province-no-db.php` i `sif/tests/run-uc069-confirmation-no-db.php`: ampliades fixtures U+200B/U+FEFF/U+2060/bidi, mantenint nombres d'escenaris agrupats i proves positives anteriors; commits **8dbca733db1dc06327fb3c03a4df625121f99e12** i **f13257c39ec17888c7283d2e5b4d9b6af7284063**.

## Evidència exacta i límits

- PHP CLI 8.4.24: el cos exacte de `InvoiceBeforePaymentProvinceInput::normalize` publicat a GitHub s'ha contrastat amb la còpia local (745 caràcters, FNV32 **6df00430**); en classe minimal i `SifException` simulada, **15/15 PASS**, PHP lint **PASS**. És **prova focal del mètode**, no execució del runner complet amb autoload.
- **NO EXECUTAT en aquest HEAD:** suites completes UC069 dels fitxers publicats, integració #942 + #944 + #852, HMAC/HTTP real, MySQL i evidència de consentiment transaccional, PDF/QR, AEAT/SMTP, navegador, hosting.
- **Revisió estàtica:** `InvoiceBeforePaymentLegacyPreparationService` conserva explícitament `id_type/id_country` des del context i el builder, sense modificacions d'import. `InvoiceBeforePaymentRecipientInput` exigeix font `OPERATOR_DECLARED` i no fa inferència de tipus documental per residència estrangera.
- **Errors/recuperació:** informació invàlida → 422 abans de la confirmació; dades diferents del fingerprint → 409 i cal nova previsualització. Si el guard UC087 falta, l'emissió internacional continua bloquejada. Cap reescriptura de factura ja emesa.

**SUPERADA PARCIALMENT** la manca de validació d'invisibles en la província i en la confirmació, en codi de #944. **Continuen pendents** integració amb #942/#945/#852/#871, fiscalitat substancial d'IDOtro 02..06/07 i NIF, multireceptor #856, proves d'entorn i autorització de merge/activació. La política fiscal no es dedueix d'aquestes comprovacions de forma.
