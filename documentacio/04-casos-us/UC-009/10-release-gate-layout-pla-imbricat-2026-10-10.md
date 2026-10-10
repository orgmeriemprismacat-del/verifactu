# UC-009 — Reconciliació del release gate amb PAY pla i imbricat (10/10/2026)

## Problema localitzat sobre main

La PR [#457](https://github.com/orgmeriemprismacat-del/verifactu/pull/457) ha introduït `PrivateRuntimePathPolicy` per admetre material AEAT a un directori protegit `private/` de la topologia **plana** de PAY (on `public/` és el DocumentRoot, i `private/`, `src/` i `config/` són germanes). També manté la topologia **imbricada**, on `private/` pertany al pare del directori `sif/`.

En canvi, el `AeatReleaseGate` preexistent calculava `release_gate_file_outside_sif = false` per a **qualsevol fitxer sota l'arrel SIF**, fins i tot `private/config/release.json` fora del DocumentRoot. Això entra en contradicció amb la nova política de certificat/evidències i deixa tancat el gate d'aprovació d'una ubicació privada legítima de PAY pla. No és un permís per obrir producció: és un bloqueig d'ubicació incorrecte.

## Correcció puntual (branca pròpia)

- `sif/src/Aeat/AeatReleaseGate.php`: delega la validació de la ubicació real del fitxer en `PrivateRuntimePathPolicy::allows()`, el mateix límit que utilitzen `ClientCertificate` i `EvidenceStore`.
- El paràmetre opcional `$runtimeRoot` al final del constructor permet emular els dos layouts en proves aïllades; `fromConfig()` i tots els quatre arguments existents es mantenen compatibles. En execució normal, s'utilitza el directori desplegat com fins ara.
- La clau diagnòstica `release_gate_file_outside_sif` es manté **per compatibilitat externa**, tot i que a partir d'aquesta correcció significa ubicació privada/protegida admissible, no literalment fora de tota l'arrel SIF. Cal considerar renombrar-la només amb versió del contracte de preflight.
- No es relaxen els controls de symlink, permisos `0600`, schema del JSON, aprovació, entorn productiu, endpoint ni coincidència de `RELEASE_ID`. També es denega qualsevol ubicació dins un checkout Git.
- No es modifica `original/`, `codi-drive/`, migracions, facturació, sessions, cues, ni cap endpoint HTTP.

## Evidència local PHP (còpies exactes)

PHP CLI **8.4.24**, sense MySQL, sense xarxa, sense certificat. Tres fitxers reconstruïts byte a byte i acreditats amb `git hash-object` idèntic al blob GitHub:

| Fitxer | Git blob |
| --- | --- |
| `sif/src/Aeat/AeatReleaseGate.php` | `9a8f416e502a9defe708315d2c53f2f5ce58057e` |
| `sif/src/Aeat/PrivateRuntimePathPolicy.php` | `f93835cd3cb1f410a5ad1197c7c3a0635c367a2f` |
| `sif/tests/run-uc009-release-gate-pure.php` | `5d17f9485924805b089d50436262f092458a0e68` |

Ordres de reproducció sobre la branca:

```bash
php -l sif/src/Aeat/AeatReleaseGate.php
php -l sif/src/Aeat/PrivateRuntimePathPolicy.php
php -l sif/tests/run-uc009-release-gate-pure.php
php sif/tests/run-uc009-release-gate-pure.php
```

**Resultat executat localment: 14/14 PASS, 0 errors** amb les dues classes productives exactes i una classe fictícia **només per a la constant canònica de l'endpoint** SOAP; no s'ha instanciat ni s'ha executat el transport SOAP. S'han comprovat: ubicacions privades pla/imbricat, denegació a `public/` i `src/`, `RELEASE_ID` incorrecte, endpoint fals, `fromConfig()` compatible, revocació, permisos públics, symlink, checkout Git, restauració del mode privat i JSON malformat.

## Dictamen i gates encara pendents

**IMPLEMENTAT A BRANCA / PHP PUR VERIFICAT / TESTS MYSQL I AEAT PENDENTS.** La correcció és independent de les PR #313 (ledger/worker), #316 (reconciliació), #324 (preflight API) i #381 (guard UC-005), però les ha de tenir en compte la regressió completa.

Abans de desplegament: provar permisos i ubicacions del fitxer de release **en host preproducció aïllat**, confirmar secrets privats no exposats via HTTP i `SIF_ENV/AEAT_MODE` correctes; executar la suite general de release gate i SIF; mantenir bloquejat PROD fins autorització fiscal, migracions MySQL i enviament controlat AEAT TEST.

**PROD NO-GO. No s'ha habilitat cap release, no s'ha generat cap fitxer d'aprovació real i no s'ha fet cap enviament AEAT.**
