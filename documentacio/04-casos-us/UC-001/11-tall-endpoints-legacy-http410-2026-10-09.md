# UC-001 · Lot 8 — retirada preparada dels dos endpoints fiscals llegats (HTTP 410)

**Tall:** 09/10/2026; branca `fix/uc-001-retire-legacy-invoice-writers-2026-10-09` des de `main@36d26dcdb73bcf325120bfd16884cb4f02a84349`.
**Estat:** candidats de codi DESENVOLUPAT, tests PHP CLI PASS; **NO DESPLEGAR NI PUBLICAR LA INTRANET** fins acceptació conjunta UC-001/005/007. Cap canvi a `original/`, `codi-drive/` o `sif/`.

## 1. Quatre estats amb procedència revisada

| Estat | Evidència verificable |
|---|---|
| ORIGINAL immutable | `original/intranet/Intranet.php` blob `1d7ffcab5eaf13231f262520d7f75ad6979cbf13`: `guardarDadesFactura_Factures` línies **14811–14831**, `anularFactura` comença a **14931**. `original/intranet/ConnexioWeb.php` blob `62b53e6c00cef453daacee36ad28129ca2bc0eb9`. Controladors originals `ajax/alumnes/guardarDadesFactura_Factures.php` `bf502220098c3f5151bc28c80b36c27ec0dc77b2` i `anularFactura_Factures.php` `3b619093356a8de0f20f68bd71b4d93fb5ae20f9`: mutacions per GET. **Aquests fitxers ara consten al directori `original/`**, corregint la manca anterior de `Intranet.php`. |
| ACTUAL EN PRODUCCIÓ | **NO VERIFICAT**. Cap manifest signat ni rastre del codi PHP que executa el servidor. Ni l'original ni `codi-drive/` n'acrediten l'estat. |
| DESENVOLUPAT de contrast | `codi-drive/intranet-actual/Intranet.php` `daf685915414f923cec6becf07a20b127d52ee2f`: writers equivalents a línies 15024 i 15144 (sense transacció comuna), amb GET→POST/rol/guard als controladors `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` i `3b9828ad37771a1b465dd14e0188f2107472ddeb`. Encara hi ha escletxa intersistemes SIF→MySQL, CSRF no integrat, ordre +1 i doble connexió en grups. |
| FINAL candidat per retirar la via insegura | `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` blob `20548601e3e226e056567daea0d6f6125ac2d7e2` i `anularFactura_Factures.php` `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6`: resposta estàtica JSON **410** per qualsevol mètode, sense includes, DB ni SIF. **No resol encara el flux de substitució per a l'usuari final.** |

A diferència de promoure els dos AJAX de `codi-drive/` (que poden tornar a escriure al writer no atòmic), aquest lot **no pot iniciar la mutació antiga** si les noves rutes substitueixen correctament les antigues en una instal·lació validada. El canvi és un *tombstone*: no transforma l'antic writer en transaccional ni implementa una rectificativa.

## 2. Contracte dels tombstones

| Endpoint candidat | `action` JSON | Estat |
|---|---|---|
| `ajax/alumnes/guardarDadesFactura_Factures.php` | `EDIT_LEGACY_INVOICE` | **410**, `ok=false`, `error_code=LEGACY_INVOICE_MUTATION_RETIRED`, `mutation_performed=false` |
| `ajax/alumnes/anularFactura_Factures.php` | `CANCEL_LEGACY_INVOICE` | El mateix contracte 410 |

Headers: `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`. No es consulta l'usuari ni la BD, ja que **cap entrada no pot iniciar una mutació** i la resposta no inclou dades personals. Aquest canvi intencionadament elimina la resposta antiga `OK` o HTML; els clients JS necessiten gestionar l'error abans d'intentar desplegar-lo.

## 3. Proves reproduïbles

```bash
bash intranet/tests/run-uc001-legacy-tombstones.sh
```

Valida `php -l` de tots dos endpoints i sis execucions en PHP CLI: GET, POST, PUT per a cada ruta, amb `id`, import i relació de prova. Comprova HTTP **410** i JSON `ok=false`, `error_code`, `action`, `mutation_performed=false`. Inclou una prohibició estàtica bàsica d'includes/execució o API de connexions. La comprovació estàtica **no substitueix** una auditoria de codi ni un test E2E.

**Evidència local 09/10/2026:** PHP 8.4.24: **6/6 PASS**, `php -l` als dos PHP PASS, `bash -n` PASS; blobs locals i GitHub coincidents:
- `guardarDadesFactura_Factures.php` `20548601e3e226e056567daea0d6f6125ac2d7e2`;
- `anularFactura_Factures.php` `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6`;
- `run-uc001-legacy-tombstones.sh` `a7a0cfcabad02e8657806c80c01ce63ce11415a4`.

**NO executats:** navegador ni servidor HTTP real (Apache/nginx), cap operació econòmica SIF, MySQL, concurrència, tests complets de tots els canals, CI remota, entorn PREPROD o validació de producció. La prova CLI només acredita el comportament PHP dels fitxers que s'han preparat.

## 4. Flux ACTUAL desenvolupat i candidat FINAL

```mermaid
sequenceDiagram
    autonumber
    participant U as Operador
    participant JS as JS alumnes-factura
    participant A as AJAX llegat desenvolupat
    participant G as SIF query guard
    participant W as Intranet::anularFactura
    participant DB as MySQL llegat
    U->>JS: Intenta anul·lar
    JS->>A: POST (AJAX desenvolupat)
    A->>G: Consulta cobertura SIF
    G-->>A: No es detecta cobertura
    A->>W: anularFactura
    W->>DB: INSERT factura negativa + UPDATE pagaments
    Note over G,DB: Sense atomització comuna SIF/MySQL
```

```mermaid
sequenceDiagram
    autonumber
    participant U as Operador
    participant JS as JS migrat (pendent)
    participant T as Tombstone 410 (preparat)
    participant S as Flux rectificació SIF UC-005 (pendent de validació)
    U->>JS: Intenta una acció fiscal
    alt Crida residual a endpoint antic
        JS->>T: GET/POST/PUT
        T-->>JS: 410 + mutation_performed=false
        JS-->>U: Acció antiga retirada, sense side effects
    else Rectificació autoritzada
        JS->>S: Preview + confirm amb CSRF i permisos (pendent)
        S-->>JS: Resultat fiscal/errada
        JS-->>U: Resultat amb evidència (pendent)
    end
```

## 5. Porta de desplegament: NO-GO fins al tall coordinat

1. **Inventari UI de consumidors**: `codi-drive/intranet-actual/alumnes-factura.php`, `js/alumnes-factura.js` (inclou `mostrarModalAnulaFactura` i funcions d'edició residuals), `js/alumnes-mostrar-alumne.js`, còpies minificades/prova, qualsevol altra crida GET/POST a les dues rutes, menús, fitxa alumne. Eliminar o redirigir les crides; provar missatges 410 sense fals «Anul·lada».
2. **Alternativa legítima**: per a factures governades pel SIF, UC-005 `RectificationCommandService` i confirmació amb fingerprint, permisos UC-074 i revalidació dins la transacció `InvoiceService`. Per a factura històrica encara no governada pel SIF, resoldre un procés fiscalment vàlid (migrar/reconciliar o revisió manual) abans de retirar la funcionalitat; **no fabricar una rectificativa SIF amb un origen no existent**. El reemborsament econòmic és una operació distinta i s'ha de conciliar.
3. **READ-ONLY preservat**: consulta UC-007, modals de consulta i previsualització han de continuar accessibles amb permisos i sense trucar als endpoints de mutació; cap «bloqueig total» de la pantalla.
4. **Acceptació de servidor**: Apache/nginx ruta exacta, GET/POST/PUT 410, autenticació/rol en rutes de lectura, 0 SQL/SMTP/side effects, capturar prova de logs sense PII i captura E2E; enllaçar resultats.
5. **Verificació d'integració UC-005/007/002 i producció**: proves de regressió, migració de JS/UI i substitució d'operacions, fluxe AEAT/QR/documents i regles de reemborsament.
6. **Manifest de release i rollback**: congelar SHAs, responsable d'aprovació, prova de PREPROD i prova postdesplegament. Si es reverteix, **no restaurar els mutadors GET insegurs**; cal alternativa segura o mantenir 410.
7. **G-003/G-010/G-011**: els riscos es tanquen **per retirada efectiva del camí llegat + flux SIF acreditat**, no per una simple PR que afegeix fitxers 410. El nou codi no valida que la URL HTTP en producció estigui apuntant a aquests fitxers.

**Decisió:** PR d'**implementació acotada de retirada**, integrable a `main` com a codi preparat però **no lliurable ni desplegable** sola. Seguiment de G-003 i acceptació en [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).
