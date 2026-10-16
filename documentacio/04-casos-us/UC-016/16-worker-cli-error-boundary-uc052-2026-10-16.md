# UC-052 / UC-016 — frontera d'error de la CLI del worker (16/10/2026)

## Procedència i no competència
Continuació expressa de Meriem per acabar d'implementar UC-052.
Main revisat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
Candidata propietària única del wiring GRUP: #976, abans `80818ba7fbb5dbbacdeca8e2db72b7f795b9d79f`; script blob `17cc36476afbdb97685502893b78b419cbc07ad3`.
S'ha identificat aquesta candidata per les seves rutes i contingut, no només per la descripció. #882 continua com a font històrica oberta, no com una segona candidata per promocionar el mateix script.
El defecte C02 documentat a #919 es resol **directament a #976**: no es copia ni desenvolupa una implementació competidora del worker a #919. Cap merge/rebase, política fiscal nova, mudança de snapshot o promoció de codi-drive/original.

## Canvi acotat
`sif/scripts/process-redsys-callback-queue.php`:
- parser complet, duplicats, worker-id, limit i DS_ORDER es validen abans d'autoload/config;
- autoload, configuració, connexions i runtime comparteixen el mateix try/catch;
- qualsevol Throwable retorna `{"ok":false,"error":"REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED"}` i exit 1, sense missatge cru;
- guard de producció preservat abans de connexions, amb la mateixa configuració i missatge de refús;
- wiring GRUP/outbox, CURS/PACK/REGAL/USOC, deute de baixa, límits, classifier, recompte terminal i màxim 5 **preservats**. No s'introdueix fallback PROCESSED.

L'error constant indica fallada d'execució, **no absència d'efectes**: en un lot poden haver-se completat jobs anteriors. Diagnosticar per ordre/job i reprendre només el camí idempotent; no repetir cobrament bancari ni reconstruir una factura per aquest error.

## Prova executable
Nou `sif/tests/run-uc052-worker-cli-errors-no-db.php`: executa el fitxer real copiat a una fixture privada, amb autoload/config/fàbriques falsos; mai config real ni PDO.
12 casos: cinc rebuigs abans d'arrencada, excepcions en bootstrap/config/connexió SIF/connexió WEB/construcció, producció denegada abans de connexió i opt-in de producció **només simulat al procés de test** amb error sanititzat. Un probe acredita cada punt d'injecció. No s'imprimeixen missatges capturats ni marcadors, només resultat/booleans.
- Baseline #976 script `17cc36476afbdb97685502893b78b419cbc07ad3`: **1 PASS / 11 FAIL**, exit 1. Cinc rebuigs carregaven autoload i sis exceptions exposaven el marcador.
- Candidat final `8d05b39845751d936058ed3b21fbce33f5613c08`: **12 PASS / 0 FAIL**, exit 0. Bootstrap/config ja no acaben en 255; totes les excepcions injectades es capturen i retornen exit 1/JSON sanititzat.
- Runner blob `c4d708b575a68da6143073b52dfab89776167e85`; dos lint PHP PASS; PHP CLI **8.3.6**.
- Workflow existent `uc016-grup-integracio-pura.yml` ampliat additivament amb trigger, lint i execució del runner. YAML estructural PASS; CI remota no executada/acreditada en aquesta sessió.

Reexecució conjunta local de la continuació UC-052: health 20 + inspect 20 + errors diagnòstics 8 + ingress/reaper PDO simulat main 8 + CLI worker 12 = **68 PASS / 0 FAIL**. No és E2E ni prova d'InnoDB, ni d'assentaments fiscals.

## Dependències revalidades
- #919: diagnòstics/inspecció/preflight propis, head `29b989ccc7ea2084a5a34fed02bbfdbaf207c914`.
- #994: contracte de resultat normalitzat abans de PROCESSED, head `c29095f811817ed5921eeee211eb4f5f0a09a8c2`, worker blob `9ed38792d5c23dbac187b4b8b2e27320b38388e6`. S'ha llegit `completedWorkerResult`: conserva status fiscal com fiscal_status i aplica el mateix classifier de la CLI. És implementació en branca, no main; no es duplica aquí.
- La correcció del script no substitueix #994 ni certifica cada handler de venda o les seves projeccions/documents/correus.

**SUPERADA PARCIALMENT PER aquesta correcció:** C02 com a falta d'implementació a la documentació d'UC-052; continua pendent **integració** de #976. Els SHA i FAIL anteriors es conserven com a història.
**IMPLEMENTAT/PROVAT LOCALMENT:** aquesta frontera de CLI a la candidata propietària.
**NO EXECUTAT/AJORNAT:** MySQL, dos workers reals, Redsys, HTTP, hosting, SMTP, PDF/QR, AEAT i CI remota. No s'ha enviat cap correu ni executat operació econòmica.
**DESPLEGAT/INTEGRAT A MAIN:** NO. Cap FTP, migració, activació de flags real, merge ni reexecució manual de CI.
