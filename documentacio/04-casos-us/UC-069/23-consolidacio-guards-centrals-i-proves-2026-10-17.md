# UC-069 · Reconciliació selectiva #1067 + #1073: emissor central, EXEMPT/E1 i preflight

## Tercer increment — cobertura de consentiment tipat en la regressió composta

El runner de SIF `run-uc069-v1-v2-declarations-no-db.php`, portat de #1067, s'ha ampliat en aquesta branca: **blob nou `75586630d70cbb252308be1785df0e775583e547`**, de **12 a 15 casos definits**. Les tres assertions addicionals comproven que:
1. una preview V2, encara que contingui dades fiscals, **no** genera `confirmed_fiscal_snapshot` en el context d'emissió;
2. una confirmació V2 amb booleà literal `true` **sí** el propaga fins al servei de domini, mantenint el fingerprint verificat;
3. una acceptació textual `'true'` falla amb 422 i no arriba al servei.

Això protegeix expressament la combinació de l'anti-downgrade de #1067 amb la propagació de context de #1073. No incrementa el recompte de PASS: execució real del runner compost **NO EXECUTADA** en un checkout complet.

---

## Segon increment — V1 fiscal signat només consultiu al receptor SIF

**Fita demostrada per diff entre candidates:** `#1067@396b391e39fa82984986ee615c519d1cbc9733b1` tenia una barrera V1 estricta al `InvoiceBeforePaymentHttpInputValidator::normalize`: V1 podia mostrar una preview de **província sola i observacions**, però cap dels quatre camps d'identitat nous `billing_country`, `billing_id_type`, `billing_id_country` o `billing_document`. En canvi, `#1073@e9503f1bd8682a1260df65f8f9222e205f72ab86` només rebutjava V1 si hi havia `billing_document`, deixant passar un país o tipus que un client vell podria no haver signat.

**Correcció implementada en aquesta branca** al blob `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php@28e70111580e65a87adb2505f770d0acae0a1320`: V1 rebutja **els quatre camps** abans de la preview; conserva la compatibilitat V1 de província i el contracte de confirmació V2. És una adaptació selectiva del guard de #1067, **no** un reemplaçament íntegre del blob, ja que el de #1073 conté una protecció més nova i important: propaga al context del command `confirmed_fiscal_snapshot === true` **després de validar el booleà literal** i sense incloure-lo al hash fiscal.

Importat exactament de #1067 el runner `sif/tests/run-uc069-v1-v2-declarations-no-db.php@e0a9c69a0c635286c81871ef4659e6a30cf3ffa8` (12 casos previstos: V1 consultiu sense país, província compatible, 4 identificadors rebutjats, V1 confirmació rebutjada, V2 FR+NIF ES i consentiment). Afegit com a guard a `run-uc069-offline.sh --quick`; **NO EXECUTAT en el checkout d'aquesta composició**. Un cas validat amb blob original de #1067 no s'ha de comptar com a PASS nou d'aquest HEAD.

**Tercera comprovació de les onze rutes divergents:** `intranet/SifInternalApiClient.php` de #1067 i #1073 difereix **només en el comentari** de rebuig d'Unicode no XML; les 1014 línies tenen instruccions idèntiques. No s'afegeix un tercer client. `InvoiceBeforePaymentCommandService.php` es conserva del target #1073, que és **més estricte** que #1067: exigeix el consentiment literal al comandament abans de recomposar la proposta i l'exclou explícitament del context del fingerprint. `before-payment.php` es conserva de #1073 per mantenir el 503 físic anterior a autoload; l'altra candidata no el tenia. S'han reconciliat semànticament els conflictes propis de runtime, i els blobs d'altres PR owners no s'han sobreescrit.

---

**Tall de treball:** 17/10/2026. **Base exacta:** `#1073@cc8606d2754e7f7327b98d3bfd38cdda26475ff5`; branca apilada `integration/uc069-unify-central-guards-20261017`. **Origen verificat dels fitxers importats:** `#1067@b1a2cfaf64632be1ce52d71a2a52e4ce83af9d70`, sense copiar les seves 82 rutes. **Cap merge a main, DDL, FTP, secrets, activació de flags ni desplegament.**

## Motiu: dues candidates útils amb invariants no equivalents

Comparació de trees contra `main@78d75288f9f33f99a17a2d6792fd1de8c62e2d31` (fotografia anterior, no substituir main més recent): #1067 té 82 paths, #1073 en té 63, 47 compartits, **11 compartits amb blobs diferents**, 35 exclusius de #1067 i 16 exclusius de #1073. No cal ni és segur fer un merge cec o substituir els 11 blobs en conflicte.

La candidata #1073 ja preserva 503 incondicional abans de bootstrap/autenticació/BD al receptor SIF UC004 i a les sis rutes INTRANET, validadors Unicode sense `mbstring`, guard HMAC V2 de #944/#1064, consentiment versionat i escriptura transaccional/replay. **No se'n reverteix cap fitxer.** Però #1073 no incorporava tres proteccions independents i necessàries de #1067:

1. **Classificació E1 explícita (DEC-EXEMPT/E1, PR #501):** `InvoiceBeforePaymentPayloadBuilder::applyUc004ExemptionToBlock` a #1073/main convertia silenciosament una causa absent/espais en `E1`. Ara només accepta una causa textual `E1` **ja classificada i aportada pel servidor**, tant a totals com a cada línia; una absència o tipus incorrecte és 422. L'assembler canònic de #871 ja proporciona explícitament `E1` a ambdós nivells en els cursos per als quals està determinat, per tant el recorregut legítim no depèn del fallback.
2. **Emissor central no eludible:** `InvoiceService::issueInvoice()` rebutja invocacions directes d'UC004 sense writer confirmat amb `InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer`, abans de cap accés fiscal. La compatibilitat sense dependència només és `TEST/testing + CLI` sintètic; HTTP TEST, DEV, PRE i PROD no la reben. La `InvoiceBeforePaymentService` externa ja tenia el guard, però altres clients PHP podien invocar directament el nucli. Els altres tipus de factura es mantenen al camí habitual.
3. **Prerequisits de persistència verificables:** nou `InvoiceBeforePaymentEvidenceSchemaPreflight` read-only comprova que `billing_profile_history` i `sif_audit_event` siguin les taules exactes, amb columnes requerides, índex únic de versió fiscal, motor InnoDB i `utf8mb4`. El CLI de diagnòstic UC004 es denega abans de connectar-se quan l'entorn és desconegut/PROD i incorpora aquest informe; **no** executa migracions ni escriu dades.

## Fitxers importats literalment de #1067

| Ruta | Blob font |
| --- | --- |
| `sif/src/Service/InvoiceService.php` | `9389756dd09c028d1046a335c4bd52384b9d4946` |
| `sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php` | `5d64e8c97ecc2e74309447557b436ad0ae4496a2` |
| `sif/src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php` | `26c051dc0e8676f304b2729f819cbe3313489050` |
| `sif/scripts/preflight-invoice-before-payment-from-legacy.php` | `86834c2a68f589b3c90bbadbfb1cd64f6116ebe3` |
| `sif/tests/run-uc069-central-entry-no-db.php` | `b424a749058cffd0614530f6f44a5227238dbe89` |
| `sif/tests/run-uc069-explicit-e1-no-db.php` | `48274f2c6abc642118076d6a37277b8b5a094a92` |
| `sif/tests/run-uc069-evidence-schema-preflight-no-db.php` | `ce1e796f9e2115b9fc66dc15b7677fd8d02a8869` |
| `intranet/tests/test-uc069-v2-input-no-db.php` | `108f4d0e68063d5e8e14c654b3c20be5535ed5b2` |
| `intranet/tests/test-uc069-signed-client-v1-no-db.php` | `4812f200ddce0662d74458d3d181a8a2c3f94f75` |
| `intranet/tests/test-uc069-signed-client-v2-no-db.php` | `6188ece5434db95853138e5707614c4b5049fb96` |
| `intranet/tests/test-uc069-session-principal-no-db.php` | `b461b7fd42ae6cd4f23a1ca3a102c4ed7ff9f214` |

**Mètode:** un únic Git tree basat en el commit de #1073 amb onze entrades `mode=100644,type=blob,sha=...`, després commit de pare únic i actualització de ref amb lease. No es reconstrueix ni es reescriu textualment el codi propietari. El `sif/scripts/run-uc069-offline.sh` ja versionat de #1073 s'amplia **additivament** amb lint de tres classes i el gate central/E1 en `--quick`, i amb quatre proves V1/V2 + prova del preflight de BD simulada en `--all`. Errors no es silencien: el runner presenta FAIL i retorna codi 1.

## Recorregut i recuperació

- INTRANET autenticació/rol/CSRF → sessió tipada → preview/consentiment V2 → signatura del client HMAC (vincle de #1064) → SIF HTTP gate 503 permanent mentre no s'autoritzin les proves de release.
- Un cop **només** s'habiliti per autorització explícita futura, SIF recomposa el snapshot de la BD llegat i exigeix fingerprint i `confirmed_fiscal_snapshot === true`; `InvoiceBeforePaymentCommandService` passa writer fiscal immutable a `InvoiceBeforePaymentService`, el nou guard de l'`InvoiceService` impedeix bypass directe, i el recorder/asserter vinculen `billing_profile_history` i `sif_audit_event` a la factura **en la mateixa transacció**. Sense writer, no s'emet factura.
- Resultats invalidadors: E1 absent/sintètic → 422, direct issue sense evidència → 403, schema absent/no transaccional → preflight NO-GO sense dades mutades, snapshot divergent/acceptació caducada → conflicte i reconciliació. Replays han de reutilitzar el registre original, no crear un segon càrrec.
- L'índex de decisions compartit de `main` ja està reconciliat per #1065: **no tornar-lo a sobreescriure**. DEC-UC069 confirmació visible i immutable; país fiscal ≠ tipus de document (UC087); multireceptor ≠ múltiples participants (UC088).

## Proves i estat real

**PASS d'altres fronts / SHAs originals:** #1067 documenta 20 casos `run-uc069-explicit-e1-no-db.php` i 17 de preflight amb PDO sintètic, així com tests de guard central i 78 comprovacions UC069 V1/V2/sessió. Aquests números **no són execució d'aquest tree compost** i no se sumen com un PASS nou. #1073 tenia preparada la suite `--quick` (10 comprovacions) i `--all` (27) sense resultats del checkout; en aquesta branca és ampliada, però **NO EXECUTADA ENCARA** en un checkout íntegre. És incorrecte inferir PASS de GitHub Actions amb jobs fallits i `steps=[]`.

**Per executar offline, sense BD real ni cridar serveis externs**, des d'un checkout d'aquesta candidata amb PHP 8.4, Node i PDO:
```sh
bash sif/scripts/run-uc069-offline.sh --quick
bash sif/scripts/run-uc069-offline.sh --all
```
Les proves de la suite completa, MySQL/InnoDB real, cron, concurrència, signatures HMAC/CSRF HTTP, PDF/QR/XML/AEAT/SMTP, Redsys, hosting i ERP **NO EXECUTADES**. Ni un PASS offline complet no autoritza desplegament.

## Pendent de reconciliació i d'implementació global

1. **Onze rutes amb blobs diferents** entre #1067/#1073 (client HMAC, HTTP SIF, command, validadors fiscals i proves): no substituir cegament; demanen revisió hunk-a-hunk, especialment conservar 503 SIF + guards d'identitat i versions UC004.
2. **Manifest PAY** ha d'incloure la nova classe `InvoiceBeforePaymentEvidenceSchemaPreflight.php` i les dependències runtime de #1073 quan es prepari un release; owner de manifest #976. Cap importació en competència aquí.
3. **#945** propietària de formularis CURS/GRUP/REGAL i dades mínimes; **#942/#1063/#928** classificació i PDF/AEAT internacional. IDOtro **OFF**, tipus 07, NIF censal i CP exterior **PENDENT VALIDACIÓ FISCAL**. No emetre fins a criteris aprovats.
4. **#856/#961/#962:** consentiment per inscripció i executor transaccional de **N factures / 1 CHARGE** encara absents/no qualificats. Guard monoreceptor fail-closed a main. No interpretar aquest front de confirmació UC004 com a implementació multireceptor.
5. **Release gate:** les set rutes HTTP continuen 503; no activar flags o canviar el gate en aquest treball.

**Estat:** proteccions centrals reconciliades **en branca apilada**, code candidate NO-GO, sense merge/desplegament. Aquesta addenda és una consolidació de codi real i traçabilitat, no una aprovació fiscal ni una certificació d'entorn.
