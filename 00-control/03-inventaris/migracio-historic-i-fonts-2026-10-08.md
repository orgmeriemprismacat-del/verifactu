# Migració del lot històric i inventari — 2026-10-08

**Origen:** `main` d796c6af140ff9c2a4b6e0e03ba98142e7b59283

S'han reubicat tres documents no executables sense alterar-ne el contingut. Els documents canònics conserven el mateix blob SHA i l'origen es manté com a pont Markdown. No s'ha mogut cap JSON, PHP, script ni codi SIF.

| Ruta antiga | Nova ruta canònica | Blob SHA preservat |
|---|---|---|
| `00-control/informacio-a-recuperar-del-xat-antic.md` | `00-control/99-historic/informacio-a-recuperar-del-xat-antic.md` | `38011d983cc8dbca6a95aa03d1ce58ac26e913d6` |
| `00-control/checklist-completitud_2026-09-20.md` | `00-control/99-historic/checklist-completitud_2026-09-20.md` | `4eb7c51fbaa664cc1cc31c9375a9cfa419250077` |
| `00-control/inventari-fonts-pla-2026-09-15.md` | `00-control/03-inventaris/inventari-fonts-pla-2026-09-15.md` | `474bf18a1781fa0734d042be4947dd0d1f5d5080` |

Els fitxers històrics poden contenir referències obsoletes que són part del registre original. L'inventari de fonts conté set referències a rutes locals Windows, que ja no eren portables; no s'han reescrit per preservar la font.

Validació prevista al PR: 3/3 SHA idèntics, 3/3 ponts presents, enllaç canònic actualitzat a README; sense canvis a `original/`, `sif/` o CI.
