# UC-003 — Processar cobrament Redsys asíncron

Reconciliació documental **del 09/10/2026**, creada sobre `main` a `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. No certifica producció ni acceptació final.

- [00 — Fitxa funcional, quatre estats i problemes](00-fitxa-funcional-quatre-estats.md)
- [01 — Fonts, inventari, diferències i traçabilitat](01-inventari-tra%C3%A7abilitat-i-reorganitzacio.md)
- [02 — UML ACTUAL (main) / DESENVOLUPAT / FINAL](02-uml-contrastats.md)
- [03 — Proves, evidències, dependències i condicions de merge](03-proves-riscos-i-gates.md)
- [04 — Guard del resultat fiscal i evidència de CI de la PR #314](04-hardening-resultat-terminal-2026-10-09.md)
- [05 — Reconciliació conjunta de fencing, resultat fiscal i proves (PR #340)](05-reconciliacio-fencing-i-resultat-2026-10-09.md)
- [06 — Evidència PHP: 6 proves acreditades i setena pendent de reexecució](06-evidencia-unitats-sense-mysql-2026-10-09.md)

**Fonts recuperades, no duplicades:** [PR #211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) (paquet 08/10), [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209), [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) i [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) (fencing+DS_ORDER). La documentació històrica es conserva a `documentacio-pendent-validacio/` i la de #211 roman en la seva branca, sense qualificar-la de vigent a `main`.

**Decisions de preservació:** `original/` immutable; `sif/` no es copia ni mou; `codi-drive/` es manté com a evidència de procedència. La integració inicial [#299](https://github.com/orgmeriemprismacat-del/verifactu/pull/299) era exclusivament documental. La [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) és la candidata funcional conjunta (en **draft** i sense proves dinàmiques acreditades), que NO s'ha integrat a `main` ni desplegat.

**Nota de rutes:** el text base de la petició diu `documentacio/04-casos-us/UC-001/` a l'apartat de diagrames; s'interpreta com un error material, perquè aquesta auditoria correspon inequívocament a UC-003. S'ha usat `UC-003/` per no contaminar UC-001.
