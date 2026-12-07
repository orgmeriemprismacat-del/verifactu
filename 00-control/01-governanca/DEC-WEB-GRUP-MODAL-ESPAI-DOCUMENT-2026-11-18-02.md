# DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02

- **Data:** 18/11/2026
- **Aprovació:** aclariment explícit de la responsable després de veure la regressió visual al formulari de GRUP: «només volia que arreglessis l'espai»
- **Estat:** ACORDADA. **Supera completament** la interpretació i la implementació de `DEC-WEB-GRUP-MODAL-DADES-ERRORS-INLINE-2026-11-18-01` / PR #1947
- **Abast:** únicament el formulari «Dades personals» del modal «Afegir alumne» del descompte de grups al WEB

## Problema i correcció

El CSS del bloc `uc118-group-student-document-row` reserva `min-height: 2.5rem` (40px) per a les etiquetes «Tipus de document», «Número de document», «País emissor» i «Telèfon de contacte», fins i tot si caben en una sola línia. La PR #1947 va interpretar erròniament el problema com un redisseny dels camps i els errors; la captura posterior mostra elements desalineats i tractaments nous dels errors no desitjats.

**Regla:** recuperar **exactament** el PHP original i els estils originals previs a la PR #1947; mantenir els camps, les etiquetes flotants i les bafarades d'error tal com funcionaven. **Només** reduir a `min-height: 1.25rem` (una línia) el blanc reservat a les quatre etiquetes del document en modals amb viewport d'amplada igual o superior a 992px. En resolucions estretes es conserva l'espai necessari per a etiquetes que es parteixin en dues línies. No alterar la validació JS.

## Fitxers

- `web/app/DescompteGrup.php`: revertit al blob previ a #1947.
- `web/public/css1619773569/descompte-grup.min.css`: restaurat el fitxer previ a #1947 i afegida **una única regla CSS responsiva acotada**.
- `web/public/pagina_descompte_grup.php`: actualitzada exclusivament la versió de cache del CSS.
- `web/tests/uc118_group_student_modal_spacing_no_db.cjs`: prova estàtica del markup original i de l'ajust responsive.

**Fora d'abast:** canvis a noms, asteriscs, formularis, colors, posició dels errors, lògica de validació, document identificatiu, inscripcions, preus, cupons, Redsys, AEAT, SMTP, capçaleres o API.

## Estat i QA

DOCUMENTAT; IMPLEMENTAT en branca. Execució estàtica de contracte i comparació amb l'original abans de #1947; QA visual real a escriptori (formulari amb i sense error, camp de correu en focus), mòbil, PHP/HTTP i desplegament FTP: **PENDENTS**. Una fusió a GitHub no acredita el desplegament ni les proves del servidor.

**Acceptació visual:** tots els camps personals i les bafarades queden com abans de la PR #1947. Les quatre etiquetes de la fila de document aprofiten l'espai real en una pantalla ampla, amb menys espai buit vertical entre etiqueta i input; les pantalles estretes continuen admetent l'etiqueta partida.
