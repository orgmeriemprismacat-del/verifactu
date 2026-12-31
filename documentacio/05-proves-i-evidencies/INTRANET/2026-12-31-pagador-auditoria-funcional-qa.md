# AL-021 · Auditoria funcional i revalidació, 31/12/2026

**Estat: PARCIAL — NO GO operatiu.** Revisió del codi de `main` a `0064dee8c882aa2a63a8bee02ede62eb2e5bd70c`, reconciliada amb `758cd220c305c0d0aceb524328ae6f276c9fa25a` (cap canvi als fitxers del pagador en la comparació). Inclou #2179/#2212, la correcció del transport #2975 i la correcció OTP #3016. No equival a desplegament.

## Contracte i abast

Referències: DEC-INTRA-2179-PAGADOR-V2-20261214, DEC-INTRA-2179-DEUTE-SIMPLE-20261218, DEC-INTRA-PAGADOR-V2-PARITAT-2026-12-27-01, DEC-INTRA-PAGADOR-V2-TANCAMENT-2026-12-28-01, DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01 i DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01. Vegeu [auditoria original](2026-12-20-auditoria-gestor-pagador.md), [tancament correctiu](2026-12-28-gestio-pagador-tancament-correctiu.md) i [historial OTP](2026-12-31-pagador-otp-historial-503.md). Contrast amb el HTML aprovat Consulta-alumne-Pagador-v2.html i el circuit de Pagament original (IDPAG, data/import, fraccionament, observacions, factura i reclamació). El gestor nou no substitueix ni edita aquests mecanismes generals; amplia la gestió del contacte i responsabilitat del pendent.

| Capacitat | Evidència local / codi | DEV |
|---|---|---|
| Entrada CURS individual Inscrit [1], IDPAG únic, abast i ACL acreditats, independent de tarifa opcional | PHP entry-scope, 11 comprovacions SQLite, contractes JS PASS; exclou àmbit compartit/no acreditat | Botó visible en matrícula individual Inscrit [1]; READ 503 |
| Resum matrícula, preu, cobrat, pendent, evidència i titularitat | Codi WEB/SIF, sense cartera ni saldo disponible; import pendent acreditat, mai inferir un cobrament o responsabilitat | Pagament WEB visible; conciliació pendent; gestor indisponible |
| Cerca NIF/nom, alta, responsable existent/nou, dades fiscals i sincronització explícita | Directori real, PHP directory/fiscal i fixture DOM PASS; persistència/rollback en SQLite, no integració física WEB/INTRA | NV |
| Contacte OTP independent, assumpció expressa ASSIGN / REPLACE / RELEASE | PHP events/withdrawal PASS; mandat addicional no obligatori en camí natiu; conservar IDPAG, cobraments, antics titulars i factures | NV |
| Retirada OTP separada de RELEASE, rotació/revocació, invalidació d'autorització anterior | PHP events, withdrawal i contractes JS/PHP de contacte PASS; sense efectes econòmics | Historial OTP 503 |
| Factures/rectificatives existents, coincidència fiscal i accés al propietari | PHP fiscal i DOM paginació/denegació/indisponibilitat PASS; UC007 contextual, UC042 només quan correspon; cap reescriptura fiscal directa | NV |
| Previsualització del correu Template.php original, vista PAY, resum/confirmació i desar amb o sense enviament | PHP course-payer-v2 i DOM PASS; opcions explícites i projeccions acreditades; sense OTP ni cobrament ficticis de la maqueta | NV; SMTP i PAY real no provats |
| Enllaç vigent, invitació, recuperació i enviament | PHP invitation PASS després d'actualitzar fixture, política NONE/SENT/REVIEW, QA denegat, verificació real de signatures aïllades; no prova OTP pel navegador PAY | NV |
| Historial, resguard immutable, actor/UUID/IDPAG, relectura, idempotència, concurrència i rollback | PHP events/receipt/withdrawal/ticket-recovery/directory PASS amb SQLite o contractes; recuperació exacta i reintents preefecte, estats incerts protegits. MySQL8 concurrent i recuperació del worker amb proveïdors reals NV | NV |
| Disseny i accessibilitat | HTML V2 contrastat: resum, directori, fiscal, opcions, impacte, historial, correu, vista PAY i confirmació, controls contextuals; CSS propi #486aa9/#f0f8ff i shell conservats. Prova del DOM local amb jQuery/Qt PASS (JS exacte; no és comparació visual del shell desplegat) | NV: el formulari no arriba a obrir-se |

No es reintrodueixen mandats, no es pressuposa una cobertura ni un deute acreditat, no es crea una factura o rectificativa dins del gestor, ni s'activen flags del projecte. Es mantenen Template.php i els propietaris reals. Les opcions de deute, destinatari fiscal i rotació no s'autoseleccionen com a la demo HTML; es respecta la decisió d'acció expressa.

## Proves efectivament executades (locals)

PHP 8.5.14 WASM, PDO SQLite en memòria i sense connexions reals:

- `sif/tests/course-payer-events.php`, `course-payer-receipt.php`, `course-payer-withdrawal.php`, `course-payer-v2.php`: PASS.
- `sif/tests/course-payer-invitation.php`: abans FAIL (la prova antiga no establia SIF_ENV ni DATABASE(), requisits actuals de la invitació); després PASS. Fix exclusivament de la prova: context de test controlat, ct1 verificat, IDPAG, claus duplicades/absents, entorn/BD incorrectes, flags locals incomplets i ci2 amb clau de test, rebuig sense signatura. Ni el codec, ni PAY ni el servei es modifiquen. Les variants de flags existeixen exclusivament en el procés local de proves; no són configuració de cap entorn.
- `intranet/tests/payer-v2-ticket-recovery.php`, `payer-v2-fiscal.php`, `payer-directory.php`, `payer-contact-response.php`, `payer-v2-entry-scope.php` (CLI WASM): PASS.
- `payer-v2-corrective.test.cjs` (18 blocs), `payer-contact-history.test.cjs`, `payer-v2-entry-scope-sqlite.py` (11 comprovacions), sintaxi JS: PASS.
- Fixture local DOM de `payer-v2-dom.cjs`, jQuery 3.6.1, Qt WebEngine, amb el JS exacte de main: PASS. No acredita connexions, estètica en producció o l'efecte en un shell real.
- Avís de deprecació de `PDO::sqliteCreateFunction` de la prova històrica events en PHP 8.5; no és fallada de producte. La nova fixture usa PDO::connect/createFunction quan està disponible.

## DEV real (lectura, sense mutacions)

Sessió INTRA recuperada i entrada a Consulta alumne / Consulta informació / Pagament. Per a una matrícula històrica CURS individual Inscrit [1], el botó Gestionar pagador apareix. La lectura inicial `/ajax/alumnes/consulta.php?action=payer_v2` retorna HTTP 503; missatge «No s’ha pogut consultar el pagador. Torna-ho a provar.» Referència segura `c2e73fe57dbcd21b`. Asset JS V2 registrat com `qa-20261230-v13-native-payer-fiscal`. La pantalla legacy d'autorització OTP carrega (HTTP 200); Consultar historial retorna HTTP 503 «La gestió del pagador no està disponible». La pàgina encara mostra «Retornar a l'alumne» i la referència JS sense `?v=20261231-1`: no conté la versió de pàgina de #3016. No es pot inferir la versió de la resta del backend. No s'ha recuperat l'historial ni obert el formulari V2. No s'han desat canvis ni enviat correus o pagaments.

## Següent pas imprescindible

1. Contrastar les versions de l'asset, la pàgina OTP i els serveis AL-021 amb el manifest i el hosting DEV. Publicació coordinada per l'operador autoritzat, no realitzada en aquesta auditoria.
2. Correlacionar els logs INTRA/PAY-SIF amb la referència segura i la lectura OTP: configuració real del transport, HMAC, càrrega PHP, ACL, esquema/relectura WEB i resposta del propietari. No afirmar la causa del 503 sense logs, ni suprimir una tanca per provar.
3. Repetir les dues lectures autenticades i obrir el modal amb les dades acreditades. Fer acceptació visual en el shell real, contrast amb el HTML acordat, pantalla d'escriptori i mòbil.
4. En matrícula de prova autoritzada amb imports acreditats, verificar alta/directori/contacte, deute parcial, ASSIGN/REPLACE/RELEASE, retirada OTP independent, factures i rectificatives, enllaç/revocació, correu QA i relectura WEB/SIF. Verificar que els imports ja cobrats i el titular històric continuen exactes, amb mateix IDPAG. Cobrir ACL, error d'un propietari, rollback, dos operadors, recuperació de tiquet i correu/worker incerts. No activar flags ni executar migracions reals durant aquesta auditoria.

**No hi ha una nova decisió funcional.** La PR només actualitza la prova dedicada, aquesta evidència i la fila AL-021 de l'inventari; no toca serveis compartits, PAY, CSS ni altres apartats. GitHub Actions no s'ha utilitzat com a criteri d'acceptació. DEV/PRE/PROD no validats.
