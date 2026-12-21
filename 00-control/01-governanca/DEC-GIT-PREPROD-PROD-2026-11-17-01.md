# Branques de preproducció i producció de VeriFactu

**ID:** DEC-GIT-PREPROD-PROD-2026-11-17-01  
**Data d'aprovació:** 2026-11-17  
**Estat de decisió:** ACORDADA per a la creació de les dues branques.  
**Aprovació:** responsable del projecte, en aquesta conversa: «I SI PREPARES UNA BRANCA PER PREPROD I PROD?» i confirmació del repositori «VERIFACTU», després de proposar els noms `preprod` i `prod`.  
**Abast:** organització Git de `orgmeriemprismacat-del/verifactu`; preparació de la promoció de versions.

## Context i motiu

El repositori treballa amb `main` com a font canònica de desenvolupament. Cal disposar de branques diferenciades per preparar el candidat de preproducció i conservar la referència destinada a producció. Els entorns físics i la seva separació ja estan definits a [ENVIRONMENTS.md](../../sif/config/ENVIRONMENTS.md).

La creació d'una branca és una operació Git. La correspondència amb una configuració efectiva del hosting es verifica en el desplegament corresponent.

## Decisió i inicialització

S'han creat les dues branques remotes des del mateix commit de `main`, sense canvis de codi:

| Branca | Paper | SHA inicial |
| --- | --- | --- |
| `main` | desenvolupament i decisions canòniques integrades | `1b28f90793641535ab526eeb8b560cdb8b73494a` |
| `preprod` | candidat de versió per validar a PRE | `1b28f90793641535ab526eeb8b560cdb8b73494a` |
| `prod` | referència per a versions aprovades per a producció | `1b28f90793641535ab526eeb8b560cdb8b73494a` |

**Excepció inicial explícita:** `prod` queda inicialitzada amb la mateixa base que `preprod`. Aquest SHA encara no està qualificat com a primera release productiva ni s'ha contrastat amb els fitxers del hosting. El nom de la branca no acredita que el seu contingut estigui desplegat o validat.

La comprovació de refs feta el **17/11/2026 a les 11:16 CET (Europe/Madrid)** confirma `refs/heads/preprod`, `refs/heads/prod` i `refs/heads/main` al SHA anterior. No s'ha modificat `main`, la branca per defecte ni el codi de cap canal.

## Ús i promoció

Es conserva el recorregut vigent de [ENVIRONMENTS.md, apartat Promoció](../../sif/config/ENVIRONMENTS.md#promoció):

1. Desenvolupar i integrar el codi a `main`, amb les proves DEV/TEST aplicables.
2. Seleccionar un commit candidat i preparar-lo a `preprod`. PRE representa una versió candidata, no desenvolupament continu.
3. Validar el candidat als serveis PRE del mateix entorn, conservar el SHA i les evidències, i aplicar el GO/NO-GO existent.
4. Promoure a `prod` el codi validat, amb la traçabilitat del candidat. El desplegament físic i l'activació segueixen el procediment i l'autorització operativa vigents.

La configuració efectiva correspon al runtime: PRE utilitza `SIF_ENV=preproduction`; PROD, `SIF_ENV=production`. Les credencials i les dades són pròpies de cada entorn, segons el contracte existent. No es creen còpies divergents dels canals per branca.

## Alternatives i límits

- Mantenir només `main` no diferencia el candidat PRE de la referència destinada a PROD; s'implementen les dues branques demanades.
- Reanomenar `main` o tractar-la com a producció alteraria la font canònica existent; es conserva.
- Copiar carpetes senceres com a release contradiria la promoció selectiva i l'auditoria de dependències; aquesta operació només crea refs.
- La creació de les branques no incorpora automàticament PR obertes: es pren exactament la base integrada indicada.
- Proteccions de branca, checks obligatoris i automatització de desplegament queden pendents de configurar i verificar. Aquest document no els presenta com a controls ja aplicats.
- Les regles funcionals, fiscals, migracions i gates d'activació existents continuen vigents. Aquesta decisió no les substitueix.

## Traçabilitat i estat de lliurament

| Dimensió | Evidència / estat |
| --- | --- |
| DOCUMENTAT | aquesta decisió i l'entrada del registre; integració canònica acreditada per l'estat de fusió de la [PR #1914](https://github.com/orgmeriemprismacat-del/verifactu/pull/1914) |
| IMPLEMENTAT | branques remotes `preprod` i `prod` creades |
| PROVAT | no s'han executat proves de producte; el codi conserva el mateix commit de base |
| VERIFICAT | lectura posterior de les tres refs a GitHub: mateix SHA inicial i `main` preservada |
| DESPLEGAT | cap desplegament a PRE o PROD executat en aquesta tasca |

Fonts consultades: [AGENTS.md](../../AGENTS.md), [protocol de decisions](PROTOCOL-DECISIONS-2026-10-11.md), [registre](registre-decisions.md), [documentació vigent](../../documentacio/README.md) i [entorns SIF](../../sif/config/ENVIRONMENTS.md).

Les comprovacions d'infraestructura, configuració privada, HTTP, MySQL, SMTP, Redsys i AEAT es vincularan a la release que es validi. La preparació de les branques no acredita aquests resultats.

**Reconciliació documental (07/12/2026):** es preserva la decisió original del 17/11 i el registre canònic actual sense eliminar-ne cap entrada. A la comprovació Git del 07/12, `preprod` apunta a `e30bfbe9c53a2e57ac723c94b36bba6a3a22aa43` i `prod` conserva el SHA inicial `1b28f90793641535ab526eeb8b560cdb8b73494a`. Aquestes refs no acrediten cap desplegament, acceptació PRE ni GO productiu. Cap ref d'entorn ni configuració efectiva es modifica en reconciliar aquesta PR.
