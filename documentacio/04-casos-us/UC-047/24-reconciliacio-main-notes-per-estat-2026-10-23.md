# UC-047 · Reconciliació amb main i notes llegades per estat (23/10/2026)

**Estat:** codi corregit a la PR propietària #946, no integrat a main, sense GO d'entorn. Cap merge, desplegament, FTP, SQL/DDL aplicat, credencial, cron, activació de flag ni cobrament real.

## SHA i procedència

- Base anterior de #946: `main@0f26c771c20e01863a66637d59e715ebeece1566`, branca `79f55d8ac799b1080cd99cf07c5e5b578a0a7984`.
- Main nou observat: `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. Dotze commits nous, 14 rutes canviades, totes fora del delta UC047.
- Arbre selectiu sobre la nova base: `e34a9291232d5184d58b0115201901577da4e659`, commit de parent únic `6013c88b0e17b128a92afe12a30f03ca4a6268e2`. GitHub: 96 paths UC047 (80 afegits, 16 modificats), 0 solapaments; abans d'afegir la regressió, 1 ahead / 0 behind.
- Arxiu immutable d'aquesta iteració: `archive/uc047-before-main-reconcile-20261023-79f55d8`. Es reescriu només el ref propietari de #946 amb lease de SHA; no s'ha fet merge.
- Regla funcional: `DEC-UC047-STATE-2026-10-16-01` (ACORDADA a #946, pendent de main). SIF és font del cobrament; els marcadors de `OBSERVACIONS` són història, mai evidència fiscal ni dret acadèmic.

## Defecte UC047-LEGACY-MARKER-STATE-01

La versió anterior `sif/src/Repository/LegacySyncRepository.php@2d834d607cf8ec6453b24eb119d08d941caf6dbd` construïa la nota `\nSIF NUM_VISIBLE ESTAT UUID` però en `LOCATE(?, OBSERVACIONS)` buscava únicament `UUID_FACTURA`. En l'estat parcial, el primer `PARTIAL` persistia la nota; quan la mateixa factura passava a `PAID` o `REFUNDED`, la cerca trobava l'UUID anterior i suprimia els marcadors nous. Això fa perdre traçabilitat operacional de notes per estat, encara que l'historial estructurat WEB sigui l'autoritat. També pot fallar la postcondició de notes d'un camí no versionat.

**Correcció publicada:** `LegacySyncRepository.php@845b91751e871d5e9a4d8ccba6126533a2e0ac86` ([commit 6fc8ae39](https://github.com/orgmeriemprismacat-del/verifactu/commit/6fc8ae391d833d4069ab1f26ca822bd0f00bcdcf)). Només dues vinculacions a `LOCATE`: ara el paràmetre de cerca és exactament el marcador complet, igual que el text concatenat. Les notes per estats diferents del mateix UUID es conserven; el reintent del mateix marcador continua idempotent. Cap factura/CHARGE/assignació/AEAT/document és modificat per aquesta correcció. No es reactiven vies retirades.

## Regressió i límits reals

- Nou contracte `sif/tests/Contract/uc047-legacy-marker-per-state-no-db.php`: usa la classe `LegacySyncRepository` real i PDO/PDOStatement simulat, emulant únicament el `LOCATE/CONCAT` parametrizat. Comprova INSCRIPCIO i REGAL en `PARTIAL → PAID → REFUNDED`, reintents i needle igual a marcador complet. Publicat i inclòs als dos runners `run-uc047-contracts-no-db.php` i `run-uc047-offline.php` i al lint del workflow `.github/workflows/uc047-offline.yml`.
- **Prova PHP 8.4.24 executada en checkout temporal acotat, sobre els dos mètodes textualment exactes:** FNV32 del bloc de mètodes `d5f716b9`, 2.119 bytes, verificat contra el bloc recuperat del GitHub (blob corregit `845b9175...`). Banc PDO simulat: **codi anterior 3 PASS / 7 FAIL (exit 1)**, codi corregit **10 PASS / 0 FAIL (exit 0)**. `php -l` dels mètodes i banc: PASS. Aquest banc de 10 assercions NO és la prova oficial nova de 12 assercions i no és prova SQL real.
- **Nova execució del contracte publicat (checkout temporal acotat):** test PHP byte a byte idèntic al blob GitHub `1f43be025d2ba4aaf25420168f53f100a7e60e3d` (`git hash-object` coincident), carregant una classe mínima que reprodueix exactament els dos mètodes del blob `845b9175...` (FNV32 `d5f716b9`). Amb les vinculacions antigues: **5 PASS / 7 FAIL, exit 1**; amb les corregides: **12 PASS / 0 FAIL, exit 0**. `php -l` dels dos fitxers temporals PASS. Això **no equival** a executar la classe sencera ni l'agregat oficial sobre un checkout complet.
- **No executat en aquesta iteració:** runner focal agregat sobre checkout íntegre, `run-uc047-offline.php` complet, MySQL, dues sessions i HTTP. No heretar els 184 PASS de HEADs antics com si fossin del HEAD actual.

## Dependència de composició #976: estat nou (23/10)

La PR #976 (HEAD observat `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`) **ja ha afegit** al seu manifest `sif/config/pay-domain-deployment.json@f7f67912220288f99adb3f79c7625156c2d8d073` les 8 rutes SIF i el lector WEB UC047. El worker `sif/scripts/process-redsys-callback-queue.php@a1ab56536d77213cd7bc3166fe654bde308a43a5` importa `Uc047LegacyWebWriterConnection`, obre el writer només amb opt-in explícit i injecta el sisè argument al processador.

**Però la #976 no conté encara els 9 fitxers nous UC047**: estan a #946. Igualment, #946 no inclou els deltes del manifest i worker #976. Les dues PR s'han de compondre legítimament abans de provar el gate de release en una mateixa candidata. No editar el manifest/worker a #946, ni copiar-hi una implementació competidora; no declarar #976 sola release operativa.

## Estat / acceptació

| Control | Estat |
| --- | --- |
| Regla aprovada i dossier de flux | DOCUMENTAT a #946 |
| Notes per estat INSCRIPCIO i REGAL | CODI CORREGIT a #946 |
| Red/green de 10 casos sobre els dos mètodes | PASS acotat |
| Contracte publicat de 12 casos amb els dos mètodes exactes, checkout acotat | PASS 12/0 · entorn sintètic |
| Mateix contracte amb classe sencera al checkout complet | NO EXECUTAT |
| Reconciliació selectiva amb main a la base descrita | PASS Git per arbre i paths |
| Composició conjunta #946 + #976 | PENDENT |
| Gate release/worker amb els fonts en un mateix arbre | NO EXECUTAT / NO-GO |
| MySQL8/InnoDB/GET_LOCK, permisos WEB writer, HTTP REGAL, Redsys | NO EXECUTAT / AJORNAT |

Després de composició, comprovar l'esquema operatiu i els grants separats, reproduir errors postcommit (RETRY/REVIEW_REQUIRED), l'historial immutable, canvi legítim d'estat, reobertura, cursor monotònic, factura i pagament preexistents, i que el resum no emet ni cobra. Cap autorització física es deriva d'aquest dossier.

**SUPERADA PER aquest tall:** la fotografia del dossier 23 en què #976 encara ometia les nou rutes i el sisè writer. Es conserva com a evidència històrica per SHA; no s'invalida el NO-GO global de release.
