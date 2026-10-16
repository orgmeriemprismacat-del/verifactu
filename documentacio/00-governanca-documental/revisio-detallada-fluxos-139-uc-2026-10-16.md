# Contrast detallat de fluxos i correccions de fitxes · 16/10/2026

**139 casos · 1802 afirmacions diferents corregides in situ**, amb 1813 revisions traçades, i aclariment de flux a 8 fitxes específiques sense IDs de plantilla. Tall local `5693958af0e6f79311f35b75797d9f0b5db231cd`. Fitxes existents amb IDs, manifest de fonts i seccions preservats; no s’han canviat regles de negoci ni codi executable.

**Abast real:** flux específic, efectes fiscals/econòmics i correcció de garanties de plantilla. No és tancament exhaustiu de les 139 UC: continuen oberts els recorreguts per pàgina/acció, tots els callers, permisos efectius i proves d’entorn.

**UML:** 10 casos amb classes, seqüència i activitats del fragment DESENVOLUPAT reescrits (30 diagrames Mermaid). Els altres 129 incorporen el contrast textual del flux a l’UML existent; la revisió gràfica detallada continua pendent. Antecedents conservats.

[Registre per afirmació abans/després, fonts i hashes](revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Primera passada anterior](revisio-funcional-139-uc-2026-10-16.md)

## Diferències concretes detectades

- UC-033: revoke reutilitza una fila ja REVOKED sense comparar el motiu/substitut nous; no s’ha de documentar equivalència completa del replay d’aquesta operació.
- UC-034: snapshot agrega comptadors, no imports monetaris ni filtres de període al mètode; no dibuixar aquests filtres com a paràmetres existents.
- UC-046: activate registra un runtime ja observat; no copia fitxers ni executa desplegament.
- UC-050: issue genera token nou per crida; no té createOrReuse ni comparació d’una clau de petició. resolve limita a NET_AMOUNT, no calcula per si sol saldo net de tots els cobraments.
- UC-051: EXPIRES_AT nul no declara termini; format no vàlid és caducat i venciment igual a now també. Un duplicat consulta el job existent i no el recrea si manca.
- UC-058: SENDING i FAILED no es reintenten automàticament. complete comprova el claim; SENT reflecteix accepted aportat pel caller, no lectura humana.
- UC-074: approveRectification valida una classificació explícita suportada; no decideix automàticament entre totes les vies fiscals possibles ni emet la rectificativa.
- UC-083: La revalidació del preflight dins lock d’estat evita acceptar evidència antiga; l’activació local no acredita hosting ni autorització productiva.
- UC-119: El commit de consum SIF precedeix reconcile al llegat: una fallada de la segona fase no fa rollback distribuït del dret ja consumit.
- UC-121: Hi ha diferència de límit: PaymentLinkService.resolve usa venciment < accessedAt, mentre callback usa venciment <= now. Cal prova i decisió de límit/temps abans d’unificar; el codi no es canvia en aquesta revisió.

## Verificació i feina pendent

- 30/30 fragments Mermaid renderitzats amb la configuració comuna, exportats a SVG estàtic i font editable; XML i hashes comprovats.
- 8 mètodes unitaris existents PASS i runner de polítiques de revocació 38 PASS; sense BD real o serveis externs. El JSON conserva ordres, sortides i harness reproduïble.
- Format dels 143 dossiers PASS; 36 tests de format i 7 de referències PASS. IDs de requisit i seccions numerades preservats; cap enllaç de fitxer trencat detectat en les fonts i revisions comprovades.
- **Pendent:** contrast gràfic detallat dels altres 129 casos, revisió de tots els callers/pàgines i proves MySQL/HTTP/E2E/entorn. Cap UC es tanca end-to-end en aquest lot.

## Cobertura per cas

| UC | Contrast de flux | Afirmacions modificades | UML |
| --- | --- | --- | --- |
| [UC-001](../04-casos-us/UC-001/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-002](../04-casos-us/UC-002/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 8 | Contrast textual; gràfics pendents |
| [UC-003](../04-casos-us/UC-003/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-004](../04-casos-us/UC-004/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-005](../04-casos-us/UC-005/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-006](../04-casos-us/UC-006/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-007](../04-casos-us/UC-007/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 6 | Contrast textual; gràfics pendents |
| [UC-008](../04-casos-us/UC-008/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 11 | Contrast textual; gràfics pendents |
| [UC-009](../04-casos-us/UC-009/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-010](../04-casos-us/UC-010/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-011](../04-casos-us/UC-011/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-012](../04-casos-us/UC-012/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-013](../04-casos-us/UC-013/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-014](../04-casos-us/UC-014/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-014a](../04-casos-us/UC-014a/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-014b](../04-casos-us/UC-014b/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-015](../04-casos-us/UC-015/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 11 | Contrast textual; gràfics pendents |
| [UC-016](../04-casos-us/UC-016/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-016a](../04-casos-us/UC-016a/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-016b](../04-casos-us/UC-016b/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-017](../04-casos-us/UC-017/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-018](../04-casos-us/UC-018/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-018a](../04-casos-us/UC-018a/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-019](../04-casos-us/UC-019/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-019a](../04-casos-us/UC-019a/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-019b](../04-casos-us/UC-019b/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-020](../04-casos-us/UC-020/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 5 | Contrast textual; gràfics pendents |
| [UC-020a](../04-casos-us/UC-020a/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-020b](../04-casos-us/UC-020b/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-020c](../04-casos-us/UC-020c/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-020d](../04-casos-us/UC-020d/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-021](../04-casos-us/UC-021/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-022](../04-casos-us/UC-022/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-023](../04-casos-us/UC-023/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-024](../04-casos-us/UC-024/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 9 | Contrast textual; gràfics pendents |
| [UC-025](../04-casos-us/UC-025/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-025a](../04-casos-us/UC-025a/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-026](../04-casos-us/UC-026/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-027](../04-casos-us/UC-027/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-028](../04-casos-us/UC-028/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-029](../04-casos-us/UC-029/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 11 | Contrast textual; gràfics pendents |
| [UC-029a](../04-casos-us/UC-029a/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 10 | Contrast textual; gràfics pendents |
| [UC-030](../04-casos-us/UC-030/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-031](../04-casos-us/UC-031/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-032](../04-casos-us/UC-032/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-033](../04-casos-us/UC-033/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 16 | 3 fragments reescrits |
| [UC-034](../04-casos-us/UC-034/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 17 | 3 fragments reescrits |
| [UC-035](../04-casos-us/UC-035/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-036](../04-casos-us/UC-036/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-037](../04-casos-us/UC-037/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-038](../04-casos-us/UC-038/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-039](../04-casos-us/UC-039/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-040](../04-casos-us/UC-040/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-041](../04-casos-us/UC-041/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-042](../04-casos-us/UC-042/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-043](../04-casos-us/UC-043/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-044](../04-casos-us/UC-044/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-045](../04-casos-us/UC-045/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-046](../04-casos-us/UC-046/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 16 | 3 fragments reescrits |
| [UC-047](../04-casos-us/UC-047/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-048](../04-casos-us/UC-048/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-049](../04-casos-us/UC-049/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-050](../04-casos-us/UC-050/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 19 | 3 fragments reescrits |
| [UC-051](../04-casos-us/UC-051/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 16 | 3 fragments reescrits |
| [UC-052](../04-casos-us/UC-052/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-053](../04-casos-us/UC-053/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-054](../04-casos-us/UC-054/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-055](../04-casos-us/UC-055/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-056](../04-casos-us/UC-056/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-057](../04-casos-us/UC-057/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-058](../04-casos-us/UC-058/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 18 | 3 fragments reescrits |
| [UC-059](../04-casos-us/UC-059/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-060](../04-casos-us/UC-060/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-061](../04-casos-us/UC-061/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-062](../04-casos-us/UC-062/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-063](../04-casos-us/UC-063/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-064](../04-casos-us/UC-064/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-065](../04-casos-us/UC-065/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-066](../04-casos-us/UC-066/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-067](../04-casos-us/UC-067/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-068](../04-casos-us/UC-068/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-070](../04-casos-us/UC-070/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-071](../04-casos-us/UC-071/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-072](../04-casos-us/UC-072/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-073](../04-casos-us/UC-073/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-074](../04-casos-us/UC-074/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 16 | 3 fragments reescrits |
| [UC-075](../04-casos-us/UC-075/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-076](../04-casos-us/UC-076/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-077](../04-casos-us/UC-077/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-078](../04-casos-us/UC-078/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-079](../04-casos-us/UC-079/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-080](../04-casos-us/UC-080/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-081](../04-casos-us/UC-081/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 12 | Contrast textual; gràfics pendents |
| [UC-082](../04-casos-us/UC-082/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-083](../04-casos-us/UC-083/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 15 | 3 fragments reescrits |
| [UC-084](../04-casos-us/UC-084/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-085](../04-casos-us/UC-085/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-086](../04-casos-us/UC-086/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-088](../04-casos-us/UC-088/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-089](../04-casos-us/UC-089/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-090](../04-casos-us/UC-090/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-091](../04-casos-us/UC-091/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-092](../04-casos-us/UC-092/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-093](../04-casos-us/UC-093/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-094](../04-casos-us/UC-094/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-095](../04-casos-us/UC-095/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-096](../04-casos-us/UC-096/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-097](../04-casos-us/UC-097/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-098](../04-casos-us/UC-098/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-099](../04-casos-us/UC-099/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-100](../04-casos-us/UC-100/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-101](../04-casos-us/UC-101/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-102](../04-casos-us/UC-102/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-103](../04-casos-us/UC-103/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-104](../04-casos-us/UC-104/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-105](../04-casos-us/UC-105/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-106](../04-casos-us/UC-106/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-107](../04-casos-us/UC-107/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-108](../04-casos-us/UC-108/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-109](../04-casos-us/UC-109/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-110](../04-casos-us/UC-110/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-111](../04-casos-us/UC-111/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-112](../04-casos-us/UC-112/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-113](../04-casos-us/UC-113/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-114](../04-casos-us/UC-114/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-115](../04-casos-us/UC-115/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-116](../04-casos-us/UC-116/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 0 | Contrast textual; gràfics pendents |
| [UC-117](../04-casos-us/UC-117/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-118](../04-casos-us/UC-118/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-119](../04-casos-us/UC-119/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | 3 fragments reescrits |
| [UC-120](../04-casos-us/UC-120/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-121](../04-casos-us/UC-121/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 15 | 3 fragments reescrits |
| [UC-122](../04-casos-us/UC-122/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-123](../04-casos-us/UC-123/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-124](../04-casos-us/UC-124/revisio-funcional-2026-10-16.md) | CODI_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-125](../04-casos-us/UC-125/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-126](../04-casos-us/UC-126/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-127](../04-casos-us/UC-127/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
| [UC-129](../04-casos-us/UC-129/revisio-funcional-2026-10-16.md) | DISSENY_PARCIAL | 14 | Contrast textual; gràfics pendents |
