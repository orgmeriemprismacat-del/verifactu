# DEC-CUR010-CONTRACTE-HMAC-ADMISSIO-2026-12-28-01

**Correcció del criteri acordat per Meriem, 28/12/2026.** [Ajornament de l'acreditació DEV](DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01.md). La pantalla continuava mostrant «No s’ha pogut consultar la disponibilitat de l’admissió a PAY DEV» malgrat #2606.

Causa confirmada al codi: el client `SifInternalApiClient::assertScopedRequest` de la intranet admetia `readiness` però no `cancellation_readiness` ni `admission_readiness`; la primera fallava localment abans de l'HMAC i la segona també hauria impedit el POST. S'inclouen exactament aquestes dues accions dins de l'àmbit CUR010 existent, només host PAY DEV, sense obrir altres canals. Es conserva el control del servidor, els permisos, l'esquema, els leases i el marcador. Es distingeixen local scope, transport, HTTP, protocol antic i schema; no es mostren missatges crus.

Prova de contracte de l'allowlist, totes les accions literals dels propietaris INTRA, resposta segura i denegació de PROD. Sense flags, cron, SQL ni desplegament; verificació física a DEV pendent. No es modifica l'acord d'ajornament d'acreditació ni se'n fabrica cap.
