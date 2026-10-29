# UC-090 · Evidència de preu aprovat, prova privada i canal d'aprovació (27/10/2026)

**Resultats observats:** PHP CLI 8.4.24, fake PDO i fitxer PNG sintètic per comprovar digest i MIME; sintaxi PHP i JS en un workspace local. El codi es publica a PR #1295 DRAFT, sense merge ni desplegament.

| Runner local | Observat | Limitació |
|---|---:|---|
| `LateDiscountPostpaymentApprovedPriceReaderFakePdoTest.php` | **26 PASS / 0 FAIL** | Fake PDO; no MySQL real |
| `LateDiscountPostpaymentReviewedProofReaderFakePdoTest.php` | **18 PASS / 0 FAIL** | Verificador local de bytes SHA/finfo, no configuració de custòdia real |
| `Uc090InternalApprovalClientPureTest.php` | **12 PASS / 0 FAIL** | Contracte de HMAC; no HTTP real |
| `LateDiscountPostpaymentReplayTimestampPureTest.php` | **8 PASS / 0 FAIL** | La prova versionada coincideix amb el blob GitHub, però les variants locals de CommercialDecisionPolicy/VerifiedDecisionReader utilitzades al runner no tenen els mateixos SHA que el HEAD; **no acreditar-la com a regressió exacta de tot el conjunt** |

**Comprovacions exactes dels 3 primers runners: 56 PASS / 0 FAIL.** Addicionalment 8 PASS locals del contracte de data congelada. **13/13 PHP lints** dels fitxers nous o modificats presents al workspace; `node --check intranet/js/uc090-aprovar-descompte.js` **PASS**. Els fitxers PHP dels endpoints s'han lintat, però no s'han invocat sota Apache/FPM.

Blobs GH dels fitxers finals. Els hashes dels nous lectors, proves, factory, endpoint, client, pantalla i script han estat contrastats amb el contingut del workspace:

| Fitxer | Git blob SHA |
|---|---|
| `sif/src/Service/LateDiscountPostpaymentApprovedPriceReader.php` | `c9d93747bebee4a792592939f092f0efc50d3215` |
| `sif/tests/Unit/LateDiscountPostpaymentApprovedPriceReaderFakePdoTest.php` | `b72d2bbbd8a92b1791619fd9c182f1c34a6f50b0` |
| `sif/src/Service/LateDiscountPostpaymentReviewedProofReader.php` | `1736966f6b97e5485391edebf7fb92781c6055e4` |
| `sif/tests/Unit/LateDiscountPostpaymentReviewedProofReaderFakePdoTest.php` | `dde7d24e058ebb93026c87847a2aedac813e5553` |
| `sif/src/Service/LateDiscountPostpaymentApprovalSourceFactory.php` | `e4981b2ea98a9af89ea5b93fb104782d0c5e1d6f` |
| `sif/src/Service/LateDiscountPostpaymentVerifiedDecisionReader.php` | `e274dd89959e7aef262323a470def5293aa24edb` |
| `sif/tests/Unit/LateDiscountPostpaymentReplayTimestampPureTest.php` | `1c8321568a7fe0317b0df94c29d0530bfd8f9e81` |
| `sif/public/api/late-discount/approve.php` | `85b92da83d0a9be0aa9d8df6f39dae8ebc7b57a7` |
| `sif/database/migrations/2026_10_27_000096_uc090_approved_price.sql` | `117eae85cec3869b2c27ffef11a47864e27a8c1c` |
| `sif/database/migrations/2026_10_27_000097_uc090_private_review.sql` | `762b264871783b593723d3d3522cbe8c1665be34` |
| `intranet/SifInternalLateDiscountApprovalClient.php` | `2f98f1d57312e19e4104eea48b99735726254863` |
| `intranet/UC090SecretaryApprovalAccess.php` | `38bddde84fc272beb7fb421e3ff080d2e43f5d48` |
| `intranet/ajax/uc090-aprovar-descompte.php` | `2151a01b7ca500ff295cdff96589a1380a29f58a` |
| `intranet/uc090-aprovar-descompte.php` | `978d5c0aabe01dc479c8b005a4382248c4cb38f9` |
| `intranet/js/uc090-aprovar-descompte.js` | `528ef6a3beb7f6b48590c86ecd427af390834796` |
| `intranet/tests/Uc090InternalApprovalClientPureTest.php` | `507b4943a7d01deb910fa19cab4e08924863f0c1` |

## Escenaris positius i rebutjos verificats

- F1 únic original de **100,00 EUR**, preu autoritzat de **80,00 EUR**, reducció exacta de **20,00 EUR**. El codi no el dedueix del catàleg actual ni d'un POST; només el llegeix d'una font SIF prèviament autoritzada, comprovant regla, petició, factura i import.
- Rebuig de preu pendent, duplicat, canviat de norma/actor/CHARGE/inscripció, hash fals, decimals inconsistents, factura compartida o ja rectificada.
- Custòdia de prova de mostra sota carpeta privada, amb digest i MIME del contingut. Rebuig de prova absent, document manipulat, revisió sense elegibilitat, import/fingerprint diferent, identificador o actor incorrecte.
- HMAC del client intern fixat a `/api/late-discount/approve.php`, prohibició de producció i normalització de rols.
- Idempotència de la data d'aprovació: el contracte nou conserva els instants aprovats de quote/prova, en lloc del temps de la reconsulta.

## Fora de l'evidència

Les taules `uc090_postpayment_approved_price` i `uc090_postpayment_reviewed_proof` **encara no tenen un productor d'alta autenticat**, amb aprovació comercial i revisió de la prova; SQL preparat però NO aplicat. El nou endpoint exigeix aquestes fonts i queda bloquejat si falten. No atribuir-li end-to-end aprovat.

**No executat:** MySQL8, DDL, FK reals, locks concurrents, sessions/CSRF/HMAC sobre hosting, HTTPS entre Intranet i PAY, validació de Secretaria en DEV, conciliació pagador/lots, UC074/005, compensacions, Redsys, AEAT, banc, SMTP o FTP.

**Sense moviments monetaris ni fiscals.** El retorn del SIF és concessió comercial enregistrada pendent de revisió fiscal, no dret de devolució.
