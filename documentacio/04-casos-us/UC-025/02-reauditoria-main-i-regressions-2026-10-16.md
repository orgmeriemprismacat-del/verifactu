# UC-025 / UC-025a — reauditoria i correccions sobre main, 16/10/2026

Estat: **PARCIAL / NO-GO de tancament i d'entorn**. Continuació de la PR #916 existent; cap candidata competidora, merge, desplegament, FTP, migració ni flag.

## Tall i decisions consultades

- main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- #916 abans del canvi: `8470a7c303087fa778470cadc4a56d7abceb9968`, OPEN/DRAFT. Merge-base amb main: `6f72def5b5b638e0582733a174190da7717bd9c6`; 9 commits ahead / 259 behind. No s'ha fet merge ni rebase. El servei, repositori i endpoint main continuen amb blobs `a81b214f7354f2aebbb992c2d3ed66bf65d3a98b`, `db86789cd691af232887f88deb9cc34c048fd570`, `0645a4d8afe1b55a31b9a0a5e87e7f0e0124696f`.
- Llegits AGENTS, README general/documental/SIF/INTRANET/tests, plantilla PR, registre `3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904`, protocol DEC-GOV, decisions DEC-FRAC (`1138901b8c50c0509c0cb8d7f348af2787dd7a06`), DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 i decisió de propietat del lector CURS del 16/10. Fitxes UC-025/025a històriques revisades; no es promocionen com a evidència.
- Regles preservades: comptador persistent WEB; PACK/GRUP poden compartir IDPAG; un IDPAG repetit no demostra doble cobrament; diagnòstic TPV sense emissió ni registre de cobrament. Les correccions comproven integritat de dades; no aproven criteris fiscals nous.

## Recorregut UC-025 i canvis reals

`POST /api/payments/reconcile.php` → autenticació HMAC/anti-replay → rols configurats → action/JSON → TpvReconciliationService → TransactionRunner i TpvReconciliationRepository → reconciliation_run/item. Consulta notificació Redsys, journal signat, cobraments i assignacions/factura. GET retorna 405; rol no admès 403; dades invàlides 422; replay incompatible/incomplet 409. Una excepció dins transacció fa rollback; errors SQL no tipificats arriben com 500. No s'ha exercitat HTTP.

Els imports exactes, el validador de lot i la comprovació de files en replay de #916 continuen **només en branca**. Aquest increment afegeix:

1. Abans de MATCHED, comprovar en cèntims que totes les assignacions són positives i cobreixen exactament el cobrament. Un import invàlid, infraassignat o sobreassignat retorna `CONFLICT / SIF_ALLOCATION_AMOUNT_MISMATCH / REVIEW_ALLOCATION / PENDING`. No modifica cap assignació. Es resta d'un romanent per evitar desbordament de sumes.
2. `source_line` explícit exigeix enter positiu representable; no convertir silenciosament `1.5`, booleans, matrius o text parcial a un enter. Camp omès conserva índex+1.

Recuperació: revisar l'evidència i corregir al flux propietari. Un replay retorna el diagnòstic immutable guardat; per reavaluar noves evidències o diagnòstics històrics després de la correcció cal clau nova. No recalcular ni sobreescriure runs antics. Una resolució suggerida no executa cap worker, cobrament, factura, PDF, SMTP ni outbox.

`input_hash` segueix declarat pel consumidor. No acredita fitxer custodiat, autenticitat bancària o liquidació. MATCHED només és coherència entre les fonts disponibles. Pendents parser/consumidor segur, custòdia, comissions/compte bancari, autoritat del banc i prova de concurrència real.

## Rectificació UC-025a: backend legacy present, canal segur incomplet

**SUPERADA PER aquesta reauditoria** la inferència de `01-consolidacio-main-2026-10-16.md` que la pantalla és només un shell i no hi ha backend acreditat. No s'ha deduït el backend a partir del JS: s'ha llegit explícitament el blob complet d'Intranet.

Fonts i recorregut:

- Pàgina/JS/CSS Drive i original: blobs respectius `9a0a9f18b64cb6b74755f69ece102f19aa5a06a9`, `ba39e4dedfed02de02c245ab5e6d0f73b72dead5`, `5e90317486347b9b6785ba63afbb6f50677f9f38`, idèntics per parella.
- JS → URL fixa PROD `ajax/mostrarMain.php` → sessió/permís d'apartat legacy → `Intranet::mostrarPage` per `/facturacio/comprovar-idpags/` → `__mostrarPage_Facturacio_Comprovar_Duplicats_IdPags`.
- `codi-drive/intranet-actual/Intranet.php` blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`: consultes `cnsDuplicateIdPag` i `cnsInfoInscByIdPag`. Primera consulta agrupa inscripcions TIPUS_INSC=I, IDPAG!=0, exclou D/C/X i exigeix COUNT>1. La segona llista les inscripcions del grup. No consulta cobraments SIF ni banc.
- `intranet/Intranet.php` blob `5fbd833c4e04922101ceb49d6df71c00b67d8d7d`: consultes i renderitzador **ja consolidats/adaptats**; mètode comparat íntegre, igual després de substituir ConnexioWeb per LegacyConnexioWeb.
- `intranet/ajax/mostrarMain.php` blob `ab3dd6a9315474a7f4d6cbe88b013f68c7d7272a` només admet `Uc001InvoicePageView::ROUTE`, sota gates i autenticació UC-001; no exposa el dispatcher general. La pàgina `intranet/facturacio-comprovar-idpags.php` no existeix al tall (404).

Per tant hi ha **backend legacy integrat**, però no inspector SIF de dobles cobraments ni recorregut HTTP d'aquesta pàgina consolidat. La consulta compta inscripcions repetides, no pagaments duplicats. També hi ha renderitzat directe de dades personals sense escapament en el mètode històric, imports per resta legacy, ordre de columnes curs/mes invertit i links legacy de factura/alumne. No promocionar la pàgina ni activar el mètode com a inspector fiable sense adaptar aquests punts, ACL i fonts.

Error legacy: prepares fallen amb 4411/4412/4413; mostrarMain legacy captura Exception i mostra missatge. No hi ha reparació fiscal ni resolució persistent en aquest subrecorregut. Documents/notificacions: cap generació, només navegació.

## Matriu de consolidació i no duplicació

| Peça | Classificació i acció |
| --- | --- |
| API reconcile, repositori TPV, DecimalAmount i DDL setembre | Ja consolidats a main; reutilitzats |
| Servei TPV i contracte unitari | Adaptats dins #916, no integrats |
| Test replay MySQL i runner selectiu #916 | Conservats, test MySQL pendent |
| Intranet.php: consultes/renderitzador IDPAG | Ja consolidats/adaptats; no confondre amb canal funcional |
| Pàgina/JS/CSS Drive/original | Pendents de promoció adaptada; fonts preservades, no còpia literal |
| mostrarMain canònic | Substitueix dispatcher legacy per frontera UC-001; no reoberta |
| Inspector SIF d'identitat/cobraments i consumidor UC-025 | Pendent d'implementació/intregració i de contracte de dades/autorització |

PR comprovades: #532 merged `fef9039a62b52fd0782d665ff0abdca187cd93e5`; #886 merged `f6f33d3cb3c669fe910001053a8cba4ee7b20e8e`; #898 merged `d3a7f647770f2b9995502af99eb3f537f4d0399d`; #938 merged `f3fb5bfca3583fc6964a29643a91b7830b34b5c3`; #933 merged `ffcf93b7aabec563a81f426d4a4819367082cc41`. No equival a gates d'entorn superats (#887).

Llistes de fitxers de #911/#918/#919/#926/#927/#903 consultades: no editen el servei TPV d'aquest increment. No tocar aquests fronts. #927 conserva la dependència de traça `payment_action_event` a l'entrada de conciliació; el journal reconciliation_run/item no equival a aquest contracte d'auditoria. #843 continua oberta i proposa destí INTRANET complet en documentació, no és una promoció executable integrada. La frontera de lectura UC-001 s'ha de coordinar amb el seu front; no restaurar mostrarMain legacy.

## Proves reproduïdes

PHP 8.3.6; subconjunt local de fitxers complets descarregats per SHA, amb autoload/bootstrap reals, servei/repository/DecimalAmount complets. No checkout Git complet ni extracció de mètodes. Extensió mbstring real carregada d'un paquet PHP compatible local; sense polyfill. PDO doble només al test de lectura d'assignacions; no simula MySQL/transaccions.

| Comprovació | Resultat |
| --- | --- |
| Dues regressions noves sobre servei previ #916 | 4 PASS / **2 FAIL**: fals MATCHED i truncament de línia reproduïts |
| Runner selectiu després de corregir | **6 PASS / 0 FAIL** |
| Lint de 13 fitxers PHP locals del perímetre | **13 PASS / 0 FAIL**, inclòs servei complet |
| Runner sense carregar mbstring | exit 2, **NO EXECUTAT** explícit |
| Tests replay MySQL i signed evidence, suite SIF general | **NO EXECUTAT**, sense pdo_mysql ni BD sintètica configurada |
| HTTP/HMAC/rol, concurrència, navegador i hosting | **NO EXECUTAT** |
| Comparació Drive/original/Intranet i estats PR | Revisió estàtica; no prova runtime del canal |

Comanda: `php -d extension=/ruta/local/mbstring.so sif/tests/run-uc025-contract-no-db.php`. En servidor amb extensió activa: `php sif/tests/run-uc025-contract-no-db.php`. El runner general descobreix automàticament Unit/Integration; no cal editar-lo.

## Pendents separats

- **Codi UC-025:** consumidor/parser/custòdia i validació del fitxer, concurrència/idempotència INSERT i auditoria d'acció coordinada amb UC-086.
- **Codi UC-025a:** canal de lectura autoritzat, escapament i adaptació de la pantalla; correlació d'identitats amb SIF i origen de compra abans de classificar dobles cobraments.
- **Decisions:** contracte d'origen bancari i política de classificació de casos amb evidències parcials. No inventar-les a partir del recompte d'IDPAG.
- **Configuració/dades:** HMAC, signed path, rols, rutes per entorn i permisos efectius; inventari read-only de les fonts amb IDPAG/DS_ORDER/UUID i estat del comptador WEB. No presentar migració històrica com a pendent per notes anteriors; la verificació del writer nou és separada.
- **Entorn posterior:** MySQL 8 controlat, dues connexions, replay/rollback/FK, evidències Redsys, HTTP i canal intranet, fitxer bancari independent. Sense executar proves expressament ajornades o entorns reals.

DOCUMENTAT i IMPLEMENTAT en #916; PROVAT localment només el perímetre indicat; VERIFICAT d'entorn: no; DESPLEGAT: no. Cap de les dues UC es declara acabada.

> **SUPERADA PER la [implementació del circuit diagnòstic](03-implementacio-circuit-diagnostic-2026-10-16.md)** quant als pendents de consumidor CSV, custòdia, inspector i canal autoritzat, UI i reintent de curses. Els límits d'entorn i d'integració es mantenen i es detallen al nou document; aquest tall es conserva íntegre.
