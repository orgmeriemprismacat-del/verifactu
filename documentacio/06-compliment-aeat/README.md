# Compliment AEAT — índex del dossier vigent

**Origen i tall auditat:** PR #496, `main@236a44d7db2b09bd5f3e3ec05086a2fcee4fcf44` (2026-10-10). Aquesta integració incorpora **només documentació**. El tall original és històric; no és una revalidació de tot el codi de `main` posterior.

## Política fiscal de la candidata UC-074 (#511)

- [Decisió interna R2/R5 — exclusió funcional](decisio-exclusio-r2-r5-2026-10-10.md): proposta de bloqueig de noves emissions R2 i R5 coherent amb l'abast declarat de PrisMa 1.0.0; R3 només amb causa fiscal acreditada. **Encara no és validació d'AEAT ni de PROD.**
- [Prova PHP focalitzada R2/R5](../05-proves-i-evidencies/UC-074/guard-r2-r5-prova-php-pur-2026-10-10.md): 18/18 PASS amb classes exactes i límits documentats. Els tests MySQL/AEAT i les suites oficials resten pendents.

## Documents contrastats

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
