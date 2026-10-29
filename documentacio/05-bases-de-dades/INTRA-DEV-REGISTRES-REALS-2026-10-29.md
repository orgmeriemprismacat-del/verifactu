# INTRA-DEV: registre real d'origen i deltes de dades (29/10/2026)

**Estat:** implementació offline i SQL privats PREPARATS. **NO desplegat, NO executat en MySQL.** Complement de la PR #1410. Aquest document substitueix el bloqueig de "font sense dades" del 28/10, però no equival a executar ni validar al hosting.

## Fonts verificades
- Nou **`intranet_prisma (3).sql`**: dump de 29/10/2026, MySQL 8.0.40, **14 taules**; SHA-256: `9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`. Conté dades personals i contrasenyes xifrades; **NO pujar-lo al repo**.
- `intra_dev (2).sql` (28/10), **17 taules, sense INSERT**, SHA-256: `e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1`. És una instantània, no prova de l'estat físic actual.
- Les taules `apartats_` (91 files), `calendari_moduls` (21) i `model_calendaris` (2.232) s'exclouen **per decisió prèvia**, sense DROP ni destrucció de la font.

## Càrrega legacy dins les taules ja existents
| Taula | Registres font | Preparació |
|---|---:|---|
| `rols` | 13 | SQL d'inserció, preservar també `ID=0` |
| `apartats` | 109 | SQL d'inserció; conservar camps `ROLS_*` tal qual |
| `funcionalitats` | 44 | SQL d'inserció; conservar `ROLS` original |
| `codis_errors_intranet` | 655 | SQL d'inserció |
| `entitats` | 91 | SQL d'inserció; **2 marques de data zero** (prova MySQL 8 pendent) |
| `entitats_resp` | 167 | SQL d'inserció; preservar versions temporals |
| `pendents` | 509 | SQL d'inserció; **1 data zero** (prova MySQL 8 pendent) |
| `xarxes_dates` | 237 | SQL d'inserció |
| **Subtotal 8 taules** | **1.825** | SQL de dades privat amb transacció, no al repositori |
| `usuaris` | 32 | SQL separat amb `ROLLBACK` per defecte: conté `PASSWORD` de producció |
| `params` | 39 | SQL separat amb `ROLLBACK` per defecte: configuració possiblement sensible |
| `motiu_canvi` | 0 | No fabricar historial ni dates, sis columnes noves opcionals resten `NULL` |
| **TOTAL amb dades** | **1.896** | **Sense executar** |

El SQL privat de dades conserva columnes i valors del dump, IDs explícits, sense `UPDATE`, `DELETE`, `DROP` ni `TRUNCATE`. Els canvis `latin1`→`utf8mb4` són els de l'esquema destí, no transformacions inventades. `NO_AUTO_VALUE_ON_ZERO` preserva el rol zero. Executar només després de preflight amb taules de destí buides, backup i MySQL 8 descartable; si hi ha dades noves en DEV cal delta amb col·lisions per PK, no repetir una càrrega sencera.

## Les sis taules noves
| Destí | Candidats justificats | Límit |
|---|---:|---|
| `intra_user_role` | **54** | de `usuaris.ROLS`; pendent carregar 32 usuaris i revisar tokens desconeguts |
| `intra_apartat_permission` | **596** | `READ`/`WRITE`/`SEND_MESSAGE` de `apartats.ROLS_*` |
| `intra_role_permission` | **87** | `funcionalitats.ROLS`→`READ` només **candidat**, no permís semànticament aprovat |
| `intra_sif_action_journal` | **0** | cap operació SIF real verificable a l'origen |
| `notificacions` | **0** | no fabricar avisos SIF a partir de `pendents` |
| `notificacions_usuaris` | **0** | no derivar destinataris fins a aprovar rols i sincronitzador |

**Correcció de comptadors (revisió del 29/10):** 54/596/87 són parelles normalitzades calculades en mode *known-only* sobre el dump original SHA-256 `9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d` i concorden amb l'expectativa de `test_private_intra_mysql.py`. La fotografia 49/577/81 queda **SUPERADA**: no acredita un conjunt diferent de permisos efectius. 87 entrades de funcionalitats continuen **candidates READ no aprovades**. Cap INSERT aplicat, encara cal export fresc del destí després de copiar dades, revisió semàntica i proves de consumidor.

**9 camps ACL en 7 recursos queden en REVIEW:** els rols **10, 11, 12, 72** no figuren en els 13 rols originals i alguns camps tenen token buit (`||` o separador final). No inventar rols, normalitzar en silenci ni activar RBAC. El rol `0` **sí existeix** i es conserva. No crear `APPROVE` o `ADMIN` per inferència.

## Fitxers privats generats sense Git
El paquet `INTRA_DEV_TRASPAS_DADES_REALS_2026-10-29_PRIVAT.zip` conté: 4 SQL de dades (2 segregats amb `ROLLBACK`, un RBAC candidat amb `ROLLBACK`), preflight i postflight només lectura, generador offline, proves, manifest sense PII i llistat d'incidències per ID numèric. No pujar el ZIP, els SQL ni els identificadors de persones a GitHub/Trello.

## Validació i estat
- Comparació de columnes i PKs font→destí; els 1.896 INSERT generats han estat verificats offline contra les files originals, amb valors SQL exactes.
- Proves sintètiques/offline del generador: **6 PASS**, però **sense proves MySQL ni HTTP/funcionals**.
- Preflight actual i postflight en `intranet/database/diagnostics/2026_10_29_intra_dev_data_*.sql`; comparar recompte i integritat, però recomptar **no** acredita paritat de continguts.
- No activar autenticació amb passwords reversibles originals ni traspassar claus productives a DEV: aïllar, revisar el login i preparar credencials DEV pròpies.
- A `notificacions`, la deriva de cinc CHECK i `ORIGEN_UPDATED_AT` continua com a candidat separat; no DDL mecànic.
- **No hi ha un GO de migració al servidor, ni de merge de #1410**, només una continuació de la implementació reproductible.
