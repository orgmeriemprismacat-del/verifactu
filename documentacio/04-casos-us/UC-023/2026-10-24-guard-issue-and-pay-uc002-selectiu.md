# UC-002 + UC-023 · Guarda de primera factura parcial fora de la via genèrica

**24/10/2026**. Integració selectiva i byte-idèntica del guard i del test preparats a la candidata UC-002 [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), mantenint el propietari fiscal UC-023 [#1235](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235) / [#1238](https://github.com/orgmeriemprismacat-del/verifactu/pull/1238).

- `intranet/Uc023FirstFractionIssueGuard.php`: blob `582f9162c54a85716a16937d486e92fe362abe11`. Nega `ISSUE_AND_PAY` genèric per fracció nova sense F1 vàlida, per indicadors explícits d'installment o per import rebut menor/diferent del total de la nova factura preparada (cèntims exactes). No emet cap factura ni crea cap cobrament.
- `intranet/tests/uc023-first-fraction-issue-guard-test.php`: blob `828eef5e184b1c0cf31b23c667a6782afa98f078`. Conté cinc casos admesos i quinze rebutjats, **escrits, no executats en aquest tall**.

## Integració amb controlador

El controlador `intranet/ajax/alumnes/efectuarPagament.php` ja es va consolidar a main amb [#1250](https://github.com/orgmeriemprismacat-del/verifactu/pull/1250): carrega aquest guard **només dins `ISSUE_AND_PAY`**, amb comprovació del fitxer i de la classe abans de dispatch. El cobrament sobre factura F1/A existent no invoca aquest guard, i segueix sense duplicar F1. El controlador conserva l'HTTP **503 predispatch incondicional**; els mutadors GET antics són **410**.

El servei de primera F1 parcial amb evidència de transferència i revisió bancària verificades **continua al front UC-023** i no queda activat ni substituït pel guard. Les proves natives/HTTP/MySQL8 i dues sessions continuen ajornades [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Aquest merge és integració de codi, no acceptació funcional ni GO: sense DDL/FTP/SMTP, flags, dades reals, pagament, AEAT ni desplegament.
