# UC-002 — Projecció monetària WEB i recuperació postcommit

**Candidata #903, continuació des de `1b674027f3358bd9896fc9a142f2569ff3b03a37`. Main revalidat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT / NO INTEGRAT / NO DESPLEGAT. UC global PARCIAL.**

AGENTS (`c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), registre (`3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904`), protocol DEC-GOV, README i dossiers consultats. Es mantenen DEC-IDEMP, DEC-MANUAL-SHARED-ORDER i DEC-FRAC vigents: el SIF és l'origen econòmic; un error WEB no autoritza un segon CHARGE. Aquest canvi implementa aquestes regles, no aprova una regla fiscal nova.

## Recorregut implementat

1. `register.php` conserva el gateway canònic: cobrament, assignacions, lots i auditoria terminal dins la transacció SIF. El consumidor WEB s'invoca **després** del retorn del gateway/TransactionRunner. Cap connexió WEB dins la transacció de cobrament.
2. `Uc002WebPaymentProjectionRuntime` només considera INTRANET amb una assignació INVOICE_PAYMENT. Retorna PENDING quan està desactivat o no pot completar WEB; conserva `ok`, `uuid_payment` i idempotència del cobrament. No envia correus. La pantalla explica que el resum WEB queda pendent i impedeix interpretar-ho com un cobrament a repetir.
3. `OrdinaryEnrollmentPaymentProjection` descobreix fins a 200 matrícules explícites, comprova InnoDB a WEB i adquireix els mutex **SIF.CURS.sha256(ID_INSC)** en ordre numèric. Usa el mateix nom que el liquidator/projector CURS existent.
4. Obre una transacció WEB pròpia i bloqueja totes les inscripcions en ordre. **Després** obre una nova instantània de lectura SIF; revalida la topologia, F1/A ISSUED, fonts ordinàries i capacitat fiscal neta per matrícula. La capacitat reutilitza EnrollmentInvoiceNetCapacity: àncora positiva amb descomptes negatius explícits, sense canviar línies.
5. Cada assignació de pagament CONFIRMED ha de quadrar **individualment** amb els seus lots. CHARGE/EXTERNAL_ALLOCATION, COMPENSATION/COMPENSATION_ALLOCATION i REFUND/REFUND_EXIT es contrasten per UUID, matrícula, línia àncora i EUR. No n'hi ha prou amb dues sumes globals iguals. Els imports es tracten en cèntims amb control de desbordament.
6. La projecció substitueix PAGAMENT pel total net vigent; no suma una altra vegada el rebut ni fa GREATEST. Pot reflectir un reemborsament amb procedència completa. Només una matrícula íntegrament pagada passa de M a 1, preservant la resta dels estats. DATA PAG usa la data dels moviments persistits i conserva el valor anterior quan ja existeix.
7. Tanca la lectura SIF, actualitza **només PAGAMENT, DATA PAG i INSC CURS**, rellegeix les postcondicions i confirma WEB. No escriu FACTURA_RELACIONADA, fact_rels, OBSERVACIONS, preu, matrícula ni taules fiscals. Un error fa rollback WEB; un commit ambigu requereix rellegir/projectar la mateixa factura.

Exemple executat: lots originals 60+20 d'un rebut de 80 sobre contractes 60+50 → WEB 60+20. Replay → 60+20. Saldo confirmat posterior 60+50 → WEB 60+50. Reemborsament acreditat de 10 a la segona matrícula → WEB 60+10. No es redistribueix el primer rebut.

## Recuperació i convivència amb CURS

`sif/scripts/recover-uc002-web-payment.php` és CLI privada, mai una ruta HTTP d'operador:

```bash
php sif/scripts/recover-uc002-web-payment.php --list
php sif/scripts/recover-uc002-web-payment.php --list --after=UUID_FACTURA
php sif/scripts/recover-uc002-web-payment.php UUID_FACTURA
# Només amb autorització/configuració d'entorn posterior:
php sif/scripts/recover-uc002-web-payment.php UUID_FACTURA --apply
```

`--list` consulta els rebuts manuals CONFIRMED i les assignacions persistents, pàgines de 100 amb cursor explícit i sense tall temporal. Permet descobrir un cobrament encara que el procés mori abans de la resposta HTTP o del consumidor postcommit. No afirma que totes les factures llistades estiguin pendents: és descoberta de candidats, no una cua amb estat. La consulta individual és INSPECT_ONLY per defecte i no obre WEB. `--apply` només projecta; no registra, reemet, reintenta cobrament ni envia res. No s'ha afegit un planificador ni s'ha activat un worker.

`CourseLegacyPaymentSyncService` (`main` blob `496bb255a99dd1727abbf7968759c792eea455ba`) sumava només per IDPAG i podia baixar un resum que ja inclogués diners manuals sense aquell IDPAG. Ara detecta el rebut manual **sota mutex i lock WEB**, abandona la transacció de descoberta i allibera el mutex abans d'entrar al conjunt ordenat del nou projector. Revalida ID_INSC/IDPAG al destí. Si la projecció nova està desactivada o hi ha diverses famílies, refusa sobreescriure amb el total antic. La ruta CURS sense rebuts manuals conserva el seu comportament i les set regressions originals passen.

## Configuració posterior; cap activació feta

- `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1` habilita l'intent postcommit i l'apply CLI. Per omissió no es connecten a WEB. El handoff CURS també el requereix; no permet una sobreescriptura IDPAG-only quan està desactivat.
- Runtime i CLI admeten development/test/preproduction; production queda bloquejada. Cal SIF_ENV coherent al procés CURS.
- Credencials privades separades `SIF_UC002_WEB_WRITER_DSN`, `SIF_UC002_WEB_WRITER_USER`, `SIF_UC002_WEB_WRITER_PASSWORD`. El compte writer ha de ser diferent del lector WEB existent. Es reutilitza SifDatabaseCredentialBoundary per comprovar la BD física i la separació SIF/WEB/INTRA. TEST només accepta la fixture local `sif_test_uc002_projection_web`.
- Permisos mínims del writer: SELECT d'inscripcions i metadades de motor; UPDATE només de les tres columnes anteriors. No elevar el lector SELECT-only de la intranet ni compartir secrets. El callback CURS continua amb la connexió WEB explícita del seu wiring existent; cal verificar-ne permisos abans d'habilitar el handoff.
- **No DDL ni taula nova.** Els rebuts i lots existents són la font durable per a la recuperació. No hi ha checkpoint ni estat operatiu persistent nou; l'operació ha d'inspeccionar els resultats i els candidats en revisió.

## Procedència i no competència

| Fitxer necessari | Classificació i font |
| --- | --- |
| OrdinaryEnrollmentPaymentProjection | Adaptació dels invariants canònics CourseLegacyPaymentSyncService + OrderedEnrollmentPaymentPlan + EnrollmentInvoiceNetCapacity; nova implementació de la projecció ordinària per lots, absent a main |
| Uc002WebPaymentProjectionRuntime; recover-uc002-web-payment.php | Nous consumidors postcommit/recuperació de la mateixa projecció; no un segon writer fiscal |
| CourseLegacyPaymentSyncService i el seu test | Adaptats selectivament de main; test base `a3e9af29a5cca3f840534473369a21b83a5e093a`; set casos conservats |
| register.php; JS pagaments i test | Ja consolidats en candidata #903, adaptats per propagar el resultat postcommit sense perdre l'èxit monetari |
| Nous runners i probe de notificació | Nous; prova executable separada de la disponibilitat d'entorn |
| CoursePaymentNotificationService/worker | **Pendent de reconciliació amb #969**; no es modifiquen |
| LegacySyncService/RedsysLegacySyncingProcessor/journal | **En branca #946**, resum documental separat; no es modifiquen ni s'assumeixen integrats |
| Escriptures fiscals i save/send antics d'original/codi-drive | Substituïdes/retirades per al canal UC-002; no restaurades ni editades |

Fitxers relacionats comprovats a #994/#911/#852/#969/#997/#946/#880/#885/#929; cap portava CourseLegacyPaymentSyncService ni el nou projector. #946 porta el wrapper Redsys, LegacySyncService i sis CLI: no s'hi afegeix una implementació competidora. La cerca de PR pel nom del projector CURS existent només trobava #903. #838 ja fusionada tracta el pont documental, no aquest resum monetari.

## Proves i límits

PHP 8.3.6 amb mbstring natiu temporal, PDO simulats; Node VM i PHP HTTP a loopback. Sense configuració ni dades d'entorn:

| Prova executada | Resultat |
| --- | --- |
| Nou projector/runtime, errors, postcondicions, locks, replay i handoff CURS | **40 PASS** |
| CLI real amb configuració i connexió SELECT-only sintètiques | **11 PASS** |
| Set tests originals CourseLegacyPaymentSyncService | **7 PASS** |
| Intranet, capacitat neta i repartiment del lot anterior | **313 + 19 + 16 PASS** |
| JS real en VM | **11 PASS**, inclòs cobrament confirmat amb WEB PENDING |
| HTTP de barreres 503/410 | **30 PASS** |
| Probe de notificació manual contra main | **KNOWN GAP, exit 3**; rebutjat per DS_ORDER absent, no PASS funcional |

Total de l'estat actual: **406 casos PHP PASS, 11 JS PASS, 30 HTTP de barrera PASS**; el probe de funcionalitat absent no s'hi suma. Els resultats previs de 38/39 casos del projector queden SUPERATS PER els 40 després d'afegir la relectura material i el guard de família fiscal; es preserva al log. [Evidència](../../05-proves-i-evidencies/2026-10-16-uc002-web-projection-local.log).

**NO EXECUTAT:** MySQL real, dues connexions/concurrència, motors/grants efectius, E2E HMAC/sessió/ACL real, navegador/DOM, SMTP, PDF/QR, AEAT, hosting, PRE/PROD. Els dobles observen SQL i transaccions, no proven aïllament MySQL. No s'han executat proves de la branca #969 expressament ajornades; el probe executa el productor de main i la versió de #969 només s'ha llegit estàticament.

## Dependències de codi encara obertes

1. **Notificació manual/modal:** #969 revalidada durant la feina: de `e1f8920c244178f03306d49d6a3e8ec50f52c924` a **`fcdc879fcf33d2548b53a648577750b0c07a04a5`**, OPEN; productor blob `1203153a67ea95d7d502e8fe83210497f621d4fe`. Continua exigint DS_ORDER. `probe-uc002-manual-notification-gap.php` reprodueix el bloqueig de main (`945c7c8be60f951d1670d2df5d994d5e27c587fb`) amb identitats persistents vàlides i cap DS_ORDER fals. Dependència concreta: productor/consumer/plantilla manual i idempotència per rebut+destinatari, opció d'enviar i semàntica d'observacions/fraccionament. Un correu d'observacions no és automàticament un rebut. No tocar els fitxers del front ni activar enviaments.
2. **Resum documental:** #946 OPEN a `84d82173272f09ab0ff763a6fbb9472f2e7e3592`; journal i recuperació documentals no integrats. Cal composició del wiring amb aquest projector, no fusió implícita.
3. **Origen sense factura i modal d'alumne:** productor d'esborrany de servidor UC-001/023 i consolidació #738/#751 continuen dependències. La cerca buida no autoritza emissió. El shell no queda acabat per l'existència de la pantalla pròpia.
4. **Variants:** PACK/GRUP, REGAL, USOC finançat, fraccionament, baixes/rectificatives i canvi de pagador continuen als seus fronts. El projector ordinari refusa TIPUS_INSC diferent de NULL/buit, estat acadèmic fora de 0/1/M, una altra factura ISSUED, fonts especials, línies genèriques, reversions/alliberaments no reconciliats, import/ledger incomplets i cobrament IDPAG fora de la factura. Aquests casos requereixen codi/dades dels seus propietaris, no es declaren resolts amb un flag.

**SUPERADA PER aquest lot:** l'absència total de projector WEB per al cobrament ordinari que indicaven els dossiers del mateix dia. **No supera** els bloquejos de dades, notificació, origen, integració o entorn. Pàgina/cerca/detall/cobrament intranet continuen en 503; mutadors antics en 410. No merge, desplegament, FTP, migració ni activació de flags.

## Composició concurrent preservada

En publicar, #903 havia avançat a `dd66ea88ceba755f9bd52375ba3baf192489a0b2` (UC-023): AJAX efectuarPagament, test uc023-command-routing i dossier dedicat. El lease ha impedit sobreescriure el cap; els 16 paths d'aquest lot s'apliquen sobre el seu arbre `f70584ec69c6ac42a352bde1f50e731bc8656b8b`, sense cap solapament. Es conserva íntegrament la derivació de fraccions. Repetits 313 casos intranet i 30 HTTP de barrera sobre el consumidor concurrent: PASS. El runner nou de 15 casos retorna exit 2 perquè manca el mòdul #929; **NO EXECUTAT en aquesta composició**, no suma PASS. Receptor en branca `28289e9004adef212c078ba75b03e0a1150735fb`; no s'importa ni s'assumeix integrat. SUPERADA PER el seu dossier només la manca de derivació dedicada UC-023, no la integració ni l'entorn.
