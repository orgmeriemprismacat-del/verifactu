# DEC-SIF-COMPAT-FACTURES-RETIRADA-2027-01-02-01

**ACORDADA expressament per Meriem, 02/01/2027:** «ignora els canvis que has proposat, treu-los del github». Retirar la implementació de [#3177](https://github.com/orgmeriemprismacat-del/verifactu/pull/3177) per complexitat innecessària de la infraestructura addicional durant el mode transitori. **SUPERADA** la decisió de la proposta DEC-SIF-COMPAT-FACTURES-TRANSITORI-2027-01-02-01, conservada a l'històric Git i al PR.

- Restaurar exactament el codi, migracions, documentació operativa i inventari previs a #3177. No implantar una alternativa de sincronització en aquest encàrrec.
- Preservar el cobrament, el circuit de facturació i els crons que ja existien. No reescriure l'històric Git ni revertir altres PR.
- Cap connexió a BD real, dades, flags, cron o FTP modificat. La recuperació de factures ja emeses queda ajornada; el diagnòstic de correu és independent.
- Evidència: arbre anterior a #3177, commit `a9f8ccfcb004ec9aa7a476643431463119883fa4`; revert sobre `787552bcebafc1525a710fed38612221439c6cf0`, amb únicament aquesta decisió i el registre com a documentació nova. Estat de hosting/QA física no verificat.
