# UC-090 · Evidència de regressions 28/10/2026

**PHP 8.4.24 CLI, error_reporting=E_ALL.** Execució local amb PDO simulat, no MySQL8/HTTP/CI. Els PHP source/test eren **blobs idèntics** al codi GitHub (comprovat amb git hash-object); `LateDiscountFamilyData` també és el blob exactament publicat. El test de reserves i slice executen amb una còpia mínima de `LateDiscountPayerContext::token` equivalent a la del repositori.

| Runner | Afirmacions |
|---|---:|
| LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php | 13 PASS |
| LateDiscountFamilyPayerLotReservationFakePdoTest.php | 13 PASS |
| LateDiscountFamilyPayerSlicePolicyPureTest.php | 26 PASS |
| **Total** | **52 PASS / 0 FAIL** |

Blobs:
- OriginalQuoteAuthority `1113080968694faa4f93c4103b2f9ea3879abc41`
- OriginalQuoteDisabledFence test `9ffa396707f7a754eb9a92c1c5177c1be23aa278`
- FamilyPayerLotReservationJournal `61ac68b4bec0996f8fca71c6669538d9f916a5c2`
- FamilyPayerLotReservation test `0b15272f4b775fe16a81068b55f493a88759b98b`
- FamilyPayerSlicePolicy `9f7152b4de2ec1ece51ec25dba1910bd70011ca5`
- FamilyPayerSlice test `4e3e20721ff3b2b206091d2808ffee56aacdd29b`
- FamilyData canonical `67a855a384b1d41385d48efa22a2d93b9f07b04e`

Els tests no certifiquen els consumers HTTP, SQL MySQL8, permisos de taules, execució UC028/029 ni egress extern. QA d'entorn separada a #1403, codi N:M pendent a #1308.
