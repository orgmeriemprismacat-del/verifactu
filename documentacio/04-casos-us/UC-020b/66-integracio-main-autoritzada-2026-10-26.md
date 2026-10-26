# UC020/020a–d · Integració preparada; confirmació d’execució pendent

La responsable pregunta «podem integra la branca en el main doncs?». [DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04](../../../00-control/01-governanca/DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04.md) queda **PENDENT DE CONFIRMACIÓ EXPLÍCITA D’EXECUCIÓ**. La interpretació inicial d’autorització de merge ha estat rebutjada per la revisió automàtica d’aprovació: la prohibició inicial de merge no es considera inequívocament anul·lada per aquesta pregunta. **RECTIFICADA PER aquesta anotació** la qualificació anterior «autoritzada». Cap merge executat, cap bypass intentat. La candidata és concreta, revisable i provada; no falta desenvolupament per demanar aquesta confirmació.

## Resultat combinat revisat

Candidat anterior `2ea7c95bbe0a51aee86636b8688a24b8193c01ca`; main entrant `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`; reconciliació i codi combinat provat **`e4bc667a66c6e3195f432cbd19a29672d7219fcc`**. El codi funcional del dossier65 es conserva amb els canvis nous de main UC013/074/086, no es fusiona sobre la base antiga `33f16191…`.

- Conflicte de registre de decisions resolt conservant les dues aportacions i les decisions vigents.
- Conflicte de `EnrollmentFundMovementRepository::insertOrReuseInternalTransfer`: es conserven SOURCE/DESTINATION invoice scopes, validació conjunta i la persistència/procedència de main; després de validar, es pren el mutex/fence documental d’UC020b abans del primer accés al moviment. El delta respecte del repositori de main continua sent les quatre crides a la barrera, sense perdre la nova funcionalitat.
- `InvoiceService` conserva els canvis d’auditoria UC086 i la barrera UC020b. Manifest preservat per unió; tots els paths físics SIF presents i cap duplicat. La comprovació completa dels paths entrants i els quatre fitxers adaptats consta al JSON.
- UC107, UC130, ACUM0/1, decisió -03, retenció i no reacceptació preservats. No es torna a obrir una decisió de negoci ni s’atribueix desplegament a la fusió de codi.

## Proves natives sobre el resultat combinat

PHP8.4.27 amb `--network none`, `SIF_ENV=test`, sense credencials de negoci; Node24.19.0. Sense migracions ni consultes a dades reals.

| Ordre/bateria | Resultat |
|---|---|
| `php sif/tests/run-uc020b-offline-suite.php` | **46/46 runners PASS**, provider/lliurament/fence **117** |
| `php sif/tests/run-uc020-integration-offline-suite.php` | **16/16 PASS**, preview **66**, saldo **67**, propietats **4000** |
| 12 runners UC116, llista adjacent | **12/12 PASS** |
| 7 regressions bancàries/UC116/UC130, llista adjacent | **7/7 PASS**, custòdia UC112 **262** |
| Node, llista/output adjacent | **27/27 PASS** |
| `php sif/tests/run-payment-audit-tests.php` | **43 PASS / 0 FAIL** |
| `python3 sif/tests/run-payment-audit-entrypoints-no-db.py` | **66 entrypoints inventariats**, cap desconegut |
| 5 runners UC013/UC074, llista adjacent | **5/5 PASS**, proves explícitament offline |
| `php -l` de cada PHP del delta respecte del main entrant | **187/187 PASS** |

[Evidència de revalidació](../../05-proves-i-evidencies/UC-020b/2026-10-26-authorized-main-integration/provenance-and-results.json): SHA dels 187 PHP, logs, hash dels logs i preservació dels canvis entrants. Les bateries de llistes s’executen com al dossier65 amb un procés independent per fitxer; no es proven doubles com si fossin concurrència MySQL.

## Execució de la fusió i estats

Aquest dossier es versiona abans de l’operació. La fusió només es considera executada quan GitHub confirma **merged=true** per [PR #1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317), amb SHA de capçalera esperat i sense bypass de proteccions. La PR i [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304) conserven el resultat/commit de la fusió i la verificació posterior del document a main. No hi ha reviews ni fils oberts de GitHub en la comprovació inicial; no s’ha creat una aprovació artificial. GitHub Actions no es presenta com a CI superada.

La incorporació a main fa canòniques les decisions i el desenvolupament consolidats; les referències «només en branca/no a main» dels dossiers 60–65 continuen sent fotografies històriques dels seus SHA, no un bloqueig operatiu nou.

**Continuen pendents i separats:** dades antigues reals i reconciliació condicional; configuració/grants efectius, MySQL/concurrència/CAS/COMMIT; HTTP/HMAC/TLS/navegador; SMTP sink, Redsys sandbox, factura/PDF/QR/AEAT; storage i eliminació/restauració reals. Cap DDL, flag/grant operatiu, SMTP/banc/AEAT real, FTP o desplegament executat. #1304 resta oberta per aquests pendents.
