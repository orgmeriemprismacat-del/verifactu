# FAC044 · Reutilització del permís de rectificació · 30/12/2026

[DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01](../../../00-control/01-governanca/DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01.md) · [contrast DEV previ](2026-12-30-fac044-retest-sessio-diagnostic.md).

## Causa reproduïda en el contrast anterior

La cua, els modals V5, cerca, factura F1 i recuperació de baixa 125458 eren accessibles. En preparar la rectificativa de la factura A2026/2956 (180 €), `grouped_members` donava HTTP 503 `FISCAL_ROLES_CONFIG` ref PAY e6859ee4dd4bfb3e. No hi ha prova que la persona actual tingui qualsevol permís ampli pel fet que una factura rectificativa hagi estat emesa anteriorment. El carregador INI accepta la clau; el bloqueig és el duplicat de l'allowlist per a l'acció concreta.

## Implementació i proves

Base de revisió `3c25f5aef9fe32af034e94fd7468dbfde3162129`; base de candidata `2eb97c157fdc7288063fac2b4210fecc12e05d06`. S'han preservat els canvis concurrents de main a manage.php i al productor individual, amb reexecució de lint, 41 comprovacions i regressions de ruta/massiva PASS. No s'ha modificat HTML/CSS/JS de Gestió de devolucions, ni els seus controls o disseny original aprovat. S'arregla l'admissió compartida dels recorreguts rectificatius de DEV, sense canvi de flags ni de criteri fiscal. S'han verificat explícitament els actors amb rol UC005 vigent, altres rols, actor absent, scopes autodeclarats, llistes explícites, gates tancats, PRE/PROD i la separació del classificador general.

- PHP WASM 8.5 `sif/tests/fac044-rectification-role-reuse-no-db.php`: **41 comprovacions PASS**, inclou executor canònic, proposta no disponible, propietari/target i denegació de decisions no rectificatives. PDO SQLite buida, cap consulta o mutació fiscal.
- 6 suites PHP de regressió FAC044 (direct receipt, operator, mass rectification/free retention, native disposition, native reduction, original TPV) PASS; 1 suite PHP INTRA (16 assercions) PASS. 3 suites Node PAY i 9 INTRA de disseny, imports/justificant, modal, PDF, sessió, canvi de curs, V5.3 i recuperació PASS.
- Lint PHP WASM de 15 fitxers, incloent modificats i dependències, PASS. En el primer llançament de la regressió faltaven dependències INTRA locals; recuperades del mateix commit de base, les suites definitives passen.
- No s'ha executat una emissió, una baixa definitiva, un retorn, traspàs o altre fet real. No s'ha activat cap flag. No hi ha una nova observació HTTP després del canvi perquè no s'ha publicat a hosting. PDF contextual manté el bloqueig de pin separat del retest anterior fins a nova revalidació.

## FTP DEV

Només els vuit fitxers funcionals PAY, partint de la fusió:

- `sif/src/Service/InternalFiscalCorrectionScopeResolver.php`
- `sif/public/api/factures/rectify.php`
- `sif/public/api/enrollment-cancellations/manage.php`
- `sif/src/Service/Fac044MassCancellationRectification.php`
- `sif/src/Service/Fac044IndividualCancellationRectification.php`
- `sif/src/Service/FiscalCorrectionCaseExecutor.php`
- `sif/src/Service/StudentWalletFiscalProducer.php`
- `sif/src/Service/TransitionalCourseChangeFiscalProducer.php`

`sif/config/sif.php` només canvia un comentari, no cal publicar-lo per aplicar aquesta correctiva; no sobrescriure la configuració privada. Proves i documents són del repositori. No cal tocar INTRANET o WEB per aquest canvi, ni pins, SQL, crons o flags. Si no hi ha llista UC074 específica, no afegir-la només per aquest recorregut; cal que el rol actual coincideixi amb l'allowlist UC005 ja configurada. Si hi ha una llista UC074 explícita, conservar-la i respectar-la. Fora dels recorreguts rectificatius DEV, política prèvia intacta.

**Retest:** obrir el mateix original real des del cas 125458, «Rectificar imports», verificar resposta i proposta sense arribar a confirmar cap document sense decisió real; si s'autoritza l'emissió, verificar document real i relació abans de reprendre la baixa i la reserva. Confirmar que no s'ha duplicat cap emissió o retorn. Recepció, factura rectificativa, baixa, expedient i resolucions monetàries **NV després del desplegament**. La presentació continua el V5 sense alteracions. **IMPLEMENTAT i PROVAT localment**; no afirmar desplegat ni GO E2E.
