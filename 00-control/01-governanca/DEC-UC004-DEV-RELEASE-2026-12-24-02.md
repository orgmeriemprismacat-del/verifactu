# DEC-UC004-DEV-RELEASE-2026-12-24-02 — Accés transitori condicionat a DEV

**Data:** 24/12/2026. **Acord funcional:** Meriem demana no bloquejar l'apartat i informar dels flags; les proves es faran després. Implementació candidata PR #2234. No implica autorització de merge, desplegament o fiscalitat real.

Substituir els 503 incondicionals exclusivament UC004 per un switch operatiu, desactivat per defecte. El menú, pàgina, cerca, entitats, CSRF, emissió i PDF comparteixen `SIF_UC004_TRANSITIONAL_DEV_ENABLED=1` en INTRA DEV i PAY DEV, amb `SIF_ENV=development` i hosts DEV exactes. PAY requereix `SIF_AEAT_ENABLED=0` explícit. El QR és independent (`SIF_FISCAL_QR_ENABLED=0` per ometre'l). No s'activen aquests valors al hosting. No recuperar l'emissor legacy retirat, no obrir altres UC ni workspace manual; V3 únicament a la ruta d'emissió. Sessió, ACL READ/EDIT, origen, CSRF, HMAC, idempotència i cobertura es mantenen. El flag E_FACT és atribut de factura, no switch de desplegament. EMESA_ABANS_COBRAMENT=1 i E_FACT=0/1.

Configuració privada INTRA DEV (reutilitzar HMAC i rols existents):
```ini
SIF_ENV=development
SIF_UC004_TRANSITIONAL_DEV_ENABLED=1
INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat
SIF_INTERNAL_UC004_URL=https://pay-dev.prisma.cat/api/factures/before-payment.php
SIF_INTERNAL_UC004_SIGNED_PATH=/api/factures/before-payment.php
SIF_INTERNAL_UC004_DOCUMENT_API_URL=https://pay-dev.prisma.cat/api/factures/before-payment-document.php
SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH=/api/factures/before-payment-document.php
```
PAY DEV:
```ini
SIF_ENV=development
SIF_UC004_TRANSITIONAL_DEV_ENABLED=1
SIF_AEAT_ENABLED=0
; Opcional, independent:
SIF_FISCAL_QR_ENABLED=0
```
Calen els valors existents d'autenticació interna HMAC, rols d'escriptura UC004, DB DEV i pipeline documental. No es creen dades ni s'executen migracions reals. L'alternativa de deixar el 503 fix impediria la revisió funcional; obrir indiscriminadament també fora de DEV no és acceptable. QA HTTP/PHP/MySQL, PDF i cobrament posterior pendents; no es declara acceptació operativa.
