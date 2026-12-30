# DEC-INTRA-FAC036-UC023-ADMISSIO-2026-12-30-01 · Admissió i recuperació del terminal de transferència

**Encàrrec aprovat per Meriem, 30/12/2026:** «soluciona», després del retest real IDPAG 3000049 i PR #2838. Continuen vigents mode transitori, cap flag activat, cap salt de controls i contractes DEC-INTRA-MANUAL-TPV-UC023-DEV-2026-12-27-01, DEC-INTRA-FAC036-REVISIO-COMUNA-2026-12-30-01 i DEC-FRAC-2026-10-11-01. No s'aprova una nova regla de negoci ni el GO fiscal. FAC-036, UC023 (primera fracció i posterior).

## Incidència i correcció

El retest a DEV va obtenir proposta fiscal, PDF de mostra i correu de 56 €, però no botó terminal. La frase genèrica «Mode transitori: emissió i cobrament encara desactivats» no permet saber si falta admissió INTRA, PAY, compte, productor de snapshot o recuperació. No hi ha una prova dels valors efectius del hosting: cap flag es pressuposa desactivat. En el codi s'acredita addicionalment una discrepància: la sessió original només comprovava el flag local i el bit PAY, però el transport signat comprovava la pausa fiscal, fence i drenatge. Això podia reservar DISPATCHED abans d'una denegació local, deixant l'operadora sense reedició i amb un resultat falsament incert.

- PAY calcula els motius read-only de l'admissió de la primera transferència o LATER a partir dels mateixos requisits que ja controla el terminal; nom de clau i codis tancats, mai valors, IBAN, compte, credencials o dades de l'operadora. El bit executable conserva el mateix predicat de release, compte qualificat i productor comercial. No es canvien els controls de confirmació ni el propietari de diners/F1, permisos, connexions, fence, deduplicació, locks, fonts fiscals, hash, AEAT o postcommit.
- INTRA utilitza la comprovació local completa del mateix transport abans de conservar PREPARED i, de nou, abans de DISPATCHED. Respecta els àmbits UC023/LATER (també quan són distintos en PRE/PROD), l'actor, identificador exacte, selecció vigent, destinació i comanda original. No hi ha ampliació de gates ni canvi d'autorització.
- Si l'admissió local canvia entre els dos passos, només després de validar la mateixa proposta PREPARED es retorna UC023_NOT_DISPATCHED amb prova explícita de cap enviament/creació. El formulari resta editable per a una nova previsualització; qualsevol resultat desconegut, identificador diferent o pèrdua de resposta manté el bloqueig i recuperació del comandament original. No s'obre cap via de reemissió per un ACK incert.
- A pas 5, l'operadora veu els requisits concrets de PAY i INTRA. Si PAY encara usa la versió anterior, retorna un diagnòstic genèric explícit, sense inferir la configuració. Es conserva el resum unificat, la confirmació expressa de transferència i el correu de mostra. Només s'accepten codis allowlist; no s'envien empremtes, cos de la comanda o configuració privada al navegador.
- Alternativa descartada: forçar la disponibilitat, canviar o ignorar flags, inventar un codi de compte/recepció, accedir directament a una ruta d'escriptura o eliminar una reserva original. Si l'autorització canònica no està configurada, l'emissió no es pot provar honestament sense resoldre el requisit legítim; no es declara resolt el bloqueig físic només per aquesta PR.

## Traçabilitat i proves

PHP WASM: 54 comprovacions en `sif/tests/manual-workspace-uc023-admission-no-db.php` (cada gate, compte absent/invàlid, snapshot, LATER, entorn/pausa, sessió i actor, canvi de gate, no reserva fictícia, diferència LATER/UC023 a PRE). Sis lints PHP PASS i sintaxi JS PASS. Proves Node de factura manual: nou test d'avís i resultat exactes, 8 regressions prèvies PASS, Chromium físic SKIP (no executable); no MySQL, HTTP, FTP, SMTP ni TPV real. Cap flag activat fora de fixtures locals ni cap DDL/efecte fiscal.

**IMPLEMENTAT:** correcció de la discrepància i diagnòstic de l'admissió (candidat per main). **PROVAT:** unitari sense DB. **DEV:** retest de la nova versió pendent, no emissió ni cobrament final acreditats. **NO GO integral** fins a demostrar terminal, F1/CHARGE, saldo, ACK i cua/hash.

### FTP i retest DEV

Publicar primer PAY (privat, fora del DocumentRoot) a `htdocs/src/Service/`:
- ManualLinkedRuntime.php
- ManualWorkspaceUc023Command.php
- ManualWorkspaceLaterInstallmentPreview.php

Publicar INTRA a `htdocs/app/` i `htdocs/public/`:
- app/ManualLinkedRuntime.php
- app/ManualWorkspaceUc023Session.php
- app/ajax/facturacio/facturaManual.php
- public/js/facturacio-crear-factura-manual.js

No publicar tests, fitxers de configuració o documentació. Repetir la cerca i comprovació exactes IDPAG 3000049, referencia DEV-QA-3000049-20261230-56, sense registrar si es troba un rebut ja existent. Si no hi ha botó, facilitar els codis del nou avís o la línia `INTRA_UC023_ADMISSION_BLOCKED codes=...` (sense secrets); no modificar flags. Si i només si la proposta ofereix legítimament la comanda d'emissió després de la revisió, continuar la prova ja autoritzada de 56 € només DEV i contrastar número/UUID, CHARGE, assignació, saldo i estat de la projecció. No repetir si el resultat és incert.
