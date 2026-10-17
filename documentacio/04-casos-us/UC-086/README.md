> **Vigència 17/10/2026 — connectors CLI a #927:** [cobrament manual i reclamacions amb auditoria UC-086](09-cobrament-cli-i-reclamacions-2026-10-17.md). **SUPERADA PER aquest increment en branca** la manca de traça als dos scripts CLI indicats. Continua bloquejada la composició PAY per les cinc dependències de #976 i l'auditoria global dels altres canals.

> **Vigència 17/10/2026 — gate transaccional UC-086 en #927:** [contracte d'un sol BEGIN per runService](08-gate-transaccio-unica-2026-10-17.md). La limitació anterior a detectar la segona transacció només a beforeCommit queda **SUPERADA PER** una barrera abans de BEGIN i del callback, inclosa la propagació a runners derivats. Correcció i regressions en branca, sense integració ni desplegament. La falta de cinc dependències al manifest PAY de #976 **continua** i manté NO-GO.

> **Vigència 17/10/2026:** [contracte de manifest PAY #976 i bloqueig de paquet](07-contracte-release-pay-2026-10-17.md). Codi #927 preparat però release NO-GO: manquen cinc fitxers UC-086 al manifest de main i de #976; una prova read-only ho valida. No es toca el fitxer propietat del front de release.

> **Vigència 17/10/2026:** [protecció explícita de COMMIT físicament incert](06-commit-incert-i-recuperacio-2026-10-17.md). SUPERADA PER aquest increment la inferència de FAILED econòmic després d'un COMMIT que retorna false/llança; el resultat exigeix conciliació read-only. La resta de la traça de worker i lectura del dossier 05 continua vigent. L'increment és a #927, no a main.

> **Vigència 17/10/2026:** [compleció traça del worker Redsys i SEARCH/VIEW_ALLOCATIONS UC-042](05-worker-redsys-i-lectures-2026-10-17.md). SUPERADA PER aquest increment la dependència de worker #994 com a PR sense fusionar: ara és a main; la traça pròpia UC-086 del worker queda codificada en #927 però no integrada ni provada amb MySQL. No substitueix els altres pendents ni la revalidació del postcommit.

# UC-086 · Registrar accions sobre pagaments

**UC completa PARCIAL; consolidació #927 en branca, no integrada ni desplegada.**

**Vigència del tall main d86dbe48 (16/10/2026):** [revalidació, correcció postcommit, proves i dependències](04-revalidacio-main-i-postcommit-2026-10-16.md). Els **115 PASS PHP i 19 SQL** que figuren a continuació corresponen al HEAD històric a63c82d5 de la #927 i no s'han reexecutat en el nou increment; no són evidència de MySQL/HTTP/CI.

- [Connectors Redsys i canvi de curs, proves i dependències actuals](03-connectors-redsys-i-canvi-curs-2026-10-16.md).
- [Implementació del nucli i API de consulta](02-implementacio-nucli-i-consulta-2026-10-16.md).
- 115 proves PHP i 19 escenaris SQL sintètics PASS. Inclou 40 unitàries, 24 casos d'endpoints, 14 de callback, 17 d'executor econòmic i 20 de command, amb els dobles indicats al dossier. No són MySQL/HTTP/E2E reals.
- Implementats refusos de l'API general/cobrament bancari/compensació, auditoria de conciliació, causalitat del gateway i consulta/export JSON de metadades amb permisos explícits (buit = denegat).
- Implementats també servei canònic del callback i fases de canvi de curs, amb terminal i moviments individuals atòmics. Causalitat de fraccions dependent de #929; receptor/quarantena #968, worker #994, baixes #908 i USOC #1004 continuen pendents de connector. Cap implementació competidora publicada.

## Antecedents preservats

- [Reauditoria independent de main i proves, 16/10/2026](01-reauditoria-i-proves-2026-10-16.md).
- [SHA, fonts, solapaments i resultats locals](../../05-proves-i-evidencies/UC-086/2026-10-16-reauditoria.json).
- [Antecedent 15/10, conservat](00-auditoria-i-consolidacio-2026-10-15.md).

Els 19 PASS PHP i 13 escenaris SQLite de la primera passada són històrics del seu SHA. MySQL/HTTP/E2E no executats. Intranet efectuarPagament roman 503. No s'autoritza merge ni cap activació.
