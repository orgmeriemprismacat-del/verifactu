# Consulta informació · comprovació del 31/12/2026

## DEV abans del canvi

Sessió autenticada i matrícula acabada. Obertes Curs, Dades personals, Inscripció i Pagament. Descompte desplegat. Controls secundaris #f0f8ff i accions principals de Pagament #486aa9, sense desbordament horitzontal del contenidor a 1363 px. El curs no es va localitzar al Moodle actual i els quatre accessos estaven desactivats. No es pot acreditar la navegació amb un curs vigent.

Els tres editors retornen WRITER_DEPLOYMENT. La consulta del pagador falla separadament (referència 8a1e3325d0261e76). No s’han fet escriptures ni operacions econòmiques.

## Canvi i proves locals

Aplica [DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md). El modal llegeix exclusivament la configuració canònica WEB. Manté la qualificació de tanca, aïllament de credencials, sessió pròpia, EXPLAIN, CAS i journal. La fitxa general conserva la dependència compartida. Pagament immobilitza els controls actius de la proposta mentre desa anotacions i conserva el bloqueig si cal rellegir.

79 proves Node del modal i journal, inclòs Chromium local. Quatre suites PHP WASM sense BD (edit, fields, audit-config i payment-partial). Comprovats rebuig de perfils, col·lisions, flags incompatibles i tanca sense qualificar.

## Pendent

Actualitzar conjuntament IntranetConsultaInformacioEdit.php, alumnes-mostrar-alumne.js i la versió d’asset de la pàgina. Repetir preflight, obertura dels editors i desament controlat amb relectura i journal a DEV. Verificar pagador amb el responsable, Moodle vigent, canvi de curs i baixa. Sense desplegament ni activació de flags.
