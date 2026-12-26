# DEC-SIF-CRON-PRE-PROD-TRANSITORI-2026-12-24-01

- **Data:** 2026-12-24.
- **Aprovació expressa de Meriem:** «revisa també la incidència 4 i deixa preparats els crons per a PRE i PROD en mode transitori. integra les correccions amb el main sense activar cap flag.»
- **Abast:** llançadors PAY privats Comvive, reports, manifest, plantilles OFF i documentació. Preparar i integrar codi, no autoritzar execucions, SMTP, canvis econòmics, AEAT, QR ni FTP.
- **Motiu:** bloqueig DEV en llançadors amb motors compatibles PRE/PROD i etiquetes DEV equivocades en informes.
- **Decisió:** Redsys PRE/PROD amb mode/enable propi i gate canònic PROD; PDF i CURS PROD amb gates propis, comprovació d'entorn/BD i fiscalitat desactivada; planner PRE amb gate nou, cutoff i gate enqueue antic. PDF transitori no renderitza snapshots QR històrics; bloqueig i revisió abans de reclamar. PRE existent no s'identifica com DEV. REGAL manté l'abast específic i els altres circuits amb barreres de productors o política continuen NO-GO fins a revisió UC.
- **Alternatives descartades:** eliminar totes les barreres DEV, simular DEV a PRE/PROD, usar un worker SMTP genèric, alterar snapshots QR o activar flags per validar. Risc de creuar BDs/destinataris o duplicar efectes.
- **Traçabilitat:** [catàleg i matriu](../../sif/scripts/cron/README.md); DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01, DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01, DEC-SIF-CRON-MANUAL-2026-12-24-01, DEC-SIF-CRON-AEAT-RUTES-2026-12-24-01. No substitueix els gates d'origen ni el NO-GO del backlog #2119.
- **Estat:** codi candidat a main, proves offline preparades; PHP, E2E i hosting no acreditats. No desplegat ni autoritzat per execució real.
