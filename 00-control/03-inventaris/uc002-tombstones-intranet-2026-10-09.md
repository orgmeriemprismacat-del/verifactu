# Lliurament parcial UC-002 — Retirada de mutadors GET en intranet

**Data:** 2026-10-09
**Tall de treball:** `main@c201e10393cf06833e2de4d8592aa063c35d03e3`.
**Estat:** dos endpoints nous sota `intranet/`, **no desplegats**; no equival a tancament d'UC-002.

## Justificació del bloc

S'han seleccionat únicament dos endpoints que presenten un diferencial funcional verificable entre la versió legacy i la proposta #242: abans rebien `GET` i delegaven mutacions de cobrament a `Intranet.php`; en la proposta de cutover retornen immediatament HTTP 410 i un JSON `mutation_performed=false`. **No s'han importat fitxers idèntics, classes de producció ni biblioteques adjacents.**

## Procedència per ruta i SHA

| Funció | Ruta relativa | SHA `original/intranet/` i `codi-drive/intranet-actual/` a main | SHA proposta #242 / nova `intranet/` |
| --- | --- | --- | --- |
| Desactivar desament legacy | `ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | `46d8277e43e58f57bf91a8dd5346089b22c36b5f` | `2baa1dd17eef3a195bd03bd4cc4998771526647d` |
| Desactivar desament + notificació legacy | `ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php` | `627575a766158d3d26013ffb82c041131c2ad5d2` | `2baa1dd17eef3a195bd03bd4cc4998771526647d` |

**Verificat per GitHub:** els dos blobs copiats a `intranet/ajax/alumnes/` tenen SHA idèntic al del codi proposat a la branca de la PR #242. No existeix cap mutació d'`original/`, `sif/` ni `codi-drive/` en aquest bloc.

## Dependències PHP i contractes

Els dos nous scripts són autònoms. El contingut estàtic examinat:
- no invoca `session_start()` ni `include`/`require`;
- no llegeix `$_GET`, `$_POST` ni `$_REQUEST`;
- no crea cap factura, cobrament, fitxer ni notificació;
- estableix `Content-Type: application/json`, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff` i HTTP 410;
- retora `ok=false`, `mutation_performed=false` i una ruta de migració cap al workspace.

La independència d'aquests **dos** scripts no demostra que la intranet global sigui executable des de `intranet/`. Encara no s'han incorporat el workspace, les classes d'autenticació, el JS ni el client SIF. El desplegament ha de substituir rutes sense interrompre fluxos de consulta i ha de comptar amb prova de rollback.

## Proves executades

`bash intranet/tests/run-uc002-tombstones.sh` (PHP 8.4.24 en entorn local de prova):

| Escenari | Resultat |
| --- | --- |
| `php -l` de les dues rutes | OK |
| Ruta desar pagament + GET simulat amb dades fictícies | HTTP 410 + JSON `mutation_performed=false` |
| Ruta desar pagament + POST simulat | HTTP 410 + JSON `mutation_performed=false` |
| Ruta desar + notificar + GET simulat | HTTP 410 + JSON `mutation_performed=false` |
| Ruta desar + notificar + POST simulat | HTTP 410 + JSON `mutation_performed=false` |

**Evidència d'identitat:** el fitxer de proves executat localment i publicat a la branca comparteixen blob SHA `c75822975bdce66ac97fa69147894f275bb65204`. Els endpoints coincideixen amb el blob `2baa1dd17eef3a195bd03bd4cc4998771526647d`.

Les proves utilitzen **PHP CLI**, no un servidor HTTP real ni MySQL; per tant, només acrediten l'escenari sintètic i sintaxi. Les GitHub Actions continuen amb fallades sense causa acreditada en aquesta auditoria.

## Bloquejos per a desplegament i migració de consumidors

1. **PR #242** continua oberta contra la branca `integration/uc-001-delivery-candidate-2026-10-08` (no contra `main`), i conté altres canvis al SIF, tests i workspace. Aquesta PR **no s'ha fusionat** ni s'ha reorientat.
2. Cal trobar els consumidors actuals d'ambdues rutes GET en JS, HTML, modals, crons i rewrites. La cerca indexada a GitHub no ha retornat referències; això **no** demostra que no existeixin. Cal escaneig exhaustiu en un clon autoritzat abans de desactivar-ne l'ús real.
3. Cal verificar que el workspace SIF d'UC-002 substitueix cadascuna de les operacions amb autorització i CSRF, i que la retirada no trenca notificacions legítimes.
4. Verificar rutes i resposta HTTP sobre servidor de test, logs d'errors, proves d'integració i pla de rollback.
5. Mantenir independent el desplegament del SIF: `sif/` continua intacte.

## Actualització d'auditoria: consumidor del modal identificat

Després de la integració del codi segregat a `main` (PR #277; `64636cd59e1d6ddbb827097110ff2b69f7fee361`), s'ha localitzat una cadena real de dependència **en els fitxers de la còpia Git**:

- `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` (línia 53) carrega `js/alumnes-mostrar-alumne.js?ver=2.1`.
- El JS (línies 1452–1494) crida, per `GET`, els dos endpoints de desar i desar/notificar des del modal d'informació.
- El JS espera HTML i tracta la resposta a partir de fragments textuals; els nous scripts retornen JSON i HTTP 410. La substitució sense migrar el client faria fallar les accions.

La [fitxa de consumidors i SHA](../../documentacio/04-casos-us/UC-002/01-consumidors-get-pagaments-2026-10-09.md) és la font de la cadena verificada. La cerca GitHub indexada no havia retornat coincidències, però la lectura directa del JS sí. **Bloqueig NO_GO per desplegament** mantingut; producció no acreditada.

## Matriu d'estats

| Dimensió | Estat |
| --- | --- |
| DOCUMENTAT | **SÍ**: font PR #242, tres SHA per a cada ruta i aquest registre |
| IMPLEMENTAT | **SÍ A BRANCA**: dos endpoints de retirada, sense altres dependències |
| VERIFICAT | **PARCIAL**: equivalència de blob i prova local PHP CLI |
| PENDENT | Consumidors, regressió, HTTP real, E2E SIF/BD, criteris GO/NO-GO |
| ACTUAL PRODUCCIÓ | **DESCONEGUT**: cap SHA de servidor ni evidència de desplegament |
| FINAL | Retirar qualsevol camí mutador GET i concentrar els cobraments a SIF després de validar tots els fluxos |

**Decisió:** paquet candidat apte per a integració a `main` com a codi segregat i provat localment; **NO apte per desplegar-se ni per afirmar que l'UC està tancada**.
