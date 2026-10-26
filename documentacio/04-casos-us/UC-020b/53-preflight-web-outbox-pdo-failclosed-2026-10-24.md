# UC-020b · Tres fronteres de lectura segura: preflight, projecció WEB i outbox (24/10/2026)

**PR propietària:** [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973). **Baseline `main` reconsultat:** `0393b9b277791c08b3c16e25749151492b6e775a` (24/10/2026, posterior al tall `62755589`). Aquesta actualització **només existeix en branca** i no comporta un canvi de política documental, fiscal o de pagament.

## Defecte comú verificat en revisió del codi

Tres serveis de la cadena `WEB→SIF→Secretaria` verificaven `PDOStatement::execute()`, però encara convertien un `fetchAll()=false` en `[]`, confonent una lectura tècnicament fallida amb l'absència legítima d'un expedient, un rebut o una revisió. En un PDO que llença `PDOException` durant `fetch/fetchAll`, la causa no quedava normalitzada al contracte `SifException::unavailable`. La regla de recuperació és **fail-closed amb 503 i cap autorització comercial derivada**.

## Correccions selectives publicades en aquest front

| Frontera | Blob de codi a #973 | Correcció |
| --- | --- | --- |
| `SensitiveDiscountProjectionPreflight.php` | `92f0960e02a7d09e020ad692ff25b74b88073f19` | `one/rows` distingeixen no-row real de fallada PDO; `fetchAll` no-array o excepció dona indisponibilitat 503 |
| `SensitiveDiscountWebProjectionWriter.php` | `a10f9c0da7f5aecd5f686e2f3f7164651713a28a` | Preflight de metadades InnoDB i lectures WEB/SIF no poden interpretar error com llista buida abans del CAS de matrícula |
| `SensitiveDiscountNeutralNotificationOutboxService.php` | `2941144e3f1025075fc78839a5b0e4bdbda4c8e3` | Error de lectura de destinatari/estat/receipt no pot posar en cua una notificació com si la feina fos `DONE` |

No s'ha modificat la quantitat, tipus de descompte, permisos, índex fiscal, snapshot immutable, pagament, ni regles idempotents del worker. Es mantenen la lectura confirmada `REVIEW/DONE` + `PRICE_PROJECTION/DONE` i les barreres d'UC-116.

## Proves versions i execució d'aquest tall

S'han ampliat els runners PHP existents, per injecció de `PDOException` sintètica i comprovació 503 + absència d'efectes:

- `sif/tests/run-uc020b-projection-preflight-fakepdo.php@9ff1d71a06e40b68aa4a9fe0c5486878290912b7`: fallada `fetch` SIF i `fetchAll` WEB, sense escriure a cap BD.
- `sif/tests/run-uc020b-web-projection-writer-fakepdo.php@72785fc886b700afc0fddbf77b8381340c6e37b7`: fallada en el lector SIF i preflight d'engine WEB, sense executar CAS ni afegir rebut.
- `sif/tests/run-uc020b-neutral-notification-outbox-fakepdo.php@fa0ae70c64aa15005def10bbf4c85077d8f283cd`: fallada de lectura SIF/WEB, sense encolar missatge.
- `sif/tests/uc020b_remaining_pdo_fetch_failclosed_contract.test.cjs@29d1cafba6ec3a75b4babe9d3aee8ccd69511316`: **15/15 PASS** en V8 amb importacions `node:fs/path/assert` simulades i els set blobs exactes recuperats de GitHub de #973.

**NO EXECUTAT encara:** `php -l` dels HEAD de PHP nous, els tres FakePDO en PHP natiu, suites completes del checkout, MySQL amb motor/grants reals, HTTP/CSRF/HMAC, outbox SMTP, Redsys/checkout, PAY/SIF factura/PDF/QR/AEAT i DEV/PRE. Un PASS estructural de V8 **no és** un PASS PHP ni un certificat funcional.

## Recorregut i errors

1. Preflight consulta operació, `discount_validation`, treball REVIEW i oferta autoritativa; error de BD → 503, mai passar a `WAITING_RECONFIRMATION`.
2. Projecció posterior a consentiment `READY_FOR_WEB`: verificació de `inscripcions`, estat documental i InnoDB; error de lectura → 503, abans de mutar `TIPUS_DESC/VALID_DESC/A_PAGAR` o escriure rebut.
3. Si el WEB CAS acaba en COMMIT incert, requereix conciliació pel mateix `request_id`, no segon POST cec.
4. El finalitzador SIF segueix comprovant rebut WEB immutable i payment fence de tots els canals abans de `REVIEW/DONE` i `PRICE_PROJECTION/DONE`.
5. L'outbox neutre rellegeix estat i destinatari actual, requereix plantilla aprovada i només després encola de manera idempotent. Error de lectura → 503 sense enviament; la cua no emet SMTP en aquesta operació.

## Gates encara oberts

**Codi en branca, no integrat:** #963 (fallback/POST preview), #1156 (historial WEB), #1162 (AP i persistència SIF), #973 (circuit documental) i deltes selectius #1089/#1137, sense duplicar #1097 ja a main.

**Decisions i dependències no inventades:** per UC-020b, criteri verificable de justificants dels TIPUS 5–8, retenció, atorgants/rols/grants i proveïdor privat de confirmació/consentiment; política fiscal després de factura i verificació real de bloqueig de cobrament a tots els canals. Tot això manté els endpoints i flags en OFF fins a aprovació i validació separades.

Cap merge, FTP, migració/DDL, activació, dades reals ni desplegament.
