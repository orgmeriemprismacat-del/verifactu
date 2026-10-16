# UC-086 · Registrar accions sobre pagaments

**UC completa PARCIAL; consolidació #927 en branca, no desplegada.**

- [Implementació del nucli, API de consulta, proves i connectors pendents](02-implementacio-nucli-i-consulta-2026-10-16.md).
- 39 proves unitàries, 24 casos d'endpoints amb dobles i 19 escenaris SQL sintètics PASS. No són MySQL/HTTP/E2E reals.
- Implementats refusos de l'API general/cobrament bancari/compensació, auditoria de conciliació, causalitat del gateway i consulta/export JSON de metadades amb permisos explícits (buit = denegat).
- Causalitat de fraccions dependent de #929; no es publica una versió competidora del seu audit trail. Redsys, baixes, USOC, lifecycle i inventari de canals continuen pendents.

## Antecedents preservats

- [Reauditoria independent de main i proves, 16/10/2026](01-reauditoria-i-proves-2026-10-16.md).
- [SHA, fonts, solapaments i resultats locals](../../05-proves-i-evidencies/UC-086/2026-10-16-reauditoria.json).
- [Antecedent 15/10, conservat](00-auditoria-i-consolidacio-2026-10-15.md).

Els 19 PASS PHP i 13 escenaris SQLite de la primera passada són històrics del seu SHA. MySQL/HTTP/E2E no executats. Intranet efectuarPagament roman 503. No s'autoritza merge ni cap activació.
