-- UC-010 · Immutabilitat física de la declaració aprovada.
-- Migració additiva: el contracte executable actual només crea declaracions APPROVED
-- amb SifDeclarationRepository::appendApproved() i després les consulta/verifica.
--
-- Garanties:
--  * una declaració aprovada no es pot reescriure amb SQL directe;
--  * una declaració aprovada no es pot esborrar amb SQL directe;
--  * qualsevol nova aprovació/correcció s'ha de representar amb una nova fila.

DROP TRIGGER IF EXISTS trg_sif_declaration_no_update;
CREATE TRIGGER trg_sif_declaration_no_update
BEFORE UPDATE ON sif_declaration
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_declaration is immutable';

DROP TRIGGER IF EXISTS trg_sif_declaration_no_delete;
CREATE TRIGGER trg_sif_declaration_no_delete
BEFORE DELETE ON sif_declaration
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_declaration is immutable';
