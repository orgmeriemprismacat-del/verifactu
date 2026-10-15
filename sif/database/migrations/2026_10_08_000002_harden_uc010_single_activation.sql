-- UC-010 · Unicitat física de l'activació per versió.
-- El contracte d'estats només permet DRAFT -> ACTIVE -> SUPERSEDED.
-- Una mateixa UUID_VERSION no es pot activar dues vegades, ni tan sols amb SQL directe.

ALTER TABLE sif_version_activation
    ADD UNIQUE KEY uq_sif_version_activation_once (UUID_VERSION);
