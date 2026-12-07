# UC-058 — Decisions aprovades: lot limitat i rebut històric

> **REVALIDACIÓ 24/10/2026 `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`:** productor i worker CURS ja estan integrats selectivament a main; **SUPERADA PER aquesta revalidació** la frase històrica de sota «només en branca». Les decisions segueixen acordades, i la seva inclusió al registre es proposa en #1221. Les regressions noves i proves d'entorn **NO EXECUTADES** per #1239; no s'ha fet enviament ni desplegament.

**16/10/2026. Font:** resposta expressa de Meriem a les dues preguntes de comportament en aquest xat: «Informar i continuar» i «Foto del cobrament». **Candidata única:** #969, continuació de `e1f8920c244178f03306d49d6a3e8ec50f52c924`; main contrastat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.

Les decisions es registren al registre canònic dins el mateix canvi. Estan ACORDADES, però codi i registre encara només EN BRANCA; no s'han integrat a main.

## DEC-UC058-BATCH-PRECLAIM-2026-10-16-01

**Regla aprovada:** si un PENDING falla abans de preparar el correu/reclamar el missatge, informar de l'error i continuar amb els següents dins d'un lot limitat. La fila fallida continua PENDING, amb NEXT_ATTEMPT_AT intacte i sense intent nou. No convertir-la en FAILED, SENT o CANCELLED ni ajornar-la per iniciativa del worker.

**Implementació:** sense UUID explícit, el CLI fa una selecció fixada de com a màxim **20** PENDING vençuts CURS, ordenats per CREATED_AT/ID. Cada UUID s'intenta un cop com a màxim dins aquesta invocació. L'error preclaim es registra al log de classe d'excepció i al resultat JSON per UUID (PRECLAIM_FAILED), i es continua amb el següent. El lot acaba amb BATCH_COMPLETED, recompte selected/processed/failed i sortida no-zero si hi ha fallades. «COMPLETED» indica que s'ha recorregut el lot, no que tots els correus s'hagin enviat.

Amb UUID explícit, conserva la sortida individual; no es processen altres missatges. Amb --dry-run també es pot inspeccionar el lot sense intents/SMTP. Una fila invàlida no es torna a seleccionar durant la mateixa invocació.

**Frontera conservadora:** abans d'entrar a claim s'estableix claimAttempted. Qualsevol error des d'aquesta frontera atura el lot (BATCH_STOPPED); no es fa retry de SENDING. Un claim que retorna should_send=false amb estat observat pot continuar perquè no s'ha enviat. Aquesta implementació no amplia cap política de reintent postclaim ni de conciliació SMTP.

**Alternativa descartada per Meriem:** aturar sempre el lot en el primer error preclaim. **Límit:** no hi ha quarantena persistent ni cursors entre execucions. Si les primeres 20 files són invàlides, no es garanteix accedir automàticament a la vint-i-unena: s'informa i cal intervenció/UUID explícit. No s'amaga aquest límit ni s'alteren files per esquivar-lo.

## DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02

**Regla aprovada:** el correu del primer cobrament conserva la fotografia persistent d'aquell cobrament encara que hi hagi un segon pagament abans de l'enviament. No es recalcula el saldo amb dades del moment d'enviar.

El replay candidat de CoursePaymentNotificationService conserva els quatre camps acumulatius persistits (confirmed_amount, projected_payment, remaining_after, payment_status); el repositori continua comprovant estrictament la resta d'identitat/import del rebut. No s'ha relaxat aquesta verificació ni s'ha creat un altre cobrament.

**Text HTML i text pla v1 aclarits:** «Just després d’aquest cobrament...» i avís que el rebut pot no reflectir el saldo actual. És una correcció expressament aprovada de la presentació històrica del mateix contracte v1; no canvia l'esquema de payload, imports, destinataris, UUID ni estats. No es reescriu cap PAYLOAD_JSON, ni es reenvia cap SENT/SENDING. El guard continua admetent només v1.

**Exemple:** rebut 10 € amb pendent 90 €, seguit d'un segon cobrament de 90 € abans d'enviar el primer. El primer correu continua mostrant 90 € pendents **just després del primer cobrament**, amb l'avís històric; no afirma que siguin el deute actual.

**Alternativa descartada per Meriem:** consultar i presentar el saldo vigent en enviar, que requeriria separar el rebut immutable d'una informació actualitzada de saldo.

## Recorregut implementat

```mermaid
flowchart TD
    A["CLI: UUID o lot de 20"] --> B["Llegir fila SIF"]
    B --> C{"Estat terminal?"}
    C -->|Sí| D["Retornar estat sense WEB/SMTP"]
    C -->|No| E["Validar v1, entorn, destinatari i plantilla"]
    E -->|Error preclaim| F["Informar; PENDING intacte; següent UUID"]
    E -->|Dry-run| G["DRY_RUN_READY; següent UUID"]
    E -->|Enviament| H["Claim transaccional"]
    H --> I["SMTP i complete"]
    H -->|Excepció| J["Aturar lot; revisió"]
    I -->|Error o ambigu| J
```

Un estat terminal observat, o un claim sense permís d'enviar, no equival a lliurament nou. No existeix transacció distribuïda entre SIF/WEB/SMTP i no s'ha afegit cap escriptura fiscal.

## Fitxers i verificació

- `sif/scripts/process-course-notification-outbox.php`: selecció bounded, orquestrador de lot, funció individual sense exit propi, missatges històrics; conserva guards, claim, transport i complete.
- `sif/tests/Contract/uc058-course-preclaim-pure.php`: contracte estructural adaptat als retorns individuals i a la política.
- `sif/tests/run-uc058-worker-preflight-pure.php`: fixture PDO/config aïllada ampliada per selector/filera i PHPMailer sintètic sense socket. Nous casos: primer PENDING invàlid i segon vàlid en dry-run; excepció a claim que atura abans del segon; lot buit.
- Registre, README de scripts i README UC actualitzats amb aquestes decisions.

**Revisió estàtica / comprovacions textuals JS:** ordre dels guards i del claim preservat; una sola crida send/claim; selector LIMIT 20; cap canvi d'estat dins el camí d'error preclaim. No equival a execució PHP.

**NO EXECUTAT per ajornament vigent:** PHP/lint/runners, MySQL, dos workers, SMTP, PDF, Redsys, AEAT, E2E i hosting. La fixture sintètica no contactarà SMTP quan s'executi: tots els mètodes de transport són dobles i send és una sentinella. No hereta secrets de l'entorn.

**SUPERADES PER les dues decisions:** les notes de «pendent de decisió de backlog» i «pendent de validació funcional de fotografia històrica» dels dossiers anteriors, només per a aquest abast CURS. No es resol amb això el transport GRUP/PACK/REGAL, la finestra postcommit REGAL ni la cobertura del panell.

**Estat:** les dues decisions ACORDADES i IMPLEMENTADES EN #969; PROVES D'EXECUCIÓ PENDENTS; no integrat/desplegat. UC-058 global continua PARCIAL per dependències i proves. Cap merge, desplegament, FTP, DDL ni flag.

**Comprovacions executades abans de publicar (JS/V8): PASS** de l'ordre de guards, dry-run sense transport, una sola crida send/claim, funció individual sense exit/echo propi, lot limitat i parada conservadora, dos renderitzadors amb avís històric i IDs de decisió presents al registre. No s'ha executat PHP.
