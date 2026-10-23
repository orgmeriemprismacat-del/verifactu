# UC-002 — contracte tipificat d'ACK abans de projectar CHARGE al WEB

**Data:** 23/10/2026. **Propietari del cobrament ordinari:** #903; **candidata composta:** #1218. Base contrastada: `main@cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. Les dues PR són **OPEN/DRAFT**, sense GO ni merge. No s'introdueix una decisió fiscal nova; s'aplica el contracte idempotent, DEC-FRAC i el criteri que un ACK ambigu no acredita rollback.

## Defecte corregit

`Uc002WebPaymentProjectionRuntime::afterCommit` ja contrastava la identitat física `UUID_PAYMENT`, `UUID_FACTURA`, `IDEMPOTENCY_KEY`, moviment `CHARGE/CONFIRMED`, `INVOICE_PAYMENT` i import exacte abans d'obrir WEB. Però el filtratge inicial només consultava `ok` i l'UUID, no els veredictes opcionals tipificats de l'ACK. Un transport amb `command_confirmed=false`, `recovery_required=true`, `mutation_performed` contradictori, `_http_status=202` o `retry_payment=true` podia superar aquest filtre. A més, un resultat `ok=false` sobre un payload ordinari aplicable es tractava com `NOT_APPLICABLE`, en lloc de conservar un avís de conciliació.

## Increment de codi

1. `Uc002PostcommitAckGuard::assertCoherent()` és una comprovació **pura i sense cap SELECT, writer ni connexió**; exigeix `ok=true`, `uuid_payment` estructural, `idempotency_reused` booleà i valida els camps opcionals si el productor els retorna: `command_confirmed===true`, `recovery_required===false`, `mutation_performed===!idempotency_reused`, HTTP **200/201 com a enters** i `retry_payment===false`. Qualsevol contradicció llança conflicte i no autoritza mutació.
2. El runtime només retorna `NOT_APPLICABLE` quan la **font/payload** no corresponen a la projecció ordinària, no per un ACK fallit d'una ordre elegible. Si la flag de projecció és OFF, continua `PENDING`. Amb flag ON, comprova primer que no hi hagi transacció SIF oberta, aplica el guard tipificat, comprova el CHARGE durador a SIF, i **només després** considera la configuració i connexió de l'escriptor WEB.
3. Davant una contradicció, resultat `PENDING`, codi `WEB_PROJECTION_PENDING_OR_REVIEW`, `retry_payment=false`; cap segon `registerPayment`, emissió fiscal, modificació de `payment_allocation`, SMTP o alliberament de comanda. La CLI privada de recuperació continua governada pel ledger immutable.

**No confondre:** aquest control valida coherència del transport abans de consultar la font; no substitueix la verificació física posterior ni certifica un `COMMIT` per ell mateix. Els camps tipificats opcionals poden ser absents a l'API interna actual: s'exigeix compatibilitat amb el seu contracte quan hi són presents, no s'inventen valors.

## Font i proves

| Fitxer | Git blob |
|---|---|
| `sif/src/Service/Uc002PostcommitAckGuard.php` | `90c9973e1c353b91080778d3a44b1d5de864b1c0` |
| `sif/src/Service/Uc002WebPaymentProjectionRuntime.php` | `3cfa9f476d9cd6da30bb1422454045e59d429b36` |
| `sif/tests/run-uc002-postcommit-ack-guard-offline.php` | `ec238322bf35cecaa6b94318021b05efe3d041ba` |
| `sif/tests/run-uc002-web-projection-offline.php` | `10df1d7b05626c34bc8932128096823f0241ed79` |

**EXECUTAT** PHP CLI 8.4.24: dos `php -l` PASS i **20/20** casos del guard tipificat PASS amb fitxers byte-exactes (Git hash-object verificat contra GitHub). **11 escenaris addicionals** del runner existent de postcommit han estat escrits i rellegits; no s'han executat nativament sobre el checkout complet. **PASS estructural** d'ordre guard tipificat → SELECT autoritatiu → writerConfig. L'evidència és a `documentacio/05-proves-i-evidencies/UC-002/2026-10-23-postcommit-ack-guard-php84.log`.

## Límit de release i pendents

- `sif/config/pay-domain-deployment.json` de la candidata **no inclou encara** `Uc002WebPaymentProjectionRuntime.php` ni la nova dependència: la composició d'un paquet PAY complet s'ha de revalidar abans del cutover; no copiar fitxers aïllats al hosting.
- `efectuarPagament.php`, workspace, modal i notes mantenen les barreres `503`; els dos GET econòmics antics `410`. Flags OFF.
- **NO EXECUTAT:** test PHP de postcommit complet al HEAD nou, MySQL8/InnoDB/concurrència, petició HTTP real HMAC/ACL/CSRF, navegador, WEB DEV, PRE/PROD, AEAT, FTP o cobraments de veritat. **NO MERGE, NO GO.**
- Primera F1 UC-023, notificacions UC-058 i «Passar pagaments» no han estat modificats.
