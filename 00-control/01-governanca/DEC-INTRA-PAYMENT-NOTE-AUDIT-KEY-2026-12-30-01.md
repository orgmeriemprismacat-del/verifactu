# DEC-INTRA-PAYMENT-NOTE-AUDIT-KEY-2026-12-30-01

**ACORDADA expressament per Meriem el 30/12/2026.** A la pregunta d'utilitzar una subclau criptogràfica versionada de la clau d'auditoria INTRA existent només quan manca la clau específica i preservant V1: «Sí, deriva-la de la clau d'auditoria existent amb versió pròpia». Per a l'escriptor WEB DEV: «Sí, reutilitza el WEB existent amb aquest abast estricte»; el contracte del [WEB administratiu](DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md), ja integrat, es manté íntegre.

## Abast i contracte

- **SUPERADA PARCIALMENT** DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01 únicament pel punt que mantenia pendent l'autorització de derivació. No s'amplien permisos, no s'activen flags, PRE/PROD i l'auditoria de la resta de funcionalitats no canvien.
- Una clau específica `INTRA_PAYMENT_AUDIT_SECRET` de 32 bytes o més preval sempre: mateixa representació de llista JSON, mateix payload i HMAC V1 exactes. Una clau configurada no buida però massa curta és error, no fallback. No es canvien registres existents.
- Només en DEV, quan la clau específica no està configurada o és buida, i quan `INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET` té 32 bytes o més, derivar 32 bytes amb HMAC-SHA256 del domini literal `intranet-payment-note-audit/v2` i clau arrel d'auditoria. Mai de contrasenyes de BD, cap altra variable. Absència d'arrel vàlida: denegar.
- La nova evidència usa el payload JSON `["PAYMENT_NOTE_V2",request,actor,id,fields,plan]`, amb llista de camps ordenada pel flux existent. `fields_json` és un objecte amb `digest_version:2` i `fields`; V1 conserva la llista sense versió. El tipus de journal continua `PAYMENT_NOTE_V1` per mantenir l'esquema vigent; la versió de digest es distingeix al JSON. No es modifica l'ENUM, el CHECK, el lock, l'ordre intent durable/CAS/ACK, ni es reconstrueixen digests antics.
- Conservar les claus d'auditoria que protegeixen evidències històriques segons el procediment privat del propietari INTRA: canviar la clau de configuració o afegir-ne una d'específica no transforma ni revalida evidències anteriors. No publicar, copiar ni registrar valors de claus.
- Mateix resolutor de disponibilitat per a l'obertura de l'editor, el desament i el preflight privat. Preflight fa només comprovacions de dependències i SQL natiu EXPLAIN, cap operació sobre una matrícula.

## Estat

Implementat i provat localment. Meriem ha confirmat en el seguiment anterior que la clau específica ja està configurada: aquesta decisió no acredita que el bloqueig físic post #2942 sigui una clau absent. El login DEV ha retornat 403 DEV_ACCESS_CSRF_REQUIRED en aquesta nova sessió; desament, EXPLAIN amb el MySQL DEV i verificació visual d'aquesta candidata pendents. [Evidència i passos](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-consulta-informacio-pagament-clau-v2-preflight.md).
