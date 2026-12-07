# UC-051 — Tancament del codi de recepció Redsys i dependència de release

**Data:** 17/10/2026. **PR propietària del callback:** [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968). **PR propietària del manifest PAY:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). No s'efectua merge a main, migració, desplegament ni activació de flags.

## Baseline i decisions vigents

Abans d'aquesta continuació, `main@489c2bcff4a1dae1b95c369c171e817f199a1142` ja contenia el guard genèric de #1057 i els seus endpoints i tests. El receptor i el servei de quarantena són de #968. S'han consultat `AGENTS.md`, `registre-decisions.md`, el protocol i el contracte `DEC-REDSYS-2026-10-12-01` / `DEC-REDSYS-REVIEW-FIRST-2026-10-12-01`.

La regla aprovada es conserva: primera autorització tardana o primera autorització d'una intenció no `PENDING` → `REVIEW`, evidència durable, incidència idempotent i **cap job fiscal**, sense emetre ni retornar diners automàticament; replay signat canònic → mateixa evidència/incidència; autorització ja validada abans de caducar → mateix job, mai un segon.

## Correcció nova real del receptor (PR #968)

Hi havia una frontera no coberta pel guard de formulari: `Ds_MerchantParameters` és JSON decodificat **abans de verificar la MAC**, perquè s'extreu `Ds_Order` per derivar la clau. Les dades bancàries esperades són escalars. JSON que conté arrays/objectes a `Ds_Order`, `Ds_Amount`, `Ds_Response`, `Ds_TransactionType`, `Ds_MerchantCode`, `Ds_Currency` o `Ds_Terminal` pot ser enviat sense autenticació i, abans del canvi, `RedsysSignatureValidator::field()` llançava un avís PHP en fer un `(string)` sobre un array. Aquest avís podria contaminar el cos JSON de rebuig quan `display_errors` fos actiu.

**Implementat**, sense alterar les MAC AES/3DES ni les regles fiscals:

1. `sif/src/Service/RedsysSignatureValidator.php` (blob `d61a1cbcd7d5dd35697ed7859f6b73cacb60b889`): `field()` rebutja qualsevol valor que no sigui `null` o escalar amb `SifException::validation(...)` i codi 422, en lloc de forçar una conversió PHP. Els escalar string/int continuen acceptats. També rebutja `Ds_MerchantParameters` de més de **16.384 bytes** abans de base64/JSON/MAC, exactament el límit de la custòdia signada.
2. `sif/public/api/redsys/callback.php` (blob `9f9f95b3a0851f1847fb673dec18ba3057570de7`): rebutja formularis amb `Ds_MerchantParameters` de més de 16.384 bytes o `Ds_Signature` de més de 256, **abans de carregar config o obrir la BD**; conserva el control que rebutja valors POST de tipus array. Retorna JSON 422 controlat sense confiar l'evidència ni fer cap cobrament.
3. `sif/tests/run-uc051-signed-json-shapes-no-db.php` (blob `46ae9d1259afdd693c175572bbb0590e291096fd`): **13 regressions preparades** amb clau sintètica, MAC V1 calculada localment i un error handler que converteix avisos en errors; inclou arrays/objects pre- i post-MAC, V1 vàlida, nombre JSON vàlid i oversize. Cap secret real, xarxa, BD ni banc.
4. `sif/tests/run-uc051-callback-boundary-no-db.php` (blob `2779b24be0797d10e37356d5d49dd59124b2ae1d`): **dues regressions noves preparades** del formulari oversized amb `display_errors=1` i cap crida al servei/processador; la bateria existent passa de 18 a **20 casos a executar**.
5. `sif/tests/run-uc051-offline.php` (blob `1ab1174c47eea8a0f080af2052543564c3a3fcea`) passa de 8 a **9 subprocessos**. `.github/workflows/uc051-callback-offline.yml` (blob `251bf8bff52aaca4950eee570772877258d7f609`) vigila i fa lint també del validador.

**Proves:** aquestes 13 + 2 regressions afegides NO s'han executat en un checkout complet i no es marquen PASS. Les 95 assercions PASS del lot anterior són **evidència històrica**, amb altres blobs i cobertura simulada, no certificació del nou head. La nova verificació estàtica comprova el cablejat de runner/workflow i els blobs publicats. No hi ha `pdo_mysql` ni servidor MySQL disponibles localment; les suites reals romanen ajornades.

## Dependències de release — owner #976

El manifest PAY de `main` no contenia el servei nou `src/Service/RedsysSignedCallbackReviewService.php`. En lloc de crear una altra implementació, s'ha actualitzat **el mateix front propietari #976**:

- Commit [`b6a915a5`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b6a915a51ee41588fbaf5c9d93a1f242692a7628): declara **només** aquest PHP afegit; 904→905 fitxers SIF, preservació completa de l'inventari anterior.
- Commit [`a9016ff0`](https://github.com/orgmeriemprismacat-del/verifactu/commit/a9016ff0b36c77567936f16b18006b9ff04341a5): porta també quatre dependències SIF d'USOC i tres dependències WEB de la release ja integrades al main revisat, **sense eliminar cap ruta del manifest preexistent**. Tall del manifest owner: **909 SIF / 124 WEB / 653 WEB-runtime**, blob `f0b8b476ca640453ebb51fa764f85fff8e6018dd`; cap duplicat, cap secret i cap activació.

Aquests commits són **preparació de la composició del codi**: el servei de REVIEW és a #968 i els fitxers d'USOC/WEB provenen de main, **no** s'afirma que tots els fonts estiguin presents ja en la branca antiga #976 ni que el builder hagi passat. Cal compondre #968 i #976 amb el main actual abans de construir PAY; la manifestació sola no constitueix un release provat.

## Matriu final i operació posterior

| Àmbit | Estat de codi | Prova/activació |
| --- | --- | --- |
| Guard ruta genèrica, intents i test de font | **Integrat a main** via #1057 | Regressió offline antiga; PRE pendent |
| Callback, quarantena, deduplicació canònica | **Implementat en #968** | Proves offline anteriors; MySQL/HTTP pendent |
| Rebuig de JSON signat malformat/oversized sense avisos | **Implementat en #968** | 13 + 2 regressions noves **NO EXECUTADES** |
| Dependència nova manifest PAY | **Declarada a #976** | Composició amb #968 **NO EXECUTADA** |
| Consumidors/worker/factures/outbox | Ja disposen de front propi en main/altres PR | No es declaren tancats per aquesta UC |
| MySQL 8, dues sessions/ordres, Redsys, conciliació, SMTP/PDF/QR/AEAT, flags i hosting | Fora del codi receptor | **PENDENT de fase d'entorn**, no impedeix declarar el codi propi implementat |

**Conclusió de codi:** el receptor UC-051, el control de formularis i el registre de revisió tenen implementació pròpia en la candidata; la integració coherent amb el manifest està preparada als fronts propietaris, no aplicada a main. **NO-GO de release o PRE/PROD** fins al merge autoritzat, la composició i les proves operatives ajornades. Històrics i decisions aprovades conservats; `original/` i `codi-drive/` intactes.
