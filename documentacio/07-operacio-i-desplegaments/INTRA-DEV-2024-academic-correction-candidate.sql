-- PROPOSTA #2024, NO EXECUTAR ni incloure al bootstrap automàtic.
-- WEB DEV, després de revisió de privacitat, retenció, backup i permisos.
-- L'històric pot contenir dades personals; accés restringit a operadors autoritzats.
-- Sense FK a la taula MyISAM legacy, ni pretensió de transacció cross-engine.
CREATE TABLE intra_academic_correction_audit (
    operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    enrollment_id INT NOT NULL,
    actor VARCHAR(191) NOT NULL,
    old_reason TEXT NULL,
    new_reason TEXT NOT NULL,
    expected_state CHAR(1) NOT NULL,
    expected_date DATETIME NOT NULL,
    expected_who TEXT NULL,
    outcome ENUM('PENDING','APPLIED','CONFLICT') NOT NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    resolved_at DATETIME(6) NULL,
    PRIMARY KEY (operation_id),
    KEY pending_enrollment (enrollment_id, outcome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
