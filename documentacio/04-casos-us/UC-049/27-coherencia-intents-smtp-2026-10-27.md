# UC-049 · 27 — Coherència d'estat després d'acceptació SMTP (27/10/2026)

**Problema verificat en revisió estàtica:** el lector de l'outbox ja bloquejava un `PENDING` quan l'últim intent era `SENDING`, però no bloquejava un `PENDING`, `FAILED` o `CANCELLED` amb un últim intent `SENT`. En cas de corrupció/inconsistència, un consumidor de l'estat podria presentar erròniament un resultat recuperable com a segur.

**Implementació:** `Uc049QaDeliveryStatusService::read()` ara rebutja amb `409` les combinacions `PENDING/FAILED/CANCELLED` + últim intent `SENDING/SENT`. `SENT` continua requerint outbox `SENT`, últim intent `SENT` i `PROVIDER_REF` no buit; `SENDING` continua com `AMBIGUOUS_REVIEW`. Aquest enduriment també protegeix `Uc049QaCancellationService`, ja que primer comprova l'estat original amb el mateix lector.

**Regressions escrites:** ampliat `run-uc049-qa-delivery-status-no-db.php` amb cinc casos que han de fallar tancats; actualitzat `uc049-dev-qa-boundary-no-db.cjs` per comprovar el guard. **No s'ha executat la suite nativa del nou HEAD** ni proves sobre MySQL/SMTP/HTTP/hosting. Les evidències anteriors de 31/31 pertanyen a blocs anteriors i no s'han de comptar com a reexecució d'aquests cinc casos.

**Límits de l'operació:** només lectura/consistència d'estats i cancel·lació segura de QA en DEV. Sense SMTP, migració, flags, desplegament o merge. La UC-049 global segueix PENDENT de completar la política/circuit de receptors reals de [#1374](https://github.com/orgmeriemprismacat-del/verifactu/issues/1374), amb els permisos de la UC-080/102/126 separats dels drets d'enviament a bústia.
