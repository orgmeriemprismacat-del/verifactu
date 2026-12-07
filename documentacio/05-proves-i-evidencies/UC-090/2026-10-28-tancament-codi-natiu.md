# UC090 — Evidència de tancament de codi, 28/10/2026

**Cap de codi verificat:** `10f9807c5f8ee43752831107ae8d67367eb4ba61`; PR #1295. **PHP 8.4.24 CLI**, `error_reporting=E_ALL`; fitxers de la candidata muntats a `/mnt/data/uc090_test`. Els tests que depenen de BD usen PDO simulat; la signatura Ed25519 usa Sodium real. Les 9 proves es van executar en una mateixa seqüència local, totes finalitzades sense errors.

| Test PHP (`sif/tests/Unit/`) | PASS | Blob SHA |
|---|---:|---|
| `LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php` | 13 | `9ffa396707f7a754eb9a92c1c5177c1be23aa278` |
| `LateDiscountFamilyPayerLotReservationFakePdoTest.php` | 13 | `0b15272f4b775fe16a81068b55f493a88759b98b` |
| `LateDiscountFamilyPayerSlicePolicyPureTest.php` | 26 | `4e3e20721ff3b2b206091d2808ffee56aacdd29b` |
| `LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php` | 20 | `16afe0a4652fdd6eeb9c2eb8043b902506944cb3` |
| `LateDiscountFamilyExternalRefundAttestationPureTest.php` | 21 | `be1357e895379a17087c4cc5372cd7ef812e01cf` |
| `LateDiscountFamilyExternalRefundLockedCaseFakePdoTest.php` | 9 | `1fe05b5919b77547606faa7b5bb9db2e5ec5e7bd` |
| `LateDiscountFamilyRefundImporterFakePdoTest.php` | 18 | `0b48d567ad915ef011e45dfa6023080fd13d93fe` |
| `LateDiscountFamilyPayerCapturedReplayPureTest.php` | 20 | `0b7d50a1d2f508d9334dbefa36ee625f04b37f6c` |
| `LateDiscountFamilyExactFundExitWriterFakePdoTest.php` | 28 | `1cbe178d1acba33c09991dd8aed8705521f874bc` |
| **Total** | **168 PASS / 0 FAIL** | **9/9 fitxers coincidents amb GitHub** |

**Reproduir:** `php -d error_reporting=32767 sif/tests/Unit/<NomDelTest>.php`. Fonts i test nous de la moneda/replay es van contrastar amb `git hash-object` abans/després de la publicació; `php -l` sense errors a aquests quatre fitxers. Els serveis bancaris i d'origen també tenen els SHA indicats als dossiers 36–40.

**Defectes corregits i demostrats:** (1) captura ja congelada es recupera després de la primera liquidació sense reviure el saldo; el nou runner denega alteració de moviment, import o pla i accepta només la mateixa elecció. (2) anteriorment el certificat del ledger podia continuar verificant malgrat un segon consumidor de l'origen reservat; prova de writer reproduí el defecte (27 afirmacions superades però faltava rebutjar la 28a), i després de la correcció exigeix un sol `CONSUMES` amb `UUID_MOVEMENT`, import i ordre exactes; **28/28 PASS**.

**Cobertura:** dues F1 i dos `UUID_MOVEMENT` amb tercer lot d'un pagador aliè; UC029 `CREDIT_CREATE`, UC028 `REFUND_EXIT`, replay idempotent, alteració de devolució, fons confirmats, reversions, duplicats, absència de nous diners si es tracta de custòdia externa. 12/12 verificacions estàtiques sobre rutes HMAC, classe d'orquestració, propietat de consentiment, writer, outbox, worker, migracions; només acrediten presència/connexió de codi, no que el transport hagi estat exercit.

**No acreditat:** prova completa d'orquestració HTTP amb MySQL8, concurrència física, CAPTURA→UC074/005→UC029/028 en hosting, provider SMTP, Redsys, atestat bancari real i AEAT. **Totes aquestes verificacions d'entorn segueixen ajornades a #1403**, independentment de si el codi s'ha integrat a main. No declarar CI PASS: els 53 checks remots que consten `failure` no tenen logs útils (dos `steps=[]` i 404 BlobNotFound). **DESPLEGAT: NO**.
