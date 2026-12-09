# UC-111 · Saldo promocional del titular Moodle verificat (17/10/2026)

**Abast:** nova lectura de saldo postconcessió del titular, sense crear drets, reserves, pagaments o documents. **Regla vigent:** `DEC-USOC-JASOM-SALDOS-2026-10-15-01` en main: l'aprovació de secretaria no crea saldo; concessió única només després del JASOM íntegrament cobrat i conciliat; saldo promocional parcialment consumible, separat del crèdit monetari. Codi de promoció no obligatori. Consulta de `AGENTS.md`, protocol de decisions i registres canònics. No es crea cap decisió fiscal nova.

**Main llegit inicialment:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda` (17/10). Aquest lot és **implementació en branca DRAFT / OFF / NO-GO**, no `main`, ni LIVE, ni MySQL certificat. No tocar `original/`, `codi-drive/`, `web/ajax/enviarInscripcio.php`, els fitxers de #970 de secretaria o els fitxers de #1054 de navegació del campus.

## Recorregut funcional implementat

1. `intranet-alumne/saldo-docent-novell.php`: GET autenticat amb `CampusPaymentSession::principal()`, GET only, `UC111_PORTAL_BALANCE_ENABLED=0` retorna 404 abans de cap include; després de flag, llista només JASOM de `Uc106VerifiedCampusAccess::courses`, vinculació Moodle/origen/ID d'usuari individual VERIFIED, mai per document, correu o username inferit. HTML escapat, sesskey privat, CSP mateixa procedència; encara no integrat en el menú, que és del front #1054.
2. JS `js/uc111-novice-balance.js`: POST AJAX propi i mateix origen amb sesskey; render `textContent`, imports i desglossament monetari/promocional, status, original, aplicat, reservat, romanent, caducitat, origen i aplicacions; res d'HTML dinàmic, codis, UUID ni PII. Sense cache/localStorage.
3. `intranet-alumne/ajax/cursos/obtenirSaldoNovell.php`: POST sessió Moodle vigent, token CSRF, `Uc106VerifiedCampusAccess::assertBoundEnrollment` amb ID de matrícula i original Moodle ID, mai un DNI del navegador. Backend del portal envia principal i matrícula per HMAC WEB dedicat; errors genèrics, no secrets, cap reintent destructiu.
4. `web/inc/Uc111PortalBalanceSignedProtocol.php` + private client: HMAC-SHA256 amb `PURPOSE`, `POST`, path, timestamp ±90 s, nonce, hash del cos; clau `UC111_PORTAL_BALANCE_HMAC_SECRET` **diferent** de la de PAY, UC107 i justificant UC111. Amb `UC111_BALANCE_WEB_BASE_URL`, només `web-dev`, `web-pre` o `www` segons `SIF_ENV`, HTTPS, host exacte, sense URL arbitratge, query, credencials o redirect.
5. `web/ajax/uc111PortalBalanceInternal.php`: torna a verificar el principal contra taula `uc106_campus_enrollment_binding` exacta `VERIFIED`; prerequisits InnoDB de `inscripcions` i binding abans de `SELECT FOR UPDATE`; curs JASOM unívoc. La transacció WEB manté l'autorització mentre PAY només fa una lectura WEB no bloquejant; no espera el mateix lock remot.
6. `web/inc/SifNoviceHolderBalanceClient.php`: HMAC intern WEB→PAY, actor fix `web-novice-holder-balance`, rol separat `NOVICE_HOLDER_READ_CHANNEL`, host de l'entorn i SSL verificats, signatura pròpia i resposta limitada a 32 KiB.
7. `sif/public/api/novice-promotion/holder-balance.php`: només POST, `SIF_NOVICE_HOLDER_BALANCE_ENABLED=0` retorna 503 abans del bootstrap. HMAC autenticat i rol explícit configurat `SIF_NOVICE_HOLDER_BALANCE_ROLES`, sense permisos `manage` de secretaria. Receptor accepta exclusivament `action=holder_balance` i `id_insc` positiu enter. No porta identitat en payload.
8. `NovicePromotionVerifiedHolderSummary::byEnrollment()`: revalida exactament una operació JASOM en SIF, `PARTY_KEY=SUBJECT_PARTY_KEY`, estat de `discount_validation`, fila WEB `recent_titulat` i `VALIDAT` canònic de **#1018**, mateixa identitat SIF/WEB. Després invoca `StudentBalanceSummaryService::byIdentity()` preexistent: READ-only ledger; també pot mostrar crèdit monetari independent quan el JASOM triat està pendent. Projecció allowlist sense NIF, UUID, email, factura, token ni clau privada.

## Errors i recuperació

- Sense binding VERIFIED/revocat, esquema incorrecte, rol absent, host incorrecte, SIF en un altre entorn, credencial desconeguda, una operació amb identitat discordant, `VALIDAT` malformat o `PAY` no disponible: fail-closed, sense mostrar identitat ni saldos d'una altra persona.
- Lectura sense efectes monetaris: el navegador pot tornar a consultar, però una consulta verda no significa reserva, cobrament ni dret nou. Els errors 401/403/409/503 dels sistemes remots queden amb missatge genèric.
- La taula `uc106_campus_enrollment_binding`, revisió humana de titularitat i credencials SSL/HMAC per entorn encara han de desplegar-se i validar-se. No hi ha cap WEB TEST independent confirmat; no es fabrica endpoint de TEST.
- La nova ruta depèn de la classe `NovicePromotionLegacyStatus` i guard estrictes a **#1018 DRAFT**. Sense aquest front integrat no es pot activar ni certificar; no duplicar el guard en aquesta PR.
- No tocar ni substituir #970 (`/api/novice-promotion/summary.php` per secretaria): finalitat i permisos diferents; no promocionar el seu rol `manage` a Moodle.

## Fitxers classificats

- **JA CONSOLIDATS main:** `sif/src/Service/StudentBalanceSummaryService.php`, `NovicePromotionStudentSummaryService.php`, `web/inc/Uc106VerifiedCampusAccess.php`, `intranet-alumne/inc/CampusPaymentSession.php`; conservats exactes.
- **NOU/ADAPTAT sense competir:** endpoint i servei SIF de titular, endpoint WEB + clients HMAC amb rol propi, pàgina+AJAX+JS Moodle i tests. Tot publicat en branca nova; no és integrat a main.
- **PENDENTS de promoció:** #1018 guard/status i alta WEB→PAY; #915 decisió secretaria/outbox; #965/#1044 custòdia/pont d'evidència; #1046 worker de concessió, #970 consulta secretaria i #1054 menú portal; #1000/#973/#978 escriptors de matrícula. Cap merge/flag/DDL en aquest lot.

## Proves i límits

- PASS executats en PHP local amb scaffold de `src/autoload.php` i `SifException` **de prova només, no publicats**: `sif/tests/run-uc111-holder-summary-pure.php` (38 asserts: quanties, allowlist, no secret, moneda i aplicacions) i `web/tests/uc111-holder-balance-gates-offline.php` (35: HMAC, talls de temps, origen DEV/PRE/PROD, rol/flag). Amb real checkout cal reexecutar contra classes autèntiques.
- PASS `php -l` sobre 8 PHP canònics d'aquest lot i `node --check` del JS. `web/tests/uc111-holder-balance-boundary-contract.cjs` comprova rutes, roles, payload, privacitat i dependències; registrar el resultat real quan s'executi.
- NO EXECUTAT i reservat per fase d'entorn: doble connexió MySQL, curs JASOM/identitat real, mapping Moodle verificat, intents revocats en concurrència, factures/cobraments, HTTP/HMAC real, navegador, DEV/PRE/PROD, curs parcial, crèdit monetari, refunds, Redsys, AEAT i E2E. CI de GitHub amb fallades sense passos no és una prova funcional fallida demostrada.

**Resultat:** llest per a revisió de codi i integració posterior coordinada; **UC-111 global PARCIAL / NO-GO**, no desplegable ni funcional en cap host només per existir en GitHub.
