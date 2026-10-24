# UC-047 · Projecció versionada i recuperació SIF→WEB — promoció selectiva 24/10/2026

Font: PR #946 HEAD ad1cd95e12013554069e59195584e9f6846e1314, contra main 9fffff78eb5ac462557b343a208855941889f67f. Els 37 fitxers de serveis nous, clients, SQL de migració *només versionada* i tests s'han compost amb els Git blob SHA exactes de la PR. Cap font preexistent és modificada.

Integra al repositori: `LegacySummaryProjectionJournal`, `LegacySummaryRevisionRepository`, `VersionedLegacySummaryRepository`, `LegacySyncPostCommitVerifier`, `LegacySummaryRecoveryService`, el writer WEB separat `Uc047LegacyWebWriterConnection`, diagnòstic/recuperació CLI privada i lector WEB; la CLI només accepta `--apply` sota condicions explícites d'entorn DEV/TEST/PRE i no s'ha executat.

**NO CONFONDRE amb implementació global completa:** encara cal adaptar els scripts/serveis actuals de sincronització i el worker Redsys; el sisè `summaryWriterDb` i el manifest que pertanyen a #976 es mantenen pendents, sense una segona implementació rival. Les tres migracions només estan versionades, no aplicades. No s'han executat suites PHP/MySQL8/HTTP/GET_LOCK, cron, DDL, FTP, Redsys ni cap cobrament real. Les barreres UC002 503/410 i flags OFF romanen.

Decisió conjunta: `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`; acceptació ajornada #1239. Aquest lot no es marca com a productor de projeccions en producció fins a integrar el consumidor real i validar-lo.
