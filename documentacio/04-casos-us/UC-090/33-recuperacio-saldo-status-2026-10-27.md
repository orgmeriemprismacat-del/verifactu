# UC-090 — recuperació de saldo amb el REQUEST_ID original

**27/10/2026 · PR #1295.** Base revisada: `ffb944408c6bcc11e7f62259be9b2ee6b925c40b`. Codi publicat en branca; sense merge, desplegament, migracions, activació ni operacions econòmiques.

## Error reproduït i correcció

La política SIF `LateDiscountCreditSettlementHttpPolicy` admet `preview`, `confirm` i `status`, i l'endpoint/servei de saldo ja tenen un camí de consulta sense emissió. Però `intranet/ajax/uc090-liquidacio-saldo.php` i `SifInternalLateDiscountCreditClient::prepare()` només acceptaven `preview` i `confirm`: el botó de recuperació mai arribava al SIF. La prova nativa amb els blobs originals ha reproduït `UC090_CREDIT_TRANSPORT_COMMAND_INVALID` i el rebuig de la consulta AJAX.

Els dos punts d'entrada admeten ara `status`, preservant sessió, rol, CSRF, forma exacta del payload i UUID original. La consulta no requereix una nova previsualització ni es converteix en `confirm`. Un resultat terminal només es mostra si correspon al mateix expedient, a CREDIT_BALANCE, amb import positiu i una llista d'un únic UUIDv4 de saldo.

La pantalla anterior generava un UUID nou quan es premia consultar amb el camp buit. Ara només una nova previsualització pot generar-lo: `status` exigeix el REQUEST_ID original i no crida al servidor quan falta o és invàlid. També deixa disponibles els controls si manca `crypto.randomUUID()` o aquest falla. No canvia l'elecció del client ni crea un saldo a partir d'una consulta.

## Evidència local reproduïda

- PHP **8.4.24**: `php -d error_reporting=E_ALL intranet/tests/Uc090CreditRecoveryContractTest.php` → **37 PASS / 0 FAIL**. Executa el client HMAC real per verificar cos/signatura; executa el PHP AJAX i el control de permisos/CSRF de saldo sense canviar-ne els bytes en un directori temporal. La sessió upstream i el transport cap a SIF són dobles de prova. Verifica recuperació terminal/pendent, UUID estable, errors de transport, rebuig de camps monetaris, identitats incorrectes, CSRF, rols i confirmació sense previsualització.
- Node **22.16.0**: `node intranet/tests/uc090-credit-recovery-ui.test.js` → **33 PASS / 0 FAIL**. Executa el JavaScript real amb DOM i fetch simulats: no genera un nou UUID en recuperar, conserva el de negoci davant un timeout, no repeteix peticions ni confirma automàticament i rebutja respostes d'un expedient canviat.
- **70 comprovacions / 0 errors** en aquest lot. Sintaxi dels tres PHP font/test i dels dos JavaScript correcta. Les tres regressions sobre versions originals (client HMAC, AJAX i UI) fallen pel motiu esperat; els candidats corregits passen.

| Fitxer provat | Blob Git del candidat |
|---|---|
| `intranet/SifInternalLateDiscountCreditClient.php` | `00aea73314310535cd5350a21e7a172a67582cd7` |
| `intranet/ajax/uc090-liquidacio-saldo.php` | `b4e13ff8adec94d1ef9f55484d9e562d2e9881e5` |
| `intranet/js/uc090-liquidacio-saldo.js` | `43786848a87a2d882974b57d3d7486254981f9f2` |
| `intranet/tests/Uc090CreditRecoveryContractTest.php` | `e4cebf5361483ba4f162c437d532991539cd95f1` |
| `intranet/tests/uc090-credit-recovery-ui.test.js` | `27cbe03a4dbd9b25254f104c5c85bc44ff52bc83` |

Dependència de test intacta: `UC090SecretaryCreditAccess.php`, blob `c361d88be966b6418c0538323bdf888c01dbbb41`. No incloure dades reals, secrets ni fixtures de sessió en el desplegament.

## Abast i estat

És una correcció del contracte existent de recuperació idempotent, no una decisió de negoci nova. Conserva `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01` i el backend canònic de saldo. No s'han executat MySQL, HTTP interhost, servidor bancari ni E2E al hosting. Les proves d'entorn continuen separades.

El canvi tanca aquest bloqueig de recuperació, **no declara DESENVOLUPAMENT COMPLET de tota la UC-090** ni resol els recorreguts N:M o la reconciliació de la branca amb main. La resta del repositori es conserva sobre l'arbre base; la publicació es fa en un únic commit amb actualització de referència condicionada al SHA de partida.
