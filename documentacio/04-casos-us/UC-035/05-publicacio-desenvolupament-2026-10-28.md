# UC-035 v2 · Publicació del desenvolupament intern

> **HISTÒRIC v2.** La [publicació de la compleció](09-publicacio-complecio-2026-10-28.md) documenta l'increment posterior amb auditor temporal. Aquest document fixa només els objectes realment publicats del lot intern.

## Publicació comprovada

| Objecte | SHA |
| --- | --- |
| Main revisat inicialment | `ebc252d5fbe687741405b14262c1feddb821b272` |
| Parent de l'ampliació | `03deeb92c473021d39c308dbf15e8e8676f65928` |
| Commit v2 publicat | `9fd69e3260cf097bd7bc4fd3d909aff67f48db13` |
| Tree v2 | `48ace158a7840c570907d3b70c0856aee8c24ef9` |
| Main reconsultat després per la referència Git | `673c94ab332e6495ce823fa0c101b76b0896b46b` |

La [PR #1394](https://github.com/orgmeriemprismacat-del/verifactu/pull/1394) i la branca `audit/uc035-consulta-fiscal-20261028` s'han rellegit després d'actualitzar la referència amb lease. El HEAD era el commit v2 anterior. No s'ha fet merge.

La comparació amb el parent conté **70 fitxers i zero supressions**. La lectura posterior ha confirmat **70/70 blobs exactes**, coincidents amb el pla local publicat. [Evidència de publicació i CI](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-publicacio-ci.json).

Els [827 PASS executats](06-proves-desenvolupament-2026-10-28.md) i els [hashes de fonts](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-resultats.json) pertanyen a aquest tall; no certifiquen els canvis posteriors.

## CI i estat

Consulta remota de 28/10/2026 a les 01:37 UTC: **0 check runs**, cap workflow de PR retornat i estat agregat `pending` amb zero contextos. **NO EXECUTAT / execució no acreditada** en aquella observació; no és PASS. Les 26 fallades observades als SHA v1 continuen a la nota històrica 03 i no s'atribueixen a aquest commit.

La candidata v2 completava el recorregut intern. La dependència UC045/059 era absent en aquell commit i s'ha desenvolupat en el lot posterior; no era una simple prova d'entorn. Main havia avançat amb un altre front, revalidat sense donar aquest lot per integrat.

Es conserva l'ajornament exprés de l'entorn i la prohibició de merge, FTP, migracions d'aplicació, concessions reals i flags sense autorització.
