# Evidències versionades

Aquesta carpeta conserva evidències que té sentit versionar perquè documenten un **tancament o verificació concreta** vinculada a un UC, commit, CI o entorn.

## Què és una evidència útil

Ha d'indicar, sempre que sigui possible:

- UC o component;
- commit/PR o versió;
- data i entorn;
- què es va executar;
- resultat;
- limitacions;
- fitxers/logs o referències relacionades.

Una evidència antiga no valida canvis posteriors. No s'hi han de guardar secrets, credencials ni dades personals reals.

Per logs locals o artefactes efímers, seguir el criteri de `sif/var/evidence/` quan no s'hagin de versionar.


## Evidències de cobertura fiscal

- [AEAT-F3](AEAT-F3/README.md): decisió d'exclusió funcional F3, prova de frontera, auditor read-only de `TIPUS_FACTURA` i criteri per convertir la declaració interna en evidència de dades.
