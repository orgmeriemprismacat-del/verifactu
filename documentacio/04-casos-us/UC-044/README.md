# UC-044 · Consulta i manteniment de relacions d'origen

> **Vista documental revalidada (29/10/2026, auditoria de main@6a92f061ab17):** la [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329) **ja es va fusionar** el 26/10/2026, commit [76261957de7c](https://github.com/orgmeriemprismacat-del/verifactu/commit/76261957de7c39f780273b360e017fcf69965779). El codi UC044 és a main, però migracions aplicades/hosting/activació no estan acreditats; la suite global comparativa de #1329 tenia 383 FAIL en tots dos arbres. **Nova auditoria i matriu:** [12-auditoria-documental-i-matriu-2026-10-29.md](12-auditoria-documental-i-matriu-2026-10-29.md). **UML complementari canònic:** [13-uml-complementari-main-2026-10-29.md](13-uml-complementari-main-2026-10-29.md), que reutilitza la seqüència, activitat i components del dossier [01](01-manteniment-mapping-web-2026-10-16.md). Les fitxes d'`documentacio-pendent-validacio/` i les afirmacions premerge següents són històriques, no l'estat actual. **Aquesta nota mateixa està en PR documental fins al seu merge.**

## Revalidació sobre el main del 02/11/2026

La [revisió incremental i manifest de 12 blobs al dossier 12, secció 11](12-auditoria-documental-i-matriu-2026-10-29.md) contrasta els components UC044 amb `main@dd9fb575890413e0dae155faa0a2c60c76aef890`: política, servei, store, planner/writer, API, proxy, JavaScript, dues migracions i runner MySQL conserven els blobs del tall 29/10. **No** és una reexecució de proves ni una revisió exhaustiva dels 158 commits nous.

**Dependència transversal nova:** [DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md) estableix `intranet-pre.prisma.cat/intranet-dev/` per DEV i `intranet-pre.prisma.cat/intranet-pre/` per PRE; el [contracte API 14](14-contracte-api-seguretat-2026-10-29.md) i la [matriu QA 15](15-matriu-proves-release-i-recovery-2026-10-29.md) incorporen els riscos de paths, sessions/cookies i destí PAY. Els casos **T23–T24** són **PENDENTS**, no PASS.

La verificació documental no acredita que la PR estigui ja integrada a main ni que UC044 estigui activa al hosting. El merge a `main` continua subjecte a revisió/autorització separada.

## Documentació canònica preparada per a revisió (29/10/2026)

Aquest índex distingeix la implementació UC044 **ja integrada a `main` per #1329** de la documentació complementària **encara en PR #1412**. El tall auditat és `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.

| Àmbit | Font canònica / complement | Estat de la verificació |
|---|---|---|
| Auditoria, requisits, contracte funcional i matriu de traçabilitat | [12 — auditoria documental](12-auditoria-documental-i-matriu-2026-10-29.md) | Redactat en PR; pendent de merge |
| Casos d'ús, estats i ER | [13 — UML complementari](13-uml-complementari-main-2026-10-29.md) | Redactat en PR; reutilitza 01 |
| Activitat, seqüència i classes | [01 — manteniment WEB](01-manteniment-mapping-web-2026-10-16.md) | Diagrames existents; referència històrica a #930 superada per merge #1329 |
| Contractes de pantalla, proxy, endpoint, seguretat i errors | [14 — API i seguretat](14-contracte-api-seguretat-2026-10-29.md) | Redactat en PR; contrast estàtic amb codi |
| Matriu T01–T24, SQL de preflight read-only per BD SIF/WEB i GO/NO-GO | [15 — QA i release](15-matriu-proves-release-i-recovery-2026-10-29.md) | Consultes documentades **NO EXECUTADES**; verificació de hosting pendent |
| Normativa, modalitat, declaració per versió i estat de comprovació | [16 — vinculació SIF global](16-vinculacio-sif-legal-versio-2026-10-29.md) | Redactat en PR; declaració signada no acreditada |
| Operativa per rol, quarantena, recuperació i escalat d'incidències | [17 — guia d'operador i incidències](17-guia-operador-i-incidencies-2026-10-29.md) | Redactat en PR; ús real pendent de validació |
| Validació sintàctica real dels 7 blocs Mermaid i reproducció d'un defecte | [18 — evidència de parseig Mermaid](18-validacio-sintactica-mermaid-2026-11-02.md) | **7/7 PASS parser local Mermaid 11.12.2**; visualització GitHub pendent |
| Evidències de fusió i regressions locals històriques | [11 — autorització i contrast](11-autoritzacio-fusio-main-2026-10-26.md) | Evidència local versionada, no PASS global |

**Control de vigència històrica:** els dossiers [00](00-auditoria-consolidacio-2026-10-15.md) i [01](01-manteniment-mapping-web-2026-10-16.md) ja incorporen una nota que identifica les afirmacions premerge com a antecedents i fixa el merge real de #1329. El cos històric i les evidències de cada tall es conserven.

**Límit:** les migracions, els GRANT/triggers, les proves HTTP/ACL al hosting, la versió SIF distribuïda i la seva declaració responsable signada continuen sense verificació operativa en aquesta auditoria. Cap d'aquests documents autoritza activar UC044.


**Vista de preparació de fusió (26/10/2026; SUPERADA per merge confirmat):** [reconciliació amb main 688bbd705 i autorització de fusió #1329](11-autoritzacio-fusio-main-2026-10-26.md). 138 PASS focals i 12 del carregador repetits amb UC077 preservada. Comparació global al tall cf062bcf0: candidata 3.053/383 davant main instrumentat 3.050/383, mateix conjunt de fallades. Integració autoritzada; hosting i desplegament pendents.

**Vista anterior (suite global, 26/10/2026):** [carregador aïllat, 2.963 PASS / 389 FAIL, mateixes fallades que main](10-suite-global-aillada-i-comparacio-main-2026-10-26.md). Fotografia del main c9cea2863.

**Vista anterior (continuació 26/10/2026):** [revisió d’integració, #1293 corregit i 138 PASS focals; suite global i hosting bloquejats](09-revisio-integracio-i-dependencia-1293-2026-10-26.md).

**Vista anterior (26/10/2026):** [consolidació sobre main, bloquejos amb permisos mínims i 125 proves locals PASS, incloent MySQL/HTTP reals](08-consolidacio-main-i-proves-natives-2026-10-26.md). Implementat en candidata; integració i hosting pendents.

**Vista històrica (reauditoria de codi i dependències, 24/10/2026):** [main, 37 paths, tests acreditats, issue #1293 i NO-GO operatiu](07-reauditoria-code-complete-candidate-2026-10-24.md).
**Vista anterior (21/10/2026):** [validació PHP V2 nativa i recuperació aïllada](06-validacio-nativa-uuid-i-context-2026-10-21.md).

**Vista històrica (PHP V2 natiu i recuperació aïllada, 21/10/2026):** [11 PASS PHP, protecció d'UUID antics, reintents actor/PAY i límits](06-validacio-nativa-uuid-i-context-2026-10-21.md).
**Consolidació de codi anterior (21/10/2026):** [implementació de la candidata, política V2, regressions i validacions ajornades](05-consolidacio-final-codi-2026-10-21.md).

**Vista històrica (compatibilitat i permisos, 18/10/2026):** [composició sobre main i correcció de reintents amb privilegis mínims](04-compat-main-idempotencia-permisos-2026-10-18.md).
**Continuació anterior (guard de rectificatives):** [codi, proves PHP i límits](03-continuacio-rectificatives-policy-2026-10-18.md).
**Reauditoria anterior (16/10/2026):** [SHAs, procedència i recorregut històrics](02-reauditoria-main-d86dbe-2026-10-16.md).
**Contracte de la candidata:** [implementació de consulta, mapping WEB i recuperació](01-manteniment-mapping-web-2026-10-16.md).
**Estat:** implementació procedent de #930, reconciliada amb main 688bbd705; 138 proves focals PASS i correcció #1293. Fusió autoritzada a #1329; estat/SHA efectius a la PR. Comparació global al tall cf062bcf0 sense noves fallades. Hosting i desplegament pendents; vegeu dossier 11.

- [Auditoria i procedència, amb addendes històriques](00-auditoria-consolidacio-2026-10-15.md).
- [Evidència PHP intranet: 12 PASS / 0 FAIL (ACL, CSRF, URL)](../../05-proves-i-evidencies/UC-044/2026-10-21-intranet-access-php-12-pass.log).
- [Evidència PHP V2 natiu: 11 PASS / 0 FAIL, i scope de reintents](../../05-proves-i-evidencies/UC-044/2026-10-21-policy-v2-php-11-pass-storage-scope.log).
- [Evidència V8 UI: 10 PASS, 0 FAIL](../../05-proves-i-evidencies/UC-044/2026-10-21-ui-v8-storage-csp.md).
- [Evidència estàtica de compatibilitat: 10 PASS, no és execució PHP/MySQL](../../05-proves-i-evidencies/UC-044/2026-10-18-grant-main-compat-static.json).
- [Evidència PHP 18/10: 8 PASS amb blobs exactes](../../05-proves-i-evidencies/UC-044/2026-10-18-policy-smoke-php84.log).
- [Evidència local anterior (16/10)](../../05-proves-i-evidencies/UC-044/2026-10-16-maintenance-local.log).
- [Contracte grup↔document WEB](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md).

UC-044 permet a l'operador autoritzat consultar les relacions SIF i mantenir el **vincle documental WEB** amb motiu, preview, confirmació i historial. No és un editor de la factura emesa, una assignació d'euros per matrícula ni una autorització de descàrrega per a un alumne.

Els vincles WEB absents continuen corresponent al writer/outbox integrat de #838. Els errors de font fiscal real es classifiquen amb UC-074; la conciliació de lots i les projeccions del resum llegat són UC-053/082 i UC-047. No es reimplementen aquests fronts.
