# UC-003 — Processar cobrament Redsys asíncron

## Revalidació acotada del 14/10/2026

[Auditoria, correcció CLI, recorregut i dependències](auditoria-consolidacio-2026-10-14.md) · [evidència local reproduïble](evidencia-cli-2026-10-14.json).

Baseline: `78e6878c15b86092f80fc294c69df74a97a77d6c`. **UC-003 continua PARCIAL; sense GO de desplegament.** El lot corregeix el parser del CLI, incorpora 32 comprovacions aïllades i endureix el comptatge terminal amb un classificador provat 12/12; no és una execució econòmica ni E2E.

**SUPERADA PER aquesta revalidació**, exclusivament per als punts contrastats: la lectura dels P0-003-01/02 de `00` i dels ports pendents T-06/T-07 de `03` com a mancances actuals de main. El contracte terminal i el fencing ja hi són. La regla general de factura única no substitueix DEC-FRAC-2026-10-11-01..06 ni DEC-INT-PACK-GRUP-2026-10-12-01. La igualtat d'un asset amb l'origen tampoc no justifica excloure'l si el runtime el necessita (criteri restrictiu de `01`, §§1/3).

El nou dossier fixa els fitxers i límits revisats. **No revalida en bloc els UML, totes les variants, la producció ni les PR històriques.** El canvi del CLI i la seva evidència pertanyen a la branca que contingui aquest document fins que s'integrin; no s'atribueixen retroactivament al SHA de baseline.

## Antecedent del 09/10/2026 — conservat literalment

Reconciliació documental **del 09/10/2026**, creada sobre `main` a `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. No certifica producció ni acceptació final.

- [00 — Fitxa funcional, quatre estats i problemes](00-fitxa-funcional-quatre-estats.md)
- [01 — Fonts, inventari, diferències i traçabilitat](01-inventari-tra%C3%A7abilitat-i-reorganitzacio.md)
- [02 — UML ACTUAL (main) / DESENVOLUPAT / FINAL](02-uml-contrastats.md)
- [03 — Proves, evidències, dependències i condicions de merge](03-proves-riscos-i-gates.md)

**Fonts recuperades, no duplicades:** [PR #211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) (paquet 08/10), [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209), [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) i [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) (fencing+DS_ORDER). La documentació històrica es conserva a `documentacio-pendent-validacio/` i la de #211 roman en la seva branca, sense qualificar-la de vigent a `main`.

**Decisions de preservació:** `original/` immutable; `sif/` no es copia ni mou; `codi-drive/` es manté com a evidència de procedència. Aquest PR és exclusivament documental i està destinat a revisió de Codex i els xats UC paral·lels.

**Nota de rutes:** el text base de la petició diu `documentacio/04-casos-us/UC-001/` a l'apartat de diagrames; s'interpreta com un error material, perquè aquesta auditoria correspon inequívocament a UC-003. S'ha usat `UC-003/` per no contaminar UC-001.
