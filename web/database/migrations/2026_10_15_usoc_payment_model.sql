-- WEB · Classificació explícita dels dos circuits USOC
-- 2026-10-15 · aplicar abans de desplegar els writers que omplen aquest camp.
-- No deriva la classificació de TIPUS_DESC=4: aquest valor és compartit pels dos circuits.

ALTER TABLE inscripcions
    ADD COLUMN USOC_PAYMENT_MODEL VARCHAR(32) NULL AFTER ENTITAT;

-- Valors admesos pel contracte d'aplicació:
--   AFFILIATE_DISCOUNT : alta ordinària amb descompte d'afiliació; paga l'alumne.
--   ENTITY_FINANCING   : curs personalitzat; alumne paga la seva part i USOC la resta.
--
-- Les files històriques queden NULL deliberadament: s'han de classificar amb evidència
-- del canal/conveni, no inferint automàticament el model a partir de TIPUS_DESC.
