# UC-002 / UC-023 — Projecció WEB d'una família de F1 per matrícula (18/10/2026)

**Propietat del codi:** candidata #903. **Consumidor PAY/SIF:** #929 (branca diferent). **Estat:** IMPLEMENTAT EN BRANCA, proves locals de política i PDO simulat; **NO INTEGRAT A MAIN, NO VERIFICAT AMB MYSQL, NO DESPLEGAT**. Sense migració/FTP/flags/merges.

## SHA i fonts de governança
- `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` en començar. Cal renovar el HEAD abans de consolidar.
- Llegits `AGENTS.md`, `registre-decisions.md`, protocol, DEC-FRAC-2026-10-11-01/02/03/05/06 i dossier UC-002 de projecció postcommit.
- La regla aprovada és conservar un únic rebut immutable, diverses F1 legítimes per una matrícula, sense duplicar cèntims ni facturar cap deute fictici. `OrdinaryEnrollmentPaymentProjection` **conserva** els seus guards de factura única, PACK/GRUP i lifecycle. No es relaxen.

## Codi canònic candidat i procedència
| Fitxer | Git blob exacte | Responsabilitat |
| --- | --- | --- |
| `sif/src/Service/CourseInstallmentFamilyProjectionPlan.php` | `67a0ac11f3f0cda1ff350962589825ebda885efc` | Política pura de família fiscal, pagaments i lots exactes |
| `sif/src/Service/CourseInstallmentFamilyWebProjection.php` | `ffd896c97ebe9fa33e87c8a11c3c4a293afc0c39` | Locks comuns CURS, snapshot SIF fresc i transacció WEB |
| `sif/src/Service/Uc023WebPaymentProjectionRuntime.php` | `14faa796f5dc95f3e4104e304b16f8221a486002` | Consumidor postcommit opcional, preserva CHARGE i retry_payment=false |

És una implementació **nova i específica** feta en la branca que ja té la projecció WEB (#903), no restauració de `original/` ni escriptura dins `codi-drive/`. Es reutilitzen `SifException`, `Uc002WebPaymentProjectionRuntime::writerConfig` i els mateixos mutex de CURS. El camí ordinari UC-002 segueix inalterat.

## Recorrgut verificat
1. Després d'un `CHARGE` confirmat de la ruta signada #929, `sif/public/api/payments/installment.php` prova de consumir opcionalment `Uc023WebPaymentProjectionRuntime`. En #929 sense #903 retorna `web_projection.status=PENDING`, sense cap excepció econòmica. Si falla WEB, la resposta confirma el UUID_PAYMENT i `retry_payment=false`; no es torna a enviar el pagament.
2. El runtime exigeix l'envelope de rebut reconegut, UUID de factura coherent amb el rebut, matrícula positiva exacta, dependència de config privada i el **nou gate** `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1`. El gate queda OFF. Només development/test/preproduction podrien connectar el writer diferenciat de `Uc002WebPaymentProjectionRuntime::writerConfig`. Producció continua bloquejada.
3. El projector comprova WEB InnoDB, aplica el mateix `SIF.CURS.<hash matrícula>` mutex que UC-002 i el callback, bloqueja `inscripcions` a WEB, verifica `IDPAG`, tipus ordinari i estat acadèmic. **Després del lock WEB** obre una nova lectura transaccional SIF per no sobreescriure una instantània antiga.
4. Descobreix **tota** la família de F1 pel creuament dels orígens `fact_rels` i `factura_linia`. No accepta familiars ocults, duplicats, F1 alienes, rectificatives, estat no ISSUED, receptor fiscal diferent, PACK/GRUP, més de 50 factures ni línies fiscals amb descomptes no quadrats. Cada F1 té una matrícula ORIGIN i un producte positiu, amb descomptes negatius sense font separada.
5. Recupera tota l'atribució econòmica: cada `UUID_PAYMENT` confirmat CHARGE ha de tenir `SUM(payment_allocation)=payment_transaction.IMPORT`, inclosos rebuts mixtos repartits entre dues F1. Cada parella pagament/factura exigeix un lot `EXTERNAL_ALLOCATION` amb matrícula, línia fiscal positiva, EUR i import idèntic. Qualsevol moviment REFUND/COMPENSATION, lot orfe o transacció fora de la família exigeix REVIEW (no es compensa per diferència).
6. Suma pagaments **una sola vegada per UUID_PAYMENT**, en cèntims, i comprova cobertures fiscals per factura i obligació `inscripcions.A_PAGAR`. Només substitueix `WEB.inscripcions.PAGAMENT` pel total recalculat, i preserva `DATA PAG` anterior o l'omple quan s'ha liquidat; `INSC CURS` només canvia M→1 en pagament complet. No altera `A_PAGAR`, descomptes, factures, `fact_rels` o fons.
7. Relectura WEB dins la seva transacció i COMMIT. Fallada/commit ambigu ⇒ PENDING/REVIEW amb `retry_payment=false` i recuperació rellegint mateix origen SIF, mai POST monetari nou.

## Exemples i regressions
- Primera fracció 40 € sobre obligació 90 € ⇒ `PAGAMENT=40.00`, resta 50.00. Dues F1 de 40 + 50 ⇒ `PAGAMENT=90.00`, no 180.
- Rebut mixt amb dues assignacions 10 + 40 ⇒ un únic UUID_PAYMENT comptat una vegada, dos lots comprovats, import cobrat 50.
- Replay, doble projecció, descomptes negatius, import alterat, orfe/duplicitat de lot, família rectificada, devolucions, pagador aliè i fallada de WEB.
- **PASS local amb PHP CLI 8.4.24 i bytes idèntics a GitHub:** política pura **29 PASS**, projector PDO simulat **11 PASS**, runtime simulat **8 PASS**, total **48 PASS / 0 FAIL**. Els tests estan versionats:
  - `php sif/tests/run-uc023-family-projection-pure.php`
  - `php sif/tests/run-uc023-family-projection-pdo.php`
  - `php sif/tests/run-uc023-family-projection-runtime.php`
  - `sif/tests/uc023-family-fixture.php`
  - Hash blobs respectius `088d0087`, `9fff8831`, `5ff7a527` i `c33c40a9`; quatre fitxers amb `php -l` PASS. Dobles PDO/entorn, sense PHP/MySQL hosting.
- **NO EXECUTAT:** MySQL 8/InnoDB en dues connexions reals, `GET_LOCK` entre processos, configuració/grants efectius, HTTP HMAC/nonce i navegador darrere 503, BD històrica, FTP, DDL, AEAT, SMTP, PRE/PROD. GitHub Actions amb jobs fallits sense passos no són una prova funcional reproduïda.

## Recuperació privada posterior al COMMIT (nova CLI)

`sif/scripts/recover-uc023-web-family.php` (blob exacte `ebff96abe25fd1297ad4b9b596f72a1f7a71dd67`) afegeix l'entrada operativa específica que mancava, sense tocar `recover-uc002-web-payment.php` ordinari. Sempre és CLI i només development/test/preproduction; producció i HTTP estan prohibits. **No fa cap cobrament, factura, reintent econòmic, backfill o correu.**

```bash
# Llista de matrícules candidates del ledger SIF durable (sense WEB)
php sif/scripts/recover-uc023-web-family.php --list
php sif/scripts/recover-uc023-web-family.php --list --after=100
# Consulta de nombre de rebuts confirmats (sense WEB)
php sif/scripts/recover-uc023-web-family.php 100
# Aplicació SOLS després d'autorització de l'entorn i flag:
php sif/scripts/recover-uc023-web-family.php 100 --apply
```

La llista és **descoberta de candidats**, no acredita que la família és correcta ni que la projecció està pendent. `--apply` requereix `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1`, el writer privat separat i `CourseInstallmentFamilyWebProjection` amb tots els seus guards. Un error retorna `PENDING_OR_REVIEW`, `retry_payment=false`, sense divulgar SQL o credencials. PHP CLI 8.4: `php -l` PASS i quatre proves d'arguments invàlids amb exit 2 PASS; consulta i apply reals **NO EXECUTATS**.

## Límits i dependències
- **#929** incorpora el dispatch opcional postcommit, però #929 i #903 NO estan fusionades ni necessàriament coinstal·lades; sense la classe de #903 retorna PENDING explícit.
- La primera fracció MANUAL sense F1 necessita encara un emissor fiscal manual realment autenticat/atòmic; el preflight de #929 no fa d'emissor.
- #702 governa reemborsaments, canvis, baixes, compensacions, crèdits i famílies transformades; aquest projector rebutja aquests casos, no els regularitza.
- El projector ordinari UC-002 no es substitueix, i les notificacions d'UC-023 segueixen opt-in i deshabilitades fins a validació.
- **SUPERADA PER aquest lot, NOMÉS EN BRANCA:** la manca d'un projector WEB per a dues F1 ordinàries de la mateixa inscripció. **NO SUPERADA:** la manca de proves d'entorn, reconciliació de lifecycle o fusió de dependències.

**Dictamen:** codi de projecció UC-023 implementat en candidata, proves pures/PDO simulats passades, E2E i integració a main pendents, **NO-GO operatiu**.
