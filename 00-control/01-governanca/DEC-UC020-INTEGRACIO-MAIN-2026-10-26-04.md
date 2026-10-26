# UC020/020a–d · Integració de la consolidació a main

**ID:** DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04. **Data:** 26/10/2026 (Europe/Madrid).
**Estat:** ACORDADA per instrucció explícita posterior de la responsable (26/10/2026): «revisa si es pot integrar la pr amb el main i si es pot  integra-la».

## Regla i motiu

Revisar la compatibilitat i integrar la PR #1317 a main si les comprovacions ho permeten. Aquesta instrucció autoritza l’execució del merge de la candidata revisada, amb SHA de capçalera esperat i sense bypass de proteccions.

**SUPERAT PER aquesta confirmació explícita** l’estat anterior PENDENT DE CONFIRMACIÓ i el bloqueig de l’auto-review basat en la primera pregunta ambigua. La prohibició inicial de merge queda superada exclusivament per #1317. Continuen les restriccions de DDL, flags/grants operatius, FTP, purga real i desplegament. Les PR d’origen no es fusionen en bloc.

**Antecedent conservat:** la primera pregunta «podem integra la branca en el main doncs?» no va ser considerada una autorització inequívoca per l’auto-review. Aquell intent fou rebutjat i no es va fer cap merge ni bypass. La responsable ara ordena expressament revisar i integrar si és possible; no se li torna a demanar la mateixa confirmació.

**Alternatives descartades:** integrar sense revisar el main actual; fusionar amb un SHA de capçalera diferent del revisat; presentar Actions o proves d’entorn com a superades sense execució. No s’autogenera cap review aprovada.

## Abast i traça

UC-020, UC-020a, UC-020b, UC-020c i UC-020d; correccions UC116 estrictament necessàries. Es manté la decisió -03 de validació sense reacceptació, IDPAG canònic i retenció als tres mesos amb final de mes. Cap nova regla funcional/fiscal o mapa de permisos.

Candidat inicial `2ea7c95bbe0a51aee86636b8688a24b8193c01ca`, codi provat `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`. Main entrant `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`, reconciliat en la branca abans de la fusió. Preservar UC013, UC074 i l’auditoria UC086: validació de les dues factures del traspàs i després mutex/fence documental; cap eliminació de l’auditoria nova. També UC107/UC130 i promocions ACUM0/1.

[Dossier 65 amb implementació i evidències natives anteriors](../../documentacio/04-casos-us/UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md). La revalidació prèvia al merge i els blobs combinats consten al [dossier 66](../../documentacio/04-casos-us/UC-020b/66-integracio-main-autoritzada-2026-10-26.md).

## Estats independents

DOCUMENTAT i IMPLEMENTAT: sí, a la candidata. Les proves finals i la fusió es registren amb els seus SHA/resultats reals. VERIFICACIÓ D’ENTORN i DESPLEGAMENT: pendents. GitHub Actions no acredita PASS; no s’executen MySQL/DDL, SMTP, banc o AEAT reals per aquesta integració. #1304 continua oberta per validacions/dades, no per manca del provider o del lliurament.

**Revisió posterior a la confirmació:** PR oberta, no draft, mergeable, sense reviews ni fils oberts; main continua `46da43261…`. Els 187 blobs PHP són idèntics als provats a `e4bc667a6…`, els hashes d’evidència coincideixen i les 1156 dependències SIF són presents. L’execució i el SHA final es comproven a GitHub després de l’operació; aquest document no afirma un merge abans que es confirmi. Validació d’entorn i desplegament continuen pendents.
