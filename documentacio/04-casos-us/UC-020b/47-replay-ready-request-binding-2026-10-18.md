# UC-020b — Recuperació de journal READY i vincle estricte de request_id (18/10/2026)

**Propietària:** PR #973, branca audit/uc020b-sensitive-invoice-projection-20261016. **Main revisat de partida:** bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653. **Branca abans:** 31f2947535d7b1be07c73eb0ec202477e09963e8. **Commit de codi:** 3b63771d115703cc6933edd17a14be214180d8ba. **No integrada ni desplegada; NO-GO funcional.**

## Defectes reproduïts i correcció

1. **Request creuada en resposta de fase.** El gate `UC020bSecretaryProjectionGate::publicResult` validava UUID, estats i `payment_enabled=false`, però no comparava el `request_id` de la resposta amb la petició signada. Ara exigeix `expectedRequestId` i coincidència exacta a `prepare`/`acknowledge`, independentment del nonce HMAC. `intranet/ajax/alumnes/projectSensitiveDiscountPrice.php` li passa l'ID de negoci validat, no un valor de sessió ni la capçalera de transport.
2. **Replay READY sense nova prova opaca.** El journal canònic `SensitiveDiscountProjectionJournal::prepare()` pot retornar `READY_FOR_WEB` quan el mateix `request_id`, expedient, actor, revisió i hash ja havien estat confirmats. La UI interpretava tota resposta de `prepare` com WAITING i exigia un nou consentiment. Ara diferencia `WAITING_RECONFIRMATION` de `READY_FOR_WEB`; només avança a READY si `idempotency_reused===true`, preserva el mateix ID i elimina el camp de prova local. Una resposta READY amb `false` es rebutja al gate i al client. Això **no genera ni presumeix** cap nou consentiment: la prova anterior ja ha de constar verificada i durable al SIF.
3. **Errors/recovery:** un `complete` incert continua portant únicament a `reconcile` amb el mateix ID, sense segon CAS WEB. Un replay READY no fa cap mutació directament: només desbloqueja el botó que invoca els locks i payment fence existents. Les respostes amb un request diferent es deneguen abans que el navegador vegi un èxit.

## Blobs exactes, estat i procedència

| Fitxer de la PR | Blob Git | Classificació |
| --- | --- | --- |
| `intranet/UC020bSecretaryProjectionGate.php` | `a1fc14e72677d7e928cca4b67ebf08df98952764` | Adaptat en branca; no és a main |
| `intranet/ajax/alumnes/projectSensitiveDiscountPrice.php` | `0a748a0efc9b06d58d851e4bd46d92c65c521d35` | Adaptat en branca; reutilitza client HMAC existent |
| `intranet/js/uc020b-price-projection.js` | `10b4e12f691d4d75ea45989ce2d92e2f3a4cc4f8` | Adaptat en branca; sense codi fiscal llegat |
| `intranet/tests/uc020b-projection-transport-pure.php` | `6dbdb2304cc3a62f9a634bc7143886e2502f846b` | Prova real PHP ampliada |
| `intranet/tests/uc020b-price-projection-ui.test.cjs` | `ecf12c859083e5d5e98391d19e697397e7822f8f` | Prova real Node ampliada |

Els contrastos originals amb `codi-drive/web-actual`, `codi-drive/intranet-actual` i `original` continuen al dossier 45; cap fitxer d'origen no s'ha modificat. El nou recorregut conserva les fronteres canòniques amb UC-116 i els canvis d'UC-020c/d i UC-107. No es reintrodueix la rutina legacy de correus, enllaços TPV o factura.

## Proves executades (blobs identics als publicats)

- **PHP 8.4.24 CLI:** `php -l intranet/UC020bSecretaryProjectionGate.php` i lint del runner: 2/2 PASS; `php intranet/tests/uc020b-projection-transport-pure.php`: **21/21 PASS, 0 FAIL**, incloses peticions creuades, resposta sense ID esperat, replay READY cert i READY fals.
- **Node 22.16.0:** `node --check` del JS i del test: 2/2 PASS; `node intranet/tests/uc020b-price-projection-ui.test.cjs`: **28/28 PASS, 0 FAIL**, inclòs reenganxament al journal READY sense nou acknowledge, rebutjant READY no acreditat i preservant recuperació de commit incert.
- **Revisió estàtica remota:** SHA de les quatre fonts executades idèntics als blobs de la branca; endpoint PHP actualitzat i verificat pel SHA de GitHub. Això no és una suite E2E.
- **NO EXECUTAT:** HTTP/HMAC contra PAY DEV, base de dades MySQL real i concurrència de dues sessions, migracions, grants, recuperació fiscal, SMTP, Redsys, AEAT, PDF, PRE/PROD, i conjunt de 38 runners del checkout. La CI GitHub de la branca pot indicar `failure` amb `steps=[]` sense provar cap error funcional; revisar al SHA actual.

## Regles vigents, dependències i NO-GO

- Es manté la DEC-UC020-FALLBACK-2026-10-16-01: denegació documental definitiva → provar Alumne PrisMa → tarifa ordinària si no és elegible; error o pendent no és denegació. L'import és sempre del servidor, no del POST.
- UC-116 aporta custòdia i revisió documentals; el seu worker `UC116_DOC` amb IDPAG no es força a executar sobre `INSCRIPCIO` provisional de la UC-020b.
- **Pendent decisió i validació fiscal:** regles/acreditació TIPUS 5–8, retenció, text públic genèric, permisos UC020B_* i concedents, emissor autèntic del consentiment/revisió, configuració de les set closures privades, notificació neutra, compatibilitat comercial i ajustos postfactura.
- **Pendent entorn després del desenvolupament:** InnoDB físic web_dev, grants/HMAC/sessions/CSRF, prova real de receipt/fence de tots els canals i reconciliació després d'errors de COMMIT, dades de catàleg i preus vigents, E2E WEB/PAY/SIF; cap activació de flag, DDL, FTP, merge o desplegament.

**SUPERADA PARCIALMENT la interpretació de dossier 46** segons la qual tota resposta `prepare` requeria necessàriament una nova prova: el replay amb `READY_FOR_WEB` i idempotència acreditada representa una confirmació prèvia ja persistent. No supera la necessitat que el consentiment original sigui verificat per un emissor i proveïdor aprovats.
