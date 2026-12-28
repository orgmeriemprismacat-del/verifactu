# UC071 9.19 — propietaris econòmics, atribució i diagnòstic DEV

28/12/2026. Abast AL-010/AL-011, Canvi de curs. Mode transitori. No canvis de criteri fiscal, moneda, IDPAG, prestador, titular, consentiments, flags, ACL, plantilla, shell, migracions o desplegaments.

## Què s'ha observat de nou a DEV

Sessió autenticada de Consulta alumne, recàrrega real. Es continuen servint JS 9.17-uc071 i CSS 20261228-v9-context. Les proves de 9.17 anteriors i els bloquejos es mantenen a [l'evidència 9.17/9.18](2026-12-28-uc071-smoke-dev-917.md). No s'ha executat cap canvi ni promogut 9.18/9.19.

## Implementació 9.19

- SIF/PAY: nova acció estricta UC071 `uc071_consultation_payment_methods`, una única matrícula i els quatre selectors canònics TPV, Transferència, Manual i Compensació. HMAC, verificació DEV, ACL real de Consulta i FULL abans de llegir. Reutilitza el lector canònic i la connexió històrica `ConnectionFactory::makeLegacyHistory` de la PR #2637 (AL-012) que ja és a main: WEB propietari de la matrícula, GESTIO_DEV propietari de factures històriques i snapshot de relacions, SIF propietari de transaccions/fons. No es consulta el registre de factures antigues com si pertanyés a WEB DEV. La lectura és conjunta, el lector GESTIO es crea només quan cal el candidat històric. La ruta de Baixes i el lector comú no es modifiquen.
- Cada mètode queda en MATCH/NO_MATCH/REVIEW/UNAVAILABLE. Únicament quatre respostes canòniques completes permeten absència; proves parcials positives es mostren sense acreditar el total ni habilitar l'execució. Un cobrament positiu amb WEB a zero bloqueja. Error tècnic i conciliació no es converteixen en absència. Les referències, classe i codi tècnic són privats, sense SQL ni valors de la persona al log. Si PAY encara serveix una versió antiga, no hi ha fallback a una consulta amb propietari incorrecte.
- Factures: el vincle directe o `fact_rels.ID_FACTURA_LINIA` de la mateixa factura i matrícula permet atribuir una línia. Una relació només de capçalera no és suficient; identitats duplicades, línies creuades o atribucions contradictòries es rebutgen. Una factura només és exclusiva/PDF autoritzable si totes les línies i relacions són acreditades i la suma exacta de cèntims coincideix amb el total. Els moviments d'una factura no exclusiva s'identifiquen com a imports del document, no de la matrícula. No es dedueix la línia de descompte que faltava a DEV; només es mostrarà quan el SIF acrediti el vincle. Es mantenen les barreres i el propietari de l'execució fiscal.
- Tarifa: normalització de claus d'hores equivalents (punt/coma decimals i zeros finals); una única tarifa vigent a INTRA. Sense aproximacions, valors inventats ni selecció de la més propera. Un error tècnic de tarifa aïllat no elimina la previsualització sense noves despeses; tipus 4 continua bloquejat fins obtenir un import vàlid. Es preserva la regla de despeses acumulades i la verificació del servidor.
- CLI `intranet/scripts/audit-course-change-dev.php`: reutilitza el perfil WEB i el lector de tarifa canònics, no crea comptes ni concedeix permisos. Acredita qualificació del perfil, taules/SQL mode ja requerits, disponibilitat del diari d'avisos i import verificat per hores o estat concret. No imprimeix credencials, DSN, dades d'alumne ni valor brut invàlid. És una comprovació parcial, no una autorització ni validació d'execució.

## Proves i integració

- Node `--check`, `intranet/tests/course-change-v9-read-review.cjs`, `intranet/tests/course-change-v9-partition.cjs` i `sif/tests/course-change-notice-release-no-db.cjs`: PASS locals. Inclouen regressió visual/DOM de mètodes, comprovacions de frontera, 85 particions, 108 despeses successives, 264 comprovacions de preparació fiscal pagada i manifest de 17 notificacions.
- `intranet/tests/course-change-economic-attribution-no-db.php`: afegides fixtures d'atribució exacta, descompte, conflictes amb altra matrícula, PDF, total incomplet i mètodes parcials. PHP CLI no disponible en l'entorn de desenvolupament; no executada. No s'ha contactat cap BD ni realitzat DML.
- Reconciliat amb #2637 a main, conservant els canvis AL-012 en els dos fitxers compartits. Integració de UC071 no equival a desplegament.

## Operació pendent — DEV real

L'operador autoritzat pot executar al directori privat/canònic del desplegament INTRA, amb la configuració privada DEV habitual:

```sh
php intranet/scripts/audit-course-change-dev.php 30 40
```

Si `writer` és WRITER_PROFILE_MISSING, revisar els dos noms al fitxer privat o entorn de hosting: `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER`, `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD`. Valors del compte dedicat existent, no el lector, no secrets al repo ni al xat. Si el perfil encara no existeix, l'operador de BD ha de preparar el compte segons [contracte de grants](../../../sif/database/permissions/dedicated-web-writers.md), sense activar la frontera, executar DML de prova sobre la BD real ni aplicar migracions automàticament. La comprovació de perfil s'ha de repetir.

Si la tarifa no és VERIFIED, inspeccionar a INTRA_DEV la fila vigent real, sense modificar-la en aquesta auditoria:

```sql
SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE PARAM = 'despeses-gestio'
  AND TIPUS IN ('30','40','30.00','40.00','30,00','40,00')
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```

No assumir el format/valor de VALOR. Corregir dades només si l'operador confirma l'import comercial real i el registre vigent. Si `SIF_UC071_METHODS` indica UNAVAILABLE, verificar el codi tècnic, connexió GESTIO_DEV i snapshot històric segons els propietaris reals. Si REVIEW, conciliar a SIF pel circuit acordat, no modificar PAGAMENT ni fabricar una assignació.

Desplegament autoritzat necessari d'INTRA (9.18 i 9.19) i PAY (acció UC071 nova i lector canònic #2637). Repetir la matriu real de canvi, tarifa i factures; confirmar només amb dades QA autoritzades, després verificar els efectes WEB/PAY/SIF/FAC044/Moodle/historial/correus i idempotència.

**PARCIAL / NO GO operatiu** fins a verificació real. La configuració/credencials i les tarifes físiques no han estat modificades ni acreditades; l'execució real encara no s'ha provat.
