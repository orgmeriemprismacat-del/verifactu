# UC-023 — Coherència d'impacte econòmic i fiscal a l'auditoria operativa

**Data:** 20/10/2026 · **Lot:** PR #1145, diagnòstic immutable posterior al cobrament.  
**SHA de treball:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` i PR #1145 de partida `2e45b2a2578c3f08a6a24ef08db5bfb75a0cf80d`.  
**Decisions:** DEC-FRAC-2026-10-11-01/05 (integritat de cobertura i procedència), sense canviar cap decisió funcional o fiscal.

## Defecte i evidència canònica

El mètode `Uc023InstallmentEvidenceInspector::hasMatchingOperationalEvent` validava `REGISTER_INSTALLMENT_PAYMENT`, `INSCRIPCIO`, `SOURCE_ID`, `UUID_PAYMENT`, `UUID_FACTURA` i estat `RECORDED|REUSED`, però **no contrastava els dos efectes persistits**. Una fila amb `STATUS=REUSED` i `ECONOMIC_IMPACT=PAYMENT` podia passar el diagnòstic, encara que significaria atribuir diners nous a un replay; igualment un `RECORDED` sense `PAYMENT`, o un esdeveniment amb impacte fiscal inesperat, podia semblar coherent.

El servei canònic **ja integrat en main**, `InstallmentPaymentAuditTrail::succeeded` (Git blob `12be36d80ac5a584a84c7f14da5fa7c9eb6b497c`), persisteix literalment:

| Cas | STATUS | ECONOMIC_IMPACT | FISCAL_IMPACT |
| --- | --- | --- | --- |
| Nou CHARGE enregistrat | RECORDED | PAYMENT | NONE |
| Replay idempotent sense nou diner | REUSED | NONE | NONE |

La correcció és una exigència de coherència amb aquest escriptor existent, **no una definició d'un nou estat fiscal**.

## Canvi real

En la mateixa PR #1145, el mètode `hasMatchingOperationalEvent` de `sif/src/Service/Uc023InstallmentEvidenceInspector.php` verifica ara exactament les dues parelles d'estat/impacte, a més dels identificadors i l'impacte fiscal `NONE`. Conserva el recorregut **de totes** les files `REGISTER_INSTALLMENT_PAYMENT` del mateix UUID, amb replays coherents permesos i contradiccions que retornen `false`. Les files d'altres pagaments o operacions no s'utilitzen per acreditar la seleccionada.

El CLI existent ja inclou `FISCAL_IMPACT` i `ECONOMIC_IMPACT` al SELECT; s'ha afegit una verificació de font a `ManualInstallmentPaymentEvidenceScriptTest` per preservar aquest contracte. El seu `has_operational_event=false` entra en el resultat `REVIEW_REQUIRED` i el procés read-only retorna exit no zero. **No hi ha cap canvi a** `InstallmentPaymentAuditTrail`, al writer de pagaments, F1, idempotència, fact_rels, DDL o banc.

## Regressions i estat

- Runner d'inspector `sif/tests/run-uc023-evidence-inspector-pure.php`: incorpora vuit vectors nous i corregits els fixtures de `RECORDED/REUSED` per reflectir l'impacte canònic. **59 casos definits**, **no s'han executat els 59 en checkout complet en aquest torn**.
- Execució real aïllada PHP CLI 8.4.24: `php -l` d'una classe amb el mètode exacte PASS; **16 PASS / 0 FAIL**, exit 0. Mètode Git blob `018c3a51adf64b684602c49734cd1afb9e12239b`, contrastat byte a byte amb el fragment PHP executat per `git hash-object`.
- Proves: cobrament/replay coherents, replays múltiples, impactes absents i inconnexos, efecte fiscal aliè, replay que cobra dues vegades, contraccions en segona fila del mateix UUID i exclusió d'altres operacions/pagaments.
- **Límits:** només s'ha executat el mètode real en harness sintètic; no un checkout complet ni PHP CLI original+PDO, MySQL8, dues sessions, HTTP/HMAC, banc, AEAT, PDF/QR, SMTP, DEV/PRE/PROD ni CI acreditada.

## Compatibilitat amb altres fronts

#929 continua propietària de l'handoff de primera F1 manual i de la font bancària independent encara sense provisió/aprovació; #903 de les rutes INTRANET, projecció WEB i outbox; #1022 dels diagnòstics SQL, i les PR fiscals #1083/#1067 de l'emissió canònica. L'emissor manual nou, encara pendent, necessitarà una auditoria específica coherent amb el seu impacte fiscal; aquest diagnòstic **no l'autoritza** ni li imposa silenciosament el contracte dels cobraments de F1 ja emesa.

**Estat global:** UC-023 PARCIAL / NO-GO, sense merge, migració, activació de flags, dades reals, secrets, FTP ni desplegament.
