-- FAC044 · expedients ficticis SQL. Exclusivament intra_dev (NO sif_dev, NO factures).
-- No escriptures fiscals, Redsys, WEB, notificacions ni flags. Les taules són independents.
-- Selecciona la BD intra_dev a phpMyAdmin. Si no existeix, atura't. No canviïs el nom de BD.
USE `intra_dev`;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_case` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  batch_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  payload JSON NOT NULL,
  KEY by_batch (batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_lot` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_lot_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_event` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_event_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_invoice` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_invoice_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_charge` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_charge_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_settlement` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_settlement_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `intra_dev`.`fac044_qa_transfer` (
  case_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ordinal SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  PRIMARY KEY (case_id, ordinal),
  CONSTRAINT fk_fac044_qa_transfer_case FOREIGN KEY (case_id) REFERENCES `intra_dev`.`fac044_qa_case` (case_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reexecució idempotent del mateix lot; no es toca cap altra dada.
START TRANSACTION;
DELETE FROM `intra_dev`.`fac044_qa_case` WHERE batch_id = 'FAC044-20261225' AND case_id LIKE 'DEV-TEST-FAC044-20261225-%';

INSERT INTO `intra_dev`.`fac044_qa_case` (case_id, batch_id, payload) VALUES
('DEV-TEST-FAC044-20261225-001', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-001","student":"Alumne de prova 001","dni":"DNI-FICTICI-001","course":"Educació emocional (prova)","course_code":"2026DEV-QA00112","origin":"Anul·lació de curs","state":"AUTHORIZED","age_days":12,"version":4,"reason":"Retorn total autoritzat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":6000,"authorized_cents":6000,"reserved_cents":6000,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":3000,"payer":"Titular de prova 001","beneficiary":"Beneficiari de prova 001","requester":"Secretaria de prova","cancelled_edition":"2026:12:DEV-QA001"}'),
('DEV-TEST-FAC044-20261225-002', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-002","student":"Alumne de prova 002","dni":"DNI-FICTICI-002","course":"Atenció a la diversitat (prova)","course_code":"2026DEV-QA00212","origin":"Baixa","state":"IN_PROGRESS","age_days":8,"version":4,"reason":"Retorn per transferència en tramitació","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":8500,"authorized_cents":8500,"reserved_cents":8500,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":0,"payer":"Titular de prova 002","beneficiary":"Beneficiari de prova 002","requester":"Secretaria de prova","cancellation_date":"2026-12-17"}'),
('DEV-TEST-FAC044-20261225-003', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-003","student":"Alumne de prova 003","dni":"DNI-FICTICI-003","course":"Recursos d’aula (prova)","course_code":"2026DEV-QA00312","origin":"Pagament duplicat","state":"PARTIAL","age_days":5,"version":4,"reason":"Primer retorn parcial acreditat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":12000,"authorized_cents":12000,"reserved_cents":8000,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":0,"payer":"Titular de prova 003","beneficiary":"Beneficiari de prova 003","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-004', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-004","student":"Alumne de prova 004","dni":"DNI-FICTICI-004","course":"Convivència a l’aula (prova)","course_code":"2026DEV-QA00412","origin":"Anul·lació de curs","state":"DECISION_REQUIRED","age_days":16,"version":4,"reason":"Reserva íntegra pendent de decidir","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":9500,"authorized_cents":0,"reserved_cents":9500,"resolution":"","fiscal_status":"NOT_REQUIRED","net_coverage_cents":9500,"payer":"Titular de prova 004","beneficiary":"Beneficiari de prova 004","requester":"Secretaria de prova","cancelled_edition":"2026:12:DEV-QA004"}'),
('DEV-TEST-FAC044-20261225-005', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-005","student":"Alumne de prova 005","dni":"DNI-FICTICI-005","course":"Educació emocional (prova)","course_code":"2026DEV-QA00512","origin":"Excés","state":"REVIEW","age_days":23,"version":4,"reason":"Incidència de titularitat del beneficiari","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":3500,"authorized_cents":3500,"reserved_cents":3500,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":6500,"payer":"Titular de prova 005","beneficiary":"Beneficiari de prova 005","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-006', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-006","student":"Alumne de prova 006","dni":"DNI-FICTICI-006","course":"Atenció a la diversitat (prova)","course_code":"2026DEV-QA00612","origin":"Baixa","state":"COMPLETED","age_days":4,"version":4,"reason":"Retorn total completat i conciliat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":7500,"authorized_cents":7500,"reserved_cents":0,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":0,"payer":"Titular de prova 006","beneficiary":"Beneficiari de prova 006","requester":"Secretaria de prova","cancellation_date":"2026-12-21"}'),
('DEV-TEST-FAC044-20261225-007', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-007","student":"Alumne de prova 007","dni":"DNI-FICTICI-007","course":"Recursos d’aula (prova)","course_code":"2026DEV-QA00712","origin":"Anul·lació de curs","state":"CANCELLED","age_days":31,"version":4,"reason":"Conservació dels diners acordada","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":6500,"authorized_cents":0,"reserved_cents":0,"resolution":"RETAINED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":6500,"payer":"Titular de prova 007","beneficiary":"Beneficiari de prova 007","requester":"Secretaria de prova","cancelled_edition":"2026:12:DEV-QA007","kept_at_origin_cents":6500}'),
('DEV-TEST-FAC044-20261225-008', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-008","student":"Alumne de prova 008","dni":"DNI-FICTICI-008","course":"Convivència a l’aula (prova)","course_code":"2026DEV-QA00812","origin":"Reducció de preu","state":"REQUESTED","age_days":2,"version":4,"reason":"Petició pendent d’autorització","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":2500,"authorized_cents":0,"reserved_cents":0,"resolution":"","fiscal_status":"NOT_REQUIRED","net_coverage_cents":10000,"payer":"Titular de prova 008","beneficiary":"Beneficiari de prova 008","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-009', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-009","student":"Alumne de prova 009","dni":"DNI-FICTICI-009","course":"Educació emocional (prova)","course_code":"2026DEV-QA00912","origin":"Consulta alumne","state":"FISCAL_REVIEW","age_days":19,"version":4,"reason":"Revisió fiscal sense retorn autoritzat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":0,"authorized_cents":0,"reserved_cents":0,"resolution":"","fiscal_status":"PENDING_REVIEW","net_coverage_cents":8000,"payer":"Titular de prova 009","beneficiary":"Beneficiari de prova 009","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-010', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-010","student":"Alumne de prova 010","dni":"DNI-FICTICI-010","course":"Atenció a la diversitat (prova)","course_code":"2026DEV-QA01012","origin":"Anul·lació de curs","state":"ENTITLEMENT_REVIEW","age_days":11,"version":4,"reason":"Dret REGAL consumit pendent de decisió","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":0,"authorized_cents":0,"reserved_cents":0,"resolution":"","fiscal_status":"ENTITLEMENT_PENDING","net_coverage_cents":9000,"payer":"Titular de prova 010","beneficiary":"Beneficiari de prova 010","requester":"Secretaria de prova","cancelled_edition":"2026:12:DEV-QA010","specialist_role":"REGAL · titularitat fictícia"}'),
('DEV-TEST-FAC044-20261225-011', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-011","student":"Alumne de prova 011","dni":"DNI-FICTICI-011","course":"Recursos d’aula (prova)","course_code":"2026DEV-QA01112","origin":"Anul·lació de curs","state":"DECISION_REQUIRED","age_days":7,"version":4,"reason":"Canvi de curs amb oferta exclusiva pendent","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":11000,"authorized_cents":0,"reserved_cents":11000,"resolution":"CHANGE_PENDING","fiscal_status":"NOT_REQUIRED","net_coverage_cents":11000,"payer":"Titular de prova 011","beneficiary":"Beneficiari de prova 011","requester":"Secretaria de prova","cancelled_edition":"2026:12:DEV-QA011","change_discount_percent":25}'),
('DEV-TEST-FAC044-20261225-012', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-012","student":"Alumne de prova 012","dni":"DNI-FICTICI-012","course":"Convivència a l’aula (prova)","course_code":"2026DEV-QA01212","origin":"Baixa","state":"DECISION_REQUIRED","age_days":13,"version":4,"reason":"Primer tram retornat i romanent reservat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":14000,"authorized_cents":5000,"reserved_cents":9000,"resolution":"PARTIAL_REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":9000,"payer":"Titular de prova 012","beneficiary":"Beneficiari de prova 012","requester":"Secretaria de prova","cancellation_date":"2026-12-12"}'),
('DEV-TEST-FAC044-20261225-013', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-013","student":"Alumne de prova 013","dni":"DNI-FICTICI-013","course":"Educació emocional (prova)","course_code":"2026DEV-QA01312","origin":"Pagament duplicat","state":"COMPLETED","age_days":1,"version":4,"reason":"Retorn acreditat; projecció WEB pendent","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":4500,"authorized_cents":4500,"reserved_cents":0,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":0,"payer":"Titular de prova 013","beneficiary":"Beneficiari de prova 013","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-014', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-014","student":"Alumne de prova 014","dni":"DNI-FICTICI-014","course":"Atenció a la diversitat (prova)","course_code":"2026DEV-QA01412","origin":"Excés","state":"AUTHORIZED","age_days":6,"version":4,"reason":"Retorn parcial autoritzat i resta per decidir","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":10000,"authorized_cents":3000,"reserved_cents":10000,"resolution":"PARTIAL_REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":9000,"payer":"Titular de prova 014","beneficiary":"Beneficiari de prova 014","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-015', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-015","student":"Alumne de prova 015","dni":"DNI-FICTICI-015","course":"Recursos d’aula (prova)","course_code":"2026DEV-QA01512","origin":"Canvi de curs","state":"REVIEW","age_days":3,"version":4,"reason":"Traspàs acreditat pendent de tancar; conserva romanent","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":12000,"authorized_cents":0,"reserved_cents":2000,"resolution":"TRANSFER_PROJECTION_PENDING","fiscal_status":"NOT_REQUIRED","net_coverage_cents":12000,"payer":"Titular de prova 015","beneficiary":"Beneficiari de prova 015","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-016', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-016","student":"Alumne de prova 016","dni":"DNI-FICTICI-016","course":"Convivència a l’aula (prova)","course_code":"2026DEV-QA01612","origin":"Canvi de curs","state":"CANCELLED","age_days":20,"version":4,"reason":"Traspàs complet conciliat","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":10000,"authorized_cents":0,"reserved_cents":0,"resolution":"TRANSFERRED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":10000,"payer":"Titular de prova 016","beneficiary":"Beneficiari de prova 016","requester":"Secretaria de prova"}'),
('DEV-TEST-FAC044-20261225-017', 'FAC044-20261225', '{"reference":"DEV-TEST-FAC044-20261225-017","student":"Alumne de prova 017","dni":"DNI-FICTICI-017","course":"Educació emocional (prova)","course_code":"2026DEV-QA01712","origin":"Baixa","state":"PARTIAL","age_days":9,"version":4,"reason":"Retorn parcial amb projecció WEB pendent de revisió","notes":"Dades sintètiques de DEV, sense efectes econòmics.","requested_cents":9000,"authorized_cents":9000,"reserved_cents":6500,"resolution":"REFUND_AUTHORIZED","fiscal_status":"NOT_REQUIRED","net_coverage_cents":0,"payer":"Titular de prova 017","beneficiary":"Beneficiari de prova 017","requester":"Secretaria de prova","cancellation_date":"2026-12-16"}');

INSERT INTO `intra_dev`.`fac044_qa_lot` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-001', 1, '{"enrollment":"FICTICI-001","short":"PROVA-001","cents":6000}'),
('DEV-TEST-FAC044-20261225-002', 1, '{"enrollment":"FICTICI-002","short":"PROVA-002","cents":8500}'),
('DEV-TEST-FAC044-20261225-003', 1, '{"enrollment":"FICTICI-003","short":"PROVA-003","cents":8000}'),
('DEV-TEST-FAC044-20261225-004', 1, '{"enrollment":"FICTICI-004","short":"PROVA-004","cents":9500}'),
('DEV-TEST-FAC044-20261225-005', 1, '{"enrollment":"FICTICI-005","short":"PROVA-005","cents":3500}'),
('DEV-TEST-FAC044-20261225-011', 1, '{"enrollment":"FICTICI-011","short":"PROVA-011","cents":11000}'),
('DEV-TEST-FAC044-20261225-012', 1, '{"enrollment":"FICTICI-012","short":"PROVA-012","cents":9000}'),
('DEV-TEST-FAC044-20261225-014', 1, '{"enrollment":"FICTICI-014","short":"PROVA-014","cents":10000}'),
('DEV-TEST-FAC044-20261225-015', 1, '{"enrollment":"FICTICI-015","short":"PROVA-015","cents":2000}'),
('DEV-TEST-FAC044-20261225-017', 1, '{"enrollment":"FICTICI-017","short":"PROVA-017","cents":6500}');

INSERT INTO `intra_dev`.`fac044_qa_event` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-001', 1, '{"date":"2026-12-13","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-001', 2, '{"date":"2026-12-14","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-001', 3, '{"date":"2026-12-16","actor":"Operador de prova","event":"Retorn total autoritzat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-002', 1, '{"date":"2026-12-17","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-002', 2, '{"date":"2026-12-18","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-002', 3, '{"date":"2026-12-20","actor":"Operador de prova","event":"Retorn per transferència en tramitació","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-003', 1, '{"date":"2026-12-20","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-003', 2, '{"date":"2026-12-21","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-003', 3, '{"date":"2026-12-22","actor":"Operador de prova","event":"Retorn fictici; cap moviment bancari","action":"PARTIAL","version":3,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-003', 4, '{"date":"2026-12-23","actor":"Operador de prova","event":"Primer retorn parcial acreditat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-004', 1, '{"date":"2026-12-09","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-004', 2, '{"date":"2026-12-12","actor":"Operador de prova","event":"Reserva íntegra pendent de decidir","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-005', 1, '{"date":"2026-12-02","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-005', 2, '{"date":"2026-12-03","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-005', 3, '{"date":"2026-12-05","actor":"Operador de prova","event":"Incidència de titularitat del beneficiari","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-006', 1, '{"date":"2026-12-21","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-006', 2, '{"date":"2026-12-22","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-006', 3, '{"date":"2026-12-23","actor":"Operador de prova","event":"Retorn fictici; cap moviment bancari","action":"COMPLETED","version":3,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-006', 4, '{"date":"2026-12-24","actor":"Operador de prova","event":"Retorn total completat i conciliat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-007', 1, '{"date":"2026-11-24","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-007', 2, '{"date":"2026-11-27","actor":"Operador de prova","event":"Conservació dels diners acordada","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-008', 1, '{"date":"2026-12-23","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-008', 2, '{"date":"2026-12-25","actor":"Operador de prova","event":"Petició pendent d’autorització","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-009', 1, '{"date":"2026-12-06","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-009', 2, '{"date":"2026-12-09","actor":"Operador de prova","event":"Revisió fiscal sense retorn autoritzat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-010', 1, '{"date":"2026-12-14","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-010', 2, '{"date":"2026-12-17","actor":"Operador de prova","event":"Dret REGAL consumit pendent de decisió","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-011', 1, '{"date":"2026-12-18","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-011', 2, '{"date":"2026-12-21","actor":"Operador de prova","event":"Canvi de curs amb oferta exclusiva pendent","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-012', 1, '{"date":"2026-12-12","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-012', 2, '{"date":"2026-12-13","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-012', 3, '{"date":"2026-12-14","actor":"Operador de prova","event":"Retorn fictici; cap moviment bancari","action":"PARTIAL","version":3,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-012', 4, '{"date":"2026-12-15","actor":"Operador de prova","event":"Primer tram retornat i romanent reservat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-013', 1, '{"date":"2026-12-24","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-013', 2, '{"date":"2026-12-25","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-013', 3, '{"date":"2026-12-25","actor":"Operador de prova","event":"Retorn fictici; cap moviment bancari","action":"COMPLETED","version":3,"projection_status":"PENDING"}'),
('DEV-TEST-FAC044-20261225-013', 4, '{"date":"2026-12-25","actor":"Operador de prova","event":"Retorn acreditat; projecció WEB pendent","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-014', 1, '{"date":"2026-12-19","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-014', 2, '{"date":"2026-12-20","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-014', 3, '{"date":"2026-12-22","actor":"Operador de prova","event":"Retorn parcial autoritzat i resta per decidir","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-015', 1, '{"date":"2026-12-22","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-015', 2, '{"date":"2026-12-25","actor":"Operador de prova","event":"Traspàs acreditat pendent de tancar; conserva romanent","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-016', 1, '{"date":"2026-12-05","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-016', 2, '{"date":"2026-12-08","actor":"Operador de prova","event":"Traspàs complet conciliat","action":"note","version":4}'),
('DEV-TEST-FAC044-20261225-017', 1, '{"date":"2026-12-16","actor":"Operador de prova","event":"Expedient fictici incorporat per a revisió visual","action":"decision","version":1}'),
('DEV-TEST-FAC044-20261225-017', 2, '{"date":"2026-12-17","actor":"Operador de prova","event":"Autorització fictícia del retorn","action":"authorize","version":2}'),
('DEV-TEST-FAC044-20261225-017', 3, '{"date":"2026-12-18","actor":"Operador de prova","event":"Retorn fictici; cap moviment bancari","action":"PARTIAL","version":3,"projection_status":"REVIEW"}'),
('DEV-TEST-FAC044-20261225-017', 4, '{"date":"2026-12-19","actor":"Operador de prova","event":"Retorn parcial amb projecció WEB pendent de revisió","action":"note","version":4}');

INSERT INTO `intra_dev`.`fac044_qa_invoice` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-001', 1, '{"number":"FICTICI-F-001","type":"F1 · Exemple","related":"","cents":9000}'),
('DEV-TEST-FAC044-20261225-001', 2, '{"number":"FICTICI-R-001","type":"Rectificativa · Exemple","related":"FICTICI-F-001","cents":-6000}'),
('DEV-TEST-FAC044-20261225-002', 1, '{"number":"FICTICI-F-002","type":"F1 · Exemple","related":"","cents":8500}'),
('DEV-TEST-FAC044-20261225-002', 2, '{"number":"FICTICI-R-002","type":"Rectificativa · Exemple","related":"FICTICI-F-002","cents":-8500}'),
('DEV-TEST-FAC044-20261225-003', 1, '{"number":"FICTICI-F-003","type":"F1 · Exemple","related":"","cents":12000}'),
('DEV-TEST-FAC044-20261225-003', 2, '{"number":"FICTICI-R-003","type":"Rectificativa · Exemple","related":"FICTICI-F-003","cents":-12000}'),
('DEV-TEST-FAC044-20261225-004', 1, '{"number":"FICTICI-F-004","type":"F1 · Exemple","related":"","cents":9500}'),
('DEV-TEST-FAC044-20261225-005', 1, '{"number":"FICTICI-F-005","type":"F1 · Exemple","related":"","cents":10000}'),
('DEV-TEST-FAC044-20261225-005', 2, '{"number":"FICTICI-R-005","type":"Rectificativa · Exemple","related":"FICTICI-F-005","cents":-3500}'),
('DEV-TEST-FAC044-20261225-006', 1, '{"number":"FICTICI-F-006","type":"F1 · Exemple","related":"","cents":7500}'),
('DEV-TEST-FAC044-20261225-006', 2, '{"number":"FICTICI-R-006","type":"Rectificativa · Exemple","related":"FICTICI-F-006","cents":-7500}'),
('DEV-TEST-FAC044-20261225-007', 1, '{"number":"FICTICI-F-007","type":"F1 · Exemple","related":"","cents":6500}'),
('DEV-TEST-FAC044-20261225-008', 1, '{"number":"FICTICI-F-008","type":"F1 · Exemple","related":"","cents":10000}'),
('DEV-TEST-FAC044-20261225-009', 1, '{"number":"FICTICI-F-009","type":"F1 · Exemple","related":"","cents":8000}'),
('DEV-TEST-FAC044-20261225-010', 1, '{"number":"FICTICI-F-010","type":"F1 · Exemple","related":"","cents":9000}'),
('DEV-TEST-FAC044-20261225-011', 1, '{"number":"FICTICI-F-011","type":"F1 · Exemple","related":"","cents":11000}'),
('DEV-TEST-FAC044-20261225-012', 1, '{"number":"FICTICI-F-012","type":"F1 · Exemple","related":"","cents":14000}'),
('DEV-TEST-FAC044-20261225-012', 2, '{"number":"FICTICI-R-012","type":"Rectificativa · Exemple","related":"FICTICI-F-012","cents":-5000}'),
('DEV-TEST-FAC044-20261225-013', 1, '{"number":"FICTICI-F-013","type":"F1 · Exemple","related":"","cents":4500}'),
('DEV-TEST-FAC044-20261225-013', 2, '{"number":"FICTICI-R-013","type":"Rectificativa · Exemple","related":"FICTICI-F-013","cents":-4500}'),
('DEV-TEST-FAC044-20261225-014', 1, '{"number":"FICTICI-F-014","type":"F1 · Exemple","related":"","cents":12000}'),
('DEV-TEST-FAC044-20261225-014', 2, '{"number":"FICTICI-R-014","type":"Rectificativa · Exemple","related":"FICTICI-F-014","cents":-3000}'),
('DEV-TEST-FAC044-20261225-015', 1, '{"number":"FICTICI-F-015","type":"F1 · Exemple","related":"","cents":12000}'),
('DEV-TEST-FAC044-20261225-016', 1, '{"number":"FICTICI-F-016","type":"F1 · Exemple","related":"","cents":10000}'),
('DEV-TEST-FAC044-20261225-017', 1, '{"number":"FICTICI-F-017","type":"F1 · Exemple","related":"","cents":9000}'),
('DEV-TEST-FAC044-20261225-017', 2, '{"number":"FICTICI-R-017","type":"Rectificativa · Exemple","related":"FICTICI-F-017","cents":-9000}');

INSERT INTO `intra_dev`.`fac044_qa_charge` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-001', 1, '{"reference":"COBRAMENT-FICTICI-001","method":"Redsys","owner":"Titular de prova","cents":9000,"date":"2026-12-08"}'),
('DEV-TEST-FAC044-20261225-002', 1, '{"reference":"COBRAMENT-FICTICI-002","method":"Transferència","owner":"Titular de prova","cents":8500,"date":"2026-12-12"}'),
('DEV-TEST-FAC044-20261225-003', 1, '{"reference":"COBRAMENT-FICTICI-003","method":"Redsys","owner":"Titular de prova","cents":12000,"date":"2026-12-15"}'),
('DEV-TEST-FAC044-20261225-004', 1, '{"reference":"COBRAMENT-FICTICI-004","method":"Transferència","owner":"Titular de prova","cents":9500,"date":"2026-12-04"}'),
('DEV-TEST-FAC044-20261225-005', 1, '{"reference":"COBRAMENT-FICTICI-005","method":"Redsys","owner":"Titular de prova","cents":10000,"date":"2026-11-27"}'),
('DEV-TEST-FAC044-20261225-006', 1, '{"reference":"COBRAMENT-FICTICI-006","method":"Transferència","owner":"Titular de prova","cents":7500,"date":"2026-12-16"}'),
('DEV-TEST-FAC044-20261225-007', 1, '{"reference":"COBRAMENT-FICTICI-007","method":"Redsys","owner":"Titular de prova","cents":6500,"date":"2026-11-19"}'),
('DEV-TEST-FAC044-20261225-008', 1, '{"reference":"COBRAMENT-FICTICI-008","method":"Transferència","owner":"Titular de prova","cents":10000,"date":"2026-12-18"}'),
('DEV-TEST-FAC044-20261225-009', 1, '{"reference":"COBRAMENT-FICTICI-009","method":"Redsys","owner":"Titular de prova","cents":8000,"date":"2026-12-01"}'),
('DEV-TEST-FAC044-20261225-010', 1, '{"reference":"COBRAMENT-FICTICI-010","method":"Transferència","owner":"Titular de prova","cents":9000,"date":"2026-12-09"}'),
('DEV-TEST-FAC044-20261225-011', 1, '{"reference":"COBRAMENT-FICTICI-011","method":"Redsys","owner":"Titular de prova","cents":11000,"date":"2026-12-13"}'),
('DEV-TEST-FAC044-20261225-012', 1, '{"reference":"COBRAMENT-FICTICI-012","method":"Transferència","owner":"Titular de prova","cents":14000,"date":"2026-12-07"}'),
('DEV-TEST-FAC044-20261225-013', 1, '{"reference":"COBRAMENT-FICTICI-013","method":"Redsys","owner":"Titular de prova","cents":4500,"date":"2026-12-19"}'),
('DEV-TEST-FAC044-20261225-014', 1, '{"reference":"COBRAMENT-FICTICI-014","method":"Transferència","owner":"Titular de prova","cents":12000,"date":"2026-12-14"}'),
('DEV-TEST-FAC044-20261225-015', 1, '{"reference":"COBRAMENT-FICTICI-015","method":"Redsys","owner":"Titular de prova","cents":12000,"date":"2026-12-17"}'),
('DEV-TEST-FAC044-20261225-016', 1, '{"reference":"COBRAMENT-FICTICI-016","method":"Transferència","owner":"Titular de prova","cents":10000,"date":"2026-11-30"}'),
('DEV-TEST-FAC044-20261225-017', 1, '{"reference":"COBRAMENT-FICTICI-017","method":"Redsys","owner":"Titular de prova","cents":9000,"date":"2026-12-11"}');

INSERT INTO `intra_dev`.`fac044_qa_settlement` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-003', 1, '{"cents":4000,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-006', 1, '{"cents":7500,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-012', 1, '{"cents":5000,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-013', 1, '{"cents":4500,"projection_status":"PENDING"}'),
('DEV-TEST-FAC044-20261225-017', 1, '{"cents":2500,"projection_status":"REVIEW"}');

INSERT INTO `intra_dev`.`fac044_qa_transfer` (case_id, ordinal, payload) VALUES
('DEV-TEST-FAC044-20261225-015', 1, '{"cents":10000,"projection_status":"ACKNOWLEDGED"}'),
('DEV-TEST-FAC044-20261225-016', 1, '{"cents":10000,"projection_status":"ACKNOWLEDGED"}');
COMMIT;

SELECT batch_id, COUNT(*) AS expedients FROM `intra_dev`.`fac044_qa_case` WHERE batch_id='FAC044-20261225' GROUP BY batch_id;
