# UC-111 — Consolidació acotada de consulta a intranet (16/10/2026)

**Base auditada:** main 16e9b300680c1b1f8705ab7a26aabe5f6165d6f8. **Estat:** lot parcial i inert; NO-GO de cutover, SMTP, WEB upload, E2E o producció. Aquest document és una revalidació sobre el codi concret, no una certificació dels 12 subfluxos.

## Fonts i regla vigent

AGENTS.md, 00-control/01-governanca/registre-decisions.md i PROTOCOL-DECISIONS-2026-10-11.md (DEC-GOV-2026-10-11-01), README del repositori, intranet, SIF i dossier UC-111 revisats. Les decisions de #900 relatives a USOC/JASOM/saldos existeixen en **branca DRAFT, no a main**; no aprovar-les tàcitament. L'antecedent de descompte futur exigeix JASOM validat, titular concordant i **cobrament íntegre conciliat** abans del dret únic. No s'emet cap dret pel simple fet de pujar la titulació o perquè secretaria aprovi.

El lot promou només la lectura de la UC-111 des d'una intranet preparada. No modifica polítiques fiscals, pagaments, SMTP, documents, escriptors, migracions ni flags. Les qüestions de traspassos, baixes i refund que requereixen criteri fiscal continuen **PENDENT VALIDACIÓ FISCAL**.

## Recorregut real del nou lot, errors i recuperació

1. Font UI històrica: codi-drive/intranet-actual/js/alumnes-mostrar-alumne-uc111.js. El mòdul demana en POST, amb DNI i CSRF, l'AJAX mostrarPromocioDocentNovell.php després de la consulta d'alumne. Es promociona el JavaScript com a blob exacte, **sense incloure'l en una pàgina**. La pàgina principal, el token HTML i ajax/alumnes/mostrarInformacioUsuari.php encara no estan consolidats a intranet/; per tant, **no hi ha consumidor executant-se acreditat**.
2. Entrada: intranet/ajax/alumnes/mostrarPromocioDocentNovell.php. Amb SIF_NOVICE_PROMOTION_UI_ENABLED desactivat (valor per defecte): 404 amb JSON no sensible, abans de sessions o BD. Amb mètode que no és POST: 405, abans de sessions o BD.
3. POST habilitat: LegacyInvoiceMutationAuthorization::assertSameOrigin() rebutja origen/Referer/AJAX no autoritzat; LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/') revalida sessió i rols actuals i consulta l'ACL real apartats.ROLS_VISUALITZAR, en comptes de LegacyNovicePromotionContext històric amb unserialize sense whitelist. SifAuthenticatedActor comprova identitat/rols. El CSRF de sessió s'exigeix i es compara amb hash_equals.
4. Dades: valida DNI textual curt (sense arrays ni valors buits), exigeix **SIF_APP_ROOT explícit** i el muntatge privat local src/autoload.php i config/sif.php del SIF. No fa fallback implícit a cap carpeta productiva. ConnectionFactory::make obre la BD del SIF configurada per aquell entorn.
5. Servei lector ja a main: NovicePromotionStudentSummaryService::byIdentity() consulta els drets, estats visuals, saldo, origen i historial, minimitzant la resposta; no retorna token de bescanvi ni UUID interns al navegador. JS escapa HTML. És només SELECT: no emet cap factura, no grava cap descompte i no envia cap correu.
6. Errors: 401 sessió, 403 origen/CSRF/permís, 422 DNI, 503 muntatge/configuració SIF o error inesperat. Retorna etiquetes genèriques i no exposa excepcions/credencials. Reintentar una **lectura** quan les dependències tornen és segur; no implica reintentar una decisió de secretaria, que conserva el seu journal propi. Si els servidors PAY i INTRA no comparteixen el SIF físic, la lectura falla tancada: cal un transport autenticat separat i proves reals.

## Contraposició per blob i classificació

| Fitxer o grup | Procedència i SHA comprovat | Decisió de consolidació |
| --- | --- | --- |
| intranet/ajax/alumnes/mostrarPromocioDocentNovell.php | codi-drive 4651709d87c4e6445dc9307fbd06d6b68a45af86; absent a original/main | **ADAPTAT**: read context/ACL actual, root SIF explícit, error genèric, OFF |
| intranet/js/alumnes-mostrar-alumne-uc111.js | codi-drive 787605d9fb23257ae432a5a34345f4f819ab978e; absent a original/main | **PROMOGUT EXACTE, INERT**, no include a pàgina ni cutover |
| LegacyNovicePromotionContext.php | codi-drive 61c20ed4781734a0a82366b17507229bfbcece6c | **SUBSTITUÏT**, no copiar: LegacyInvoiceReadContext canònic d9454dffa94b5344d2380c75c4357a61f579d755 i read ACL a3b88a836e5799ef581e4667abfab29532283acc |
| sif/src/Service/NovicePromotionStudentSummaryService.php | main 51cbb473dc6b9410f5f461c790a842afb358c9a8 | **JA CONSOLIDAT**; preservar el model de sortida mínim (#155 integrada) |
| intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php | original 6a1697ea6d8b7d1e9b55d386717e314a9240e301; codi-drive 98c90c8ff7ec142a0ede3ceb8ec839ced99dc36d; main 82cc9ad748c8bffe9ad78b451285c0404912f12e | **MAIN 503 segur**; cutover #900/#915, incidències #311/#755, no copiar SMTP legacy |
| web/ajax/enviarImatgeSocRecentTitulat.php | original 7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1; codi-drive/main 5719ff2b7d198f2a19ba8634141ebd9f2d1df476 | **PENDENT FRONT #878** (quarantena 503) i #965 (custòdia immutable/MIME); no activar pujada pública |
| web/ajax/enviarInscripcio.php | original 2c730d9193ff36b698d341e329a8f77273e3f089; codi-drive 8bbb14c764ca4e576ef5da61812e7a3775a5c970; main e07c92e348e414e16296e76194e1a8450722facd | **MILLORA MAIN PRESERVADA / #900**; no revertir cap canvi WEB |
| LegacyNoviceDecisionWriter.php i SIF manage.php | main b2228533264d90439ee3cd4d79cda455644e312a i 285c42cfcd652e2c397d6af3b821b99d7ed1f816 | **FRONTS #878/#900/#915**: no duplicar la validació crua ni el preclaim |
| SIF EvidenceService / FilesystemPrivateEvidenceStorage | main 47544cff5e2308bb7465b7c6bb519b5f8c0908fb / 2cd4e5d9c92c63d9c6e8bd66272a26948d90b76d | **FRONT #965**, no modificar |
| Pantalla intranet/alumnes-mostrar-alumne.php i ajax/alumnes/mostrarInformacioUsuari.php | localitzades a codi-drive, absents a main/intranet | **PENDENT PROMOCIÓ I CONNECTAR CONSUMIDOR** amb prova de pantalla, incloent CSRF/RBAC |
 
La frase de l'inventari antic segons la qual original i codi-drive d'enviarImatgeSocRecentTitulat.php són idèntics queda **SUPERADA PER** la comparació SHA d'aquest tall. Diferent de l'origen no significa defectuós. Original i codi-drive no s'han modificat.

## Mapa A111-01…A111-12 i límits

| Acció | Estat constatable sense proves d'entorn |
| --- | --- |
| 01 Inscripció JASOM | NovicePromotionEnrollmentStager a main; bridge WEB→SIF i dades reals no acreditats; #900 tracta WEB |
| 02 Titulació | pujada pública legacy a main; quarantena #878 i custòdia #965 en branca; bridge privat no acreditat |
| 03 Secretaria | handler 503; journal/guards #825 integrats; reconnectar preclaim→writer→projector→outbox a #900/#915; MySQL/concurrència/SMTP pendents |
| 04 Dret postpagament | GrantService, InvoiceLink i reconciliadors a main; requereix factura i cobrament íntegre real; E2E no acreditat |
| 05 Codi i notificació | CodePreparation, outbox i worker identificats; enviament/recipient i recovery real no verificats |
| 06 Reserva / consum | RedemptionService present; accés sense codi i saldo unificat en #900 DRAFT, no main |
| 07 Canvi de curs | Review/transfer services presents; connectors reals no verificats |
| 08 Baixa i derivat | Review/activation services presents; fiscalitat, connectors no verificats |
| 09 Consum derivat | DerivedBalanceRedemptionService present; E2E no verificat |
| 10 Procedència i consulta | StudentSummaryService main, endpoint nou adaptat, JS inert; pantalla consumidor absent, E2E no |
| 11 Refund origen | review/freeze conceptual i classes existents, no validar execució fiscal |
| 12 Execució/recovery refund | serveis presents, reintents/dades/banc/rectificació real no acreditats |

## Proves locals i verificacions ajornades

- **PHP 8.4.24 executat sobre blobs exactes d'aquest lot:** php -l sobre endpoint i runner: PASS, 0 errors.
- **Runner offline** intranet/tests/run-uc111-summary-boundary-offline.php: **7 PASS / 0 FAIL**. Sis subprocessos PHP comproven codis HTTP 404/405 i etiquetes JSON per flag/mètode; un assert estàtic comprova la dependència del context canònic, origen, CSRF i SIF_APP_ROOT. Sense BD, HTTP de servidor, missatge SMTP o mutació.
- **NO EXECUTAT:** POST amb sessió real/CSRF/rol/connexió PAY, SELECT MySQL, navegador/DOM, HTTP sota Apache, integració de pantalla, proves E2E d'A111-01…12, transports SMTP, Redsys/AEAT, CI nou SHA. sif/tests/run-uc111-tests.php depèn de MySQL i TestDatabase::fresh; sif/scripts/test-uc111-local.sh té CREATE DATABASE: no executar sense entorn/autorització. Jobs CI sense passos i BlobNotFound (#235/#463) no equivalen a test funcional FAIL.

## Configuració, dades i passos posteriors

Comprovar a DEV/PRE amb autorització: separació d'entorns SIF_APP_ROOT (mai apuntar INTRA-DEV a PAY productiu), rol apartats per /alumnes/mostrar-alumne/, sessió i revocació, mateix origen, token csrf_alumnes_lifecycle generat a la pantalla, identitat correcta, dades de saldo del SIF, fitxa integrada, errors 401/403/422/503, respostes sense secrets, MySQL amb registre de resultats i prova de navegador. No activar SIF_NOVICE_PROMOTION_UI_ENABLED fins que estiguin resolts consumidor, dades, config i QA. Coordinar #878/#900/#915/#965; fer proves de fallada entre WEB i SIF, retries idempotents, destinatari/outbox i custòdia abans de cap cutover. Cap acció d'aquest lot implica merge, deploy, FTP, DDL, migració, SMTP ni canvi de flags.

**Resultat:** DOCUMENTAT i IMPLEMENTAT **NOMÉS A BRANCA**, amb 7 comprovacions locals de frontera; VERIFICACIÓ d'entorn i DESPLEGAMENT = NO EXECUTATS; **UC-111 NO ACABADA**.

## Continuació 16/10/2026 — pàgina de consulta autònoma en aquesta mateixa PR

**Problema revalidat:** `intranet/ajax/mostrarMain.php` al main és un dispatcher limitat a la pàgina de factura UC-001; el JS original d'UC111 esperava un `ajax/alumnes/mostrarInformacioUsuari.php` encara absent de la intranet canònica. No és correcte copiar íntegrament `alumnes-mostrar-alumne.php` ni recuperar la ruta general de `codi-drive`.

**Solució executable sense competir amb altres fronts:** `intranet/alumnes-promocio-docent-novell.php` és una pàgina independient **només GET, OFF per defecte** (404 sense sessió, BD ni fitxer SIF). Quan estigui expressament activada i el context de lectura sigui autoritzat, usa `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')`, revalida rols/sessió, publica un CSRF dins HTML privat/no-cache i ofereix un formulari de document de l'alumne. El JS ja existent afegeix el submit AJAX cap a `mostrarPromocioDocentNovell.php` mantenint les proteccions d'HTML i el hook anterior per a un futur consumidor canònic. Cap URL de dades personals en query; cap codi, UUID ni token promocional al JSON.

**Proves afegides:** `php intranet/tests/run-uc111-summary-page-offline.php` (3 fronteres primerenques de no disponibilitat/mètode + contracte estàtic de permisos, CSRF, JS i absència de dispatcher). PHP lint / JS syntax i proves del servidor real són passos separats. No s'ha fet merge, activació de flag, desplegament ni connexió a host real.

**Límits no resolts:** l'autorització de `apartats` per `/alumnes/mostrar-alumne/`, el `SIF_APP_ROOT` del mateix entorn, el CDN de jQuery, la CSP efectiva, navegació des del menú i l'E2E requereixen comprovació posterior; no s'afirma que la pantalla estigui desplegada ni que substitueixi tot Consulta/Modifica alumne.

## Continuació 16/10/2026 — pont de lectura signat INTRANET → PAY

**Correcció executiva:** el candidat anterior exigia `SIF_APP_ROOT` i accés directe de la intranet als fitxers privats del SIF. Això només podia funcionar si les dues aplicacions estaven al mateix servidor; la separació real INTRANET/PAY exigeix una frontera remota autenticada.

- `intranet/ajax/alumnes/mostrarPromocioDocentNovell.php` conserva same-origin, CSRF, rol, sessió revalidada i resposta minimitzada, però **substitueix la connexió local** per `SifInternalNoviceSummaryClient`.
- `intranet/SifInternalNoviceSummaryClient.php` usa el client intern signat existent `SifInternalIncidentClient`: HMAC d'actor/rols, només HTTPS al host PAY del mateix `SIF_ENV`, ruta exacta `/api/novice-promotion/summary.php`, sense redirects ni fallback a producció. Config privada obligatòria: `SIF_INTERNAL_NOVICE_PROMOTION_SUMMARY_URL`; les claus `SIF_INTERNAL_API_KEY_ID/SECRET` segueixen al runtime, no a Git.
- `sif/public/api/novice-promotion/summary.php` és un receptor **POST, HMAC, roles manage NOVICE explícits**, només lectura, amb `SIF_NOVICE_PROMOTION_READ_ENABLED` **OFF per defecte**. Revalida identitat, fa servir el read model `NovicePromotionStudentSummaryService` i retorna únicament `rights` (saldo, caducitat, aplicacions i origen sense token ni UUID a la resposta). Sense accés anònim.
- Nous 5 tests offline del perímetre HTTP/contracte receptor i adaptació de la prova intranet que abans exigia `SIF_APP_ROOT`. També es corregeix el runner de pàgina perquè no enviï sortida de proves abans d'intentar posar un nou codi HTTP en el mateix procés.

**Verificacions ajornades:** SSL, permisos de SIF, objectes MySQL, connexió remota PAY, regles de `apartats`, CDN/jQuery, resposta navegador i E2E. No s'han configurat URL o credencials reals ni activat flags, fet merge, desplegament o migració.
