# UC-023 · Receptor fiscal: vincle immutable entre preview, operació i ACK

**Data:** 24/10/2026. **Context:** integracions fiscals #1272/#1273 i composició UC-002/023/047/058 a `main`. Aquesta correcció no substitueix el productor ni l'emissor canònic.

## Defecte detectat
La previsualització fiscal validava matrícula i IDPAG i emmagatzemava el `fingerprint`, però el registre de sessió no conservava l'`UUID_OPERATION` del SIF; en la confirmació, el controlador d'Intranet comprovava el fingerprint i els booleans no monetaris, però retornava el nou UUID sense contrastar-lo amb el que el SIF havia previsualitzat. Una resposta d'una operació diferent podria activar una aparença d'ACK correcte en el navegador. Això no implica que SIF pogués emetre una factura sense les seves pròpies comprovacions, però la incoherència de l'ACK s'ha de rebutjar abans d'informar d'una aprovació confirmada.

## Correcció integrada
- El controlador `uc023FiscalApproval.php` exigeix que PREVIEW retorni `uuid_operation` UUID vàlid, `receipt_amount` coincident amb la quantitat exacta normalitzada a dos decimals, `inscription_id` i `idpag` originals, i el fingerprint tipificat.
- `Uc023FiscalApprovalSessionJournal::recordPreview` conserva en la sessió només el UUID de l'operació amb el fingerprint i el context autoritzat de l'actor; **no** guarda NIF ni domicili.
- `reserveConfirmation` rebutja entrades antigues sense UUID d'operació.
- `assertConfirmationAck` compara amb igualtat segura l'operació, el fingerprint i el `request_id` originals, tots de la mateixa identitat/actor, en estat `DISPATCH_UNCONFIRMED`.
- El control de l'ACK es fa **després de l'eventual COMMIT remot**: si hi ha contradicció, no s'afirma una aprovació completada; exigeix conciliació i no genera una altra comanda. Els `503` HTTP d'Intranet i PAY, els `410` de GET legacy i les flags OFF són intactes.

## Evidència i validació ajornada
S'actualitza el test pur `intranet/tests/uc023-fiscal-approval-session-pure.php` amb comprovació positiva i rebuig d'altre UUID, fingerprint i request_id. El contracte està **versionat**, però no s'ha executat PHP natiu, MySQL8, HTTP ni E2E en aquest tall; acceptació conjunta ajornada #1239.

Aquest canvi és de consistència i seguretat de l'ACK; el flux complet continua dependent d'acceptació conjunta d'UC-002/023/047/058 abans de retirar barreres o desplegar. Sense SQL/DDL executat, TPV real, SMTP, AEAT, FTP ni F1/CHARGE.
