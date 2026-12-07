# UC-069 · Integració selectiva de la interfície INTRANET V2

**17/10/2026 · PR d'integració UI creada des de main@489c2bcff4a1dae1b95c369c171e817f199a1142, sempre DRAFT/NO-GO.** Aquesta branca és una **promoció dels blobs exactes del front propietari #944**, no una implementació alternativa. No es modifica el registre de decisions de main, ja conciliat per #1065, ni les classes fiscals pures integrades per #1063, ni l'assembler monetari fusionat per #871.

## Abast importat de #944

- Pàgina `intranet/alumnes-genera-factura-abans-pagar.php`, captura explícita/checkbox i JavaScript `intranet/js/alumnes-genera-factura-abans-pagar.js`, amb versió d'actiu `20261017-uc069-v2`.
- AJAX de token CSRF, lector d'entitats, cerca d'inscripcions i consulta/descàrrega documental. Els quatre conserven la comprovació tipada d'identitat `SifUc004SessionContext` i controls de sessió/ACL; **la classe compartida pertany a la integració atòmica o tipada, no es duplica aquí**.
- Quatre proves originals JS/PHP del front #944 i dos nous fitxers exclusius d'aquesta integració: runner estàtic sobre els cinc endpoints/UI i workflow d'UI.
- **SIF_UC004_INTRANET_HTTP_ENABLED és OFF per defecte**: cada entrada retorna HTTP 503 abans de sessió, BD, documents o emissió, tret que en una futura fase autoritzada s'activi el valor literal server-side `1`. Aquest canvi no configura ni activa cap flag.

## Dependències excloses per propietat concurrent

| Front | Dependència |
| --- | --- |
| #1064 | Client HMAC intern UC004-V2, extret selectivament de #852 i sense F-03 |
| `integration/uc069-v2-atomic-sif-20261017` | Receptor HTTP SIF V2, snapshot, callback de confirmació, billing_profile_history + sif_audit_event, claus i proves |
| `integration/uc069-v2-typed-input-20261017` | Validador/proxy del formulari i `SifUc004SessionContext` |
| #945 / #942 / #1063 | Classificació i dades mínimes, NIF/IDOtro amb gate OFF |
| #856 | Multireceptor fiscal PACK/GRUP sense productor ni executor completes |

**Exclòs expressament** `intranet/ajax/alumnes/sifFacturaAbansPagar.php`, propietat del front d'integració atòmic, així com `intranet/Date.php`, inclòs allí. Tampoc es toquen `InvoiceService`, Redsys, pressupostos, operacions de grup, decisions ni la configuració de producció.

## Criteri de consolidació i proves

Els sis fitxers UI/AJAX i els quatre runners originen de blobs Git SHA exactes revisats a #944. Els 16 fitxers de codi/prova modificats de #944 contrastats amb la seva base original **no havien canviat a main**, excepte el registre de decisions, que s'exclou aquí perquè ja és idèntic a main. Aquest fet evita sobreescriure les integracions #871/#1063/#1065.

El workflow `.github/workflows/uc069-v2-intranet-ui.yml` prepara lint PHP i JavaScript, runner de contractes UI, regressió d'actiu V2 i simulacions de previsualització. **En crear aquesta branca encara NO s'ha acreditat l'execució d'aquests runners sobre el checkout complet**, ni que passin amb totes les dependències fusionades. El control estàtic només prova el tall UI desactivat, no factura.

**Falten per a GO global:** integració ordenada #1064 + atòmic + tipat + aquesta UI, verificació MySQL de dues transaccions i replays, navegador/CSRF/sessió/HMAC/TLS real, PDF/QR/AEAT/SMTP i Redsys en entorn autoritzat. La fiscalitat internacional no aprovada i el multireceptor real són bloquejos independents. No fer merge automàtic, DDL, FTP, dades reals o activar gates.

## Comprovacions postpublicació sobre blobs exactes — 17/10/2026

La PR #1069 s'ha rellegit després de publicar els blobs. **15/15 comprovacions estàtiques directes PASS**: 5 gates HTTP `503` abans de la sessió, 5 referències de JS als endpoints relatius, 1 revisió de cache V2 i camps explícits de consentiment/receptor, 4 consumidors AJAX del lector de sessió tipat sense `unserialize` directe. [Evidència JSON amb els SHA exactes](../../05-proves-i-evidencies/UC-069/2026-10-17-ui-main-integration-static-15-pass.json). **GitHub indica PR mergeable**, però aquesta qualificació tècnica no autoritza fusió o activació.

Els resultats són de **lectura estàtica del codi**, **NO** de `php -n intranet/tests/test-uc069-ui-contract-static.php` ni de les suites Node/HTTP del checkout complet, que continuen pendents. No traslladar els 15 PASS a cap prova d'entorn ni considerar que el receptor/SIF de les branques atòmica i tipada ja sigui a main.
