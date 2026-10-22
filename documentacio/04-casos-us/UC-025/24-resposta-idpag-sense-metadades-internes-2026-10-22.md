# UC-025a — Contracte de sortida JSON amb camps top-level autoritzats

**Data:** 22/10/2026. **Estat:** correcció en la mateixa branca #916 DRAFT; cap integració ni desplegament.

## Incidència C-025A-TOPLEVEL-FIELDS
El contracte del dossier 22 bloqueja columnes inesperades a les nou fonts de dades i a la llista de candidats, però no restringia els camps de primer nivell. Un backend alterat o mal configurat podria retornar `debug_bank_payload`, `raw_receipt` o `payment_audit_changeset` i l'adaptador INTRANET serialitzaria el camp al navegador tot i no mostrar-lo explícitament.

## Canvi i contracte
- `IdpagInspectionResponseGuard` afegeix `SEARCH_FIELDS` i `INSPECT_FIELDS` explícits per cadascun dels dos contractes. S'hi permet `_http_status` perquè el client HMAC l'adjunta temporalment. Un camp addicional, inclosos els interns d'auditoria, retorna 502 abans d'emetre JSON al navegador.
- Les llistes coincideixen amb `IdpagInspectionService::inspect()`, el `payment_audit_changeset` s'elimina al punt SIF abans d'enviar resposta i el canal INTRANET elimina `_http_status` després de la validació. Sense migracions ni escriptures econòmiques.
- Els tests versionats incorporen tres alteracions: camp bancari inesperat en la cerca, rebut cru en el snapshot i `payment_audit_changeset` filtrat.
- **28 PASS / 0 FAIL** executats en PHP CLI 8.4.24 sobre la classe completa i el runner byte-idèntics als fitxers publicats: source `852d5e47841d364ba92cb846580a64c1141b91f3`, runner `df672c4461f9f79d0d59bc3d338fe5de01574ec5`. `php -l` de tots dos: PASS. [Evidència](../../05-proves-i-evidencies/UC-025/2026-10-22-top-level-json-allowlist.json).

**NO EXECUTAT:** HTTP real, HMAC/ACL/sessions, PHP SQL complet, MySQL/WEB de l'entorn, navegador real, banc/export i composició #927/#976. Es preserven la DEC-IDPAG i els dossiers previs. **SUPERADA PARCIALMENT** la suficiència del dossier 22 sense la protecció de l'embolcall extern. Cap merge, FTP, migracions o flags.
