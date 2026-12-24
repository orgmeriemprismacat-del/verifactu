# DEC-SIF-CRON-MANUAL-2026-12-24-01 — Supervisió i bootstrap de proves de factura manual

**ACORDADA expressament per Meriem el 24/12/2026:** «doncs corregeix les incidencies 1 i 2 i integra les correccions amb el main. mantingues el mode transitori i no activis cap flag».

Motiu: els tres reports manuals no estaven al catàleg del supervisor i la QA pura comprovava SIF_ENV abans de carregar el runtime privat. El main vigent ha reubicat les proves sota scripts/cron/proves, sense adaptar arrel, enumeració de fitxers ni noms d'informe.

Abast: completar DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01 amb els tres reports manuals; només el correu recurrent s'ha de declarar esperat si està programat. QA pura i preflight segueixen sent puntuals i exclusius DEV; conservar el nom de report per l'àlies manual exacte i el fallback històric; ajustar l'arrel i manifest a les rutes manuals actuals. No introduir cap transport ni connexió a BD a QA pura. Es descarten forçar SIF_ENV=development, usar l'entorn web com a prerequisite, duplicar crons, o monitoritzar automàticament tasques no programades.

Límits: preservar mode transitori (DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01), gates, flags, dades, cues, enviaments, custòdia, secrets, entorns i permisos. No es resol ni activa el backlog AEAT (#2119); els crons AEAT i les autoritzacions PROD no es modifiquen. No hi ha canvi funcional d'INTRANET.

Traçabilitat: scripts/cron/proves/factures-manuals-{qa-pura,preflight}.php, CronWorkerAlertMonitor, CronLogFileNamer, manifest PAY, README de crons; proves offline cron-worker-alert-monitor-no-db.php, run-cron-alias-report-names-no-db.php i run-manual-pure-qa-bootstrap-no-db.php. DOCUMENTAT i implementació candidata per a merge autoritzat; PHP natiu i hosting pendents si no hi ha evidència d'execució. No acredita GO operatiu ni desplegament.
