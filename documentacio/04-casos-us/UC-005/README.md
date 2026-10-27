> **27/10/2026 · UC005 reconciliada amb main159, en candidates:** [canvis, fonts i límits](2026-10-27-reconciliacio-main159-owner880.md). 43 runners locals PASS en composició selectiva; font revisada vinculada sota lock, un únic formulari i aportacions UC075/076 preservades. SUPERADA PER aquest tall l'acreditació de main46 per al main nou. No integrat aquest lot ni desplegat; entorn i CI separats.

> **Continuació 26/10 — data original al registre fiscal:** [correcció UC005-OPDATE-05](2026-10-26-data-operacio-owner.md), 8 PASS purs; font immutable i drift bloquejat. Builder al mateix #880; proves conjuntes a #1322. No integrat ni activat.

> **CONTINUACIÓ 26/10 — #880 propietària:** [fiscal_lines al proxy, prova 44/44 i dependència UC074](2026-10-26-fiscal-lines-owner.md). Correcció en aquesta branca, no a main. SUPERADA PARCIALMENT la manca de traspàs de línies al proxy; la composició amb #1296 i #1322 i les proves completes segueixen pendents. Cap merge/DDL/flags/deploy.

> **Continuació UC087:** [identificació fiscal del registre original](2026-10-16-uc087-identificacio-original.md). Builder/proxy preserven NIF/IDOtro i el país documental, amb gate OFF i comprovacions de discrepància. 12 casos nous i 111 regressions PASS locals; no tancament de tota UC005 ni entorn.

# UC-005 · Crear rectificativa — índex reconciliat

**Tall revisat:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c`, 14/10/2026.
**Estat:** recorregut parcialment verificat; correcció monetària en branca; **sense GO PRE/PROD**.

## Entrada vigent del lot

[Auditoria i consolidació del 14/10/2026](2026-10-14-auditoria-consolidacio-i-fronteres-monetaries.md): SHA, recorregut real, comparació de procedència, canvi de codi, proves executades i límits explícits.

El productor UC-074, el proxy canònic, la captura per original i el preflight AEAT ja són presents al tall. La #824 està fusionada; això no valida fiscalment tots els callers ni acredita MySQL, SMTP, PDF o AEAT d'entorn. El defecte d'arrodoniment del proxy, builder i CLI es corregeix només a la branca d'aquest lot.

## Regles i antecedents

- [Precisió monetària · DEC-SIF-2026-10-12](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md): rebutjar floats i decimals excessius abans de normalitzar; percentatges separats.
- [R / subsanació / anul·lació / recuperació](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md): una rectificativa no és una devolució bancària. Les mencions genèriques R1–R5 no autoritzen tipus exclosos pel contracte vigent.
- [Consolidació #501/#815 del 13/10](2026-10-13-consolidacio-fiscal-e1-usoc-501-815.md): procedència i deltes fiscals; #823 continua sent una dependència de classificació per caller, no una aprovació E1 universal.
- [Reconciliació del 10/10](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md) i [índex històric íntegre](README-historic-78e6878c.md): conservar-ne talls, enllaços i evidències; no interpretar-los com l'estat actual.

**SUPERADA PER aquesta reauditoria, només en els punts contrastats:** les afirmacions antigues que encara faltaven el productor UC-074, l'adaptador canònic o la captura de fingerprints múltiples. Les proves d'entorn i la consolidació transitiva d'intranet continuen pendents. No es revalida en bloc la resta d'UML ni s'aprova cap tipus fiscal nou.

L'índex històric es conserva byte a byte al blob `7b1e82f3cfd74444d29c9055458373d1b30f7350`, sense moure ni eliminar els dossiers anteriors.
