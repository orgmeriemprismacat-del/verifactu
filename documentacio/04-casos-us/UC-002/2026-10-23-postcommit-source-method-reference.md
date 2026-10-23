# UC-002 · Correlació estricta de la font del CHARGE en el postcommit (23/10/2026)

**Abast:** cobrament ordinari MANUAL / TRANSFERENCIA sobre factura SIF F1/A existent (UC-002). Front propietari #903; candidata consolidada #1218. `main` comprovat: `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. No és una decisió fiscal nova; desenvolupa el criteri d'identitat i idempotència preexistent de DEC-FRAC i del circuit de registre de pagaments.

## Defecte del recorregut

`register.php` valida la referència externa i, per a transferències, el banc; `PaymentRepository::createPayment()` en persisteix `METODE`, `REFERENCIA_BANCARIA` i `BANK_NAME` al mateix `payment_transaction` que el `CHARGE`. La verificació postcommit UC-002 comprovava UUID_PAYMENT, clau idempotent, import, factura i tipus d'assignació, però **no contrastava el mètode ni la referència externa del rebut físic**. Un ACK de transport no pot substituir aquesta identitat de pagament.

## Implementació publicada

- Nou servei pur `Uc002PostcommitReceiptSourceGuard`: comprova `movement_type=CHARGE`, `method=MANUAL|TRANSFERENCIA`, referència externa no buida i banc obligatori a TRANSFERENCIA. El límit de longitud i Unicode continua en `PaymentPayloadValidator`; no s'introdueixen restriccions artificials sobre bytes.
- El runtime `Uc002WebPaymentProjectionRuntime`, abans del `SELECT` de correlació i **abans de qualsevol escriptor WEB**, revalida l'origen esperat. Amplia la consulta SIF del CHARGE confirmat amb `pt.METODE`, `pt.REFERENCIA_BANCARIA`, `pt.BANK_NAME`; després compara de manera exacta el registre durador amb els camps originals del payload. Un rebut aliè, mètode canviat, referència absent/diferent o banc incoherent dóna conflicte dins la captura postcommit.
- El resultat és `PENDING/WEB_PROJECTION_PENDING_OR_REVIEW` i `retry_payment=false`, no un nou `CHARGE`, ni un `PROJECTED` fals. La comprovació anterior del tipus `INVOICE_PAYMENT`, UUID_FACTURA i imports exactes es manté.
- El *release inventory checker* UC-002 requereix **16 rutes** incloent aquest guard, sense modificar el manifest PAY compartit, els flags ni el desplegament. El runtime actual continua sense composició completa al manifest compartit, cosa que és un impediment de release, no una autorització de copiar fitxers aïllats.

## Evidències i SHA

| Fitxer | Blob GitHub verificat |
|---|---|
| `sif/src/Service/Uc002PostcommitReceiptSourceGuard.php` | `db0ef7ec3fa5ed20a08115ad2986a6434127606d` |
| `sif/tests/run-uc002-postcommit-receipt-source-offline.php` | `397a26673f811c2f4638fd7215c1d2d627a696ac` |
| `sif/src/Service/Uc002WebPaymentProjectionRuntime.php` | `a0ccb476e141bf03f0cb005ae0144a6870a88388` |
| `sif/tests/run-uc002-web-projection-offline.php` | `acb720c1c416f5ddc90c4599d997656df08eb399` |
| `sif/tests/run-uc002-release-contract-no-db.php` | `a848186d7c52d469c8482bdd4eb45ad5b14d0271` |

**Execució real (entorn PHP CLI 8.4.24 aïllat):** `php -l` dels dos fitxers nous PASS, runner pur **24/24 PASS**. `git hash-object` dels fitxers utilitzats coincideix exactament amb els blobs GitHub de classe i prova. La dependència `SifException` de l'aïllament és una implementació mínima que conserva el codi de conflicte 409, no el runtime íntegre. El test complet de projector s'ha ampliat en 10 escenaris negatius (mètode, referència, banc d'origen i persistits); **proves escrites, NO executades nativament en aquest tall**. Comprovació estructural de connexió/desconnexió, camps SELECT i paritat amb #1218 realitzada.

## Estat separat i bloquejos

**CODI IMPLEMENTAT EN BRANCA #903 I #1218; GO NO.** L'acceptació de la UC-002 encara requereix checkout PHP complet, MySQL8/InnoDB real i dues sessions, HTTP autenticat/CSRF/HMAC, errors de COMMIT, postcommit WEB, navegador i paquet PAY complet. Rutes UC-002 de cobrament/lectura **503**, GET mutadors legacy **410**, flags OFF. No DDL, FTP, SMTP, merge ni cobrament real. La primera F1 UC-023 i «Passar pagaments» no es modifiquen en aquest increment.
