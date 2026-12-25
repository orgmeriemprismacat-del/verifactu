# DEC-INTRA-FAC044-EDICIO-LLISTAT-2026-12-25-01 — Edició del curs a Gestió de devolucions

- **Data / aprovació:** 25/12/2026, Meriem, petició directa d'afegir l'edició del curs a la informació del llistat d'expedients oberts.
- **Estat:** ACORDADA pel comportament sol·licitat. Complementa DEC-INTRA-2178-V5-2026-12-12-01, FAC-044 / #2178.
- **Motiu:** distingir l'edició de cada matrícula sense obrir l'expedient o interpretar el codi compost.
- **Abast:** presentar `Edició: MM/AAAA` sota el codi i nom del curs. El mateix renderer de files es comparteix amb la resta de filtres. Permetre la cerca pel text de l'edició.
- **Font:** `cancelled_edition` (clau ANY:MES:CURS) quan existeix; altrament `course_code` en el format canònic ANY+CURS+MES acreditat a `EnrollmentCancellationApprovalProducer::display` i `CourseDetailReader::identity`. Validar el format complet; si manca o no és interpretable, mostrar «No disponible». No derivar l'edició del dia del retorn o de la matrícula actual.
- **Alternatives descartades:** consultar WEB per cada fila (risc de lectura d'una edició posterior i cost addicional); modificar el contracte SIF/els hashes dels expedients; estimar l'edició.
- **Traçabilitat:** `intranet/public/js/gestio-devolucions.js`, proves `refund-inbox-v5-projection-no-dom.cjs` i fixture DOM `refund-inbox-v5.cjs`. Node lint i tres proves no-DOM PASS (projecció i render simulat, opció de canvi/ACL, recuperació traspàs/ACL). Fixture DOM generada; Chromium no executable a l'entorn local, pendent validació visual i QA real.
- **Límits:** cap canvi de PHP, SIF, dades, imports, rectificatives, reserva, permisos, CSRF, HMAC, flags o desplegament. Mode transitori preservat. No equival a verificació DEV/PRE/PROD. La PR #2245 de cancel·lació del retorn, incorporada a main durant el treball, es conserva íntegrament en la conciliació.
