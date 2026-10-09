# UC-007 — lot 4 · dependències de sessió i gate de cutover (09/10/2026)

**Criteri:** preparació i auditoria contra `main`, **sense activar cap endpoint HTTP**, sense traslladar fitxers de la còpia `codi-drive/` ni moure `sif/`. `original/` és immutable. Producció i preproducció **NO VERIFICADES**.

## 1. Evidència de la línia real de sessió

| Fitxer a `main` | Blob Git | Estat / contrast |
|---|---|---|
| `original/intranet/inc/comprovarSessio.php` | `4077aeff9d2a63a5071a579abe7ef59434b66728` | Històric original: dins la comprovació de credencials crida `$_SESSION['usuari']->setRols($rols)` (acumulatiu) |
| `codi-drive/intranet-actual/inc/comprovarSessio.php` | `43cd0fe69ff80a89de3120091bf1a60dc82538d5` | Desenvolupat: reconsulta usuari, contrasenya i rols de BD, i crida `replaceRols($rols)` abans de reserialitzar la sessió |
| `codi-drive/intranet-actual/Usuari.php` | `1b24e7839b3950be3ec9449f7a32bfa79a143e91` | `setRols` només afegeix rols absents; `replaceRols` (línies 189–199) buida primer i carrega rols únics actuals. Per tant, *no* són equivalents davant revocacions |
| `codi-drive/intranet-actual/LegacyInvoiceReadContext.php` | `9aa7ac23ae848ec992e417392b457e4f33f58067` | Candidat: `open()` inclou `comprovarSessio.php`, requereix `$configOk` i objectes de sessió, i invoca la política de visualització; `persist()` serialitza els dos objectes |
| `codi-drive/intranet-actual/Intranet.php` | `daf685915414f923cec6becf07a20b127d52ee2f` | **Fitxer real de 1.484.356 bytes**. El lector de fitxers de GitHub retorna el contingut buit per la mida, però el contingut complet és accessible per l'endpoint de consulta REST; **no** es pot considerar buit ni absent |
| `intranet/LegacyInvoiceReadAuthorization.php` | `3ca78423c89e1f9f102aafa42264dc72f2b1ed97` | Promogut a main en PR #339; verifica `apartats.ROLS_VISUALITZAR` amb SQL parametritzada; prova amb fake, no mysqli real |

**Risc de revocació:** en el codi original, `setRols` pot mantenir un rol revocat que encara sigui a la sessió. El desenvolupat utilitza `replaceRols` per reemplaçar-lo, però el seu resultat només serà vàlid a la intranet desplegada quan `Usuari.php`, `comprovarSessio.php` i la sessió del servidor utilitzin exactament les versions compatibles. No afirmar que producció revoca rols correctament sense prova.

**Riscos complementaris de `LegacyInvoiceReadContext`:** un `require` durant `ob_start()` pot deixar el buffer obert en llançar una excepció; el `chdir` altera el directori global de la petició; l'`unserialize` dels objectes de sessió necessita classes carregades i un model de confiança/allowlist verificat. Són punts a corregir i provar abans de promocionar el context.

## 2. Contracte dels consumidors sense migrar

- `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` `05c0107eedb7b8c42eaf8576321d12f39f7128d4`: POST/feature flag, `LegacyInvoiceReadContext::open()`, same-origin compartit, `SifAuthenticatedActor::fromUser`, `SifInternalApiClient`, i per a cerca de participant consulta `ConnexioWeb`. **Si flag desactivada, respon 200 FEATURE_DISABLED abans de comprovar mètode i sessió**: no és un result de lectura autoritzada; provar alternatives fail-closed i semàntica del fallback.
- `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php` `a3983004bf86e00b4f7014cd743f31e18dd56568`: POST/feature flag, mateix context, client documental UC-080 no present a `intranet/`, i resposta binària. Requereix tests de hash/bytes/storage/401/403/404/409/503 abans de cutover.
- `intranet/` conté l'actor/client compartits però **no** les dependències completes del context, i per tant els endpoints no s'han promogut en aquest lot.
- `codi-drive/intranet-actual/alumnes-factura.php` carrega JS `/js/alumnes-factura.js?ver=1.5`; verificar amb els consumidors des de la fitxa d'alumne i AL-16/17/18 abans del desplegament. La presència del codi al repositori no confirma quina versió serveix producció.

## 3. Gate executat

**Codi nou exclusivament a `intranet/tests/`**, sense executar en una petició d'usuari:
- `Uc007ReadContextCutoverGate.php`: inventaria si existeixen endpoints de lectura i els seus fitxers mínims, incloses `Intranet.php` no buida, `inc/comprovarSessio.php`, política, clients i classes BD; retorna `NOT_PROMOTED`, `STAGED_CONTEXT`, `BLOCKED_INCOMPLETE` o `MANUAL_E2E_REQUIRED`. **Sempre** `safe_to_enable=false`: ni la presència de fitxers ni la prova de CLI acrediten producció.
- `test-uc007-read-context-cutover-gate.php`: 11 casos en directori temporal simulat. Els dos PHP han passat `php -l` i **11/11 PASS amb PHP 8.4.24 local**, resultats reproduïbles sense MySQL.
- `run-uc007-read-context-cutover.sh`: lint, test i diagnòstic del workspace; falla si es promou un endpoint sense els seus fitxers, o si hi ha tots els fitxers però manca acceptació E2E.

Comanda:
```bash
bash intranet/tests/run-uc007-read-context-cutover.sh
```

**Interpretació estricta del gate:** només certifica presència i mida no nul·la dels fitxers; **no** comprova signatures de classes, SQL real, permisos, dependències dinàmiques, endpoints HTTP, configuració de flags, seguretat del navegador o funcionalitat. Aquest estat només habilita la revisió runtime posterior i no pot ser `GO` de desplegament.

## 4. Tasques bloquejants per a Codex i altres xats UC

1. **Font localitzada:** contrastar per mètodes/accions el `Intranet.php` original (1.475.034 bytes) i desenvolupat (1.484.356 bytes), sense copiar 1,4 MB a `intranet/` ni sobrescriure `original/`. El contingut REST sí és llegible malgrat la limitació del lector de blobs.
2. Reconciliar `Usuari::replaceRols` amb versió real a producció i comprovar revocacions de rols en una sessió viva.
3. Aïllar `LegacyInvoiceReadContext::open/persist` perquè gestioni els buffers i `chdir` amb `finally`, deserialitzi d'acord amb la confiança establerta, i retorni 401/403/503 de forma coherent.
4. Revisar la possible confusió de flag `FEATURE_DISABLED=200` de `sifFactures.php`; provar que mai és una comprovació d'accés superada.
5. Provar la integració SIF per UUID, inscripció i document a MySQL/preprod, credencials HMAC i polítiques per objecte, coordinant UC-001/005/042/080.
6. Sincronitzar amb [PR #301](https://github.com/orgmeriemprismacat-del/verifactu/pull/301) (dossier, guard) i [PR #321](https://github.com/orgmeriemprismacat-del/verifactu/pull/321) (cerca, família R); ambdues continuen sense merge mentre falten proves dirigides.

**Tancament:** auditoria contrastada de sessió, gate d'inventari i tests locals; **NO CUTOVER, NO DEPLOY**, original i codi-drive intactes.

## Rectificació de la troballa de mida i seguiment del lot 5 (09/10/2026)

**Correcció explícita:** les tres versions `Intranet.php` del repositori **no són buides**: `original/intranet/Intranet.php` té **1.475.034 bytes** (`1d7ffcab5eaf13231f262520d7f75ad6979cbf13`), `codi-drive/intranet-actual/Intranet.php` té **1.484.356 bytes** (`daf685915414f923cec6becf07a20b127d52ee2f`) i `codi-drive/intranet-nova-canvis-verifactu/Intranet.php` té **1.414.883 bytes** (`85ba427e683281a9649163cf1dc225be7ae098bb`). Les respostes buides provenien de la limitació de l'operació de lectura sobre fitxers grans. Els mètodes `consultaRolsEdiicio`, `mostrarTotesFacturesUsuari_Factures`, `modalConsultaInformacio_Factures`, `guardarDadesFactura_Factures` i `anularFactura` existeixen tant a l'original com a la còpia `intranet-actual`, però cal contrastar els seus diffs complets abans de migrar-los.

**Lot 5 independent:** `intranet/Usuari.php` és una còpia exacta de `codi-drive/intranet-actual/Usuari.php` amb `replaceRols`. Prova d'usuari i actor SIF: **12/12 comprovacions PASS en PHP CLI 8.4.24**, blobs de classe i test verificats. Aquest codi **no** canvia el validador `inc/comprovarSessio.php` ni un endpoint actiu. Cal revalidació de revocació en sessió real i BD abans de cutover.
