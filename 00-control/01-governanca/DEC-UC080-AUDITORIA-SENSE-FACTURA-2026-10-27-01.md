> **Estat de lliurament actualitzat, 27/10/2026:** la implementació interna d'aquesta decisió està integrada a main per la selecció #1369; la capa externa s'hi incorpora per #1373 (`39901472e3092d98e775ed0377c510d1c5bb7c55`). [Dossier 16](../../documentacio/04-casos-us/UC-080/16-continuacio-postmerge-fronteres-externes-2026-10-27.md) corregeix la traça dels intents externs autenticats. **SUPERADA PER aquestes integracions** la fotografia inferior «encara NO A MAIN». La decisió funcional es preserva; QA continua ajornada a [#1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376).

# DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01 · Intents de consulta fiscal sense factura resolta

- **Aprovació:** 27/10/2026, responsable del projecte, confirmació expressa «em sembla bé la teva proposta de la 1» a la continuació del xat d'auditoria i consolidació UC-080.
- **Estat:** **ACORDADA**, registrada **en la PR #1363, encara NO A MAIN**. No amplia permisos de lectura ni autoritza activar cap entorn.
- **Abast:** només la ruta interna de descàrrega UC-080, la seva traça de seguretat i la recuperació en denegacions anteriors a disposar d'un `UUID_FACTURA` fiable.
- **Motiu:** `fiscal_document_access` exigeix `UUID_FACTURA` obligatori amb FK; les peticions HMAC incorrectes, JSON/IDs invàlids o documents inexistents no sempre es poden vincular a una factura. No crear documents, factures ni UUID fiscals falsos per auditar-les.

## Regla aprovada

1. **Reutilitzar `sif_audit_event` i el repositori canònic `SifAuditEventRepository`**, sense nova taula/migració i sense canviar els registres específics `fiscal_document_access` quan ja hi ha una factura real i coneguda.
2. Crear una entrada transversal **només quan el servidor hagi pogut establir una connexió SIF i identificar una negativa prèvia al recurs**: HMAC/claim rebutjat, JSON o ID invàlid després d'HMAC, denegació de scope abans de resoldre document, o ID de document no existent. No duplicar la denegació ja registrada pel servei quan s'ha trobat una factura.
3. **Dades mínimes:** acció tipificada, decisió i causa enumerada, timestamp, entorn/canal; `RESOURCE_ID=null` i cap `UUID_FACTURA` inventat. Sol·licitud no autenticada: request/correlation ID generats **pel servidor**, `actor_type=UNAUTHENTICATED`, sense copiar actor, rols, token, headers, adreça, email, payload ni path privat de la petició. Després d'HMAC vàlid es pot reutilitzar el `request_id` signat i l'actor autenticat, sense dades de facturació.
4. **Persistència segura:** usar el PDO canònic amb `ERRMODE_EXCEPTION` i sense transacció externa/implícita reversible; si el journal no es pot confirmar, no retornar cap document i donar error genèric de servei, sense revelar SQL ni dades sensibles.
5. **Límit deliberat:** 405, cos >128 KiB, fallada de configuració/connexió i altres errors **anteriors a disposar del PDO** mantenen el rebuig abans de DB/HMAC, i poden quedar només als access logs d'Apache; no afirmar que tenen fila SIF quan no es pot escriure. Els intents massius continuen subjectes a mesures operatives de rate limiting/WAF, no implementades aquí.
6. **Semàntica:** `DENIED/FAILED` indica intent rebutjat o fallit, **no** accés a bytes. El journal transversal no substitueix ni el claim anti-replay `internal_api_request` ni la traça de document conegut `fiscal_document_access`.

## Alternatives descartades i límits

- Crear factura/UUID o associar arbitràriament un intent a la primera factura accessible: **prohibit**.
- Modificar la FK de `fiscal_document_access` o introduir una nova taula d'accessos: **no aprovat ni necessari**.
- Confiar en `HTTP_X_SIF_ACTOR_ID` o `X-SIF-Request-Id` abans de validar HMAC: **prohibit**.
- Reprendre l'endpoint antic que regenera PDFs o obrir un portal públic per "registrar" accessos: **prohibit**.
- Prometre auditoria SQL quan el servidor no ha pogut connectar o la petició s'ha rebutjat abans del bootstrap de DB: **no verificable**.

## Punt 2 de la conversa: alumnes, empreses i representació

**No s'aprova cap nou rol o token.** Continua vigent la separació entre alumne, receptor fiscal, pagador i representant documentada històricament a `uc-080-servir-registrar-acces-document-fiscal.md`: la inscripció o el mateix email no concedeixen una factura d'empresa. El circuit intern segueix delimitat a HMAC i scope FULL; l'accés extern amb verificació d'identitat, representació, caducitat i revocació **no s'activa** sense revisar els dossiers i les UC propietàries (UC-102/126 o equivalents). Es tracta d'una dependència i no d'un bloqueig per aplicar aquesta decisió d'auditoria.

## Traçabilitat i estats

- **Codi canònic existent:** `sif/src/Repository/SifAuditEventRepository.php`, `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`; `fiscal_document_access` continua invariant.
- **Consumidor/implementació de la decisió:** `sif/public/api/documents/download.php` en PR #1363; proves `sif/tests/run-uc080-*.php`, dossier `documentacio/04-casos-us/UC-080/`.
- **SUPERADA PER aquesta decisió:** només la indicació del dossier UC-080 anterior que calia *escollir un registre* per a les denegacions sense UUID. No supera les limitacions externes, els tests del hosting ni les altres decisions de custòdia.
- **DOCUMENTAT:** acordat/en PR. **IMPLEMENTAT/PROVAT:** només quan l'endpoint i la regressió estiguin publicats i executats; **VERIFICAT A L'ENTORN / DESPLEGAT:** no acreditat. Sense FTP, migracions, SMTP, AEAT, flags o merge sense autorització.
