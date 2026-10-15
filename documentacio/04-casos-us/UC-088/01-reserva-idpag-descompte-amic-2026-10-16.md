# UC-088 — Complement de consolidació: IDPAG de dues inscripcions WEB (16/10/2026)

**Estat:** correcció acotada publicada en branca; UC-088 **PARCIAL / NO-GO**. Sense merge, migració, FTP, desplegament ni activació de flags. **No substitueix** el dossier multiconcepte de la [PR #932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932), encara en draft. Aquesta PR no modifica els seus tres fitxers.

## Tall i procedència

- `main` inicial revisat: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` (16/10/2026); `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`.
- Governança: `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`; `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` aprovada i incorporada per [#886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886). L'assignador ja era a `main`; la migració física i els escriptors antics continuen subjectes a cutover.
- `web/DescompteAmic.php`: main blob **`08d418174fa679128184131cafb177442ccc2a90`**, `codi-drive/web-actual` **`1bf9e269c8edbce60cc9cc66a0a98b96fd454b68`**, `original/web` **`295a83edd8331ea769379c3656175f9d3cadc749`**. Diferent hash no significa error: main havia adaptat URLs WWW/PAY; els tres encara conservaven el `last IDPAG + 1` de l'alta d'amics.
- `web/ConnexioBBDD_PreparedStatment.php`: main blob **`42776e8d4d7967203fdb254c3fdbac3ec254749d`**; `reserveIdPag()` utilitza una connexió independent, increment persistent `idpag_sequence`, named lock i `finally`. No es modifica.
- Referències de UC-088 històriques (sense promoció literal): `documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md` i `07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md`. Agrupabilitat fiscal i número d'IDPAG són problemes diferents.

## Defecte comprovat i correcció

**Abans, a main:** `DescompteAmic::__getNewIdPag()` llegia `SELECT IDPAG FROM inscripcions ORDER BY IDPAG DESC LIMIT 1` i incrementava localment. Dues peticions concurrents podien proposar el mateix IDPAG: aquesta via WEB havia quedat fora dels consumidors migrats amb #886. El camí no és compatible amb `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01`, que deixa **SUPERADA PER DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01** per a la reserva nova la regla antiga `last IDPAG + 1` (s'hi conserva l'origen, no es reescriu).

**Ara, en aquesta branca:** `__getNewIdPag()` delega un cop a `ConnexioBBDDSTMT::reserveIdPag()`; s'elimina només la consulta antiga sense consumidors. Es conserva la generació de l'URL PAY d'entorn, la reutilització del mateix IDPAG per les dues files `inscripcions` i `respGrups`, i l'ordre de correus interns pre-INSERT. No s'introdueix cap escriptura fiscal, nova factura, canvi de descompte ni tractament de receptor.

**Error/recuperació:** si no hi ha configuració WEB, permisos MySQL, taula `idpag_sequence` o lock disponible, l'assignador llença una excepció abans dels correus i dels INSERT de l'alta. Un IDPAG reservat i confirmat no es reutilitza encara que més tard fallin els correus o els INSERT: la reserva pot deixar forats per disseny. Això **no** proporciona idempotència de formulari ni atomicitat entre les dues altes; cal qualificar la recuperació de doble POST i la possible alta parcial. No enviar un segon IDPAG per resoldre automàticament un error sense reconciliar l'operació.

## Matriu de promoció local

| Fitxer | Estat | Motiu |
| --- | --- | --- |
| `web/DescompteAmic.php` | **ADAPTAT en aquesta branca** | Consumeix assignador vigent; no restaura la lògica de `codi-drive` |
| `web/ConnexioBBDD_PreparedStatment.php` | **JA CONSOLIDAT** a main (#886) | Reutilitzat sense canvis |
| `web/database/migrations/2026_10_14_idpag_sequence.sql` | **CODI INTEGRAT, ENTORN PENDENT** | No executar sense cutover coordinat (#887) |
| `codi-drive/web-actual/DescompteAmic.php`, `original/web/DescompteAmic.php` | **SUBSTITUÏT** en la reserva nova; fonts immutable de contrast | No modificar ni promocionar `MAX/last+1` |
| Dossier i prova de [#932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932) | **PENDENT DE PROMOCIÓ (una altra PR)** | No duplicar i no comptar com a main |
| `web/tests/uc088_friend_idpag_contract_test.cjs` | **NOU en aquesta branca** | Regressió estructural sense BD; no prova concurrència real |

## Recorregut i límits UC-088

El formulari WEB d'amics crea una operació comercial amb dues inscripcions; el servidor reserva IDPAG, construeix un únic enllaç de pagament, envia els correus interns i després intenta les dues insercions WEB i `respGrups`. La confirmació PAY i l'emissió SIF estan **fora d'aquest patch**: han de derivar de snapshots de negoci autoritatius, amb receptor fiscal confirmat i imports exactes. Un IDPAG compartit **no força factura única**. El cas d'un sol receptor amb diverses línies i el d'una compra amb receptors diferents continuen sotmesos a regles diferents; #932 documenta la frontera, i #856 encara no lliura un executor N factures noves / 1 CHARGE.

La detecció d'un receptor diferent, la partició de bases/IVA, la selecció d'emissor, `payment_transaction`/`payment_allocation`, `factura`/`factura_linia`, els enllaços `fact_rels`, el PDF/QR, la cua AEAT i l'outbox de notificacions continuen en els seus executors i PR propietàries. Aquest canvi no demostra cap d'aquests efectes, ni modifica #835, #838, #856, #872, #882 o #899. La situació fiscal de UC-098 (curs + llibre / multiemissor) requereix decisió diferenciada; no inferir una exempció única.

## Proves, desplegament i criteri GO

- `node web/tests/uc088_friend_idpag_contract_test.cjs`: regressió de font (consum d'assignador persistent, absència del `last + 1`, reserva abans de primer SMTP, un IDPAG per dues inscripcions i responsable). **NO equival** a una prova funcional de MySQL/PHP ni del servidor.
- Proves a executar amb checkout complet: `php -l web/DescompteAmic.php`, runner Node anterior, proves PHP/HTTP del formulari, duplicitat de petició i errors parcials. No adjudicar PASS de PHP o Node nadius sense execució demostrada.
- DEV/TEST després i només sota autorització operativa: migració de `idpag_sequence` i valor d'arrencada contra `inscripcions`, `respGrups` i altres escriptors, permisos, connexió autocommit, dues connexions simultànies, rollback després de reserva, SMTP pre-INSERT, recuperació de fallades, coherència `WEB-DEV → PAY-DEV`. No iniciar aquestes proves d'entorn ni activar flags automàticament.
- **Bloquejos:** altres escriptors `last+1`, migració encara no verificada, idempotència/atomicitat comercial, classificació fiscal heterogènia/multireceptor, E2E i notificació. La UC-088 global segueix **NO COMPLETADA**.

**Evidència executada (revisió de fonts via connector GitHub, no runner Node):** 8/8 comprovacions estructurals PASS sobre `web/DescompteAmic.php` blob `c2024f1c4ba4343b96e9060e98420ea7b3714b01` i connector blob `42776e8d4d7967203fdb254c3fdbac3ec254749d`; l'antiga branca main tenia `last IDPAG + 1` i la nova no. **NO EXECUTAT:** runner Node natiu, lint PHP del fitxer complet, MySQL, SMTP, Redsys, AEAT i entorns fins a evidència pròpia. Sense merge/deploy.


### Evidència CI inicial de la branca

PR [#948](https://github.com/orgmeriemprismacat-del/verifactu/pull/948), workflow `UC-088 friend IDPAG source contract`, run **38820050205**, job **116714157784**: `status=completed`, `conclusion=failure`, `runner_id=0`, `runner_name=""`, `steps=[]` (15/10/2026 22:52:47–22:52:49 UTC). **FAIL d'infraestructura / NO EXECUTAT de PHP lint ni del test Node**: no hi ha evidència de fallada funcional ni de PASS natiu. El control estructural 8/8 anterior sí que s'ha executat sobre els blobs via connector, amb abast separat. Qualsevol intent posterior de CI s'ha d'avaluar amb el seu propi SHA i jobs abans de promoure l'estat.
