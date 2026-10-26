# UC-025a — Contracte tancat de les columnes exposables a INTRANET

**Data:** 22/10/2026. **Estat:** codi candidat dins la PR #916 DRAFT, sense integració ni desplegament.

## Evidència de partida i propietat
- `main` observat: `0f26c771c20e01863a66637d59e715ebeece1566`; #916 pare: `6dab4050fd067ae87025bae5786c78ebe9856f15`; #927 (UC-086) `1753c435c067dd1785e5679d4e4717f8e1a0bbf1`; #976 `867c5d09e0d1ef12c3e39253031fc77a03b7d461`, totes dues DRAFT.
- El `IdpagInspectionResponseGuard` de la #916 ja exigia nou fonts de lectura, `diagnostic_only`, coherència de cursor/IDPAG, i rebutjava `SNAPSHOT_JSON`, `LAST_ERROR`, `RESULT_JSON`, `RECEIPT_KEY` i altres camps coneguts.
- No obstant això, una resposta PAY amb `DNI`, `EMAIL`, `EXTRA_CONTEXT` o una col·lecció addicional no prevista podia continuar travessant el guard i ser serialitzada per l'adaptador AJAX. Això no és una nova permís funcional aprovat.

## Canvi C-025A-FIELD-ALLOWLIST
- Es fixa `SOURCE_COLUMNS` amb els camps exactes que selecciona `IdpagInspectionRepository::snapshot()` per a `enrollments`, `intents`, `jobs`, `payments`, `notifications`, `signed_evidence`, `relations`, `allocations` i `receipt_claims`.
- La cerca `candidates` accepta exclusivament `IDPAG` i `ENROLLMENT_COUNT`; un `snapshot` no admet fonts extra. Un camp no inclòs en el contracte provoca HTTP **502**, sense exposar-ne valor ni nom al navegador.
- Es manté la denegació explícita de camps coneguts, les nou col·leccions obligatòries, el cursor BIGINT segur per JavaScript, el gate de 200 files i les comprovacions de només diagnòstic.
- Qualsevol ampliació d'una font exigeix revisió de dades, permisos, prova i promoció coordinada dels dos costats; mai l'acceptació implícita de noves columnes.

## Proves
- `intranet/tests/uc025a-response-guard-no-db.php`: regressió de les 21 comprovacions prèvies més quatre respostes manipulades amb DNI de candidat, email d'inscripció, camp privat d'intent i font extra.
- Les proves sobre un checkout PHP complet, HTTP real/ACL/HMAC, MySQL, navegador, composició #927, manifest #976 i verificació d'entorn no s'han executat en aquest increment. No atribuir PASS fins a execució.
- `codi-drive/`, `original/`, endpoints i fitxers propietat d'altres fronts intactes. **SUPERADA PARCIALMENT** la validació basada exclusivament en un conjunt de camps prohibits documentada a UC-025/19; es conserva l'històric.

## Execució reproduïda sobre els blobs exactes · 22/10/2026

`php intranet/tests/uc025a-response-guard-no-db.php` **25 PASS / 0 FAIL** amb la classe `IdpagInspectionResponseGuard` completa (4 respostes vàlides i 21 rebutjades). `php -l` dels dos PHP: **PASS**. `git hash-object` local coincideix exactament amb GitHub: guard `19c497020252cb8f7cf5320ce221bb6a64ace032`, runner `fb97cc2157e3f629710dc9968e6ecc222de82c60`.

Test local en PHP CLI 8.4.24, sense BD, xarxa ni sessió empresarial. [Evidència JSON](../../05-proves-i-evidencies/UC-025/2026-10-22-guard-parser-regressions.json).
