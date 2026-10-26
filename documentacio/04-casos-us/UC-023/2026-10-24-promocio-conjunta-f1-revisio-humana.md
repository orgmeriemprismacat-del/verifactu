# UC-023 — Integració del codi de primera F1 i revisió humana (24/10/2026)

**Font exacta**: PR #1235 (UC-023, primera F1 manual+CHARGE) i PR apilada #1238 (revisió humana i formulari); cada fitxer promocionat reutilitza el SHA de blob GitHub de la seva font, amb les versions de #1238 quan aquest front n'ha modificat un servei. **Base**: main b20cac07418960fa8632cecb020739ff8432e916. No es reescriu cap fitxer ja existent a main, especialment PaymentRepository, allotjaments PAY, workers Redsys ni endpoints de cobrament actius.

**Contingut incorporat**: 64 fitxers nous de serveis SIF, ingestió d'evidència externa autenticada, primera F1 atòmica, revisió humana de bancs i formulari/adapter staged, migracions només versionades i proves unitàries/no-DB. L'endpoint nou human-bank-review manté 503 incondicional; la resta de serveis necessiten opt-in explícit. No hi ha cap DDL executat, flag activat, SMTP, FTP, cobrament ni emissió real.

**No és una integració funcional completa**: resten la reconciliació de les modificacions de fitxers compartits de #1235, les connexions del formulari a la pantalla real, la consulta de receptor fiscal autoritatiu, les migracions i l'adaptació conjunta UC-002/UC-047/UC-058. No fusionar en bloc les PR antigues: els seus blobs modificats tenen baselines anteriors. Les proves PHP/Node/MySQL8/HTTP i de concurrència estan ajornades segons #1239 i no s'han acreditat per aquesta promoció.

**Decisió**: DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01. La completitud d'implementació del paquet de quatre UC continua pendent de les connexions esmentades, amb 503/410 i flags OFF conservats.
