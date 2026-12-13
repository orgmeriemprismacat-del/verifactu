# Developer · Assignar factura a inscripcions — fase 1
Issue #1983. Branca pròpia sobre main, independent de la PR #1954. **No activat ni desplegat.**

## Implementat
- Ruta neta `/developer/assignar-factura-inscripcions/`, gateway fix i controlador privat; menú i shell de DEV.
- Identitat exacta del compte Developer + rol DEVELOPER únic del catàleg + ACL exacta de lectura/edició + sessió revalidada + servidor i BD intra_dev verificats. No equival al permís SUPERADMIN. El rol real i la fila del pare Developer s'han de verificar al hosting; si no coincideixen, denega.
- POST same-origin, CSRF, límits de dades, resposta no-store, CSP, cap PII a URL. Lectures HMAC només cap a PAY DEV (ruta i host exactes), i identificació d'inscripcions per WEB DEV de només lectura.
- Cerca exacta per número, UUID, NIF, correu fiscal; detall amb tipus, estat fiscal i de cobrament, línies, relacions i moviments. Cerca d'inscripció per ID/DNI/correu/nom complet. Introducció manual de fins a 10 IDs diferents i imports positius, motiu obligatori. Consulta FULL per cada ID, amb validació d'identitat retornada. Imports en cèntims i suma <= total de factura.
- Resum **no vinculant**, no afirma disponibilitat de cobertura ni elegibilitat. Confirmació desactivada i controlador sense acció de confirmació. No hi ha mutacions fiscals ni assignacions, notificacions, projeccions o nou CHARGE.

## Configuració i validacions
Per defecte no habilitat. El fitxer privat INTRA DEV (mai el repositori o navegador) admet les claus:
```ini
INTRA_DEVELOPER_INVOICE_ASSIGNMENT_READ_ENABLED=0
SIF_INTERNAL_API_URL="https://pay-dev.prisma.cat/api/factures/query.php"
SIF_INTERNAL_API_SIGNED_PATH="/api/factures/query.php"
SIF_STUDENT_ECONOMIC_API_URL="https://pay-dev.prisma.cat/api/students/economics.php"
SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH="/api/students/economics.php"
```
Reutilitzar HMAC i rols de lectura SIF ja autoritzats; no ampliar-los automàticament. La migració SQL candidata no concedeix rols a usuaris ni modifica ACL existents. Cal preflight, backup i verificar que DEVELOPER és el nom real al catàleg i que la fila de Developer és única; si no, revisar, no usar SUPERADMIN com a fallback. No aplicar DDL/DML ni activar flags en aquest PR.

## Següent fase — bloquejant per operativitat real
1. Identificar contractes existents de fact_rels/payment_allocation i snapshot fiscal immutable; modelar cobertura posterior i atribució de cobraments sense reescriure l'original.
2. Servei canònic SIF amb lectura exacta de descobert, imports de línia i receptor, obligació/servei, intents pendents i cobraments atribuïbles. No confondre relació informativa i cobertura.
3. Preview autoritatiu i comanda idempotent auditada; locks compatibles amb emissors/liquidadors, relectura, rollback i recuperació postcommit. Projecció WEB/Intranet; historial i correccions.
4. Afegir selecció de línia, ID_PAG/curs, estat pendent de facturar/cobrar real i l'acció de confirmació només després de QA. Fer proves natives PHP, sessió/CSRF, revocació, MySQL8, HMAC HTTP DEV i proves de concurrència; verificar el manifest/release INTRA. Sense activar PRE/PROD.
