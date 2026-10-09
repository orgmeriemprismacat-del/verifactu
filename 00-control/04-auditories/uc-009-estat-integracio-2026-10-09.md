# UC-009 — Estat real i ordre d'integració (09/10/2026)

**Control de coordinació** dels xats UC-009 i del Codex general sobre el mateix repositori. Els SHA i les PR següents són referències verificables a GitHub. **No equival a autoritzar cap merge o desplegament.**

## Històric i font d'origen

PR #17, #23, #24 i #133: **fusionades** a main amb desenvolupament progressiu del worker, AEAT, intents, reconciliació, panell i UML. La PR [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213) és la candidata antiga de hardening i base de recuperació, però **molt divergent de main; no fer-hi merge directe**.

## Paquets nous separats

| PR | Branca | Abast i dependències | Estat |
| --- | --- | --- | --- |
| [#297](https://github.com/orgmeriemprismacat-del/verifactu/pull/297) | `audit/uc-009-reconciliacio-selectiva-2026-10-09` | Auditoria, UML, traçabilitat i workflow documental | **MERGED** a main, squash `d78dddeb4b6bd84a03db761872663afaf33675c5`; documents i workflow, sense codi SIF executable |
| [#302](https://github.com/orgmeriemprismacat-del/verifactu/pull/302) | `fix/uc-009-preflight-result-redaction-2026-10-09` | CLI preflight: `ready_to_send` coherent, errors redactats i `MigrationRunner::inspect()` read-only abans de mètriques/F3 | **MERGED** a main, squash `6487db3e40946f6542c3a753d1abc7256f8030c7`; lint 2/2 + 21 asserts + 5 escenaris hermètics PASS; MySQL real pendent |
| [#313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313) | `fix/uc-009-ledger-worker-gates-2026-10-09` | Migració RELEASE_ID, `ENVIRONMENT` real, worker schema/F3 i regressions | DRAFT; base necessària per #316/#324 |
| [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316) | `fix/uc-009-reconcile-evidence-release-2026-10-09` | REVIEW/UNCERTAIN només amb DB↔bundle/release/evidència ancorada | DRAFT; PR stacked sobre #313 |
| [#324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324) | `fix/uc-009-api-preflight-ledger-read-2026-10-09` | API preflight schema/F3 fail-closed, errors redaccionats i read model release | DRAFT; PR stacked sobre #313 |
| [#331](https://github.com/orgmeriemprismacat-del/verifactu/pull/331) | `feat/uc-009-intranet-panel-candidate-2026-10-09` | Nou overlay intranet AEAT, actor compartit, test inert i CI dedicat | DRAFT; cap desplegament, requereix backend final per E2E |

## Abans de qualsevol merge

1. Per a **PR #313/#316/#324/#331**, obtenir **PASS executat** amb PHP/MySQL/Node i `SIF_ENV=test`; fins llavors aquests canvis de codi continuen no validats operacionalment. La PR #302 CLI, ja integrada, només té proves de flux amb mocks, no integració MySQL real.
2. Comprovar en cada PR base/head contra `main` recent, evitar reintroduir codi de #213 o copiar directament `codi-drive/` a altres punts.
3. Revisar #313 primer (schema i worker) i aplicar correctament la migració en PRE. Després, reorientar #316 i #324 a `main`, cadascuna amb diff mínim i proves independents. #302 ja és integrada i #331 és overlay; evitar provar la UI sense API compatible.
4. Considerar que el workflow focalitzat de UC-009 a #297 i el workflow inert d'intranet a #331 cobreixen àrees diferents: no són dues còpies de la mateixa suite.
5. Només després de proves de capçalera i integració, completar certificats, rols, HMAC, menú `apartats`, tests REVIEW/UNCERTAIN, un enviament AEAT **TEST** real i custòdia de request/response/CSV si escau.
6. **PROD NO-GO** fins aprovació separada i release gate real. No hi ha cap desplegament executat en aquesta auditoria.

## Evidència de GitHub Actions (codi no executat)

Les execucions del workflow **UC-009 AEAT audit** observades als HEAD inicials d'aquestes PR han fallat **abans de crear passos** (`steps=null`):

- #313: [run 37888950503](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37888950503).
- #316: [run 37889062015](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889062015).
- #324: [run 37889218315](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889218315).
- #331 (workflow inert d'intranet): [run 37889570083](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889570083), job `uc009-intranet` amb `steps=null`.

No s'ha de classificar cap d'aquests runs com a PASS o com a prova de regressió funcional del codi. La causa exacta de la fallada pre-run no està acreditada.


## Proves locals post-merge #302 (no MySQL real)

- Còpies byte a byte comprovades contra GitHub: CLI blob `e90824edf6c8d5787c58956077bd8858fcf97ae1` i test blob `228dc89ebdbe580f061924e2aa32008432904d16`.
- `php -l` correctes per a tots dos; 21 assercions del contracte i cinc escenaris hermètics amb mock de PDO/MigrationRunner/AEAT/queue: `ALL_READY`, `SCHEMA_MISSING`, `F3_PRESENT`, `AEAT_NOT_READY`, `DB_ERROR`; els cinc han passat (33 assercions).
- Només s'ha avaluat el control de flux d'un script CLI de consulta; cap migració/SQL real, xarxa, SOAP o desplegament. [Evidència i límits](../../documentacio/04-casos-us/UC-009/07-evidencia-preflight-cli-aillat-2026-10-09.md).

## Tractament d'estats

**#297 DOCUMENTACIÓ INTEGRADA** i **#302 CLI INTEGRAT amb proves hermètiques PASS**. **#313/#316/#324/#331 DOCUMENTAT/IMPLEMENTAT EN BRANCA**, però **PROVES D'INTEGRACIÓ PENDENTS**, **VERIFICACIÓ OPERATIVA NO**, **DESPLEGAT NO**, **ENTREGABLE OPERATIU NO**. `original/` preservat immutable; `sif/` no duplicat; `codi-drive/` preservat com a procedència.
