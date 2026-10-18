# UC-008 + UC-081 · Integració selectiva executable (18/10/2026)

**ESTAT: CODI COMBINAT EN BRANCA INTEGRADORA; NO A MAIN.** Cap merge de PR, desplegament, FTP, modificació de BD, migració, reprocessament AEAT, secrets o flags. Aquesta candidata no certifica encara UC-008 ni UC-081.

## 1. Tall immutable i procedència

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Base exacta del lot: `main@ae658a01e82964281ab362dd01c89dd441b589c4`; tree `b92484bb39768911e9cd8f47665add766537923d`.
- Branca: `integration/uc008-uc081-selective-20261018`.
- Es pren cada fitxer amb **el SHA blob exacte de la PR origen**, en quatre commits ordenats i separables. No es fa merge de les branques divergides, ni cherry-pick de documents de control no inclosos en els seus canvis.
- [#1159](https://github.com/orgmeriemprismacat-del/verifactu/pull/1159) HEAD `2786c2cbe9176301876af5b35e0e61836bdf6388` → commit integrador `9597b770d959460f9f10525a87a5c4cfbc11484a`, 14 fitxers.
- [#864](https://github.com/orgmeriemprismacat-del/verifactu/pull/864) HEAD `d9a3e6d8234129812216122fda9e689268d4eb78` → `fcdb2167bd31e1b8edbe84909817362011190e56`, 6 fitxers.
- [#920](https://github.com/orgmeriemprismacat-del/verifactu/pull/920) HEAD `68e8e6b073c5ac81e4ca9adacd2469676b731b51` → `dd2cb92776b02ae3ce3f6fe26bd8a89325c33b08`, 13 fitxers.
- [#1023](https://github.com/orgmeriemprismacat-del/verifactu/pull/1023) HEAD `7fe1895ba9519e23491a84038e9e30e285d2a960` → `1d04c0ddc4c7b3ed1a2cd96e76e7131e2c866a1c`, 4 fitxers.
- Comparació posterior al quart commit: **4 commits ahead, 0 behind, 37 rutes** respecte de la base. Els quatre conjunts de rutes són disjunts. En les onze rutes modificades preexistents, el blob de main coincideix amb el blob de base de la PR font; les modificacions no sobreescriuen millores posteriors.
- `original/` i `codi-drive/` no es modifiquen. Històrics documentals de #864/#920 i fonts #236/#315 romanen conservats.

## 2. Recorregut integrat al codi candidat

1. **INTRANET, default-off**: `SifIncidentPanelRuntimeGate` rebutja fora de DEV. Pàgina `intranet/sif-verifactu.php` i JS canònic amb caché per sessió; POST només de consulta a `intranet/ajax/sif/sifIncidents.php` amb sessió, CSRF i HMAC. El llistat i el resum no mostren zero fals quan el servei no respon.
2. **SIF panel**: `sif/public/sif/incidencies/app.js` (font #864) tracta cinc mutacions, els errors HTTP/JSON estrictes i el resultat ambigu sense reintentar automàticament.
3. **Lifecycle/journal UC-081**: `IncidentLifecycleService`, `IncidentActionRepository`, `IncidentRepository` (font #920) endureixen replay d'ASSIGN, ADD_EVIDENCE, RESOLVE, DISMISS i REOPEN, el hash v2 del criteri de tancament i journal d'AEAT. Es preserven els hashes legacy; cap backfill històric, nova escriptura fiscal antiga ni canvi del worker AEAT fora del patch font.
4. **Bridge i evidències**: preflight intranet PRE només de verificació local (sense SQL/HTTP), revisions Git i timestamps comprovats al SIF, incloent bridge i menú; la verificació final és deliberadament fail-closed.
5. **Menú UC-081**: diagnòstic **DEV-only** de #1023, amb `ConnexioIntranet` read-only i consulta `intra_dev`; no és un preflight de menú PRE ni autoritza DML o activació.

**No integrat ni substituït per aquest canvi:** projector d'avisos #819, front real de navegació/menú i rols, lector restrictiu `intra_pre`, sessions/launch real sobre servidor, SMTP, PDF, Redsys, nous fluxos AEAT o reparacions d'altres UCs. La regla d'UC-008 és gestionar l'expedient i la traça, no reparar indirectament una factura o tramesa.

## 3. Validacions i criteri de sortida

**Comprovat durant la preparació:**
- HEAD, estats i fitxers de les quatre PR contra GitHub.
- Comparació de propietat de fitxers, 37 paths disjunts.
- Blobs exactes de quatre fitxers sensibles llegits de la branca integradora i comparats amb la font (repositori d'accions, JS panell, pàgina intranet i classificador menú).
- Històrics de les PR fonts: #1159 (24 PHP purs natius i 39 V8 simulant mòduls Node), #864 (41 Node aïllats), #920 (lògica parcial aïllada i tests nous no executats sobre HEAD final), #1023 (24 PHP offline). **Són evidències històriques a SHA/àmbit d'origen, no proves noves de la composició**.

**Preparat en aquest mateix lot:** `.github/workflows/uc008-integrated-offline.yml`, PHP 8.4 / Node 22, permisos read-only, lint i runners sense BD per a UC-008/081, JS SIF, client intranet, bridge/menú i comprovació de denegació de production. Un workflow publicat no és un PASS; consultar els passos del run.

**PENDENT / NO EXECUTAT en aquesta composició:** suite completa PHP/MySQL, locks/replay/transaccions i journal sobre base test; navegador/HTTP/CSRF/sessió/HMAC, logout/relogin, menú i recursos, projector, SMTP, document fiscal, Redsys, AEAT real i E2E PRE. Les verificacions d'entorn ajornades continuen ajornades.

## 4. Bloquejos i següents passos

- **Risc integrador prioritari:** provar junts el JS de #864 i el lifecycle de #920, inclosos `409` d'ordres obsoletes, `closure_criteria`, rollback atòmic, antigues claus d'idempotència i `ADD_EVIDENCE` posterior a REOPEN. Un PASS de regressions sintètiques no verifica locks MySQL.
- El menú PRE continua fora d'abast: `InvoiceReadDatabaseConnection` restringeix `SIF_ENV` a development/test. No usar el preflight DEV #1023 per fabricar un `menu.bridge` de PRE ni relaxar el guard sense decisió i prova.
- No duplicar la projecció #819 ni activar el writer alternatiu `intranet/scripts/sync-sif-incidents.php`.
- Revalidar la revisió instal·lada, rols/ACL, seguretat, fitxers de navegació originals, dades i esquemes quan s'autoritzi DEV/TEST/PRE.
- Revisar qualsevol nou commit de main i de les PR font abans de portar la candidata a main. La publicació d'aquesta branca no canvia l'estat dels PR d'origen.

**Estat final del desenvolupament d'aquesta candidata:** COMPOSICIÓ PUBLICADA EN BRANCA, verificació funcional conjunta pendent. **UC-008 NO TANCADA; NO-GO PRE/PROD.** Sense autorització expressa no es farà merge, FTP, flags, migració, AEAT ni desplegament.

Històric i referències SUPERADA PARCIALMENT: els estats antics de «codi només en #864/#920/#1023/#1159, sense candidat conjunt» queden superats **només dins aquesta branca integradora**, no a main ni a producció. Es conserven tots els dossiers originals.

## 5. Manifest i primer CI del candidat

- [Manifest JSON dels 37 blobs font](16-manifest-blobs-integracio-2026-10-18.json): per cada path, PR, HEAD d'origen, estat added/modified i SHA blob exacte. És un inventari de procedència, no una afirmació de desplegament ni de codi integrat a main.
- La PR d'integració és [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176), DRAFT.
- Primer workflow combinat de #1176: run [39152052579](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39152052579) completed/failure; job `integrated-offline` amb `steps=null`. No hi ha prova executable acreditada, ni FAIL funcional reproduït. Els workflows UC-081 `39152052513` i UC-008 evidence `39152052541` tenen el mateix patró. Cal executor CI operatiu o execució local **dels fitxers exactes d'aquest HEAD** per superar la barrera.
- Els tests de PHP 24/24 del validador i 20/20 del bridge corresponen a l'extracció local exacta de #1159 (blobs preservats en el candidat); no s'han executat ni acreditat encara els runners conjunts UC-081 o UI SIF en aquesta branca. NO-GO.
