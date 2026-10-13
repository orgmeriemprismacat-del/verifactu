# UC-006 — Connector administratiu del pagador escolar, Work 12/10/2026

Decisió: [DEC-UC006-ESCOLA-ADMIN-2026-10-12](../../../00-control/01-governanca/DEC-UC006-ESCOLA-ADMIN-2026-10-12.md). Seguiment #679/#702/#741. #775 fusionada amb `12222b64633c4168590d0fa8c259ebfc664e2d30`, després de 13 proves pures i lint. #790 reconciliada contra main amb pares reals, sense force i preservant les altres integracions.

## Correccions verificades

1. `RedsysGroupPaymentIntentService`: el guard i `$linkedInvoice` eren dins d'un comentari amb `\\n` literals. Restaurats com a codi executable. La regressió usa `token_get_all(TOKEN_PARSE)` i exclou comentaris; `php -l` per si sol no detectava aquest defecte funcional.
2. `GroupSchoolDebtPreviewBoundaryTest`: interpolació de variables a les cadenes de cerca provocava un error de sintaxi i una cerca incorrecta. Corregida sense relaxar assertions.
3. `GroupSchoolDebtReadModelTest`: la fixture de duplicat assignava el mateix ID que ja hi havia; ara crea un duplicat real. El model productiu ja rebutjava duplicats i `NOT_ISSUED`.
4. Guard durable: ara aplica el mateix abast de BD aïllades DEV/TEST que el servei de commit; les fixtures `sif_dev_*` tampoc poden perdre el bloqueig quan s’apaga el flag. Regressió específica PASS.
5. Hash de família: ordenació explícita dels links i dels bloquejos de font per evitar diferències d'ordre SQL amb dades equivalents.

## Circuit implementat a la branca

- Pàgina `intranet/facturacio-sif-pagador-escola.php`: grup per UUID/IDPAG, escola/referència administrativa, versió i evidència; mostra pendent per inscripció, cobraments anteriors i historial. Cap dada fiscal en URL.
- AJAX `intranet/ajax/facturacio/sifPagadorEscola.php`: sessió existent, edició de facturació, rol financer, origen AJAX i CSRF amb caducitat de dues hores. Confirmació explícita abans de commit.
- `SifInternalApiClient::manageGroupSchoolPayer` i `SifPaymentLinkAdminService`: reutilitzen HMAC i transport HTTPS sense redirecció; deneguen PAYMENT_CHANNEL, PRE/PROD, resultat estranger o incomplet i qualsevol resposta cobrable inesperada.
- API SIF POST `/api/groups/school-payer.php`: HMAC/replay guard, rol financer i BD DEV/TEST; accions `preview`, `commit`, `history`. Actor sempre de la signatura, imports i conciliació sempre de la BD. Payload desconegut/actor/import/hash d'evidència aportat pel navegador: rebutjat.
- `GroupSchoolAdministrativeDecision`: empremta del text/referències/versió i actor autenticat. És evidència d'una decisió administrativa registrada, **no** comprovació bancària ni dictamen fiscal.
- Commit: revalida el registre administratiu i el snapshot sota els locks existents; persisteix decisió i assumpció amb cancel·lacions/revocacions dins la mateixa transacció SIF. Els rebuts/F1/lots originals no es reescriuen.
- Historial: retorna imports del snapshot original, explícitament **no** saldo corrent recalculat. No deduir que l'import original continua pendent després d'altres moviments.
- Migració additiva `2026_10_12_000016_group_school_administrative_evidence.sql`: JSON de la decisió a la taula de #790. Les files prèvies queden NULL; no es fabrica evidència antiga.

## Proves executades

PHP 8.3.6 local, PDO i tokenizer:

```bash
php sif/tests/run-school-payer-takeover-pure.php
php sif/tests/run-school-payer-assumption-pure.php
node --check intranet/js/sif-school-payer-admin.js
```

- Regressions existantes de fraccionament: 14 PASS del planificador de grup i 6 PASS del guard de lots; la suite d’assumpció inclou també 13 regressions del rebut mixt, amb 80+60+60, factura preemesa 200→80 i cobertura mixta 30+20. Són proves pures: no creen factures ni acrediten el callback real. Una fixture mixta anterior s’ha corregit indicant els 20 EUR ja cobrats a A abans d’atribuir 80 a A i 20 a B; el guard no s’ha relaxat.
- Preflight pur: **13 PASS / 0 FAIL**.
- Suite d'assumpció: **61 PASS / 0 FAIL**, incloent actor/evidència, precisió, replays, guards, substitució de CHARGE amb mateix import, canvi d'escola/versió/decisió, rol lector, PAYMENT_CHANNEL, resposta amb abast estranger i PRE/PROD.
- Lint: **59 PHP** inspeccionats localment, incloses fonts/dependències recuperades; sense errors. Això no és un checkout complet ni la suite completa del repositori.
- Smoke CLI dels accessos desactivats: **5 PASS** (pàgina GET 503; AJAX POST 503/GET 405; API POST 503/GET 405), sense formulari ni CSRF exposats.
- JavaScript: sintaxi PASS; navegador/sessió/HTTP real no executats.
- MySQL **8.0.46** local: els 77 SQL de migració de la branca, inclosos 000015 i 000016, s'han executat durant inicialització en una BD sintètica. Cap error SQL; esquema creat amb 107 taules. És **compatibilitat DDL en esquema buit**, no execució del runner/ledger de migracions, ni prova de dades històriques, transaccions PHP o concurrència.
- Servidor MySQL ordinari: bloquejat pel runtime en crear socket UNIX (`Operation not permitted`). No hi ha execució de dues connexions PDO/MySQL ni rollback/locks reals d'aquests serveis. No presentar inicialització DDL com a PASS del circuit financer.
- Actions de #775: job sense passos retornats; log BlobNotFound 404. No comptat com a PASS.

## Bloquejos concrets

1. **Codi pendent:** nova autorització PAY escolar, confirmació de facturació vinculada al responsable/versió, intenció signada, worker de cobrament sobre N F1 originals, outbox i sincronització completa. `can_start_redsys=false` sempre en aquest connector.
2. **Codi pendent:** reconciliador #702 per canvis A→B→C, baixes, devolucions, compensacions, crèdits i rectificatives. Aquest lector restrictiu continua 409; no inventa saldos a partir de PAGAMENT WEB.
3. **Autoritat escolar/catàleg:** la referència de l'escola és una decisió de l'operador financer, no una escola trobada/validada en un catàleg central SIF. Connectar la selecció al registre autoritatiu d'entitats abans d'activar el flux operatiu complet.
4. **Infraestructura/proves:** MySQL dues connexions amb callback/cobrament competint contra assumpció; rollback després de cada fase; migracions sobre còpia històrica; HTTP HMAC/CSRF/session; Redsys TEST i navegador.
5. **Fiscal extern:** quan es vol factura a l'escola en lloc d'una F1 particular, resolució/rectificació fiscal explícita abans d'una emissió nova.

No tancar #679/#702/#741. No declarar #790 GO de cobrament, ni activació PRE/PROD. Aquest lot no executa FTP/phpMyAdmin al hosting ni activa flags. La presència del formulari no elimina els bloquejos.
