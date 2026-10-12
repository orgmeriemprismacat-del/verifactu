# UC-014 — verificació E2E del checkout PAY després de #684

**Data:** 2026-10-12 · **Estat:** PENDENT D'EXECUCIÓ / NO-GO d'activació, independentment de l'estat de merge.  
**Base:** PR #684 integrada a `main`. Aquesta fitxa diferencia proves de codi, MySQL i Redsys sandbox; **no afirma que cap pagament real s'hagi provat**.

## Precondicions

- Fer-ho exclusivament a PAY-DEV o PAY-PRE amb Redsys **sandbox**, comerç i terminal de proves, secrets privats per entorn, i còpies netes/consistents de `sif_dev` + la BD web/legacy corresponent. No usar producció ni informació personal real.
- Confirmar `SIF_ENV`, `REDSYS_GATEWAY_URL`, `REDSYS_TERMINAL`, `REDSYS_MERCHANT_CODE`, claus de signatura, `SIF_INTERNAL_API_BASE_URL`, autenticació HMAC, `SIF_REDSYS_CALLBACK_URL`, hosts esperats, PHP `pdo_mysql` i els workers de Redsys/SIF.
- Capturar el SHA del **commit de release a GitHub**, host i hora UTC, només referències de test i hashes; no desar PAN, claus, signatures, DNI, correus ni MerchantParameters en evidències.
- Les flags `0/0`, `1/0`, `0/1`, `1/1` s'han de comprovar en entorns aïllats sense ordres pendents que puguin anar a producció.

## Procediment oficial: FTPS + navegador + phpMyAdmin (SENSE SSH/BASH)

**Entorn i abast:** el desplegament és via **FTPS (FTP sobre TLS)** amb l'eina gràfica del hosting (p. ex. FileZilla) i les comprovacions HTTP són via navegador. No indicar ordres `php`, `node` o `git` per executar **al servidor**: no hi ha consola. Si el certificat FTPS no es pot validar, aturar el trasllat; no acceptar un certificat desconegut.

**Bloqueig verificat al `main` consultat:** el generador `sif/scripts/build-pay-dev-overlay.cjs` encara conté marcadors de conflicte (`<<<<<<< HEAD`, `=======`, `>>>>>>>`). **No considerar un ZIP/overlay FTP generat des d'aquest fitxer com a release vàlida fins que es resolgui i es revalidi.** La prova HTTP temporal següent tampoc no substitueix la release completa.

1. **Preparar la release revisada:** descarregar l'arxiu del SHA de GitHub aprovat per a l'entorn; confirmar el manifest i les dependències. No posar codi de `original/` o `codi-drive/` al lloc del nucli SIF actual. La branca de #698 és una correcció pendent d'integrar, no un paquet validat per publicació.
2. **Pujar per FTPS segons el DocumentRoot real de PAY-DEV** (`/furanet/sites/pay-dev.prisma.cat/web/htdocs/public`): `sif/public/*` → `htdocs/public/*`; `sif/src/*` → `htdocs/src/*`; `sif/config/*` → `htdocs/config/*`; `sif/database/migrations/*` → `htdocs/database/migrations/*`; runtime privat del checkout `web/*` revisat → `htdocs/private/checkout-release/*` segons manifest. Fer còpia prèvia i no sobreescriure secrets, factures o fitxers modificats al servidor sense comparar-los. WEB-DEV té el seu DocumentRoot separat i només rep els fitxers WEB previstos.
3. **Diagnòstic HTTP manual de només lectura:** copiar exclusivament `sif/tools/uc014-ftp-preflight.php` a `htdocs/public/uc014-ftp-preflight.php`. Crear fora del DocumentRoot el fitxer `htdocs/private/config/uc014-ftp-preflight.token` amb una clau aleatòria temporal de mínim 32 caràcters (mai al Git ni a URL). Obrir **https://pay-dev.prisma.cat/uc014-ftp-preflight.php** i enviar el token des del formulari POST. A PAY-PRE, repetir amb la seva còpia privada i **https://pay-pre.prisma.cat/uc014-ftp-preflight.php**. El diagnòstic no forma part del desplegament automàtic ni s'ha de deixar a PRODUCCIÓ.
4. El JSON verifica **només** l'entorn, presència/hash/sintaxi PHP de 12 components, extensió PHP, ruta del callback i coherència de flags. `ok=true` vol dir que **aquest preflight local** passa; NO vol dir tests E2E, MySQL, Redsys, worker ni AEAT PASS. No exposa ni prova credencials. Eliminar amb FTPS la pàgina PHP de preflight, l'eventual pàgina PHP d'auditoria per ordre i el token privat en acabar, i tornar a verificar que ambdues URL responen 404.
5. **MySQL sense terminal:** utilitzar phpMyAdmin del hosting en mode consulta per inspeccionar les taules de l'entorn de proves (`sif_dev` amb dades sintètiques, o `sif_pre` quan estigui autoritzat) i veure registres abans/després del pagament. No executar `TRUNCATE`, `DELETE` ni cap prova destructiva sobre `sif_dev`, `sif_pre` o `factures`. No exposar phpMyAdmin o credencials dins el diagnòstic.
6. **E2E real de navegador:** amb una inscripció sintètica existent en WEB-DEV, PAY-DEV i el comerç Redsys **sandbox**, obrir el formulari, fer pagament de prova, tornar i contrastar callback, cua, worker, factura, pagament i assignacions en phpMyAdmin. Opcionalment copiar també `sif/tools/uc014-ftp-order-audit.php` a `htdocs/public/uc014-ftp-order-audit.php`; aquesta pàgina utilitza el **mateix token privat**, només admet POST HTTPS i un `DS_ORDER` canònic de prova, comprova `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue`, `factura`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement` i `fiscal_queue` mitjançant consultes SELECT, i retorna únicament estats/comptatges/imports, sense identitat fiscal ni dades de la targeta. Exemple: `https://pay-dev.prisma.cat/uc014-ftp-order-audit.php` (introduir la referència **al formulari, no en una URL**). **No executa callbacks, workers ni cap cobrament i no és una prova Redsys per si sola.** Els dos clics concurrents es fan des de dues sessions/navegadors sobre la mateixa inscripció, amb dos POST reals, i es comprova una única intenció. Eliminar els **dos PHP temporals** i el token per FTPS en acabar.
7. **Workers sense consola:** comprovar amb l'hoster que el worker de Redsys estigui programat i actiu per cron/planificador del panell de control. **No crear cap endpoint web que invoqui arbitràriament workers ni executar-lo amb GET**. La prova de callback no acredita el worker fins que l'estat real de la cua passa a terminal correcte amb factura i pagament.
8. **Suite MySQL destructiva:** `sif/tests/run-uc014-tests.php` crida `TestDatabase::fresh()` i fa `TRUNCATE`; per tant **no és apta per pujar-la com a URL pública ni executar-la en `sif_dev`**. Requereix `SIF_ENV=test` i una BD física separada `sif_test*` amb host MySQL `localhost/127.0.0.1`, permisos de prova i un executor aïllat. Fins que aquest executor PHP privat i segur existeixi, anotar **NO EXECUTADA**. La suite JS de Node tampoc s'executa al hosting FTP per si sola; validar-la al pipeline/entorn de desenvolupament, no inventar un PASS.
9. Desar les evidències a la issue #699 sense dades personals ni secrets i decidir NO-GO/GO només sobre proves acreditades.

### Limitacions explícites

- El preflight FTP **no simula Redsys** ni executa el codi de producció per forçar cobraments. La inspecció separada d'una ordre real només observa les dades ja persistides en una BD DEV/PRE esperada. Cap de les dues pàgines pot donar GO fiscal ni acreditar un pagament bancari per si sola.
- La prova de concurrència de dos navegadors necessita comprovar a MySQL que realment hi ha hagut dues peticions processades i **una única intenció**; una simple segona càrrega de pàgina no ho acredita.
- Comprovar el drenatge legacy amb ordres ja existents en sandbox i amb flags `1/0`. **No activar `1/1` si queda cap ordre legacy en vol.**
- Tota evidència s'ha de lligar al SHA del codi realment pujat amb FTPS; si canvia un fitxer PHP, cal repetir l'evidència aplicable.

## Matriu sandbox obligatòria

| ID | Cas / estímul | Evidència i condició de PASS |
| --- | --- | --- |
| E2E-01 | Formulari canònic, token HMAC vàlid, pagament complet | POST PAY → una intenció i `DS_ORDER` SIF; Redsys sandbox rep import/terminal exactes, `MerchantURL=/api/redsys/callback.php` del mateix host; callback signat → una notificació validada → un job → un `UUID_PAYMENT`, factura fiscal i assignacions quadrades |
| E2E-02 | Doble clic real + dos POST simultanis de la mateixa inscripció | Una única intenció pendent, `DS_ORDER` i import idèntics, sense doble càrrec o doble factura; exercir dues connexions MySQL |
| E2E-03 | Reintent de pàgina abans d'arribar el callback | Mateix `UUID_INTENT` i `DS_ORDER` mentre import, IDPAG, terminal i snapshot no canvien |
| E2E-04 | Import/fracció o terminal alterats entre POST | Rebuig controlat sense cap ordre addicional; cap factura ni CHARGE nou |
| E2E-05 | Token HTML caducat, intent SIF caducat, callback signat tardà | Formulari invàlid rebutjat; intent no reactivat; autorització tardana `REVIEW`, incident traçat i **zero job fiscal automàtic** |
| E2E-06 | Intent existent amb `STATUS=REVIEW` abans del primer callback (regressió) | Callback autoritzat i replay queden a `REVIEW`, una notificació, un incident, **zero job, zero factura, zero cobrament**. Cal la correcció posterior a #684 |
| E2E-07 | Callback duplicat, canvi de signatura, import inesperat, resposta KO | Duplicat idempotent; dades divergents rebutjades; KO no genera factura; worker replay sense nous assentaments |
| E2E-08 | Primera fracció, següents fraccions i cobrament sobre factura prèvia | Factura només pel descobert segons #655; un CHARGE per cobrament, assignació per factura/línia/inscripció; `UUID_PAYMENT` i fons quadrats |
| E2E-09 | Alumne PrisMa validat, USOC afiliació i finançament propi | Diferenciar pagadors i cobertura, cap factura USOC falsa; dades del navegador no autoritzen import ni fiscalitat |
| E2E-10 | Ordre legacy encara en drenatge: flags `1/0` | Checkout nou retorna 503 **abans d'intent**; callback de l'ordre legacy anterior continua per la seva ruta antiga verificada, sense reenviar-la al SIF |
| E2E-11 | Flags `0/1` i `1/1` | `0/1`: 503 per inconsistència. `1/1`: només ordres noves SIF; activar-ho **després** de certificar que no resten callbacks legacy en vol |
| E2E-12 | Fallada del worker a mig procés, reexecució i rollback | Cap factura/cobrament/fons duplicats; incidència i cua coherents; migració/sincronització legacy acreditada; no marcar `PROCESSED` sense UUID d'operacions |

## Evidència mínima per ordre (sense PII)

- Valor de `DS_ORDER` de prova (o hash), `UUID_INTENT`, import decimal i terminal; fila `redsys_payment_intent`: `STATUS`, `EXPIRES_AT`.
- Fila `redsys_notifications`: `STATUS`, `RESPONSE_CODE`, resultat de signatura. Fila `redsys_callback_queue`: `STATUS`, `UUID_FACTURA`, `UUID_PAYMENT`; traça del worker.
- Comptatge de `factura`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `notification_outbox`, `errors_verifactu`; quadratura decimal exacta i nombres esperats abans/després del replay.
- Per una ordre legacy en drenatge: data d'origen, flag i callback **legacy** utilitzat; no barrejar-la amb l'esquema SIF nou.
- Per al PDF/QR i enviament AEAT, registrar la seva pròpia verificació fiscal, separada de l'èxit de Redsys.

**Criteri GO:** totes les proves aplicables amb evidència, sense errors oberts bloquejants, concurrència real de MySQL, sandbox verificat i preflight de desplegament PAY-DEV/PAY-PRE. Fins aleshores: **NO-GO**.
