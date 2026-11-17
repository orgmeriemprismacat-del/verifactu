# DEC-INTRA-DESCOMPTES-BOTO-OBTENIR-RESULTATS-2026-11-17-01 — Trasllat també del botó «Obtenir enllaç de pagament»

**Data:** 17/11/2026 (Europe/Madrid). **Estat:** ACORDADA expressament per la responsable («PERO EL BOTO OBTENIR TB HAURIA DE BAIXAR»), aclariment posterior a la PR #1902.

## Abast i regla

**SUPERA PARCIALMENT** `DEC-INTRA-DESCOMPTES-FEEDBACK-ENLLAC-2026-11-17-01` només en la frase «El botó “Obtenir enllaç de pagament” roman a la fila». El botó també ha d'anar al bloc **«Resultats i incidències»**, sota la taula i dins l'entrada de **cada inscripció**, al costat del vincle «Obrir enllaç de pagament» que apareix després de demanar-lo. A la columna «Aplicar i enviar» només queda `ENVIA/APLICAT` (i cap botó de pagament visible). Les presentacions original i alternativa comparteixen la mateixa implementació.

Quan la validació encara no està resolta, el botó «Obtenir enllaç de pagament» es manté ocult. Quan la validació s'ha confirmat, el botó s'activa al resultat encara que el vincle encara no s'hagi obtingut; el bloc no es pot ocultar mentre hi hagi aquesta acció visible. En demanar un nou vincle es retira l'`href` anterior. Es conserven la comprovació de permisos, la resposta positiva del backend, el filtratge d'origen HTTPS PAY-DEV, l'absència de cobrament automàtic i les garanties idempotents del procés de validació.

## Alternatives descartades i límits

No duplicar el botó a la fila i als resultats. No generar l'enllaç en aplicar la validació automàticament ni modificar els workers, els correus, la BD, els imports o el SIF. No convertir el resum d'avisos en un visor de l'estat SMTP.

**Traçabilitat:** `intranet/public/js/validar-descomptes-taules.js`, `intranet/public/css/validar-descomptes-taules.css`; proves DOM de les dues vistes, documents, recuperació i taules. **IMPLEMENTAT a `main` mitjançant la PR #1903 (squash `fe5331ae24667f7a32abe729ff9b82d8784aa7cf`); sintaxi JavaScript i invariants estàtics comprovats. Suites DOM amb jsdom no executades; verificació HTTP/FTP i desplegament pendents.**
