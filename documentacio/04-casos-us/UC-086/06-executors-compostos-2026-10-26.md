# UC-086 · Execució econòmica de canvi de curs i baixa

26/10/2026. Continuació de **DEC-UC086-IMPLEMENTACIO-2026-10-26-01** i
DEC-FRAC-2026-10-11-05, segons l'encàrrec «continua» al
[registre canònic](../../../00-control/01-governanca/registre-decisions.md).

## Buit reproduït i abast

Un `economic_complete` amb HMAC vàlid i rol insuficient a l'API de canvi de curs
retornava 403 amb **zero events de pagament**. L'execució podia combinar traspàs,
crèdit, devolució i compensació amb transacció pròpia, sense el terminal UC-086.
L'API de baixa també cridava directament el seu executor.

| Entrada | Acció auditada | Frontera nova |
| --- | --- | --- |
| `course-changes/manage.php`, `economic_complete` | REALLOCATE | Petició, autorització, execució econòmica i terminal. |
| `enrollment-cancellations/manage.php`, `execute` | CANCEL_OPERATION | Petició, autorització, propietari del cas, validació/evidència, decisió i terminal. |

La resta d'accions d'aquests routers es preserven. No s'estén aquesta prova als
executors específics USOC, promocions ni a tot caller directe de domini.

## Transacció i recuperació

`CompositePaymentActionService` usa el gateway existent. REQUESTED és durable
abans dels permisos i les comprovacions del comandament; el resultat terminal
comparteix commit amb els efectes econòmics i l'estat del cas.

Els dos executors incorporen `executeInTransaction`; el comandament de canvi de
curs incorpora `completeEconomicInTransaction`. Aquestes entrades exigeixen una
transacció activa i no fan BEGIN, COMMIT ni ROLLBACK del caller, tampoc en cas
d'excepció. Les entrades antigues `execute`/`completeEconomic` continuen posseint
la seva transacció i compartint la mateixa implementació de negoci.

En la baixa auditada es bloqueja el cas en la lectura inicial. La reconciliació
de fons que abans podia fer un commit separat participa ara en la transacció del
gateway. Si falla el terminal, es reverteixen també els lots que aquesta fase
acabava de reconstruir des d'assignacions SIF, el crèdit, la procedència i la
decisió del cas. El cobrament original ja confirmat es conserva.

Una baixa que encara requereix revisió retorna el mateix estat comercial, però
el terminal és **PARTIAL**. Sense terminal durable tampoc es confirma aquesta
decisió pendent. El replay d'una execució aplicada produeix **REUSED**, sense un
segon retorn, crèdit o traspàs.

## Traça i regles preservades

La resposta comercial es retorna sense afegir-hi els camps de control del ledger.
El changeset conté scope, ID del comandament, estat i una selecció de UUIDs dels
efectes. No s'hi copien decisions completes, dades fiscals personals, notes,
referències bancàries o evidència del retorn. En replay de canvi de curs es
recuperen només aquests identificadors de les execucions persistides als moviments.
Un UUID de pagament representatiu també s'enllaça al camp corresponent del terminal.

Es conserven rols HMAC, propietari de la baixa, evidència fiscal exigida,
confirmació externa de devolució, imports, claus econòmiques i procedència dels
fons. No s'implementa cap productor nou de classificació NO_FISCAL_EFFECT ni
s'aprova cap regla fiscal. La classificació fiscal preexistent dels tests és
**una fixture sintètica**, no evidència d'aprovació o d'ús en un entorn real.

El manifest PAY declara el nou adaptador. El contracte de dependències de release
UC-003 també l'exigeix; no s'ha construït ni desplegat cap paquet.

## Regressions i compatibilitat

`CompositePaymentAuditTest` aporta **9 mètodes** amb HTTP/HMAC/MySQL locals:

- Denegació de rol i indisponibilitat de REQUESTED en les dues APIs.
- Retorn de canvi de curs: rollback de REFUND, claim extern, traspàs/procedència,
  estat i journal operatiu si falla el terminal; recuperació i replay sense duplicar.
- Baixa amb crèdit: rollback també de la reconciliació prèvia de fons; recuperació
  posterior amb un sol crèdit i reús del mateix UUID.
- Revisió pendent: PARTIAL durable o rollback de l'estat REVIEW_REQUIRED.
- Conservació del propietari original i rebuig d'evidència fiscal inexistent.
- Participació explícita en transacció: cap commit/rollback del caller, incloent
  l'error de devolució sense evidència; es refusa ús sense transacció activa.
- Compatibilitat de l'entrada antiga de baixa que posseeix la transacció.
- HMAC invàlid: 401 sense atribuir cap event de pagament.

Els triggers de fallada afecten només INSERT seleccionats al ledger de la BD
prescindible i es retiren en `finally`. Es verifica que no en queda cap al final.
Les respostes i la traça de retorn també es comproven per absència de dades bancàries
i identificació fiscal personal.

S'han executat també els **19 tests previs del comandament de canvi de curs** i
els **5 del preview de baixa**. La primera passada tenia nou errors de compatibilitat
que es van reproduir amb els executors anteriors muntats en un contenidor separat:
vuit fixtures enviaven un canal de pagament `TEST` invàlid i una expectativa cercava
el vell alias `BANK_REF` en lloc de la clau escrita `BANK_REFERENCE`.
En corregir el canal, dues fixtures de rebuts diferents exposaven també el mateix
DS_ORDER heretat del fixture base. Ara cada rebut té ordre propi i canal INTRANET;
l'expectativa verifica la clau canònica. Es conserven els tests negatius de drift
de saldo i conflictes; no es relaxa cap validador per superar-los.

| Comprovació | Resultat |
| --- | --- |
| Unitats d'auditoria/transaccions | 43 PASS, 0 FAIL |
| Runner MySQL/HTTP/CLI i contractes de productors | 145 PASS, 0 FAIL |
| Composició UC-002/023 | 22 controls correctes |
| Sintaxi PHP modificat/nou | 77 fitxers correctes |
| Contracte UC-003, paritat PAY i `git diff --check` | PASS |

Les dues primeres suites sumen **188 mètodes diferents**: 155 del tall anterior,
9 de nous i 24 regressions existents incorporades al runner. Els contractes de font
no es presenten com proves bancàries E2E. PHP 8.4.27, MySQL 8.4.13 i 109 migracions
en una xarxa interna Docker, sense ports publicats.

```sh
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
php sif/tests/run-uc002-uc023-composition-no-db.php
php sif/tests/run-uc003-release-manifest-contract.php
node sif/tests/run-pay-main-manifest-parity-no-db.cjs
```

[Resultats, baseline de compatibilitat, hashes i logs](evidencia-executors-compostos-2026-10-26.json).
Els talls previs es conserven. Aquesta nota amplia el límit d'operacions compostes
del [tall HTTP anterior](05-validacions-http-2026-10-26.md) per a les dues entrades
identificades, sense convertir-lo en cobertura universal.

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT** en aquest abast. No s'han fet
proves de banc, Redsys, AEAT, SMTP o hosting, ni activació, merge o desplegament.
