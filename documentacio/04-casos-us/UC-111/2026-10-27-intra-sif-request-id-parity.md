# UC-111 · Mateix requestId a INTRA, memo de sessió i journal SIF

**Data:** 27/10/2026 (Europe/Madrid). **Branca propietària:** PR #1109.
**Decisió aplicable:** DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03 i decisions de persona/preu/IVA ja acordades. No s'afegeix cap regla comercial.

## Defecte de contracte entre canals

El backend SIF valida el `request_id` del journal amb `NoviceSecretaryDecisionJournalPolicy::canonicalRequestId` (només cadena, controls rebutjats abans de retallar espais, patró ASCII i màxim de 120 bytes). En canvi, la ruta preparatòria d'Intranet `sendMsgValidatProfessorNovell.php` llegia `trim((string)($_POST['requestId'] ?? ''))` i només després aplicava una regex. Una petició `true`, un array o un text amb LF exterior podia convertir-se en `"1"`, `"Array"` o una clau existent. La memòria local `NoviceValidationRequestMemo` tampoc rebutjava claus textuals no canòniques quan se la cridava directament.

**Risc:** correlació desigual del requestId entre la sessió d'Intranet i el journal signat de SIF, amb respostes/replays incorrectament atribuïts. El 503 HTTP actual impedeix executar aquest camí de producció, però cal corregir-lo **abans** del futur cutover.

## Canvi executable

- `NoviceValidationRequestMemo::canonicalRequestId(mixed)`: validació a la frontera INTRA equivalent a la política SIF, amb error 422 i sense conversió de tipus. Només el punt d'entrada HTTP pot aplicar el trimming admès; `fingerprint()` exigeix que la clau de memo ja sigui exactament canònica abans de consultar o escriure l'estat de sessió.
- El handler rep el valor original `$_POST['requestId']` i invoca la validació **abans** de `cachedResponse()`, eliminant el `trim((string)` i la segona regex local.
- El test antic de memo substitueix la referència obsoleta a `$sifDecision['decision']` per la comprovació real de `NoviceSecretaryCutoverGuard::requireCompleted`, comprovant també que el requestId es normalitza abans de consultar la memo. L'assert antic podia donar positiu perquè `strpos` retornava `false`.
- Nou `intranet/tests/uc111-intra-request-id-pure.php` contrasta **ambdues implementacions reals** (INTRA i SIF) per als mateixos valors acceptats/rebutjats; valida que `cachedResponse` i `rememberSuccess` no treballen amb claus incorrectes. Comprova estàticament el handler en checkout complet i conserva explícitament la quarantena 503.
- Inclòs als runners `sif/tests/run-uc111-consolidated-offline.sh` i `sif/tests/run-uc111-secretary-safe-pure.sh`; no se n'ha duplicat cap servei.

## Proves i hashes exactes

Local PHP **8.4.24**, amb codi obtingut del repositori i comparat amb hashes de blob Git:
- `intranet/NoviceValidationRequestMemo.php`: `fdbda00fea68f620f947740b21f87b910970217f`.
- `intranet/tests/uc111-intra-request-id-pure.php`: `35ca48d703e53b74056ac62649cf39568e52c1f7`.
- `sif/src/Service/NoviceSecretaryDecisionJournalPolicy.php`: `0fa5897bb66b0595e30da0eb142ed738db7a57bc`.
- `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php`: `e9c140e67eaa89f13a5b2ab095d6e39d4d05bcc2` (font verificada remotament, **no muntada** al checkout parcial de les proves).
- Test estructural antic actualitzat: `9e39b64c5641f5fb070dc75bac27e7c0aa4ef57d`.

Execució local: **86 PASS / 0 FAIL** per paritat de les dues polítiques i les memo amb **1 comprovació estàtica del handler SKIP** per checkout parcial. **9 PASS / 0 FAIL** en el runner unitari anterior exacte sobre la memo nova. Lints PHP dels dos fitxers nous/actualitzats: PASS. [Evidència i ordres](../../05-proves-i-evidencies/UC-111/2026-10-27-intra-sif-request-id-offline.txt).

**Límit:** no s'ha executat el runner consolidat sobre HEAD complet ni MySQL, HTTP, HMAC real o SMTP. La comprovació estructural del handler és **obligatòria en el checkout complet**, sense variable `UC111_PARTIAL_OFFLINE_FIXTURE`. El flag només documenta una prova local incompleta; no autoritza un cutover.

## Estat

`DOCUMENTAT` i `IMPLEMENTAT A #1109`; `PROVAT OFFLINE ACOTAT`; `VERIFICAT ENTORN` NO; `DESPLEGAT` NO. Secretaria HTTP continua amb el 503 incondicional; no es permet activar flags, executar DDL, enviar correus, cobrar, concedir saldos o generar documents fiscals amb aquesta correcció. No merge a main.
