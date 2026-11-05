# Proves i evidències · SIF PrisMa

La carpeta conté **resultats de proves versionats i expedients en preparació**. La presència d'un fitxer o d'un registre de proves **no** acredita per si sola que el circuit s'hagi executat contra el servidor efectiu ni que compleixi VeriFactu.

## Punt d'entrada per a qualsevol UC
**[ESTÀNDARD GLOBAL DE NOMS, CAPTURES I CUSTÒDIA](00-estandard-sif/README.md)**

- [Llista de 54 captures PNG i exemples UC-015](00-estandard-sif/llistat-noms-captures-png.md) — per a secretaria, amb el nom exacte de cada imatge.
- [Catàleg 106 evidències i noms de fitxer](00-estandard-sif/cataleg-global-evidencies.csv) — captures PNG i proves CSV/JSON/XML/PDF/TXT diferenciades.
- [50 escenaris operatius de prova](00-estandard-sif/matriu-escenaris-operatius.csv) — quin conjunt d'evidències recollir per compra/incident/fiscalitat; executar només si el cas està habilitat.
- [Cobertura inicial de 142 UC històriques + UC-130](00-estandard-sif/matriu-uc-cobertura-evidencies.csv) — mapatge **provisional per paquets**, no proves completes de les pantalles.
- [Noms concrets E/T/F de compra PACK UC-015](00-estandard-sif/UC015-noms-evidencies.csv) — conserva E01–E14/T01–T11/F01–F14 de la [PR #1571](https://github.com/orgmeriemprismacat-del/verifactu/pull/1571).
- [Manifest d'execució](00-estandard-sif/plantilla-manifest-execucio.csv) i [acta](00-estandard-sif/plantilla-acta-execucio.md).

## Regla documental bàsica
El registre a GitHub pot contenir **còpies anonimitzades** de captures i informes i el manifest amb hashes; els **originals fiscals/PII, bancaris i XML AEAT** s'han de custodiar fora de Git amb accés restringit i una referència opaca. El nom de cada fitxer incorpora ID_PROVA i codi de control. No penjar carpetes buides ni resultats simulats.

## On encaixa cada tipus de prova
| Capa | Què es valida | Límit |
|---|---|---|
| Operativa/funcional | Navegador, matrícula, formulari, pagament i consulta d'estat | No acredita CHARGE ni factura només amb URLOK |
| Integració SIF | CHARGE, assignacions, factura, hash/encadenament, projecció, idempotència | Requereix registres i proves reals, no només captures |
| Compliment normatiu | Modalitat SIF, AEAT, custòdia, PDF/QR i declaració responsable per versió | Una prova d'un cas no substitueix dossier global i declaració |

**Estat inicial de tots els catàlegs nous:** NO EXECUTAT. Cal omplir l'acta per prova després de verificació real.
