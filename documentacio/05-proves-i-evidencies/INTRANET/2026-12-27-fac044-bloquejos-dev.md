# FAC-044 / UC028 — bloquejos de codi abans de DEV

Data: 27/12/2026. Baseline inicial main `05a8c2afa0f9d4c21be783f114cbfae02f1bd283` (#2425); reconciliada amb main `07d1a5788f80a6e8e8f2c15dd8c461876a988ee2` (#2426) i després `8f50a2c6b065ebd4b23dcfbaae334b1fbcce5a79` (#2427, preservat el productor fiscal natiu i la partició exacta). [Decisió](../../../00-control/01-governanca/DEC-INTRA-FAC044-BLOQUEJOS-DEV-2026-12-27-01.md).

## Bloquejos resolts en codi

| Bloqueig | Correcció | Evidència local |
|---|---|---|
| Paquet PAY incomplet (105 rutes PHP/SQL absents del manifest base, 98 de l'efectiu amb els deltes) | Closure canònica de src, public/api i migrations, set scripts operatius de devolució i exemple privat de propietari, sense la comanda emissora independent | Inventari efectiu: 1.973 fitxers declarats, 1.657 PHP/SQL crítics, 0 fonts inexistents, 0 omissions, 0 comandes absents o fonts prohibides |
| Noms de migració sense seqüència numèrica i declaració de bootstrap/seed prohibida | Allowlist de cinc rutes exactes, sense alterar-ne els noms; bootstrap/seed fora del paquet FTP, fonts originals conservades | Generació real del paquet WEB/PAY amb layout public, 3.917 fitxers, readyToActivate=false, containsSecrets=false, missingRuntimeDependencies=[] |
| UC116 DDL històrica MySQL 8: DROP/ADD FK homònima | Runner conserva SHA original, aplica una sola ALTER amb un nom FK diferent, preflight compatibilitat exacta de l'enllaç; test natiu de DB afegit | PHP lint PASS; test MySQL 8 pendent, no executat a DEV. El SQL original no es reescriu ni es torna a aplicar sobre una migració acreditada |
| Entrada DEV: shell compartit amb ternari no tancat, corregit a #2426 | Integració del main concurrent, no una segona versió del shell | PHP lint, render real del títol FAC044 PASS; test existent de sessió compartida 24 controls amb fixture PASS |
| Conservació només simulada en absència del propietari | El botó només apareix si hi ha propietari natiu disponible i les garanties existents; avís de la reserva intacta | Quatre tests JS existents de workflow/projecció/recuperació/incidències PASS (fixtures, no operacions financeres) |

PHP 8.4.29: validació de sintaxi dels 1.750 PHP de l'inventari PAY i 675 PHP d'Intranet (fonts presents en checkout), PASS. Node: sintaxi de JS i builder PASS. Diff check PASS. Paquet generat localment, no transferit ni executat. Després de reconciliar #2427: test productor fiscal natiu (20 asserts PASS) i partició exacta històrica (8 asserts PASS), fixtures existents.

## Límits de verificació

D'una passada de 73 scripts PHP locals de devolucions/UC028, 64 van passar inicialment i 9 van fallar; després de #2426 el test de sessió DEV és PASS (65/73). Queden 8 suites preexistents no verdes: `fac044-owner-composition.php` (doble sense mètode nou), `pending-refund-bank-receipt-sqlite.php` (metadata MySQL absent), `pending-refund-{direct-reuse,partial-transfer,reserved-transfer}-sqlite.php` (fixtures sense lock transversal), `run-uc028-refund-notification-no-db.php` i `run-uc028-refund-transaction-no-db.php` (PDO no inicialitzat), `run-uc028-workflow-no-db.php` (doble sense SELECT del journal de reserva). No es retiren controls, no es fan passar amb simuladors ni es presenten com a proves físiques. Cal adequar/verificar aquestes suites amb el contracte vigent i executar la integració real MySQL 8.

La preparació automàtica UC071 segueix exigint el propietari acadèmic real, les connexions centralitzades i la disponibilitat de la configuració privada i del camí compartit que consumeix l'adaptador; no s'ha substituït cap servei. Les operacions amb procedència ambigua retenen les reserves i REVIEW; no s'inventa atribució fiscal ni monetària. No s'han verificat l'estat físic de les BDs, l'HTTP autenticat del hosting, les claus, els propietaris independents, TPV, AEAT, Moodle o SMTP. Cap moviment, rectificativa, comunicació ni escriptura de BD executats. La migració UC116 corregida pel runner s'ha de validar amb MySQL 8 abans d'aplicar i no s'ha de canviar el SHA històric en el ledger.

**Estat:** implementació d'aquests bloquejos, codi i paquet local verificats; verificació funcional integral i entorns NV, NO GO operatiu. Cap flag modificat, cap cron configurat, sense simulacions en el circuit ofert.
