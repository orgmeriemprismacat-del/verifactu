# DEC-UC005-CONSOLIDACIO-2026-10-27-01

- **Estat:** ACORDADA expressament per la responsable, instrucció adjunta del 27/10/2026 (Europe/Madrid).
- **Font:** «Continua la implementació i consolidació de l’UC-005» i «Publica els commits necessaris als fronts corresponents, sense force-push ni perdre feina d’altres fronts».
- **Abast:** reconciliar UC005 i dependències necessàries amb main actual, provar localment en composició aïllada i publicar als mateixos #880/#1296/#1322/#1333. No autoritza desenvolupar altres UC, merge, actualitzar main, deploy/FTP, migracions, truncats, flags/pins ni verificacions d'entorn expressament ajornades.
- **Motiu:** la composició antiga main46 no acredita main159; main ja incorpora el circuit comú i UC075/076 que cal preservar.
- **Regla:** mantenir decisions fiscals vigents i revisió manual explícita amb fets/justificació R1/R3/R4 I/S; cap classificació jurídica automàtica inventada. Fonts/polítiques insuficients continuen en revisió. Comparar deltes reals i conservar propietat dels fronts.
- **Alternatives descartades:** copiar les quatre PR en bloc, restaurar versions antigues o writers retirats, crear un executor competidor, aplicar autoritzacions de fusió d'altres UC a aquest lot o declarar acabada la UC per informes/PASS previs.
- **Traçabilitat:** [recorregut, defecte reproduït i correccions](../../documentacio/04-casos-us/UC-005/2026-10-27-reconciliacio-main159.md), [fonts i 43 runners locals](../../documentacio/05-proves-i-evidencies/UC-005/2026-10-27-main159/README.md). El productor/adapter UC005 vinculen la font revisada dins l'aprovació sota lock, sense nova regla tributària.
- **Estats separats:** DOCUMENTAT en aquest lot de branca; IMPLEMENTAT en les candidates i composició seleccionada; PROVAT LOCALMENT; verificació d'entorn AJORNADA; NO INTEGRAT aquest increment a main; DESPLEGAT NO. **PENDENT VALIDACIÓ FISCAL** dels supòsits operatius reals.

**SUPERADA PER aquest tall** només l'atribució de les proves main46 al main nou. Les decisions UC074 vigents i les restriccions operatives es preserven. Aquest registre no amplia l'autorització de merge de `DEC-UC074-FUSIO-2026-10-26-03` a les PR d'aquest lot.

## Addenda de fusió

SUPERADA PER DEC-UC005-INTEGRACIO-MAIN-2026-10-27-02 del registre la restricció de no-merge: la responsable ordena «integra en el main». La resta de límits operatius i fiscals es conserva.
