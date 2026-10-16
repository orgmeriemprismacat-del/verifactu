# UC-047 — Resum postcommit SIF → WEB/llegat

**PARCIAL. Implementació candidata a #946; no integrada ni desplegada.**

- [Journal durable, recuperació per relació, ús preparat i decisió d'estat pendent](02-journal-i-recuperacio-2026-10-16.md).
- [Reauditoria de main i correcció de signatures CLI](01-reauditoria-main-cli-2026-10-16.md).
- [Auditoria i addendes precedents conservades](00-auditoria-postcommit-2026-10-16.md).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md).
- [UML històric parcialment superat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md).

La petició durable és immutable; recuperar el resum no crida cap emissor ni servei de cobrament. El canvi legítim d'estat del mateix UUID continua bloquejat fins a acordar-ne versionat i consumidors. Les proves locals no substitueixen MySQL ni una autorització d'activació.
