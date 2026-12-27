# Factura manual · bloquejos de transport i recuperació DEV (27/12/2026)

Mandat de Meriem: revisar els bloquejos de codi que impedeixen les proves al DEV,
corregir-los i integrar amb main en mode transitori, **sense activar cap flag**.
Base revisada: `8b1fbfdbf585b35aaf83c1a804bc991a83fe82ae`.
Decisions vigents: DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01,
DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01; no es canvia cap regla fiscal
ni es concedeix cap autorització addicional.

## Correccions

- El constructor ordinari de `SifInternalApiClient` calcula i comprova també
  rutes de baixes, canvis de curs, crèdits i emissió genèrica. Una URL invàlida
  d'un mòdul no utilitzat bloquejava la cerca/revisió/recuperació manual abans
  d'arribar al seu endpoint. Els 30 usos del client al controlador manual
  passen per `forManualInvoiceWorkspace()`. En DEV, transport canònic
  HTTPS PAY-DEV, mateix parell HMAC, llista explícita de rutes i accions,
  timeout màxim 30 s, sense redirect ni reenviament automàtic de comandes.
  ECONOMICS i REGISTER conserven la configuració explícita i verificació en ús;
  una configuració errònia d'aquestes rutes no impedeix una consulta independent
  a manual-workspace. Fora DEV s'usa el constructor anterior. No es redirigeix
  una URL incorrecta cap a un altre entorn ni s'ignora una credencial absent.
- `STATUS` d'una emissió independent i `SEND_OPTIONAL` recuperen la factura
  congelada al SIF, no les dades actuals d'una entitat. Ja no obren una connexió
  a INTRA per aquests dos comandaments: mantenen la comprovació de l'esquema
  SIF, l'actor/rol, l'ownership i els gates de correu. `PREVIEW`, `ISSUE`
  i `LOOKUP_RECEIPT` exigeixen el PDO de `intra_dev`; cap emissió sobre
  dades no verificades. La comprovació de referència bancària continua
  sent de només lectura al SIF. No s'ha modificat numeració, hash, AEAT o
  cap propietari monetari.
- Diagnòstics separats de cerca exacta de factura a SIF i previsualització
  fiscal a SIF; els errors d'aquests passos no s'etiqueten com a consulta WEB.
  El log manté stage, referència, tipus i codi, no contingut/credencials.
- La prova estàtica de cobrament vinculat encara exigia el vell `503`
  incondicional del terminal UC023. Es comprova ara la condició de release
  qualificada abans d'autenticar, l'admissió de comanda abans d'executar,
  l'excepció de 503 i la seva conversió HTTP; els dos escriptors antics
  encara exigeixen la frontera anterior. No es canvia el terminal UC023.

## Proves locals

Execució PHP 8.5.13 WASM local (sense xarxa ni BD física de DEV):
- PASS `intranet/tests/manual-invoice-scoped-dev-transport-no-db.php`:
  reproducció del bloqueig del client genèric amb rutes alienes invàlides,
  scope manual amb totes les accions positives, negatius per ruta, URL,
  entorn, HMAC, gates de cobrament i terminals i tots els call sites.
- PASS `intranet/tests/manual-invoice-transport-no-db.php`.
- PASS `intranet/tests/manual-invoice-page-diagnostic-no-db.php` (9 checks).
- PASS `sif/tests/manual-independent-recovery-entity-isolation-sqlite.php`.
  PDO/SQLite real en memòria: consulta SQL de la comanda original sense INTRA,
  no emesa, actor aliè, rol aliè, esquema incorrecte, comanda malformada,
  correu OFF, font fiscal obligatòria i recompte immutable. La funció
  DATABASE() és una fixture SQLite per verificar la frontera, no MySQL8.
- 7 PHP modificats/nous: lint PASS.

Node 24.24: 5 scripts executats PASS:
`manual-invoice-enrollment-search.test.cjs`,
`manual-invoice-page-diagnostic.test.cjs`,
`manual-workspace-rectification-boundary.test.cjs`,
`manual-linked-collection-execution-boundary.test.cjs`,
`dev-linked-release-no-db.cjs` (a `intranet/tests/`).
El manifest PAY ja inclou el servei i l'endpoint; no cal un nou fitxer runtime
ni cap canvi de manifest/configuració.

## Proves del hosting després del pull i desplegament coordinat

1. A INTRA DEV, sessió real i permisos de l'apartat. Cerca per nom/DNI, número
   de factura i REGALA; obrir la rectificativa original. Si falla, conservar
   referència del missatge i stage `INTRA_MANUAL_PAGE`.
2. Consultar referència bancària existent/inexistent i comprovar que la resposta
   és de PAY DEV sense registrar diner. Si falla, contrastar HMAC/rols, accés
   SIF i esquema efectiu; no deduir que cal activar flags.
3. Preparar factura independent/vinculada i previsualització del PDF i correu.
   Les dades fiscals requireixen font INTRA DEV correcta; els àmbits vinculats
   també WEB i el propietari/ACL pertinent.
4. Si hi ha una comanda real anterior, recuperar-ne l'estat per la mateixa clau
   (no reemetre). Proves d'escriptura únicament quan els gates ja autoritzats i
   la qualificació de cada circuit ho permetin; verificar explícitament
   factura, cobrament, ACK, PDF, correu QA i AEAT desactivat segons runtime.

**Límits:** no s'ha accedit a DEV real, comprovat HMAC/HTTP del hosting, executat
MySQL8 ni fiscalitat, SMTP, TPV o AEAT; no hi ha certificació E2E, grants o
desplegament. No s'han modificat secrets, INI, permisos, migracions, flags ni
dades reals. L'eventual denegació d'un gate és una protecció, no un error de
càrrega a eliminar. Validació fiscal i GO operatiu continuen separats del merge.
