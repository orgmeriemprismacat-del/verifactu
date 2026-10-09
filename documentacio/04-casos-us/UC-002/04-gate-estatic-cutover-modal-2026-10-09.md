# UC-002 — Gate estàtic de no-activació del modal de pagaments

**Data:** 2026-10-09. **Tipus:** control **CLI read-only** desenvolupat sobre `main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431`. **No és acceptació de preproducció ni registre de desplegament.**

## 1. Bloqueig concret que automatitzem

La fitxa de l'alumne a `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` continua carregant `/js/alumnes-mostrar-alumne.js`, que executa les accions `guardarPagamentInfo('save')` i `guardarPagamentInfo('save-send')` amb peticions `GET` als dos endpoints legacy. La consulta real d'aquests endpoints actualitza `inscripcions` i, a la variant `save-send`, fa també correus SMTP. Per això, **ni els dos tombstones 410 ja integrats ni la PR #242 autoritzen desplegar la substitució del modal**.

Fonts contrastades: [auditoria de consumidors](01-consumidors-get-pagaments-2026-10-09.md), [UML del modal](02-contraste-semantic-modal-i-uml-2026-10-09.md) i [SQL/SMTP](03-sql-legacy-notificacions-2026-10-09.md).

## 2. Codi afegit en aquesta branca, sense modificar runtime

| Fitxer | Funció |
|---|---|
| `intranet/tests/uc002-modal-cutover-audit.php` | Inspector de codi **sense dependència de BD, sessió, HTTP ni correu**; sempre fail-closed i sense generar estat de desplegament validat |
| `intranet/tests/test-uc002-modal-cutover-audit.php` | 11 casos amb fixtures: GET llegat, presència/absència del client canònic, script carregat, falta o modificació d'un tombstone, no confondre prova estàtica amb acceptació |
| `intranet/tests/run-uc002-tombstones.sh` | Conserva les quatre simulacions CLI anteriors dels 410 (GET i POST a cada endpoint) i hi afegeix lint i els 11 casos nous |

**No** es crea cap endpoint nou, ni es modifica el SIF, els components compartits de la UC-001, `original/`, `codi-drive/`, ni la lògica de cobrament. Cap canvi s'ha desplegat.

## 3. Execució reproduïble i semàntica dels resultats

Des de l'arrel d'un checkout complet de la branca:

```bash
bash intranet/tests/run-uc002-tombstones.sh
php intranet/tests/uc002-modal-cutover-audit.php .
```

El segon programa retorna un JSON amb `status`, `blockers`, `source`, `checks`, `production_verified=false` i `runtime_acceptance_required=true`. Els codis d'eixida **mai no autoritzen desplegar**:

- **2**: `NO_GO`: consumidor GET, JS no promocionat/no carregat, endpoint 410 modificat o absent.
- **3**: `STATIC_CANDIDATE_REQUIRES_RUNTIME`: les comprovacions estàtiques mínimes passen, però falten verificacions de permisos, CSRF, contracte de negoci, SIF, BD, navegació i preproducció.
- **0**: reservat al test runner quan supera totes les comprovacions de fixtures; **no** equival a go-live.

A `intranet/` els 410 originals es validen amb **SHA Git exacte `2baa1dd17eef3a195bd03bd4cc4998771526647d`**. Una modificació, fins i tot només d'un comentari, bloqueja el gate fins a revisió explícita del nou contingut. La comparació estàtica dels scripts JS detecta crides als noms dels endpoints i `method: 'GET'` dins `guardarResultatPagamentInfo`, sense inspeccionar tots els possibles paths ni garantir una absència global.

## 4. Proves realment executades (abast local controlat)

- **Entorn local de prova:** PHP CLI 8.4.24.
- `php -l` dels dos fitxers PHP nous: **PASS**.
- `bash -n` del runner: **PASS**.
- Runner amb **còpia bit a bit dels tombstones de GitHub** (blob `2baa1dd...`): **4/4 simulacions GET/POST PASS**.
- Fixtures sintètiques de la pàgina i JS del modal: **11/11 assertions PASS**, incloent detectar un canvi en el SHA d'un tombstone.
- SHA Git dels fitxers nous verificats contra els blobs de GitHub: auditor `4703c6e7a575d830a5b1016aa37987767427087e`, tests `64288a88254684df30f1718ddd4b8daf529dc121`, runner `48657e66c15891ca9c5a3d9ce24e1fb696b0b2db`.

**No s'ha executat l'auditor sobre un clon complet del repositori privat en aquest entorn**. Les proves de fixture i els 410 aïllats no certifiquen rutes reals de servidor, navegació, cookies, autorització, SMTP, MySQL, CI, preproducció ni producció. Comportament i SHA desplegats: **NO VERIFICATS**.

## 5. Criteris d'acceptació que encara bloquegen el cutover

1. Definir l'operació real de cada camp del modal: edició administrativa, ajust de deute, cobrament SIF, fraccionament, reclamació i notificació. No mapar `PAGAMENT` a una transacció nova sense reconciliació.
2. Migrar la **pàgina i el JS efectivament carregat** a `intranet/`, sense fer una còpia indiscriminada: documentar el diff, les dependències i la versió d'asset.
3. Migrar cada mutació a un **POST** autenticat, amb rol/origen/CSRF. Reutilitzar `intranet/IntranetMutationCsrf.php` del treball UC-001, no crear-ne una classe duplicada.
4. Per a nous cobraments, validar factura SIF, saldo, `ID_INSC`, idempotència i resultats `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR`. Respectar UC-006, UC-012/024, UC-104/105 i Redsys.
5. Per a `save-send`, registrar resultats de persistència i notificacions sense duplicats; provar fallada SMTP després del commit i escape de les observacions HTML.
6. Executar proves HTTP/E2E reals, concurrència MySQL, controls de configuració efectiva i hash desplegat en TEST/PREPROD.
7. Comprovar els canvis simultanis a `main` i PR #215, #242 i CI #308 abans de modificar serveis compartits. No substituir un tombstone o JS sense migrar els consumidors.

**Decisió actual:** `NO_GO` fins a proves d'integració i acceptació. El nou control aporta evidència de seguretat estàtica, no completa la UC-002.
