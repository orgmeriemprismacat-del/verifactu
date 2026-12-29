# DEC-INTRA-CONSULTA-CERTIFICATS-VISOR-2026-12-28-01 — Paleta corporativa i visor de Consulta certificats

**Data:** 28/12/2026. **Estat:** ACORDADA. **Aprovació:** Meriem, captura DEV del certificat de finalització, petició de capçalera del blau corporatiu i formats centrats, proposta de millores i resposta explícita «aplica».

## Regla i abast

AL-007 i AL-026, exclusivament `#modalConsultaCertificat` de Consulta alumne. Aplicar tant a Inscripció com a Finalització:

- Capçalera #486aa9, títol blanc i creu blanca sense requadre; botons secundaris #f0f8ff, format seleccionat i descàrrega #486aa9. Els altres modals i el shell no canvien.
- Format i botons originals agrupats i centrats; amplades homogènies, etiquetes originals, selector de mida independent i adaptable. Previsualització nova o canvi de format comença a l'inici.
- Mida inicial ajustada a l'amplada (lectura còmoda), opcions «Ajusta a la finestra» per veure el full sencer i «Mida real». Només es modifica l'escala del visor; el document/PDF, imatge original i dades són intactes. Observacions de certificació visibles només si existeixen, preservant metadades de context. Peu fix, botó amb icona i estat «Generant PDF…» accessible, sense duplicar descàrregues.
- Conservar la font i propietari WEB, identificació exacta DNI/ID/format, elegibilitat, ACL READ/WRITE, CSRF, digest/revisió, CAS OBS CERT, resposta PDF i alternativa per desar el PDF rebut. Sense nous fluxos, DDL, llibreries, credencials, flags ni efectes econòmics.

**SUPERADA PARCIALMENT PER** aquesta decisió la regla cromàtica del modal Certificat (blau petroli i tancament quadrat blanc) de [DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01.md). La resta de la decisió i [shell comú](DEC-INTRA-SHELL-COMU-2026-12-25-01.md) es mantenen. Alternativa descartada: modificar la paleta transversal o les plantilles originals per guanyar paritat visual; alterar el contracte del servidor o repetir el POST per baixar el mateix PDF.

## Traçabilitat i estat

- DOCUMENTAT: aquesta decisió, registre i inventari AL-007/AL-026.
- IMPLEMENTAT: JS/CSS de `alumnes-mostrar-alumne` i versió coordinada a la pàgina PHP; proves focalitzades `academic-certificate-dev-static.test.cjs` i `academic-certificate-viewer-browser.test.cjs`. Integració via PR de la branca `fix/consulta-certificats-modal-polish-20261228`.
- PROVAT: Node sintaxi i 96 contractes estàtics PASS en executor; regressió de navegador preparada (Chromium local sense binari executable; CI del primer head 0ff4a97f: [run 52346620826](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/52346620826), runtime MySQL/Dompdf i navegador PASS (1280×813, 500×733 i 500×653); reconciliació de main posterior amb proves de PR). Suite compartida async-race falla abans del bloc de certificats a la disponibilitat de factures, reproduït en main base, no modificat aquí.
- VERIFICAT / DESPLEGAT: DEV real, PDF/OBS CERT amb els grants del hosting i desplegament pendents. No és autorització de desplegament ni activació. Promoure junts JS, CSS i pàgina PHP; proves de navegador amb fixture no equivalen a HTTP/MySQL DEV.

## Revalidació del main vigent (28/12/2026)

- **IMPLEMENTAT MAIN:** [#2644](https://github.com/orgmeriemprismacat-del/verifactu/pull/2644), commit de fusió `fe42d416ea2e545e5cf83f7e6b1a9a367676aedd`. Recontrastat sobre `4570f7b8a0449991452e809810dad8274e3cae42`: regles CSS específiques, codi i handlers del visor, cicle de vida/restriccions de certificats, servei/endpoint i versió coordinada d'actius preservats. No s'ha identificat cap canvi funcional o estètic de certificats a completar en aquest tall; recontrastades les regles i funcions del visor després de #2709/#2710 (main f69bb703). Sense tocar altres apartats.
- **PROVAT:** [CI del darrer canvi de Consulta alumne](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/52398635151) (`c422d3aee4a8751ed9dc7a3e09c126fe4628d9a8`, #2705): 96/96 contractes, 49/49 lògica acadèmica, 72/72 MySQL real aïllat i PDF original, Chromium PASS a 1280×813, 500×733 i 500×653. La prova compartida falla a `consulta-alumne-async-race.test.cjs:546` per la ruta de factures, no el visor de certificats. El grup focal de certificats és verd; no es declara la CI global verda.
- **Cobertura nova:** Chromium headless limitava la finestra nominal de 360 px a 500 px. La regressió de visor utilitza iframes amb viewport real de 360×640 i 320×640, verifica les dimensions, observacions presents/absents i que els tres controls de descàrrega no surtin del peu quan apareix l'alternativa de desament. [CI #2708, run 52400210840](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/52400210840): PASS 1280×813, 500×733, 360×640 i 320×640, inclosos els controls del peu; no s'han afegit dependències ni canviat les operacions del servidor.
- **DEV:** [auditoria #2654](DEC-INTRA-CONSULTA-ALUMNE-AUDITORIA-DEV-2026-12-28-01.md) acredita que es carregava la previsualització real d'Inscripció en la versió anterior dels actius. Nova consulta a DEV amb 401 (sessió caducada/no iniciada); no s'ha acreditat cap nova versió desplegada ni descàrrega real. No s'ha modificat cap registre d'alumnat.

### Acceptació que queda pendent d'entorn

Promoure junts els fitxers CSS/JS/pàgina i les dependències del runtime prèviament revisades segons el procediment DEV existent. Comprovar amb sessió QA: certificats d'inscripció de curs futur/actiu, finals amb Digital/Paper/Sobre, jornada, estat no elegible, observacions només si existeixen i permís de lectura/escriptura. Contrastar el motor PDF, escriptor WEB dedicat i permisos efectius amb el diagnòstic privat de només lectura `php intranet/tests/test-academic-certificate-dev-readiness.php --read-only-dev`; no activar flags. Amb una matrícula de prova autoritzada, comprovar la descàrrega real i una única anotació D/P/I a `OBS CERT` (Sobre no escriu); la previsualització sola no escriu i el desament del PDF rebut no repeteix el POST. Si falla, conservar missatge d'error/referència i verificar la fase real sense fer bypass. Validació PRE/PROD i desplegament NO GO fins evidència pròpia.

**Actualització 29/12/2026:** revalidació amb main `912ce57d8ba639752f406c07f70dcfc203cb882f`. CSS i funcions específiques de certificat intactes; conciliació limitada al seguiment i test de #2708. [CI del head reconciliat](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/52400899684): runtime i Chromium PASS; la navegació compartida manté una fallada aliena al certificat. Cap fitxer de runtime ni dada real modificada en aquesta PR. DEV pendent d'accés i acceptació.
