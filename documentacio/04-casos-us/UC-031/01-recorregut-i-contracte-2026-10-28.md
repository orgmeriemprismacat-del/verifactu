# UC-031 — Recorregut i contracte observable

**FOTOGRAFIA HISTÒRICA de main ebc252d5. SUPERADA PARCIALMENT PER la [implementació completa posterior](04-desenvolupament-complet-2026-10-28.md) a la mateixa PR #1392**, pel que fa a F-01/F-02/F-03/O-01, modes, certificat i recuperació. El text, el diagrama i les proves inicials es conserven per traçabilitat; no són el contracte actual de la candidata. [Evidència final separada](../../05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md).

Tall de desenvolupament: ebc252d5fbe687741405b14262c1feddb821b272. Aquesta és una revisió del codi integrat, no una descripció del hosting desplegat. La fitxa històrica UC-031 no s'ha promocionat en bloc.

## Finalitat, actors i fronteres

La variant implementada reconstrueix el registre perquè reflecteixi una factura expedida immutable correcta. Afegeix un nou RegistroAlta amb la mateixa identitat fiscal i nova posició de cadena. Si és incorrecta la factura o el snapshot mateix, correspon revisar el tractament a UC-074 i al seu executor adequat; aquesta via no resol el cas amb un UPDATE fiscal.

L'actor és una persona autenticada amb accés de lectura/edició de l'apartat de factures, rol d'aprovació i/o rol d'execució segons el pas. Els permisos del canal i els de SIF es comproven separadament. Per a l'entrada comuna s'afegeixen els permisos del cas fiscal UC-074. Una selecció de factura, un UUID, un paquet de continuació o una marca al navegador no acrediten una aprovació fiscal.

No es consumeix un número de factura nou, no es registra CHARGE/REFUND, no es crea saldo, no es modifica la matrícula ni s'emet una rectificativa R. Els processos UC-005/030/075, econòmics i acadèmics es conserven separats. Les causes jurídiques efectives continuen subjectes a la política i a la validació fiscal corresponent.

## Pàgines, entrades i consumidors

| Punt d'entrada del repositori | Pas i dependència |
|---|---|
| intranet/factura-tractament.php | Pantalla comuna de revisió. Carrega invoice-treatment-review.js, invoice-fiscal-case.js i el traspàs UC-076 segons flags |
| intranet/ajax/alumnes/sifCasFiscal.php | POST JSON, identitat actualitzada, permís d'edició, mateix origen i CSRF; InvoiceFiscalCaseClient signa la crida al cas SIF |
| sif/public/api/factures/classify-correction.php | Servei comú FiscalCorrectionCaseService/Source/Executor; REGISTRATION_SUBSANATION deriva a la font i writer UC-076 ja existents |
| intranet/ajax/alumnes/uc076-invoice-selection.php | Selecciona amb lectura autoritativa SIF; emet context opac de sessió lligat a actor/factura i protegeix operacions incertes |
| intranet/uc076-registre-subsanacio.php | GET sense dades a la URL o POST de navegació amb selection_id i CSRF. Mostra proposta/confirmacions/paquet de continuació |
| intranet/ajax/alumnes/uc076-registre-subsanacio.php | POST JSON, accés, CSRF, límit de mida i sessió; Uc076SubsanationWorkflow conserva l'estat de l'operació |
| intranet/SifInternalApiClient.php | manageFiscalRecordCorrection() reutilitza HMAC i construeix el camí fiscal dedicat |
| sif/public/api/factures/fiscal-record-correction.php | POST i contracte estricte; gates/tipus/causes, HMAC i FiscalSubsanationWorkflow per SUBSANACIO |
| sif/scripts/process-fiscal-record.php i CLI de subsanació | Via antiga denegada per defecte; no és alternativa operativa per esquivar el productor autoritzat |

Els camins PHP anteriors són fonts reals del repositori. El rewrite/DocumentRoot efectiu de cada hosting no s'ha comprovat. No es pressuposa que una carpeta parcial de canal sigui una release desplegada.

### Dependències d'identitat i càrrega

La pantalla obre LegacyInvoiceReadContext i el bootstrap inc/comprovarSessio.php; SifInvoiceReadContext revalida l'actor del canal. La sessió consulta l'usuari i els seus rols actuals, i els guards comproven la política d'accés/edició de l'apartat de factures. ConnexioWeb i ConnexioIntranet usen InvoiceReadDatabaseConnection amb connexions de lectura configurades per entorn. En PRE/PROD, IntranetIdentityEnvironment i Uc001ReadChannelGate exigeixen les aprovacions externes i pins de fonts; la seva preparació en codi no implica una configuració efectiva aprovada.

La deserialització acotada d'Intranet necessita que Intranet.php, IntranetProva.php i LegacyConnexioWeb.php es puguin carregar. Les 12 fonts del bootstrap inspeccionat existeixen a main i s'han verificat per blob. Els constructors de negoci legacy no s'executen en aquesta reconstrucció de sessió; no cal copiar la configuració parametres-connexio-web.php absent del tree ni reactivar connectors antics. La revisió de càrrega no qualifica els altres mètodes del monòlit, el xifrat històric de credencials, el login real ni la seguretat operativa del hosting. [Evidència acotada de dependències](../../05-proves-i-evidencies/UC-031/2026-10-28/bootstrap-dependencies.json).

## Proposta, aprovació i execució

1. El canal prepara la mateixa factura consultada, motiu, modalitat, explicació i evidència humana. La referència de l'operació es conserva per al replay. El servidor rebutja camps desconeguts i arbres AEAT aportats pel client.
2. preview_record rellegeix factura, últim registre i cua sota la transacció. Rebutja històriques/NO_VERIFACTU i fonts absents. FiscalSubsanationFrozenInvoiceSource verifica l'ALTA original: identitat, HASH_FACT, fiscal_snapshot i fiscal_snapshot_sha256, camps immutables de factura i identitat de l'emissor.
3. FiscalMapper reconstrueix els camps des d'aquell snapshot. No copia com a font fiscal l'error del registre anterior ni usa un perfil mutable. El validador comprova modalitat/estat i retorna proposta amb fingerprint.
4. approve_record exigeix rol, justificació i el mateix fingerprint. FiscalRecordUc074ApprovalService desa FISCAL_CORRECTION_CLASSIFIED amb actor, política, font, dades aprovades i referència idempotent.
5. execute_record rep factura i UUID d'aprovació. Recupera la comanda del servidor i revalida rols/causa vigents. FiscalRecordService cerca primer el resultat idempotent exacte; una clau amb contingut diferent no es reutilitza silenciosament.
6. Per a una operació nova, el writer comprova font/estat/evidència sota bloqueig. FiscalRecordRepository bloqueja fiscal_chain_state, genera ordre/hash/snapshot AEAT i valida XML/XSD locals. Registre, control, cadena, cua i event FISCAL_SUBSANATION_EXECUTED comparteixen transacció. Una fallada de persistència no es presenta com a èxit.
7. La resposta local QUEUED no acredita lliurament remot. La remissió, el ledger d'intents, la resposta, les incidències i les alertes pertanyen al recorregut UC-009/054/077.

## UML de seqüència del desenvolupament actual

```mermaid
sequenceDiagram
    actor U as Operadora
    participant I as Intranet
    participant S as SIF
    participant D as Persistència SIF
    participant Q as Worker AEAT
    U->>I: Revisar factura i preparar proposta
    I->>S: preview_record amb identitat signada
    S->>D: Bloquejar factura, registre i cua
    alt Font i estat compatibles
        S-->>I: Proposta i fingerprint
        U->>I: Confirmar aprovació
        I->>S: approve_record i evidència
        S->>D: Classificació immutable
        U->>I: Confirmar execució
        I->>S: execute_record amb UUID d'aprovació
        S->>D: Registre, control, cadena, cua i audit
        S-->>I: QUEUED o resultat reutilitzat
        Q->>D: Reclamar capçalera elegible
        Q->>D: Persistir resultat i incidents
    else REJECTED amb DEAD_LETTER
        S-->>I: Conflicte 409 abans de proposta
    end
    I->>S: get_record per recuperar resultat
    S-->>I: Estat local i estat AEAT separats
```

El diagrama no indica que s'hagi executat SOAP en aquesta auditoria. La branca de rebuig és F-01; el worker no pot saltar la capçalera bloquejada per arribar a una correcció posterior (F-02).

## Activitats de la pantalla i recuperació

```mermaid
flowchart TD
    A["Context de factura autoritzat"] --> B["Preparar i revisar proposta"]
    B --> C{"Font i estat compatibles?"}
    C -->|No| R["Revisió del cas i dependència"]
    C -->|Sí| D["Confirmar aprovació"]
    D --> E{"Resposta de l'aprovació?"}
    E -->|Perduda| F["APPROVAL_UNKNOWN"]
    F --> G["Repetir la mateixa aprovació"]
    G --> H["APPROVED_PENDING_EXECUTION"]
    E -->|Confirmada| H
    H --> J["Confirmar execució"]
    J --> K{"Resposta de l'execució?"}
    K -->|Perduda| L["EXECUTION_UNKNOWN"]
    L --> M["Consultar o repetir la mateixa operació"]
    M --> N["Resultat immutable recuperat"]
    K -->|Confirmada| N
    N --> P{"Estat de lliurament"}
    P -->|Pendent| W["QUEUED"]
    P -->|SENT| X["DELIVERED i resposta AEAT separada"]
    P -->|REVIEW o DEAD_LETTER| R
```

El canal desa l'estat incert i tanca duradorament la sessió abans de la crida d'escriptura. Les respostes antigues no poden sobreescriure una recuperació concurrent. El paquet de continuació conserva identitats; SIF torna a verificar l'aprovació real. get_record no aprova, no reenvia i continua disponible per als permisos de consulta del resultat encara que els flags d'escriptura estiguin OFF.

## Persistència, documents i notificacions

| Recurs | Efecte de la UC auditada |
|---|---|
| factura i factura_linia | Identitat i contingut fiscal preexistents preservats; la subsanació no crea factura nova |
| factura_registres | Registre SUBSANACIO additiu amb ordre, hash, snapshot i camps AEAT; l'anterior es conserva |
| factura_registre_control | Acció/modalitat, vincle precedent, hashes XML i correlació |
| fiscal_chain_state | Avanç serial de cadena i ordre dins del commit del writer |
| fiscal_queue | Nou job idempotent amb payload congelat; no és confirmació d'acceptació remota |
| sif_audit_event | Aprovació i execució correlacionades; el cas comú hi desa també el seu lifecycle |
| aeat_submission_attempt i evidències AEAT | Dependència del worker; intents/resultats remots separats de la creació local |
| Incidències, journal i alertes UC-077 | Creades pel recorregut de transport/resultat segons el seu contracte; el lliurament posterior no s'infereix de l'event |
| PDF/QR i SMTP | No hi ha emissió o reexpedició automàtica de factura/PDF/correu per crear aquesta subsanació. Les dependències documentals i alertes conserven els seus fluxos |

## Estats i variants observats

| Variant interna | Precondició codificada | Resultat/límit actual |
|---|---|---|
| SUBSANACION | ACCEPTED o ACCEPTED_WITH_ERRORS, cua SENT i intents positius | Creació local provada; mateix identificador, S/N |
| RECHAZO_PREVIO | Registre REJECTED | La font exigeix SENT, incompatible amb DEAD_LETTER actual. El factory genera S/S i el contrast d'alta inicial evidencia F-03 |
| SUBSANACION_RECHAZADA | Precedent SUBSANACIO i REJECTED | Mateix bloqueig de font; control intern S/S, sense certificat fiscal extern d'aquesta variant |
| SIN_REGISTRO_PREVIO | PENDING/PENDING/0 | Crea S/X; l'ALTA original continua primera a la cua. Observació O-01 pendent de reconciliació |
| REVIEW/PROCESSING o factura CANCELLED | Resultat incert/en procés o factura cancel·lada | Rebuig d'una correcció nova; no s'obren vies alternatives |

La política de 10/10 és font històrica integrada però la seva fila REJECTED → SENT no descriu el worker incorporat el 26/10. Aquesta revisió ho documenta; no reverteix UC-077 ni confon l'estat de cua amb l'estat fiscal.
