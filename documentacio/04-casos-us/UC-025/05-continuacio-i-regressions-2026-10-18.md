# UC-025/025a — continuació executada i regressions · 18/10/2026

**Estat: CODI DESENVOLUPAT EN LA PR #916 / NO-GO D'INTEGRACIÓ I D'ENTORN.**

## Tall i propietat

- `main` revisat: `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` (GitHub 17/10 22:52 UTC). La PR #916 partia de `56cafe0c94d859fcd4e4032b12e0aaf35843c721`, amb **11 ahead / 1204 behind** en la comparació inicial i DRAFT no fusionada.
- Correcció parser+regressió: `62086fc0b3d2deb591b4d6a9af97997ca5d04c3a`; correcció JS+tests: `e33b709a791f4b6191992f58becf0dc6ad984f14` (mateixa branca #916). No merge, rebase, desplegament, FTP, BD ni activació.
- #927 UC-086 continua sent propietària de `sif/public/api/payments/reconcile.php`, `sif/src/Database/TransactionRunner.php`, `sif/src/Service/PaymentActionGateway.php` i `sif/src/Repository/PaymentActionEventRepository.php`. HEAD contrastat `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` (DRAFT); la composició anterior #916 era contra un SHA obsolet. No duplicar aquest front.
- Governança consultada: AGENTS de main blob `8ece6077a291e927a528219a3fc70a4564fadaef`, registre de decisions `d25d5f23ddf7d0b45e194f7cf3a40db47230ea67`, protocol DEC-GOV, DEC-FRAC i DEC-IDPAG. Aquest canvi és validació de dades i recuperació d'UI, **no** una política fiscal/bancària nova.

## UC-025: capçalera bancària explícita

**Defecte corregit:** el parser anterior acceptava qualsevol primera fila de 13 columnes sempre que no semblés una data. Això permetia llegir com a import una columna 8 amb un altre significat.

`intranet/TpvStatementParser.php` (blob anterior `3eba4a47a5e7950973b448017f32b03928b9cf64`, nou blob `9f6a1465b328e8979a53ff876a6816cad9dfb3c0`): ara només admet `REDSYS13-EXACT-V2`, amb aquestes etiquetes en aquest ordre i normalitzades de la mateixa manera que els estats: **Fecha, Hora, Terminal, Tipo, Pedido, Estado, Importe, Moneda, Euros, Titular, Concepto, Devuelto, Extra**. Amb etiqueta desconeguda o ordre diferent falla amb 422 abans de custòdia i connexió PAY. CSV de 13 camps no és per si sol admissible. Es preserven el hash dels bytes originals, el tractament UTF-8/BOM/Windows-1252, l'import exacte, `DS_ORDER` i els límits existents.

**Restricció important:** aquests noms provenen d'un **fixture sintètic versionat**, no d'un CSV bancari real validat. Una exportació real amb capçaleres alternatives queda bloquejada fins a validar i versionar el perfil concret. No restaurar el parser permissiu, deduir el layout ni interpretar `MATCHED` com a liquidació bancària. El nom V2 també separa les claus d'idempotència de la interpretació V1 de la candidata anterior.

Regressió incorporada a `sif/tests/Contract/Uc025DiagnosticWorkflowTest.php`: tres capçaleres sintètiques errònies amb 13 posicions (noms arbitraris, permutació, canvi del camp Euros) i èxit explícit de V2.

## UC-025a: recuperació del cursor

**Defecte corregit:** `intranet/js/payment-reconciliation.js` mantenia `next_after_idpag` i el control 'Següent' després d'un 503 o de consultar un IDPAG concret. Ara `clearCursor()` invalida l'estat en iniciar una petició, en errors i en representar el resultat; només una pàgina nova de candidats confirmada pot mostrar el botó. Cap escriptura econòmica o acadèmica.

Proves afegides: `intranet/tests/uc025-pagination-no-browser.test.cjs` (Node + DOM simulat, sense navegador ni xarxa) i ampliació de `intranet/tests/uc025-browser-test.cjs` per a error 503, nova cerca i inspecció de detall. L'última encara exigeix Chromium.

## Evidència d'aquesta continuació

- **PASS natiu PHP lint:** `php -l` sobre la còpia exacta del parser Git blob `9f6a1465b328e8979a53ff876a6816cad9dfb3c0` (verificada amb `git hash-object`). PHP CLI 8.4.24.
- **PASS 13 / FAIL 0:** escenaris sintètics executats sobre el mateix fitxer exacte del parser: capçalera V2, zeros de comanda, import exacte, noms arbitraris, capçalera reordenada, Euros reanomenat, sense capçalera, BOM, Windows-1252, devolució, import ambigu, estat enganyós i exclusió denegada. **Limiti:** `mbstring` no està instal·lat en aquest runtime, de manera que el test utilitza dues funcions locals de compatibilitat recolzades en iconv/UTF-8; no valida la implementació nativa de mbstring ni tota la suite.
- **PASS 7 / FAIL 0:** execució del JavaScript de producció del blob `c3c486a3be8a7a9dca0ec66ba3a0ca859c3c0b23` en V8 amb DOM simulat: pàgina de candidats, 503, neteja de resultats, nova consulta, inspecció única, botó obsolet i missatge final. No és Chromium ni navegador real.
- **PASS natiu Node 7 / FAIL 0:** `node intranet/tests/uc025-pagination-no-browser.test.cjs` amb Node 22.16.0 sobre una còpia selectiva dels dos fitxers EXACTES de #916, verificats amb `git hash-object` (`c3c486a3be8a7a9dca0ec66ba3a0ca859c3c0b23` i `38cfe730f27d225eb8fa5a8d36ecca5b9d2898af`). `node --check` dels dos fitxers PASS. DOM simulat, sense navegador ni xarxa.
- **NO EXECUTAT en aquest tall:** fixture de navegador amb Chromium, runner PHP complet amb `mbstring`/PDO SQLite reals, HTTP/HMAC real, MySQL/concurrència, comprovacions d'entorn i E2E. Les 28 proves PHP i 19 HTTP del dossier 03 són d'un commit anterior, no d'aquesta continuació. La CI de #916 no dona PASS nou atribuïble.

## Dependències i comprovacions posteriors

1. Provar la composició #916 amb el HEAD vigent #927 (gate de transacció única, journal `REQUESTED`/terminal, error i commit incert), sense editar els fitxers propietaris UC-086.
2. Qualificar MySQL 8 i esquema/ACL/permisos dels tres entorns, connexió WEB real SELECT-only, HMAC, host, CSRF, custòdia privada i `INTRANET_RECONCILIATION_ENABLED`/`SIF_IDPAG_INSPECTION_ENABLED` només quan s'autoritzi.
3. Validar export TPV real anonimitzat, mètode/estat/ordre/cèntims i evidencia bancària independent. Un IDPAG compartit en GRUP/PACK/fraccions continua sent legítim.
4. Reconciliar els 1204 commits de retard de la PR #916 amb `main` **sense sobreescriure** els fronts actius, abans de sol·licitar autorització d'integració.

**SUPERADA PARCIALMENT PER AQUEST DOCUMENT:** qualsevol afirmació als dossiers 00–04 que doni per comprovada semànticament una capçalera de 13 camps només pel recompte o que doni per vigent la composició amb un SHA antic de #927. Històric 00–04 preservat. Cap autorització de merge, deploy, FTP, migració, flag, cobrament, emissió o reparació.
