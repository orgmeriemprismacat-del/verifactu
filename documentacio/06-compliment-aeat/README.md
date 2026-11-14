# Compliment AEAT — índex del dossier vigent

> **Frontera d'accés i fiscalitat · UC-1764 (14/11/2026):** el codi temporal per correu a PAY no és una comprovació censal ni verifica la identitat fiscal per a l'AEAT; només protegeix l'accés al checkout d'una matrícula CURS. Un pagador/centre autoritzat a rebre el codi **no** passa a ser automàticament el destinatari fiscal. Les dades fiscals completes es revisen **després** del codi, i les factures, subsanacions, registres, hash i remissions AEAT continuen regits per aquest dossier fiscal i el SIF. [Fitxa de límit funcional](../04-casos-us/UC-1764/README.md).


**Origen i tall auditat:** PR #496, `main@236a44d7db2b09bd5f3e3ec05086a2fcee4fcf44` (2026-10-10). Aquesta integració incorpora **només documentació**. El tall original és històric; no és una revalidació de tot el codi de `main` posterior.

## Variants reals de negoci

- [Matriu de 94 variants postemissió de PrisMa](matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md): inventari funcional per canvi de curs, baixa, devolució, USOC, packs, grups, regals i descomptes; casos descrits, **no implementació ni proves E2E acreditades**. Vegeu també el defecte S/I pendent a [PR #522](https://github.com/orgmeriemprismacat-del/verifactu/pull/522).

## Política d'exclusió de tipus fiscals de PrisMa 1.0.0

- [Decisió interna R2/R5](decisio-exclusio-r2-r5-2026-10-10.md): nous registres R2/R5 fora d'abast, F3 exclòs; F2 pendent d'acreditació, R3 no automàtica per morositat. Guàrdies defensius a validador, compatibilitat i classificador UC-074; no són validació de MySQL/AEAT ni certificació de documents històrics.

## Documents contrastats

- [Decisió canònica de rectificatives, subsanacions, anul·lacions i recuperació](decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md): separa factura R, correcció de registre, anul·lació, recuperació de transport i moviment econòmic; reconcilia només regles suportades pel codi actual.
- [Matriu F1/F2/F3/R1–R5, riscos, proves i reorganització](matriu-tipus-factura-f1-f2-f3-r1-r5-2026-10-10.md): frontera tècnica i limitacions reals identificades. No certifica factures en entorns reals.
- [Abast F3 exclòs](abast-tipus-factura-aeat.md): decisió funcional d'exclusió, sense prova històrica completa.
- [Declaració interna F3](declaracio-interna-abast-f3-2026-10-10.md): esborrany per validació i signatura, no certificació independent.
- [Matriu de superfícies F3](matriu-superficies-f3-2026-10-10.md): codi contrastat i criteris de no-moviment de fonts.
- [Expedient de proves F3](../05-proves-i-evidencies/AEAT-F3/README.md): evidències històriques, limitacions i acta de checks estructurals.
- [PR #484 — proposta original](https://github.com/orgmeriemprismacat-del/verifactu/pull/484): manté els tests PHP i altres canvis encara pendents de verificació, no fusionats en aquesta extracció documental.

## Pendents i control de canvis

- El runner `sif/tests/run-aeat-invoice-types-pure.php` està proposat a la PR #496, però **no s'integra en aquest lot documental**. Cap PASS PHP/MySQL/AEAT s'atribueix a aquesta integració.
- El control d'origen R5 en el camí real d'emissió, el criteri jurídic R1–R4, el flux F2 i el test XML/AEAT/PRE continuen com a pendents verificables.
- Preservar `documentacio-pendent-validacio/`, `original/` i `codi-drive/` com a fonts traçables fins a la seva revisió, sense moure executables de forma destructiva.

**Criteri:** la documentació incorporada descriu el tall inspeccionat, no autoritza desplegament ni declara completa la implementació fiscal.

## Contracte tècnic de rectificatives

- [Decisió de negoci → snapshot immutable → AEAT](contracte-rectificatives-negoci-mapper-2026-10-10.md): distingeix R, subsanació, anul·lació, imports finals S i diferències I, i les mancances de packs/grups/USOC. **Proposta documentada, sense tests AEAT/MySQL acreditats.** La implementació candidata continua a [PR #526](https://github.com/orgmeriemprismacat-del/verifactu/pull/526).

### Annexos històrics portats selectivament de #496

- [Auditoria de rectificatives I/S (tall 10/10/2026)](auditoria-rectificatives-substitucio-diferencies-2026-10-10.md)
- [Matriu de devolucions davant rectificatives I/S](matriu-devolucions-vs-rectificatives-S-I-2026-10-10.md)
- [Impacte fiscal transversal sobre 142 UC](matriu-transversal-142-uc-impacte-fiscal-2026-10-10.md)

Proves incorporades: `sif/tests/Unit/AeatRectificationExamplesTest.php` i
`sif/tests/run-aeat-invoice-types-pure.php`. **No consta execució PASS sobre
l'actual HEAD**. Els annexos són evidència històrica, no substitueixen les
decisions ni els gates legals/fiscals vigents.
