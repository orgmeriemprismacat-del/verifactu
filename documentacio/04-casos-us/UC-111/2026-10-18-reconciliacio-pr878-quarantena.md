# UC-111 / PR #878 — Reconciliació selectiva del 18/10/2026

## Fonts i SHA

- Repositori: orgmeriemprismacat-del/verifactu.
- Base canònica: main `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` (tree `12d4ac73647e21b230ab4ae82378598b09144f55`).
- PR #878 antic HEAD `7988c02f3adf5465aebc54a06b8defa8abfecb2c`, preservat íntegrament a `archive/uc111-pr878-before-reconcile-7988c02-20261018`. **No restaurem el seu arbre global ni fem merge/rebase amb main.**
- Consultats AGENTS.md, protocol i registre de decisions, DEC-USOC-JASOM-SALDOS-2026-10-15-01 (integrada i acordada), dossier UC-111, main, #878, #915, #965, #1044, #1109 i #1018.
- Regla de negoci inalterada: revisió Secretaria separada de grant; saldo promocional nominatiu després del JASOM completament cobrat/conciliat; sense convertir saldo promocional en caixa ni crear escriptura fiscal legacy.

## Retall i procedència sense doble implementació

| Ruta antiga #878 | Decisió |
| --- | --- |
| `web/ajax/enviarImatgeSocRecentTitulat.php` (blob `baf60d3c3fcad7acd56d04e8b60a8a0d0203668d`) | **INCORPORAR**: 503 JSON abans d'includes, pujada i SMTP, cap flag d'activació. Main tenia el blob insegur `5719ff2b7d198f2a19ba8634141ebd9f2d1df476`, també a codi-drive. Original `7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1` immutable. |
| `web/tests/uc111-private-evidence-boundary-test.php` (blob `d8692d43869f8c3f91fb9bd02353753e386b6d3c`) | **INCORPORAR**: GET, POST, PUT, DELETE i HEAD, comprovació no includes/escriptures/notificacions. |
| `intranet/LegacyNoviceDecisionWriter.php` (blob `4d545b38b5059abc92149b08139acb8036d2d98b`) | **JA COBERT PER #915**, mateix blob i mateixa prova runtime `bbac3cd4fc8f6a0efe520fdd8b1d3b365e2ef55a`. No duplicar en #878. |
| `sif/public/api/novice-promotion/manage.php` | **SUBSTITUÏT per contracte més recent a #915**, amb journal/flags/HMAC. El blob antic `bd66bcee2a21f7e07f3a6c3780f9cef409cf48aa` eliminaria el journal que ja hi ha a main (main blob `f85e1af0f1bdc3fde6dade34d12753d67eaeaae6`). No copiar. L'ID estricte és present al controlador #915. |
| `sif/tests/run-uc111-manage-input-pure.php` (blob `cdb2e2727c84a1042efbf68c5be833e8d2058290`) | **JA COBERT PER #915**, mateix blob. |
| `intranet/tests/uc111-legacy-decision-writer-structural-test.php` | **PENDENT d'alinear amb #915**: el test main comprova el literal antic `in_array($current, [0, 1, 2], true)`, però el writer segur accepta també cadenes 0/1/2. La versió antiga #878 `776dcd6314a4abff4f9bb4b4c33a46e078ad22db` cobreix el contracte correcte. Coordinar dins #915, no a #878. |
| Runner global `sif/tests/run-uc111-boundaries.sh` | **NO INCORPORAR** al lot reduït: exigia tests de writer/manage que ara pertanyen a #915. Prova directa: `php -n web/tests/uc111-private-evidence-boundary-test.php`. |
| Dossier `2026-10-14-auditoria-fronteres-i-vigencia.md` + `resultats.json` | **CONSERVAR com a històric** del head previ; els 88 PASS del 14/10 no són resultat nou del lot reconciliat. |
| README UC-111 | **ADAPTAR sobre main**, afegint nota actual sense eliminar cap referència històrica, i marcant SUPERADA PER només la distribució dels canvis entre PR. |

## Recorregut real i límits

Entrada legacy `/ajax/enviarImatgeSocRecentTitulat.php` de WEB: **retorna 503 sempre**, abans d'obrir connectors, llegir fitxers, desar dades o enviar correu. Resposta `UC111_PRIVATE_EVIDENCE_BRIDGE_PENDING`; `document_stored=false`, `mutation_performed=false`, `notification_queued=false`. Tots els mètodes fail-closed. No pressuposa que el navegador interpreti la resposta correctament.

La substitució funcional està en altres fronts i **no està activa a main**: #1044 (receptor PAY i propietat/document privat, API OFF), #965 (bytes immutables/MIME), #1109 (alta WEB atòmica), #1018 (staging WEB→PAY) i #915 (decisió secretaria), amb la UI de portal. No activar flags ni afegir pont directe insegur. El 503 evita una nova pujada pública però interromp la via legacy fins que el substitut segur es publiqui amb consentiment de desplegament.

## QA del lot

**PROVAT nativament:** PHP 8.4.24 CLI, `php -n -l` dels dos blobs: PASS. Còpies locals amb `git hash-object` exactament `baf60d3c...` i `d8692d43...` i test real sense BD: 5 PASS / 0 FAIL, un per GET/POST/PUT/DELETE/HEAD. No es carreguen dependències ni hi ha pujada/SMTP.

**REVISIÓ ESTÀTICA:** PR #878 previ i #915, SHA de main, assignació de propietat i minimització del diff reconciliat.

**NO EXECUTAT:** HTTP d'entorn, formulari navegador, titular real, HMAC, MIME/storage privat, MySQL, worker/outbox, SMTP, Redsys i tota la suite UC-111. No són nous FAIL de codi d'aquest perímetre.

**Estats:** DOCUMENTAT = sí; IMPLEMENTAT = en aquesta PR, no a main; PROVAT = 5 casos offline + lint; VERIFICAT entorn = NO; DESPLEGAT = NO; UC-111 completa = NO. Cap merge, DDL, FTP, execució amb dades reals o activació.
