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
