# UC-025/025a — Frontera de codi, composició i paquet PAY

**Data del tall:** 21/10/2026. **Estat:** treball propi desenvolupat en PR #916 DRAFT, NO-GO d'integració i d'entorn. No es reobre codi legacy ni s'autoritza cap merge, rebase, FTP, DDL, flag, transacció econòmica o desplegament.

## Sha i propietat dels fronts

| Font | SHA consultat | Estat |
| --- | --- | --- |
| `main` actual al tancament d'aquest dossier | `bf492db536817dd200d075a8308df656cd75fb84` | mutable; les millores posteriors s'han de reconciliar |
| PR #916 UC-025/025a, pare d'aquest dossier | `d6520bea74af33a3ac3b7a460c665acc29ab1292` | DRAFT, no integrada |
| PR #927 UC-086 | `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` | DRAFT, propietària de l'auditoria causal |
| PR #976 UC-016/GRUP i empaquetat | `867c5d09e0d1ef12c3e39253031fc77a03b7d461` | DRAFT, propietària del manifest de release |

`AGENTS.md`, DEC-GOV-2026-10-11-01, DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 i DEC-FRAC s'han consultat en el lot. `original/` i `codi-drive/` són fonts històriques no modificades. Els dossiers 00–17 es conserven amb `SUPERADA PARCIALMENT` quan ha canviat el criteri.

## Recorregut propi implementat en #916

- Intranet GET `/facturacio/conciliacio-tpv/` i POST `/ajax/alumnes/analitzarFitxerTPV.php`: sessió, rols/ACL, same-origin, CSRF, revisió stable per actor; parser CSV de 13 columnes i custòdia SHA-256 privada sense overwrite.
- Canal intern signat POST `/api/payments/reconcile.php`: codi endpoint propietat de #927; el servei propi `TpvReconciliationService` normalitza files, ordena registres, comprova actor/idempotència i compara Redsys amb SIF. Mètode i canal del pagament han de ser tots dos `REDSYS`; identitat IDPAG i suma d'assignacions exacta abans de `MATCHED`.
- Intranet GET `/facturacio/comprovar-idpags/`, POST `/ajax/alumnes/comprovarIdpags.php`, API SIF `/api/payments/idpag-inspection.php` i serveis propis `IdpagInspectionService/Repository`: lectura entre BDs WEB i SIF per connexions diferents; paginació i snapshots amb IDPAG numèric segur per JS i cadenes per valors majors; cap lectura bancària com a liquidació confirmada.
- La UC continua exclusivament **diagnòstica**: els camps `creates_payments`, `creates_invoices` són falsos; l'import del fitxer i un `MATCHED` no autoritzen registre, devolució, emissió o reparació de cobraments.

## Matriu de procedència resumida

| Fitxer o lot | Classificació | Acció |
| --- | --- | --- |
| `sif/src/Repository/TpvReconciliationRepository.php` | ja consolidat a main | conservar |
| `sif/src/Service/TpvReconciliationService.php` | adaptat, només a #916 | reconciliar les millores amb main abans de fusionar |
| `intranet/TpvStatementParser.php`, `TpvStatementEvidenceStore.php`, `TpvReconciliationUpload.php` i HTTP/UI/AJAX | adaptats de codi-drive o nous en #916 | promoció pendent d'integració; no copiar legacy literal |
| `sif/public/api/payments/idpag-inspection.php`, `IdpagInspectionRepository.php`, `IdpagInspectionService.php` | nous en #916 | promoció pendent d'integració |
| `sif/public/api/payments/reconcile.php`, `TransactionRunner.php`, `PaymentActionGateway.php`, `PaymentActionEventRepository.php`, `CommitOutcomeUnknownException.php` | propietat #927 | no duplicar ni editar dins #916 |
| Manifest `sif/config/pay-domain-deployment.json` i construcció/release | propietat #976 | no modificar dins #916 |
| Fitxes/UML `documentacio-pendent-validacio` | històrics no revalidats com a executables | conservar, no promocionar automàticament |

## Bloqueig de composició de release comprovable

El manifest de la #976 `sif/config/pay-domain-deployment.json` (blob `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`) i el de main revisat (blob `5472b4dcab7afdc9d0f47d026742b43758fb6b7d`) **contenen** `src/Database/TransactionRunner.php`, `src/Service/PaymentActionGateway.php`, `src/Repository/PaymentActionEventRepository.php`, `src/Repository/TpvReconciliationRepository.php` i `src/Service/TpvReconciliationService.php`, però **no declaren** les quatre dependències següents:

- `public/api/payments/idpag-inspection.php` (de #916)
- `src/Repository/IdpagInspectionRepository.php` (de #916)
- `src/Service/IdpagInspectionService.php` (de #916)
- `src/Exception/CommitOutcomeUnknownException.php` (de #927)

És un **gap condicionat**: aquests fitxers s'han d'incloure quan la composició de codi sigui autoritzada i validada. La candidata #976 no pot atribuir-se la funcionalitat UC-025a ni la compatibilitat final #927 sense incorporar-los. Informar el front propietari, no crear un segon manifest o PR competidora.

## Evidència i proves

**PASS executats el 21/10**: 26/26 validacions IDPAG del runner exacte en classe PHP productiva; 14/14 assercions de dues pàgines, JSON, snapshots i dues connexions PDO sintètiques només SELECT amb el servei i repositori productius byte-idèntics. PHP 8.4.24, 5 lints focalitzats i una prova de `JSON.parse` Node PASS. [Evidència JSON](../../05-proves-i-evidencies/UC-025/2026-10-21-idpag-js-safe-offline.json).

**Tests nous de la mateixa #916 sense PASS executat**: `TpvReconciliationContractTest::testNonRedsysPaymentCannotBecomeMatchedByOrderAmountAndIdpag`, `run-uc025-payment-origin-no-db.php` i la nova prova SQLite de cursor JS. Cal executar el runner del servei complet quan es disposi del checkout/entorn adient. Els PASS antics en un mètode extret no s'atribueixen a l'execució d'aquesta correcció.

**NO EXECUTAT expressament**: unitat PHP completa, MySQL 8/locks/replay, HMAC/anti-replay i sessió empresarial, DDL/permisos WEB/INTRA/SIF, comprovació de la propietat física del banc/export real, navegadors/hosting, composició real amb #927 i builder de #976. La prova d'IDPAG persistent/cutover continua a issue #887.

**Criteri de sortida de branca:** codi propi UC-025/025a revisat i documentat, però el GO de fusió/deploy depèn de la integració selectiva (sense sobreescriure main), de resoldre el paquet dels propietaris, i de proves de runtime i entorn diferenciades. Cap informe substitueix aquests gates.
