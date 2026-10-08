# UC-009 · Prova externa AEAT amb certificat i porta de declaració responsable

**Data de preparació:** 2026-10-04  
**Revalidació runtime:** 2026-10-08  
**Entorn objectiu:** preproducció / servei extern de proves AEAT  
**Estat actual:** **PENDENT D'EXECUCIÓ AL SERVIDOR DE PREPRODUCCIÓ**  
**Declaració responsable:** **BORRADOR — NO SUSCRIBIR**

## Objectiu

Executar un enviament real contra el servei extern de proves de l'AEAT amb el
certificat que utilitzarà el worker, conservar la traça completa i
correlacionar-la amb la BD SIF sense exposar secrets ni dades fiscals al
repositori.

Aquesta prova és una condició necessària per retirar el bloqueig documental,
però no substitueix la resta de punts del «Control previo a la suscripción» de
la declaració responsable.

## Abans d'enviar

1. Desplegar el commit candidat a preproducció.
2. Aplicar les migracions pendents sobre la BD SIF de preproducció.
3. Configurar fora del repositori/webroot:
   - `SIF_ENV=preproduction`;
   - `SIF_AEAT_MODE=test`;
   - `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD`;
   - `SIF_ISSUER_NIF`, `SIF_ISSUER_NAME`;
   - `SIF_AEAT_SYSTEM_PRODUCER_NIF`, `SIF_AEAT_SYSTEM_PRODUCER_NAME`;
   - `SIF_AEAT_SYSTEM_NAME`, `SIF_AEAT_SYSTEM_ID`,
     `SIF_AEAT_SYSTEM_VERSION`, `SIF_AEAT_INSTALLATION_ID`;
   - `SIF_AEAT_CERT_PATH`, `SIF_AEAT_CERT_PASSWORD`;
   - `SIF_AEAT_ENDPOINT` apuntant exclusivament al servei de proves;
   - `SIF_AEAT_EVIDENCE_DIR` privat.
4. Confirmar que el P12 i el directori d'evidències no són accessibles des del
   webroot ni per altres usuaris del sistema.
5. Preparar un únic registre fiscal de prova controlat a la cua.

## Execució

Guardar les sortides operatives en un directori privat separat de l'intent:

```text
php sif/scripts/preflight-aeat-worker.php > /RUTA_PRIVADA/qualification/preflight.json
```

Només continuar si `ready_to_send=true`, `ok=true`, `schema.ready=true`, `checks.declared_invoice_scope_valid=true` i no hi ha alertes. Amb la decisió `DEC-AEAT-F3-2026-10-04` vigent, qualsevol F3 és NO-GO abans de xarxa.

```text
php sif/scripts/run-aeat-worker.php --send-test > /RUTA_PRIVADA/qualification/worker-result.json
```

El transport ha de crear automàticament, dins
`SIF_AEAT_EVIDENCE_DIR/<EVIDENCE_ID>/`:

- `request.xml`;
- `request.json` amb hash de petició i fingerprint no secret del certificat;
- `response.xml`;
- `response.json` amb HTTP i hash de resposta;
- `failure.json`, només si correspon.

El **CSV (Código Seguro de Verificación)** retornat per l'AEAT queda dins la
resposta XML i es persisteix també a
`aeat_submission_attempt.RESPONSE_CSV` i a la projecció de cua quan existeix.

## Verificació d'integritat

Obtenir l'`EVIDENCE_ID` de l'intent correlacionat a
`aeat_submission_attempt` i executar:

```text
php sif/scripts/verify-aeat-evidence.php \
  --directory=/RUTA_PRIVADA/aeat-evidence \
  --attempt=<EVIDENCE_ID>
```

Resultat mínim esperat per a una alta normal candidata a GO:

- `integrity_ok=true`;
- `state=RESPONSE_RECORDED`;
- HTTP 200 ancorat a l'intent;
- `aeat_submission_attempt.ENVIRONMENT=preproduction`;
- `aeat_submission_attempt.RELEASE_ID IS NULL`;
- `aeat_submission_attempt.STATUS=ACCEPTED`;
- `fiscal_queue.STATUS=SENT`;
- CSV real, si el servei el retorna;
- hash de `request.xml` coherent amb el snapshot fiscal immutable;
- hash de `response.xml` coherent amb l'ancoratge de BD;
- cap reenviament duplicat;
- cap secret/certificat inclòs als logs o evidències versionades.

`ACCEPTED_WITH_ERRORS`, `REJECTED`, timeout, SOAP fault, error de certificat,
`REVIEW` o divergència de hash impliquen **NO-GO** i mantenen la declaració
en BORRADOR fins a resolució i nova evidència.

## Expedient que s'ha de conservar

En custòdia privada:

- XML request i response complets;
- JSON de metadades i hashes;
- CSV/estat retornat;
- resultat del preflight;
- resultat del worker;
- resultat del verificador;
- consulta/export de la fila `aeat_submission_attempt` i de la cua;
- versió/commit desplegat;
- data/hora UTC i operador;
- fingerprint SHA-256 del certificat, mai la clau ni la contrasenya.

Al repositori només s'ha d'afegir un resum anonimitzat amb IDs tècnics,
hashes, estat, commit i resultat GO/NO-GO. No versionar XML fiscal real.

## Porta per a la declaració responsable

No canviar
`documentacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`
mentre falti aquesta evidència o qualsevol altre bloqueig del seu
«Control previo a la suscripción».

Quan la prova real sigui satisfactòria i la resta de controls estiguin
tancats, la declaració pot passar de:

`BORRADOR DE LA VERSIÓN CANDIDATA 1.0.0. NO SUSCRIBIR TODAVÍA`

a una **versió candidata susceptible de signatura**, mantenint data, versió,
commit desplegat i referència explícita a l'expedient d'evidències. El canvi
documental no s'ha d'automatitzar des del worker: és una decisió de release
posterior a la revisió de l'expedient.

## Estat d'aquesta preparació

El repositori conté el worker, preflight, persistència d'intents,
`EvidenceStore` i verificador necessaris. L'execució externa ha de fer-se al
servidor de preproducció que té accés autoritzat al P12 i a la BD. Fins que
aquesta execució existeixi i sigui revisada, el resultat és **NO-GO
documental**.

## Gates incorporats a la revalidació 08/10

Abans d'executar el SOAP TEST, el runtime candidat ha de demostrar també:

- `MigrationRunner::inspect()` completament verd;
- `InvoiceTypeCoverageAuditService` amb `f3_absent=true`;
- `ready_to_send=true` només després de tots els gates operatius;
- l'intent TEST queda amb `ENVIRONMENT=preproduction` i `RELEASE_ID=NULL`;
- errors inesperats del preflight es conserven redactats, sense SQL, paths ni secrets;
- el panell web ha de coincidir: `schema_ready=true` i `declared_invoice_scope_valid=true`.

Aquesta revalidació no converteix el document en evidència executada: continua **PENDENT D'EXECUCIÓ AL SERVIDOR DE PREPRODUCCIÓ**.
