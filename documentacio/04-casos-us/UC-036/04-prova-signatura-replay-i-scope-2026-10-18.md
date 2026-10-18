> **SUPERADA PER la consolidació del manifest en #923 el 18/10/2026**: la manca de `src/Service/DocumentDownloadId.php` a la allowlist **ja no és un defecte del codi de la branca #923**. Commit `01d52399212a9d56b83f3d996964b490d5c7efcf`; manifest blob `03f541eb363713aba9e9f49191e1a2a9f2150d96` (856 → 857 entrades, **només 1 alta**); parser existent `cf176e66eaf32766dbe02c658b9734b73e9cdc2e`. La comprovació estàtica de les dues rutes exigides pel runner és **PASS**; [evidència JSON](../../05-proves-i-evidencies/UC-036/2026-10-18-pay-manifest-document-id.json). **Aquest SUPERADA PER és només de branca**: falta integrar l'entrada contra el manifest més recent de main/#967/#976, executar el build real/CI, i verificar hosting. No s'ha fet merge ni desplegament; els avisos històrics inferiors es mantenen com a fotografia anterior.

# UC-036 · Regressió integrada sense BD del límit HMAC → ID → FULL (18/10/2026)

## Propòsit i abast

Nou runner de la **PR propietària #923**, afegit sense modificar els serveis compartits d'altres UC. Prova el contracte conjunt de les classes **reals** `InternalApiAuthenticator`, `InternalApiRequestRepository`, `DocumentDownloadId`, `InternalInvoiceScopeResolver` i `ResolvedDocumentAuthorizationPolicy`. L'única simulació executable és un `PDO`/statement que registra peticions i llença una `PDOException(23000)` per UUID duplicat; **no valida un índex únic MySQL físic**. El signer de la petició és un generador local que replica el contracte canònic HMAC de `SifInternalDocumentClient`; **no executa la classe HTTP INTRANET real**.

El runner reprodueix l'ordre de l'endpoint SIF: autenticar cos signat, descodificar JSON, validar document_id, resoldre rols i aplicar policy al document. Això **no és executar `download.php` ni una descàrrega HTTP real**, perquè no passa per ConnectionFactory/config, SQL de factura, custòdia ni auditoria de bytes.

## Fonts exactes i no duplicació

Baseline de la lectura: `main@59e0ef56ade92a3cc46469a287441e8de6736ce9` i PR #923 HEAD **abans d'afegir el test** `b86a4495b91cbc5aa999b03d7bef4a613b808acd`.

| Dependència | Git blob SHA verificat |
|---|---|
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Service/InternalApiAuthenticator.php` | `23b43d847d8781e746d6571bc7c6f7dc31424ada` |
| `sif/src/Repository/InternalApiRequestRepository.php` | `c83cc6d7706b01150a90e37593b4e04096ac102e` |
| `sif/src/Service/InternalInvoiceScopeResolver.php` | `9b684ed9da47c893265ac65fc1ebaf107f480f27` |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | `6a98804ccda22444475253631369e042809510ea` |
| `sif/src/Contract/DocumentAuthorizationPolicyInterface.php` | `0078207355e5c70f2a0c8a4f76830e59721c670a` |
| `sif/src/Service/DocumentDownloadId.php` (#923) | `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` |
| `sif/tests/run-uc036-signed-download-boundary-no-db.php` (#923) | `364ae33e5f715e2cc385aa005e07c26326ea9ff8` |

Els fonts ja existents **no han estat editats**. El runner és nou, i el workflow UC036 s'ha ampliat additivament; no s'ha tocat ni `original/` ni `codi-drive/`.

## Execució nativa real

```sh
php -l sif/tests/run-uc036-signed-download-boundary-no-db.php
php sif/tests/run-uc036-signed-download-boundary-no-db.php
```

Resultat local: **23 PASS / 0 FAIL, exit 0; lint PASS**, PHP 8.4.24 Linux. SHA del runner local coincideix amb el Git blob acabat de publicar.

Comprovat: signatura vàlida; lectura enter i cadena límit; rol FULL i denegació MINIMAL; intent d'elevar scope enviant `invoice_scope` al JSON signat; rol desconegut (403); deu IDs JSON invàlids després d'autenticar (422); HMAC vinculat al cos/mètode/path (401); clau errònia (401); timestamp expirat (401); mateix request UUID (409 simulat per índex únic); comptador exacte de claims.

**No confondre** aquest resultat amb prova contra la BD real o el navegador. Els tests pures d'ID de la PR (27/27) són complementaris. El workflow especialitzat conté ara ambdues regressions, lint i el guard del manifest PAY, però la CI GitHub sobre el nou HEAD **no està acreditada**. El guard del manifest PAY **continuarà FALLANT** legítimament mentre els propietaris #967/#976 no incorporin la classe al paquet.

## Pendents separats

- **Codi/paquet:** integrar #923 amb el manifest PAY coordinat (#967/#976) i #928/#921/#876/#939, sense substituir canvis aliens.
- **Prova d'integració:** HMAC real INTRA→SIF, antireplay amb clau SQL, perms FULL/MINIMAL amb factures reals sintètiques, auditoria de `DENIED/FAILED/ALLOWED`, lectura amb hash i bytes, navegador/proxy, docs al hosting.
- **Entorn:** DEV/PRE, cron worker, paths privats, PDFs reals i QR òptic final, SMTP i AEAT separats. Crash #696 expressament ajornat.
- **Restriccions:** cap merge, desplegament, FTP, SQL operatiu, secrets ni flags.

## Separació del resultat de CI i relectura de main (18/10)

El workflow UC036 s'ha separat **additivament en dos jobs independents**: `uc036-php-boundary` (lint, 27 + 23 proves pures) i `uc036-pay-package` (manifest de runtime). YAML estructuralment validada localment; Git blob **`ad5c292bbd82e17d5713e5d6d3953cdf0fe071da`**, verificat després de publicar. Això evita interpretar un bloqueig conegut de paquet com un resultat negatiu del parser; el job PAY és deliberadament **FAIL fins incloure la classe**. GitHub Actions pot continuar sense executar passos; no declarar PASS remot.

Main avançat durant aquesta represa a `b1b9acfac895a47557c546e4523c90d322a1cde6`. El manifest segueix al blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`, sense `DocumentDownloadId.php`. El productor `InvoiceService.php` sí ha passat del blob `9389756dd09c028d1046a335c4bd52384b9d4946` a `a00aad30f5e1f9768c989f8b39d1e9677742a80d`; la crida `withPdfJob` en el fragment d'emissió comprovat continua en el mateix lloc, però això no equival a una revalidació exhaustiva de les noves línies UC-006/F-03. No s'ha traslladat codi d'aquesta UC a la #923.
