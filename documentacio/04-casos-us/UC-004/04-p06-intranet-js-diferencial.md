# UC-004 · A004-P06 · Diferencial de frontend (09/10/2026)

**Estat:** evidència de revisió de fitxers, NO migració frontend ni desplegament. El backend P06 és candidat a PR #317.

## Fonts de procedència

| Peça | Main (còpia de contrast) | PR #221 | Decisió |
|---|---|---|---|
| JS pantalla | `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` SHA `b801e84a6629e676c3d324e3f38c147182fba266` | SHA `4783fe1637076c88d82249f68eba8362226d0580` | Diferencial P06 de ~165 línies; requereix comprovació amb plantilla i imports |
| JS original | `original/intranet/js/alumnes-genera-factura-abans-pagar.js` SHA `7ed2f0a013c0e42c566a1a650bbfed4c77e866e0` | — | Conservar immutable |
| Client SIF documental compartit | `codi-drive/intranet-actual/SifInternalDocumentClient.php` SHA `5e2d48ae8aca9c67abea8fe48f511ed3a4a315b7` | SHA `f0155c5011b0412b9eba9914d3ececee538c7efb` | Afegeix `beforePaymentStatus` / `downloadBeforePayment`; no substituir el client global sense regressió |
| Bridge PHP | inexistent a la còpia main | `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagarDocument.php` SHA `032f785398f1ecbec7786fbc81d6a68dbbcf1e63` | Recuperar selectivament a `intranet/ajax/alumnes/` només després de validar dependències, sessió i HMAC |
| Plantilla PHP | `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` SHA `e3cc579fab0baaa30196362c03fa769c3b404320` | mateix SHA | No duplicar: no hi ha diferencial |

## Diferencial funcional de P06 candidat

- JS de #221: estat `uc004IssuedUuid`, timer i intents de polling; `renderUc004IssuedInvoice()` (519–591) afegeix estat i botó PDF; `startUc004DocumentTracking` (595–608), `refreshUc004DocumentStatus` (632–684) i `downloadUc004Document` (686–726).
- 24 intents amb espera de 5 s. POST JSON amb CSRF, consulta d'estat, botó de descàrrega i retorn de PDF via Blob.
- Bridge: POST autenticat, comprova CSRF, signa al SIF, exigeix UUID del document igual a UUID de factura i comprovació PDF; no inclòs a main.

## Riscos identificats abans de la integració

1. **Respostes obsoletes de polling:** `stopUc004DocumentTracking()` anul·la el timer però no un `fetch` ja llançat. El callback tampoc comprova que el UUID retornat segueixi sent l'actual. Una resposta antiga pot alterar el botó de document d'una factura posterior. Cal `AbortController`, identificador de generació i `response.uuid_factura === uc004IssuedUuid`.
2. **Condició UI de download:** exigir `document_status === READY` junt amb `download_available === true` i document_id positiu. Backend és autoritat de totes maneres.
3. **Errors i navegació:** 401/403 han de cancel·lar reintents; no mantenir timers en abandonar pantalla; mostrar errors de forma controlada. No activar modal global en cada poll.
4. **Descàrrega segura:** sanejar nom retornat abans de `link.download`, revisar revocació del Blob URL i no acceptar un document amb UUID diferent, PDF antic o tipus no PDF.
5. **Config/consumidors:** validar `SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH`, `SIF_INTERNAL_UC004_DOCUMENT_API_URL`, `SifInternalDocumentClient`, `inc/comprovarSessio.php`, plantilla real i càrrega del JS. No copiar directoris sencers de `codi-drive/`.
6. **Regressions:** el client compartit ja serveix altres fluxos (com la consulta/descàrrega documental UC-080); comprovar-los en prova.

## Criteris de promoció selectiva a intranet

- [ ] Acreditar els includes i la ruta real de càrrega de JS/plantilla; comparar amb original i producció només si hi ha evidència.
- [ ] Preparar PR frontend separada amb canvis justificats a `intranet/`, no a la còpia de contrast.
- [ ] Test de canvi entre dos UUID amb fetch antic en curs, auth expirada, intents esgotats, PDF PENDING/READY/ERROR, descàrrega errònia i pèrdua de sessió.
- [ ] E2E de pantalla→backend P06→PDF actual→cobrament posterior sobre mateix UUID, DB MySQL controlada.
- [ ] Revisar el SHA final contra `main` i altres PR abans de merge.

**Resultat:** fonts comparades; riscos de UI documentats; cap fitxer frontend modificat ni integrat.