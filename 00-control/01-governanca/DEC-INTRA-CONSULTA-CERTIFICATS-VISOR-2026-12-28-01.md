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
