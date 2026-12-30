# DEC-INTRA-CONSULTA-FACTURES-VISTA-INFORMATIVA-2026-12-30-01 — Vista informativa de registres històrics no acreditats

**30/12/2026 · Encàrrec de Meriem:** «soluciona», en la continuació de Consulta factures des de Consulta alumne, recuperar la consulta original i integrar main en mode transitori, cap flag. No s'interpreta com una aprovació de nova emissió o còpia fiscal sense acreditació.

## Evidència DEV i causa
Sessió autenticada, matrícula real TEL març 2022: l'acció es troba habilitada; el modal retorna un document històric WEB amb número, data i import, i la consulta SIF retorna zero documents accessibles. Ja no hi ha el 503 de l'owner WEB en aquest cas. La fila històrica avisa «No consta emesa o completa» i no permet obrir-la. No s'han vist els camps crus de la BD. UC080 continua amb READ_GATE_BOOTSTRAP_MISMATCH. Sense operacions mutables.

L'original immutable `original/intranet/Intranet.php`, funcions `modalConsultaFactura_resultatCerca` i `generaFactura`, mostra les dades de la fila en HTML encara que `generada` sigui buit. Només la descàrrega original actualitza `generada`; el nou mode de consulta no pot recuperar aquest efecte d'emissió.

## Correctiva de paritat
- Conserva DEC-INTRA-CONSULTA-FACTURES-COPIA-WEB-2026-12-28-01 (còpia/PDF només de fila emesa); afina «únicament informatives» amb una vista HTML informativa quan la fila té número, data i import documentats. Cap afirmació de còpia ni d'emissió en aquest cas. Etiqueta prominent «VISTA INFORMATIVA — NO ÉS UNA FACTURA EMESA», data registrada, i avís de manca d'acreditació. Botó «Veure dades», sense botó ni endpoint habilitat de PDF per a aquesta fila.
- Entrada exacta de matrícula, doble READ, CSRF, grup original WEB -> GESTIÓ i document verificat abans/després; sense DML ni cerca per DNI de facturació. Les files incompletes no admeten vista. UX i paleta comunes preservades. PDF de fila emesa i canal SIF intactes.
- Alternatives descartades: omplir `generada`, emetre/reemetre, generar PDF no acreditat, canviar ACL o eliminar pin UC080.

## Proves i desplegament
Node: sintaxi, ruta V12 i suite economic history PASS. PHP WASM: 3 lints i 37 comprovacions PASS, incloses vista informativa, marca no fiscal, no PDF, grup exactament revalidat. Candidata no desplegada ni verificada a DEV; retest físic del visor nou i PDF emès pendent. Pujar conjuntament la classe, controlador, JS i pàgina d'INTRA (cap flag ni DDL).

UC080: mantenir gate; la decisió DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01 ja documenta la requalificació explícita dels pins del release aprovat. Blobs Git actuals: `app/inc/comprovarSessio.php` 5852b3560787d877a6c6a3373c72fe26097bf46d, `app/SifInvoiceReadContext.php` 14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d. Comparar amb bytes desplegats; no actualitzar pin a cegues. No s'ha modificat config del hosting. No es dona per tancada la validació DEV.
