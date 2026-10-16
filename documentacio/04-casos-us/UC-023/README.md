# UC-023 — Registrar fracció

**Estat: nucli implementat amb correccions en PR #929; recorregut complet parcial.** No confondre el codi desenvolupat amb l'activació del canal o la validació MySQL.

[Dossier actual: recorregut, procedència, decisions, SHA, proves i dependències](2026-10-15-auditoria-consolidacio-main-i-origens.md). Els documents del 11–12/10 són antecedents que cal llegir amb el tall vigent.

El registre sobre factura existent conserva la identitat del rebut i la seva assignació a factura/matrícula, amb actor autenticat, saldo i pertinença al servidor, idempotència i auditoria transaccional positiva. No emet una nova factura quan la cobertura vàlida ja existeix.

Correccions desenvolupades: ID exacte; tipus INSTALLMENT_PAYMENT fix a la via dedicada; cap salt de pertinença per capitalització a la via genèrica; rebuig d'imports no monetaris; àlies i terminals de traça coherents amb el ledger. No es reescriuen claus ni hashes històrics.

Proves locals: **20 tests unitaris PASS**, **52 comprovacions de payload PASS**, **13 lint PHP PASS**. Control negatiu contra main: 11 tests PASS / 9 FAIL esperats. Amb PHP i mbstring nativa:

```bash
php sif/tests/run-uc023-unit-no-db.php
php sif/tests/run-uc023-payload-no-db.php
```

No executats: integració MySQL, concurrència, HTTP/HMAC/CSRF, navegador i serveis externs. La pantalla/AJAX continuen en 503 i els porta #903; SifInternalApiClient té canvis a #852. El cobrament nou després de canvi/baixa/devolució/compensació continua dependent de #702 i fronts lifecycle. No duplicar-los ni declarar l'UC completa pel PASS dels tests de nucli.

Regles: DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01..06. Cap nova decisió fiscal. No s'han fet merge, activacions, desplegaments, FTP ni migracions.
