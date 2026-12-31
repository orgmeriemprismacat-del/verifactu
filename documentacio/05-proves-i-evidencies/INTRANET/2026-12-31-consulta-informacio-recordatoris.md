# Consulta informació · Reprova de DEV i ajustos del 31/12/2026

## DEV autenticada després de #3011 i abans d’aquesta correcció

Dues matrícules acabades. Quatre pestanyes accessibles. Obertura i cancel·lació dels editors de Dades personals (nou controls), Inscripció (anotació de certificat i comentaris) i Pagament (observacions, reclamat, data i proposta) en la primera matrícula. Sense WRITER_DEPLOYMENT. El descompte mostra tarifa ordinària. L’historial SIF respon sense factures accessibles. Situació econòmica amb cutover pendent.

La segona matrícula té quatre enllaços Moodle, amb accés al curs que demana autenticació al campus. Atribució TPV pendent després de reconsulta i un document històric WEB sense prova fiscal SIF. El primer curs no es va localitzar al Moodle actual. Sense escriptures ni enviaments. Queda pendent el desament controlat i la relectura, canvi de curs i baixa.

El gestor del pagador continua fallant. [Incidència comunicada](https://github.com/orgmeriemprismacat-del/verifactu/issues/1996#issuecomment-8242633432) i [auditoria del propietari](2026-12-31-pagador-auditoria-funcional-qa.md). Cal correlacionar els logs de servidor amb la referència de la incidència. No es modifica el gestor ni se substitueix el pagador pel titular de matrícula.

## Correcció local

Aplica [la paritat aprovada](../../../00-control/01-governanca/DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02.md) i el comportament de mailState de la maqueta V3. S’oculta l’enviament sense fraccionament, amb import invàlid o zero i amb pendent zero acreditat per SIF sense canvi de preu. Es desmarquen les opcions incompatibles. PAY conserva la validació del pendent, la destinació, la previsualització i la confirmació. No es dedueix deute d’imports WEB.

GENERAT 2 mostra el bloqueig del canvi i la baixa segons original/intranet/Intranet.php. La semàntica documental exacta del valor continua sense acreditar. Cap canvi de permisos ni d’estats.

80 proves Node del modal i journal amb Chromium, quatre suites PHP WASM sense BD i sintaxi PHP correctes. Publicar conjuntament lector acadèmic, pàgina i els dos JS. Repetir a DEV abans d’acceptar. Sense flags ni desplegament.
