# Contrast amb la governança canònica — 18/12/2026

Contrast parcial del snapshot #2199 amb AGENTS.md i les primeres 45 línies del registre i protocol a main. No és una auditoria exhaustiva.

| Tema | Font canònica / acció |
|---|---|
| Decisions aprovades | [Registre](../01-governanca/registre-decisions.md) i [protocol](../01-governanca/PROTOCOL-DECISIONS-2026-10-11.md). El snapshot no aprova decisions. |
| Validació | DEC-QUALITAT-VALIDACIO-LOCAL-SENSE-ACTIONS-2026-12-11-01: no consultar Actions ni usar resultats com a bloqueig; proves locals i revisió, QA separat. |
| Intranet | DEC-INTRANET-CODI-COMPLET-2026-10-14-01 ratificada 07/12: codi complet revisat, no només pegats. Inventari viu obligatori. |
| PRE | DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01: PRE amb destinataris originals, DEV amb QA, Redsys/AEAT PRE de proves. |
| Regal | DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02: endpoint WEB autenticat HMAC, SHA-256, PDF privat després d'autorització SIF; substitueix compartició física. No interpretar la pausa històrica com a estat actual. |
| Domicili WEB | DEC-WEB-DOMICILI-POSTAL-2026-11-28-01: CP textual 50, població Unicode 150, país domicili separat; DDL manual i QA separat. |
| Recuperació pagaments | DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01: panell privat, acció segura per ordre, sense SQL destructiu; activació separada. |
| Consentiment canvi de curs | Decisió expressa recent recollida al snapshot; verificar ID canònic i PR consumidores abans de modificar codi. No crear un ID duplicat. |

## Manteniment

- Quan hi hagi discrepància, preservar el snapshot històric i actualitzar la font canònica segons el protocol.
- Registrar aprovació, ID, alternatives, abast, proves i dependències; marcar SUPERADA PER quan correspongui.
- No usar PROJECT_STATUS.md com a estat viu sense contrastar PR i evidències.
- Abans de cada traspàs, indicar branca, SHA, fitxers, proves executades, bloquejos i pròxima acció.
