# UC-049 · Reconciliació amb main i validació segura de PREVIEW (26/10/2026)

> **ESTAT: implementat i provat parcialment en PR #1188 DRAFT; NO INTEGRAT A MAIN; NO-GO d'enviament.** Aquest dossier amplia 01–16 i deixa els resultats històrics intactes.

## 1. Branca UC-049 actualitzada a main sense fusionar-la

El `main` havia avançat 32 commits fins a `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` des de l'antiga base `175bb506144a2b13223f310a83e5a79e8eb4536f`. La comparació va confirmar que els **54 paths** propis de la PR #1188 eren afegits independents, sense col·lisions amb els 154 paths modificats a `main` en aquell interval.

- Es va preservar l'antic capçal `39ea793df367ca052379691e7625471fa75f3b61` a `archive/uc049-before-main-refresh-20261026-39ea793d`.
- Es va construir un arbre Git nou sobre l'arbre de `main`, superposant-hi **els 54 blobs revisats byte-idèntics**; comprovació explícita sense truncament, cap path absent, i rutes canòniques `sif/` preservades.
- Commit de reconstrucció: `8386c5046b7b7d5581b182ee3676646637dcee53`, únic pare `main@c9cea286`; moviment de la branca amb compare-and-swap respecte de l'antic HEAD.
- Verificació posterior amb la referència GitHub de PR i compara `main...branch`: **1 ahead / 0 behind / 54 paths** just després de la reconciliació. Els commits nous d'aquesta continuació s'afegeixen al damunt d'aquesta base.

No és un merge a `main`, ni un deploy, ni una certificació funcional de la PR.

## 2. Defecte: l'auditoria no validava tota la resposta privada

El servei `Uc049PreviewAuditService` comprovava UUID, hash, `send_allowed=false` i altres estats, però no tots els camps de resum que l'endpoint HTTP acaba retornant. Un resum intern malformat podia arribar a `PREVIEW/ALLOWED` sense haver validat el camp `fiscal_contact_evidence`, l'estat de la relació o l'absència de salts de línia a l'assumpte.

**Correcció en branca:** classe pura nova `Uc049PreviewSummaryPolicy::assertSafe()`, cridada dins del `try` de `Uc049PreviewAuditService::inspect()`, *abans* d'append `ALLOWED`. Permet únicament:
- `fiscal_contact_evidence`: `NO_OPERATOR_CONFIRMATION_RECORD` o `UC069_OPERATOR_SNAPSHOT_CONFIRMED`; `NOT_EVALUATED` no és admès com a prova de l'endpoint HTTP signat.
- `relation_scope` i `reason`: parelles exactes `SINGLE_ENROLLMENT_UNVERIFIED/VERIFIED_RECIPIENT_EVIDENCE_MISSING` i `COMPLEX_REVIEW_REQUIRED/COMPLEX_FISCAL_RECEIVER_SCOPE`.
- `document_integrity_verified=true`; assumpte de text no buit, 180 bytes màxim i sense CR/LF/NUL; text de resposta no buit, 1000 bytes màxim i sense NUL.
- `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false` sense excepcions.

Una resposta malformada provoca `409`, tractat dins el bloc que afegeix terminal `FAILED` a `fiscal_document_access` després de `REQUESTED`, i no s'exposa a HTTP. La implementació no crea cap token, SMTP o outbox.

## 3. Proves realment executades

**PHP natiu 8.4.24**, classes i test reproduïts amb el mateix SHA de GitHub en l'arbre de QA:
- `php -l sif/src/Service/Uc049PreviewSummaryPolicy.php`: sintaxi correcta.
- `php -l sif/tests/run-uc049-preview-summary-pure.php`: sintaxi correcta.
- `php sif/tests/run-uc049-preview-summary-pure.php`: **27 PASS / 0 FAIL**. Inclou estats correctes i mals estats de confirmació, falsos permisos SMTP/outbox, nom de relació/reason inconsistents, arrays, CRLF/NUL i textos massa llargs.
- Reexecutada la regla anterior `run-uc049-immutable-receiver-equality-pure.php`: **15 PASS / 0 FAIL**.

Les suites CJS de contracte sobre blobs Git exactes s'han interpretat en **V8 amb shims de lectura en memòria**, no en Node natiu: 37 de frontera documental + 21 API + 26 auditoria = **84 PASS / 0 FAIL**. No sumar aquests valors a les proves natives PHP com si provessin el mateix comportament.

[Evidència SHA, mètode i límits](../../05-proves-i-evidencies/UC-049/2026-10-26-main-refresh-preview-policy-native.json).

## 4. Suite offline i release

La suite `sif/tests/run-uc049-offline-suite.cjs` incorpora la nova classe i runner PHP. La seva llista actual preveu **34 subprocessos**: 8 lints de serveis/endpoints + 8 lints de proves + 8 runners PHP + 5 sintaxis Node + 5 contractes Node. **Aquesta suite completa encara no s'ha executat.**

El test del manifest PAY exigeix ara **8 rutes runtime UC-049** després d'afegir la classe de validació. Cap s'ha integrat encara al manifest compartit de `main`; el propietari continua sent #976. La prova estricta de release és **NO-GO**.

**PENDENT**: autorització externa verificable per a cada receptor fiscal, productor idempotent d'enviament/reenviament connectat a l'outbox UC-058 (#969/#1020), proteccions PACK #976 i GRUP #1017, proves natives de l'auditoria completa, ALTA+PDF, MySQL, HMAC HTTP, QR, SMTP QA, FTP i desplegament. Els mateixos flags PREVIEW/SMTP continuen OFF.

**NO s'ha fet**: merge a main, DDL, FTP, desplegament, enviament real, activació d'entorn o publicació de PDF a tercers.
