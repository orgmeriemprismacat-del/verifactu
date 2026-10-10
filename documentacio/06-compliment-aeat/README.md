# Compliment AEAT — índex del dossier vigent

**Tall del repositori inspeccionat:** main@236a44d7db2b09bd5f3e3ec05086a2fcee4fcf44 (2026-10-10).

## Documents revisats

- [Matriu F1/F2/F3/R1–R5, riscos, proves i reorganització](matriu-tipus-factura-f1-f2-f3-r1-r5-2026-10-10.md): auditoria tècnica contrastada amb la FAQ de l'AEAT, i amb limitacions verificades en codi.
- [Cribratge transversal dels 142 casos d'ús](matriu-transversal-142-uc-impacte-fiscal-2026-10-10.md): classificació de tots els IDs, amb prioritats i proves per verificar; **no** vol dir 142 auditories de codi tancades.
- [Devolucions econòmiques vs rectificatives fiscals · escenaris PrisMa, S/I i gates P0](matriu-devolucions-vs-rectificatives-S-I-2026-10-10.md): 25 supòsits contextuals i el contracte fiscal/econòmic que falta, incloses UC-027/072, grups, packs i USOC.
- [Rectificatives S/I i exemples oficials](auditoria-rectificatives-substitucio-diferencies-2026-10-10.md): 12 vectors i discrepàncies del builder, data d'operació i R-sobre-R.
- [Exclusió R2/R5 — PR #510](https://github.com/orgmeriemprismacat-del/verifactu/pull/510): política funcional i proposta de bloqueig executable independent; no desplegada.
- [PR #484 — abast F3 i evidències](https://github.com/orgmeriemprismacat-del/verifactu/pull/484): lot anterior que proposa moure la decisió d'exclusió F3 i el seu dossier de proves a les ubicacions canòniques. **No fusionat ni verificat com a producció** en el tall d'aquesta auditoria.

## Fonts que encara NO són canòniques

- documentacio-pendent-validacio/01-compliment-aeat/decisio-rectificatives-subsanacions-i-recuperacio.md: recull una decisió tècnica d'arquitectura, però cal revisar la correspondència de causes R1–R5, cobertura operativa i proves abans de moure el dossier íntegre.
- documentacio-pendent-validacio/01-compliment-aeat/abast-tipus-factura-aeat.md: preservar com a font històrica mentre es valida/fusiona la PR #484.

## Execució de proves

Comprovador pur versionat: sif/tests/run-aeat-invoice-types-pure.php (requereix incorporar **#510 abans de validar #496**, perquè espera el rebuig R2/R5). El resultat comprova la frontera de tipus/sèries, no la classificació jurídica, MySQL, l'XML de l'AEAT ni el desplegament. No s'ha executat sobre el HEAD real de GitHub en aquesta revisió, per tant l'estat de la prova és **PENDENT**, no PASS.

**Regla documental:** en aquest directori només es promouen documents contrastats amb rutes, codi i límits explícits. Les fonts d'origen continuen referenciades; cap canvi d'ubicació dóna per fet que s'hagi desplegat en producció.
