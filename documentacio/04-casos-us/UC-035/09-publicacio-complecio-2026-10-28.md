# UC-035 · Publicació de la compleció v3

## Resultat publicat

**Implementació del recorregut completada i publicada en candidata**, inclosa la concessió temporal UC045/059 necessària per a l'auditor. Es manté la mateixa [PR #1394](https://github.com/orgmeriemprismacat-del/verifactu/pull/1394), oberta i draft. No s'ha fusionat amb main.

La [certificació canònica](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md) continua pendent d'integració expressament autoritzada. Les proves locals són **1.593 PASS / 0 FAIL propis**; CI sobre el commit de codi consta **FAIL: 61/61 checks**, amb causa no determinada a partir de la informació accessible. Cap d'aquests estats s'equipara a desplegament o verificació d'entorn.

## SHA i preservació

| Element | SHA / referència |
| --- | --- |
| Main de base revalidat | `d459ac45a1407994ea21a64aa3b97f054659518d` |
| Tree del main de base | `747acb8a84cf40f0a2ed1c103eaebfc915d57ea4` |
| Commit de codi v3 publicat | [`2ddf7ab26c63afb4aa40acf8cd78e402d87cb25a`](https://github.com/orgmeriemprismacat-del/verifactu/commit/2ddf7ab26c63afb4aa40acf8cd78e402d87cb25a) |
| Tree de codi v3 | `4800448d06df8e042b62fc8cbb74cd04168c966c` |
| Branca de candidata | `audit/uc035-consulta-fiscal-20261028` |
| Head anterior v2 | `9fd69e3260cf097bd7bc4fd3d909aff67f48db13` |
| Històric conservat | `archive/uc035-v2-20261028` → `9fd69e3260cf097bd7bc4fd3d909aff67f48db13` |

El candidat es reconstrueix amb un sol parent sobre el main revisat. Preserva les integracions UC128, UC031 i UC007/053, inclosos el manifest, el registre de decisions i els README aliens al lot. El darrer delta de main contenia només 26 fitxers documentals, amb runtime i manifest sense canvis respecte de `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`.

La branca pròpia s'ha actualitzat amb comprovació del head anterior; abans s'ha creat i rellegit la referència d'arxiu de v1/v2. Això preserva l'històric sense presentar els canvis d'altres fronts com a aportacions d'aquesta PR. No és un merge a main.

## Verificació de la publicació

El diff de main al commit de codi conté exactament **168 fitxers: 159 afegits, 9 modificats i cap eliminat**. Cap ruta aliena al lot ni fitxer previst absent. Les nou modificacions són el registre canònic, els sis dossiers històrics UC035/045/059, la inserció additiva de navegació i el manifest PAY.

S'han rellegit 30 arbres Git sense truncament i comprovat **168/168 blobs remots**, inclosos tipus i mode, contra els esperats. Les 62 fonts de l'inventari de proves/sintaxi es mantenen iguals que les executades. La referència de branca i el head de la PR s'han rellegit al commit `2ddf7ab`; GitHub indica `mergeable=true`, que acredita absència de conflicte de fusió detectat, no aprovació de CI.

[Evidència de publicació i verificació per fitxer](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-publicacio-ci.json).

Aquest document i l'evidència remota es publiquen en un commit documental posterior al de codi, per poder-ne consignar el SHA real. No canvien runtime, proves, manifest ni configuració. El SHA propi d'aquest commit documental es consulta al head de la PR, sense intentar incrustar-lo circularment en el seu contingut.

## Consolidació i proves

La [matriu v3](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-consolidacio.json) classifica 110 fitxers: **70 ja consolidats**, **39 adaptats en candidata** i **1 substituït i conservat per compatibilitat**. Separa les 70 dependències integrades de les 40 entrades candidates i conserva 13 comparacions històriques addicionals amb codi-drive. No queda una promoció des d'origen necessària identificada dins del recorregut; original/codi-drive no s'han modificat.

El manifest conserva les 1.294 entrades de main i n'afegeix 18 pròpies; la comprovació estricta del paquet és PASS. Les [21 suites locals](08-proves-complecio-2026-10-28.md) sumen 533 PASS SIF i 1.060 PASS Intranet. Inclouen recuperació, HMAC, auditoria, revocació/expiració, exportació i la carrera real de sessió amb dos processos PHP. El JS del panell operatiu compartit conserva els 2 FAIL històrics documentats amb #975; la UI nova no la consumeix.

## CI: resultat observat i límit de diagnòstic

Observació final del commit de codi: **2026-10-28 02:29:05 UTC**, 61 check-runs de 61 retornats amb `completed/failure`. La consulta inicial de les 02:27:17 encara mostrava 31 failures i 30 queued; totes dues observacions es conserven atribuïdes al mateix SHA.

S'han inspeccionat específicament:

| Check | Job | Run |
| --- | ---: | ---: |
| `php-and-sif-tests` | 122594771176 | 40621012738 |
| `uc009-intranet` | 122594771672 | 40621012826 |
| `pay-domain` | 122594772441 | 40621012920 |
| `isolated-php-checks` | 122594784170 | 40621016681 |

Els quatre jobs retornen `steps=[]` i els logs específics d'aquests IDs retornen `404 BlobNotFound`. Els camps `title`, `summary` i `text` del check són nuls. Cada check informa dues anotacions, però el connector rebutja l'endpoint d'anotacions com a URL no permesa; no se'n disposa del contingut.

**Causa no determinada:** no hi ha evidència suficient per atribuir el FAIL a codi, runner, facturació o cap altra causa. No es presenta CI com a PASS ni es reutilitza la fallada de logs de v1 com si acredités v3. No s'han reexecutat ni modificat workflows ni eludit gates. Cal obtenir el diagnòstic de les anotacions/execució abans de resoldre aquest pendent de CI.

[Investigació amb respostes, IDs, dates i límits](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-ci-investigation.json).

## Pendents exactes

- **Codi propi del recorregut:** cap manca essencial identificada després de completar la concessió d'auditor i les comprovacions descrites. No s'estén aquesta conclusió a totes les funcions d'UC045/059/080/037/084.
- **Integració canònica:** pendent del merge expressament autoritzat de la PR #1394; la instrucció actual el prohibeix sense aquesta autorització.
- **CI:** FAIL observat, causa no acreditada amb els logs/annotations disponibles; no es confon amb una comprovació local fallida.
- **Entorn:** MySQL/locks, navegador real, comptes/menú/rols, permisos, HTTPS/HMAC i rellotges continuen NO EXECUTAT i expressament ajornats.
- **Operació:** flags OFF, plantilla sense rols/secrets operatius i DDL de concessions versionada però no executada. Sense desplegament, FTP, migració de BD d'aplicació, concessió real, AEAT o SMTP.

El [recorregut i límits](07-acces-auditor-i-complecio-2026-10-28.md) i les [regles d'execució](../../../00-control/01-governanca/EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03.md) continuen vigents. Es respecta l'ajornament de compra, pujada del codi per la responsable i accés posterior.
