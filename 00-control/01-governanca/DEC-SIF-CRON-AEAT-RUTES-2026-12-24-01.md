# DEC-SIF-CRON-AEAT-RUTES-2026-12-24-01 — Reconciliació de la reorganització AEAT

**ACORDADA expressament per Meriem el 24/12/2026:** «revisa també la reorganització dels crons AEAT, corregeix les rutes i dependències pendents i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag».

El trasllat preexistent dels tres àlies a scripts/cron/aeat deixava la delegació relativa a un nivell incorrecte, el manifest amb els paths plans i els informes sense el nom llegible. Es corregeixen els tres àlies per delegar a scripts/; el manifest i el catàleg operatiu reflecteixen exclusivament els paths canònics actuals. CronLogFileNamer accepta només aquests tres noms exactes dins del subdirectori aeat, sense ampliar a paths arbitraris ni symlinks. Es conserva el fallback per als llançadors originals i compatibilitat de nomenclatura amb els àlies plans ja desplegats. Sempre editar la mateixa tasca pausada; no programar duplicats ni copiar motors.

Es mantenen DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01, DEC-AEAT-LOT20-2026-11-17-01, DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01 i DEC-SIF-CRON-MANUAL-2026-12-24-01. Cap canvi de gates/flags/motors, ni connexions, enviaments, SMTP, migracions, dades, cues o hashes. #2119 continua bloquejant la reactivació fiscal; no implica decisió sobre backlog ni nova autorització PROD. Alternatives descartades: duplicar wrappers, restablir l'estructura plana o relaxar els guards. No hi ha impacte funcional INTRANET.

Traçabilitat: tres àlies cron/aeat, CronLogFileNamer, manifest PAY, catàleg i runbooks; contractes de manifest/àlies/reports i comprovació offline de rutes. Implementació i merge de codi autoritzats; no desplegament ni activació. Proves natives i hosting requereixen evidència independent.
