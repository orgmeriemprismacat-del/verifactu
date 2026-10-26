# UC020/020a–d · Integració de la consolidació a main

**ID:** DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04. **Data:** 26/10/2026 (Europe/Madrid).
**Estat:** PENDENT DE CONFIRMACIÓ EXPLÍCITA D’EXECUCIÓ. Consulta de la responsable en aquesta conversa: «podem integra la branca en el main doncs?» després de confirmar la implementació de les cinc UC i els pendents d’entorn.

## Regla i motiu

Integrar la consolidació de la PR #1317 a main després de reconciliar el main actual, verificar el resultat combinat i comprovar l’estat de la PR. La proposta preparada és integrar el codi un cop confirmada l’autorització; no un desplegament ni validacions d’entorn fictícies.

**La prohibició inicial de merge continua vigent fins a confirmació explícita.** La consulta s’havia interpretat com una petició d’execució; la revisió automàtica d’aprovació ha rebutjat l’operació perquè no considera inequívocament anul·lada aquella prohibició. **RECTIFICADA PER aquesta anotació** la qualificació anterior ACORDADA d’aquest document. La fusió no s’ha executat. Es mantenen les prohibicions de DDL, flags/grants operatius, FTP, purga real i desplegament. Les PR d’origen no es fusionen en bloc.

**Alternatives descartades:** fusionar el candidat antic sense reconciliar les noves incorporacions a main; condicionar la integració de codi a proves d’entorn que tenen un estat independent. No s’eludeixen proteccions de GitHub ni s’autogenera una revisió aprovada.

## Abast i traça

UC-020, UC-020a, UC-020b, UC-020c i UC-020d; correccions UC116 estrictament necessàries. Es manté la decisió -03 de validació sense reacceptació, IDPAG canònic i retenció als tres mesos amb final de mes. Cap nova regla funcional/fiscal o mapa de permisos.

Candidat inicial `2ea7c95bbe0a51aee86636b8688a24b8193c01ca`, codi provat `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`. Main entrant `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`, reconciliat en la branca abans de la fusió. Preservar UC013, UC074 i l’auditoria UC086: validació de les dues factures del traspàs i després mutex/fence documental; cap eliminació de l’auditoria nova. També UC107/UC130 i promocions ACUM0/1.

[Dossier 65 amb implementació i evidències natives anteriors](../../documentacio/04-casos-us/UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md). La revalidació prèvia al merge i els blobs combinats consten al [dossier 66](../../documentacio/04-casos-us/UC-020b/66-integracio-main-autoritzada-2026-10-26.md).

## Estats independents

DOCUMENTAT i IMPLEMENTAT: sí, a la candidata. Les proves finals i la fusió es registren amb els seus SHA/resultats reals. VERIFICACIÓ D’ENTORN i DESPLEGAMENT: pendents. GitHub Actions no acredita PASS; no s’executen MySQL/DDL, SMTP, banc o AEAT reals per aquesta integració. #1304 continua oberta per validacions/dades, no per manca del provider o del lliurament.

**Bloqueig real d’execució:** l’auto-review de l’eina de merge rebutja la mutació de la branca per defecte com d’impacte alt davant la prohibició inicial i una pregunta posterior no inequívoca. Cal confirmació explícita de fusionar #1317 a main. No s’intenta cap bypass ni via alternativa de merge. Els canvis previs només preparen la candidata i documenten proves.
