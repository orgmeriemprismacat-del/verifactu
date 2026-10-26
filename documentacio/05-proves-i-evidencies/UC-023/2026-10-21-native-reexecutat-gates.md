# UC-023 — Reexecució PHP nativa dels guards purs (21/10/2026)

**Perímetre:** només les polítiques pures que protegeixen el diagnòstic read-only de la PR #1145. S'ha usat PHP CLI **8.4.24** en un muntatge local selectiu sense accés a GitHub per git, ni a MySQL, ni a secrets. **No** hi ha execució fiscal ni comprovació de banc.

## Prova A — Destí de MySQL / DSN i esquema postconnexió

Els dos fitxers reconstituïts localment tenen **els mateixos bytes que els blobs versionats**, verificats amb `git hash-object` abans de l'execució:

- `sif/src/Service/Uc023EvidenceDatabaseTargetGate.php` — `068bec4643cf570d6310b5d44cf9835c4b9f064e`.
- `sif/tests/run-uc023-evidence-target-gate-pure.php` — `8b96c2cbd4f945e8145c54997fc1a0f9ba32d48b`.

```text
php -l sif/src/Service/Uc023EvidenceDatabaseTargetGate.php      PASS
php -l sif/tests/run-uc023-evidence-target-gate-pure.php        PASS
php -d error_reporting=-1 sif/tests/run-uc023-evidence-target-gate-pure.php
UC023 database target gate: 37 PASS, 0 FAIL (exit 0)
```

La suite versionada prova 32 combinacions de `SIF_ENV`/DSN i cinc respostes `PDO` simulades exclusivament per `SELECT DATABASE()`. No s'ha instanciat PDO MySQL real. Les proves són les **37 del runner complet exactament versionat**, no un recompte d'un harness recreat.

## Prova B — Identitat d'una correlació terminal

Classe exacta del repositori materialitzada selectivament:

- `sif/src/Service/Uc023TerminalCorrelationPolicy.php` — `e206520f2fbb161bb00a64eac239c87a1b7faf45`, verificat amb `git hash-object`.

```text
php -l sif/src/Service/Uc023TerminalCorrelationPolicy.php       PASS
php -l tests/policy_native_smoke.php                             PASS
php -d error_reporting=-1 tests/policy_native_smoke.php
Policy native smoke: 20 PASS / 0 FAIL (exit 0)
```

Aquí el harness de 20 casos és **temporal**, però invoca la classe exacta publicada. Cobreix correlació única, UUID, text Unicode, límit de 120 bytes, més d'una correlació, majúscules diferents, absència, null, tipus invàlid, espais i caràcters de control. Aquesta reexecució **no** inclou les quatre comprovacions estàtiques de codi font del runner oficial de 24 casos. No s'ha donat per executat aquell runner complet.

## Límits i estat

- **PASS real nou:** 37 tests del runner versionat del destí MySQL i 20 tests de política pura exacta; cap error ni avís PHP.
- **NO EXECUTAT:** CLI `verify-manual-installment-evidence.php` complet, SQL real `SELECT DATABASE()`, MySQL 8 amb dues connexions, els altres runners d'inspector i auditoria en aquest muntatge, HMAC/HTTP, banc, F1 + CHARGE, PDF/QR/AEAT, SMTP, DEV/PRE/PROD i CI GitHub acreditada.
- Els PASS de dates anteriors es preserven com a evidència històrica al seu SHA; no s'extrapolen automàticament al HEAD actual ni es tracten com un E2E.
- Cap merge, DDL, migració, FTP, flags, secrets ni dades de producció. **UC-023 global PARCIAL/NO-GO** per les dependències dels fronts #929/#903 i de l'emissor fiscal.
