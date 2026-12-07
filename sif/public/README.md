# Superfície HTTP i panell SIF

> **UC-1764 · rutes de codi temporal (candidata, 14/11/2026):** `pay-web.php` gestiona `POST /sollicitarCodiPagament/`, `/verificarCodiPagament/`, `/estatCodiPagament/`, i protegeix el POST fiscal `/confirmarFacturacioAuto/` i el POST de cobrament `/efectPagAuto/` **abans** de carregar el checkout privat. `api/payment-access/contact.php` és només API **interna HMAC** per Secretariat/Intranet amb `READ/SET/REVOKE` i rol signat; no és endpoint públic del comprador. Flag limitat a CURS/DEV, no integrat a `main` al tall. [Contracte HTTP i seguretat](../../documentacio/03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [matriu QA](../../documentacio/04-casos-us/UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md).


Aquesta carpeta conté les peces exposables del SIF.

La separació de confirmacions/pagaments WWW → PAY incorpora un .htaccess propi
i un encaminador amb llista explícita cap al runtime web privat. Vegeu el
[runbook de migració](../../documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md).
La configuració i els scripts interns continuen fora de public/.

## Carpetes

- `api/`: endpoints HTTP consumits per canals interns o integracions.
- `sif/`: superfície del panell/operació pròpia de `pay.prisma.cat`.

## Regles de frontera

Els endpoints han de ser prims: autenticar, validar contracte, aplicar controls de seguretat i delegar la lògica als serveis del SIF.

Per operacions mutables cal revisar, quan aplica:

- mètode HTTP correcte;
- autenticació i permisos;
- CSRF o signatura server-to-server;
- same-origin/CORS quan correspongui;
- idempotència;
- validació de payload;
- resposta d'estat explícita;
- log/auditoria;
- proves de contracte i integració.

## Seguretat

No s'han d'acceptar com a autoritatius valors sensibles procedents directament del navegador si el SIF els pot resoldre des de sessió, BD o un sistema de confiança.

La presència d'un endpoint al repositori no implica que estigui activat en producció: comprovar flags, configuració, preflight, CI i evidència d'entorn.
