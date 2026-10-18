# UC-025 — Contracte de resposta diagnòstica COMPLETED (18/10/2026)

**Estat:** implementació en la PR existent #916, pendent d'integració / acceptació d'entorn. Cap merge, FTP, flags, dades, migracions o desplegament.

## Defecte C-025-COMPLETED-01

`intranet/TpvReconciliationUpload.php` només exigia HTTP 2xx, `ok=true`, `status=COMPLETED` i `creates_payments/creates_invoices=false`. Si una resposta errònia o incompleta perdia `uuid_run`, `summary` o algun `item`, el navegador podia mostrar «Revisió conservada» sense un diagnòstic identificable i traçable. No equival a afirmar que el SIF havia creat un pagament: és un fals èxit de diagnòstic.

## Regla implementada

Després de les comprovacions de transport/status existents, el consumidor exigeix:
- `uuid_run` amb forma UUID, `idempotency_reused` booleà i `summary` estructurat.
- `items` com a llista de **totes** les files autoritzades carregades, en ordre. Cada `SOURCE_REFERENCE` i `difference` ha de correspondre amb `ds_order`, `source_line`, moviment, import exacte i data normalitzats pel parser. No confondre línies ignorades amb moviments conciliats.
- Recompte global i desglossament `matched/pending/conflicts/missing_source` enter coherent amb els resultats reals de les files.
- Qualsevol discrepància retorna **502**, conserva el fitxer privat i la identitat de revisió, i no exposa un èxit fictici. Reintentar manualment amb la mateixa UUID; un `MATCHED` no acredita liquidació bancària.

La validació és de recepció/diagnòstic i no altera la font fiscal, el repositori, la taula de reconciliació ni el ledger de pagaments. El contracte és coherent amb `TpvReconciliationService::reconcile()`, `projection()`, `decodeItems()` i `TpvReconciliationRepository::findItems()` de #916.

## Proves i límits

`sif/tests/Contract/Uc025DiagnosticWorkflowTest.php` incorpora `testUploadRejectsIncompleteOrMismatchedCompletedRun`: una resposta sintètica coherent acceptada i dotze respostes manipulades rebutjades amb 502 (UUID absent/invàlid, llista o comptatges incomplets, resultat, ordre, detall, tipus i resum incorrectes). No és una prova de servidor ni una evidència de liquidació.

**Prova real i reproduïble en PHP 8.4.24:** `php intranet/tests/uc025-completed-receipt-no-db.php` — **13 PASS / 0 FAIL**, `php -l` PASS. El runner versionat (blob `f0eb9df6ec28fd61c79fb20a0f7c306a879d0fcf`) ha executat per Reflection el mètode **real i complet** `assertDiagnosticCompletion()` del fitxer productiu `intranet/TpvReconciliationUpload.php`, verificat byte a byte amb `git hash-object` contra el blob GitHub `95314942f123e090ac05cf6d983b6336f3e0a818`. Una resposta coherent PASS i dotze alteracions FAIL tancat amb 502. El runner no executa ni importa cap CSV, ni invoca `parse()`, `put()`, xarxa o SIF: les altres classes només són carregades per PHP. Els stubs locals utilitzats per carregar-les no intervenen en la validació.

**Revisió estàtica:** completada sobre #916@343b25c1 i el SIF canònic contrastat amb `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **NO EXECUTAT:** test complet `testUploadRejectsIncompleteOrMismatchedCompletedRun` amb parser/custòdia, sessió/HTTP, MySQL, tests UC086, navegador/hosting i E2E. Els PASS històrics d'altres commits no s'atribueixen a aquesta validació.

**SUPERADA PARCIALMENT** la frase històrica del dossier 03 segons la qual només la presència de `COMPLETED` i els flags era suficient per confirmar un diagnòstic complet. L'històric 00–07 es conserva íntegre. La PR #927 manté la propietat dels quatre fitxers d'auditoria; la seva integració encara no s'ha autoritzat.
