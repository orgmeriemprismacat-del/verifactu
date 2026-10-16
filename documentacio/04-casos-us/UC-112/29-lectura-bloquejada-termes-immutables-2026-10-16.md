# UC-112/29 · Retirada bancàriament verificada sense deriva dels termes congelats

**Revisió independent:** 16/10/2026. Baseline main llegit `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`; front propietari existent [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), sense crear implementació duplicada. **UC-112 encara PARCIAL/NO-GO d'entorn.**

## Decisió i regla preservades

[DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) segueix **ACORDADA**: només ordre definitivament tancada sense càrrec, verificada externament amb evidència privada, pot retirar-se; no es crea un nou càrrec, factura o matrícula per l'acte de retirada. DEC-UC106 manté ID/IDPAG acadèmic i no caduca automàticament; UC-115 continua PAUSADA. Aquest canvi és una protecció tècnica de la immutabilitat que **no** aprova un TTL diferent, un nou criteri fiscal ni reserva universal de plaça.

## Defecte reproduïble de la frontera

`VerifiedIntentRetirementService::retire` llegeix l'intent per `DS_ORDER` fora de transacció per obtenir l'origen i el lock, adquireix el lock d'operació i el lock bancari, i torna a llegir la fila sota `FOR UPDATE`. La comparació antiga només exigia UUID, DS_ORDER, origen i IDPAG (i `SNAPSHOT_JSON` per als compartits). En CURS/USOC, **una alteració concurrent de snapshot, import, divisa, terminal o venciment entre lectures** podia conservar el mateix UUID però ser tractada com la mateixa oferta immutabilitzada, permetent arribar al ledger i a CANCELLED amb termes comercials diferents. És un risc de consistència fins i tot si els escriptors nous habituals respecten el lock; no es confia en mutacions heretades o alienes.

## Implementació en el front que ja modifica el servei

Codi PHP modificat exclusivament a `sif/src/Service/VerifiedIntentRetirementService.php`, commit [`794921c1004fd52f14c2173a58fe0a6e8755f805`](https://github.com/orgmeriemprismacat-del/verifactu/commit/794921c1004fd52f14c2173a58fe0a6e8755f805), blob `1291051247c9b20071f73ee63aa9ef7917164d20`. La segona lectura ara ha de coincidir **literalment** en `SNAPSHOT_JSON`, `EXPECTED_AMOUNT`, `CURRENCY`, `TERMINAL` i `EXPIRES_AT` per a **tots** els canals compatibles CURS/USOC_ALUMNE/GRUP/PACK, a més dels identificadors ja verificats. Una deriva retorna 409 *abans* d'inserir `redsys_verified_intent_retirement`, cancel·lar l'intent o alliberar l'operació. Els locks i el rollback existents es conserven.

No es canvien el productor GRUP, l'outbox de #862, el contracte de PACK #856, els snapshots històrics, les factures, la BD, el flag d'entorn o cap secret.

## Proves noves i cobertura real

- `sif/tests/Unit/Uc112VerifiedCourseIntentRetirementTest.php`: cas que altera cadascun dels cinc camps en el doble PDO en adquirir el lock de font, després de la primera lectura, i exigeix 409, 0 escriptures, cap retirat i alliberament de locks. S'ha afegit el doble de carrera també per l'abast compartit.
- `sif/tests/Unit/Uc112VerifiedSharedIntentRetirementTest.php`: mateix contracte per GRUP i PACK amb una fracció anterior existent i sense alterar-ne la factura o el rebut.
- Runners originals incorporats a aquest front: `run-uc112-verified-retirement-offline.php` i `run-uc112-verified-shared-retirement-offline.php`. Total **32 mètodes de prova CURS/USOC** i **27 GRUP/PACK** disponibles; no vol dir que s'hagin executat en aquest HEAD.
- Workflow nou `.github/workflows/uc112-retirement-locked-read.yml`, PHP 8.2/8.4 en UTC, Europe/Madrid i Asia/Tokyo, fa lint i els dos runners. [Run `38922052057`](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38922052057): dos jobs `failure` amb `steps=null` i `logs_url=null`; és **CI_BLOCKED**, **PHP NO EXECUTAT** per aquest run, no FAIL de servei.
- **Prova local acotada i explícitament sintètica:** el predicat de comparació anterior/esquerra dret en PHP 8.4.24 ha superat **40/40** casos (quatre canals × deu mutacions/identitats), amb `php -l` PASS. Aquest resultat **no** és l'execució de la classe completa del repositori ni del runner.
- **NO EXECUTAT/ajornat:** runners sobre checkout real amb totes les classes, MySQL 8, dues sessions concurrents, banc real, CLI `--apply`, HTTP/HMAC Redsys i E2E amb worker/factures/AEAT, SMTP, PDF, entorns DEV/PRE/PROD.

## Procedència i integració

Origen del motor a main: #1001; en aquest front propietari #976 també hi treballen els serveis de GRUP/PACK i el manifest PAY. **No hi ha una quarta implementació competidora.** `original/` i `codi-drive/` són únicament referències; cap via fiscal legacy restaurada. El test compara fila inicial amb relectura exacta per SHA de branca; **no modifica cap valor comercial existent**.

**Estats:** DOCUMENTAT i IMPLEMENTAT al front #976; TESTS CODIFICATS però execució remota completa no acreditada; PROVAT només el micro-probe PHP específic; INTEGRAT a main: encara NO per aquest guard; ENTORN/DESPLEGAT: NO. Les proves de banc/BD/HTTP corresponen a la fase final acordada i no condicionen la publicació de codi.

**Control de fonts exactes ampliat:** [evidència JSON de 14/14 comprovacions estàtiques de propietaris](../../05-proves-i-evidencies/UC-112/2026-10-16-locked-reread-owner-static.json), amb els blobs del runtime/fixtures/manifest/hook GRUP/PACK. No s'ha executat la suite completa ni s'ha fet cap fusió per obtenir aquest resultat.


## Continuació · replay bancari i venciment explícit GRUP

**Correcció propietària de replay**: `VerifiedIntentRetirementService.php` commit `f62802f15878afc0f113ad5ef5fb6f7812efb206`, blob `698585c38ab158ac98e9f1f7cb609c59b2ae238a`. Abans de declarar idempotent una retirada anterior es reconsulta, sota el lock d'ordre, el journal signat, la notificació, el cobrament, la reclamació externa i la cua; qualsevol evidència nova força reconciliació (409) sense repetir el cobrament. El replay exigeix també DS_ORDER, UUID_OPERATION, IDPAG, SOURCE_TYPE i SOURCE_ID exactes en el ledger. No canvia el comprovant bancari d'origen, cap factura o matrícula.

**Venciment GRUP**: commit `9c7bc60c26b77532e4dde9e68c1942ae8bfab12c`, blob `7f0d902c14797b37bec423214a1554faa11ae99c`. Exclusivament `EXPIRES_AT === null` és l'excepció històrica; buit, camp absent, espais, data impossible i valor no textual són conflicte. Nou test unitari de reús en `Uc112GroupIntentReuseExpiryTest.php` blob `8e82df077b433bf7a65a04963e59f90b02af9593` (9 mètodes). Proves afegides al motor: `Uc112VerifiedCourseIntentRetirementTest.php` 34 mètodes i `Uc112VerifiedSharedIntentRetirementTest.php` 29 mètodes. Les dues suites encara no s'han executat sobre un checkout complet.

**Evidència local acotada**: 32/32 PASS PHP 8.4.24 de l'extracte de replay, amb ledger fals i cinc fonts de conflicte, i 30/30 casos del fragment de caducitat GRUP en tres zones horàries, lint PASS. Les proves executen fragments extrets (no la classe productiva completa ni MySQL). El workflow del motor ha produït failure amb `steps=null` i logs absents: **CI_BLOCKED**, no FAIL funcional. Cap merge, DDL, flags o desplegament.

## Tancament addicional reús bancari GRUP — 16/10/2026

**SUPERADA PER aquest tall** la referència de blob GRUP 7f0d902c i el recompte anterior. El servei propietari és ara `RedsysGroupPaymentIntentService.php@6cf9ef904872ebe141eead5340bf7cbee13e54c0`, commit `6c44333255c10877ad90aa47327adc6a3d3709b2`: un intent GRUP històric amb DS_ORDER en blanc, padded, amb símbols o sense els quatre dígits inicials **no** es retorna al checkout, encara que la resta del snapshot sigui coherent. Usa literalment el mateix patró 4–12 alfanumèrics del productor/journal; no retalla mai la identitat signada. Prova del front `Uc112GroupIntentReuseExpiryTest.php@9697fd02fb9e6f8c5b5f32903703f26912684d67` (10 mètodes). Manté el venciment explícit estricte i el filtre de retirada verificat.

**Repetició del probe local de replay:** 64 PASS / 0 FAIL en quatre canals amb fake PDO, en lloc del primer muntatge de 32 casos. El codi PHP del checkout complet i MySQL segueixen sense execució acreditada; els 214 PASS agregats del dossier 32 corresponen a fragments extrets, no a 214 requisits nous. Tot continua en branca, sense merge, migracions ni desplegament.


## Verificació amb el main posterior al lot (16/10/2026)

**Main reconsultat** `f5adf29c7ba5ca2d3a0beacd797b966ae80b827c`. Han canviat el worker/classificador/queue de UC-003/052, però els blobs del motor de retirada, creador GRUP/PACK i genèric segueixen sense els enduriments nous; no declarar-los integrats. El nou `pay-domain-deployment.json` main (blob `02210f2c193f8c5b01c25821233b65c373288302`, **862 sifFiles**) encara omet les vuit peces UC-112. El manifest del propietari #976 conserva 879 paths i els vuit UC-112, però li manquen **dos scripts que sí declara el main**: `scripts/inspect-redsys-callback-queue.php` (no existeix a la branca antiga) i `scripts/verify-redsys-callback-queue-health.php` (existeix amb blob `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1`, diferent del main `54eed805c12b96a0ea3f6350096c9a80ded28aee`). **No promocionar una simple entrada de manifest sense el runtime i proves del front UC-003/052**. Aquestes dues dependències es documenten per a la reconciliació del paquet; no es crea una implementació competidora. El lector UC-112 continua exigint job real `PROCESSED` amb UUID_PAYMENT i UUID_FACTURA, coherent amb el classificador main, però no hi ha E2E provada.

**Estat d'UC-112:** correccions de codi preparades a #976/#856/#852 i contractes estàtics 19/19 en composició; encara manca integració autoritzada i verificació real. Cap merge, package build, FTP, DDL, flags ni deploy executats.
