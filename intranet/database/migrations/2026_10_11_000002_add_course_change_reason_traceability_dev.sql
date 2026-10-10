-- PrisMa INTRANET DEV · evolució ADDITIVA de motiu_canvi.
-- No és un bootstrap, no executa DROP/UPDATE/DELETE/INSERT.
-- NOMÉS quan intra_dev ja existeix i el preflight ha acreditat que la
-- taula motiu_canvi té les columnes legacy i CAP dels camps nous.
-- No aplicar aquest SQL al greenfield nou (ja conté aquests camps).
-- No aplicar si la BD és parcial, els índexs ja existeixen o hi ha dubtes.
USE `intra_dev`;

-- Referències administratives. SIF és propietari del motiu/estat fiscal;
-- no creem FK a SIF ni a gestio.inscripcions (pot ser un altre servidor).
-- La clau única NULLABLE admet l'històric sense UUID i evita més d'un
-- registre administratiu per UUID_EVENT nou (reintents idempotents).
-- Les marques horàries antigues són desconegudes: no inventem timestamps.
ALTER TABLE `motiu_canvi`
  ADD COLUMN `SIF_UUID_EVENT` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  ADD COLUMN `ID_INSC_DESTI` int DEFAULT NULL,
  ADD COLUMN `ACTOR_ID` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `CORRELATION_ID` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `REASON_CODE` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `OCCURRED_AT` datetime(6) DEFAULT NULL,
  ADD UNIQUE KEY `uq_motiu_canvi_sif_event` (`SIF_UUID_EVENT`),
  ADD KEY `idx_motiu_canvi_insc_occurred` (`ID_INSC`,`OCCURRED_AT`);

-- El camp antic ANTIBUG és INT, no una data: NO usar com timestamp.
-- TYPE_CANVI/TYPE_CANVI2 són codis sense catàleg formal; preservar sense
-- crear ENUM/CHECK ni inventar equivalències.
-- El writer aplicatiu encara és pendent i no queda activat per aquest DDL.
