# Consolidació de l'inventari UC i l'auditoria WEB/PAY/SIF — 13/10/2026

## Abast i procedència

Continuació de DEC-PR-HYGIENE-2026-10-12-01, autoritzada per «continua unint prs». Base main `9ec6b20a315cc77b954e1fe9212b1cfe3375e53d`. Fonts #768 (`abf79e18f5dd45dbaa1294ff9874366734cf66d4`) i #773 (`a37f71f9626226b60b0b4fe7501e7bbe91d4f4db`).

Es reuneixen dos lliurables documentals relacionats: inventari estructural del catàleg i auditoria de pagament. **13 blobs nous es preserven exactament**, incloent el generador i els snapshots; les dues insercions als README s'apliquen sobre main, conservant el seu contingut i afegint avisos de vigència. El [manifest](2026-10-13-consolidacio-inventari-auditoria-768-773-manifest.json) enumera cada font. Cap fitxer existent es reemplaça per una versió històrica.

## Fotografies històriques, no estat actual

- [Inventari UC](../03-inventaris/reconciliacio-uc-2026-10-12/README.md): tall `5c9a822f812c1920b8d4e8e03aac16d19d013d76`; 142 IDs, 239 pantalles físiques i 192 entrades conceptuals. Els recomptes de PR, dossiers i decisions són els d'aquell tall.
- [Auditoria de pagament](2026-10-12-main-web-pay-sif-redsys-vespre.md): bases `07d060cd6e47a56bca0bc4ca341936259296e9cd` i `b70bad733553e75cd5426c71c8853b09d164412d`. El text «PHP absent» descriu aquell entorn, no l'entorn actual.
- Els PASS guardats als documents són evidència de les sessions originals; aquesta consolidació no els reexecuta ni els transforma en proves de negoci actuals.
- Alguns enllaços de l'auditoria #773 a `../../sif/` i `../../web/` tenen profunditat incorrecta des de `00-control/04-auditories/`. Es preserva el blob original per traça; per llegir el codi al tall observat utilitzar [SIF](https://github.com/orgmeriemprismacat-del/verifactu/tree/9ec6b20a315cc77b954e1fe9212b1cfe3375e53d/sif) i [WEB](https://github.com/orgmeriemprismacat-del/verifactu/tree/9ec6b20a315cc77b954e1fe9212b1cfe3375e53d/web). Cap referència de línia antiga es considera actual.

## Vigència parcial de les troballes WPS

Estats GitHub i ascendència comprovats el 13/10/2026 contra la base main indicada. No és una nova auditoria exhaustiva del codi ni una certificació E2E.

| Troballa històrica | Fet posterior comprovat | Pendent que es conserva |
|---|---|---|
| WPS-01 TALLER | #753 i #797 MERGED, merges avantpassats de main: hardening i custòdia de callback per revisió | Migració SIF i qualificació d'entorn; no presentar el callback com assentament automàtic operatiu |
| WPS-02 factura CURS prèvia | Candidata #812 OPEN/DRAFT, reuneix #785/#803 via #811 | Codi encara fora de main; staging/retries, famílies transformades, MySQL i circuit complet |
| WPS-03 projecció CURS | Candidata #812 OPEN/DRAFT, reuneix #787/#789 via #810 | Codi encara fora de main; concurrència real amb dues connexions i altres escriptors |
| WPS-04 precisió fiscal | #783 MERGED, merge avantpassat de main | Compatibilitat de productors, escales no monetàries i validació fiscal; no afirmar que el defecte antic roman íntegrament igual |
| WPS-05 pagador PACK/GRUP | #788 MERGED, merge avantpassat de main; incorpora pagador declarat del checkout | Flags OFF, múltiples receptors/variants i E2E pendents; #806 conserva treball PACK actiu |
| WPS-06 confirmació REGAL | #777 i #804 MERGED, merges avantpassats de main; #761/#767 CLOSED/UNMERGED | Configuració, drenatge, hosting, callbacks, fiscalitat i activació pendents; no repetir que la confirmació manca de codi integrat |

La revocació #747 també consta MERGED i avantpassada de main; no usar el seu estat OPEN del snapshot com a fet actual. La integració UC-001 #809 consta MERGED. La presència d'un merge acredita incorporació Git, no desplegament ni superació dels pendents.

## Verificació d'aquesta consolidació

Executat en aquesta sessió: Node v24.19.0, `node --check` del generador PASS; parseig dels set JSON PASS; 142 IDs únics, 129 numèrics +13 variants, 239 pantalles +192 entrades conceptuals contrastats amb els JSON preservats. Metadades dels 13 blobs font obtingudes i absència d'aquestes rutes a main comprovada.

No reexecutat: generador complet (requereix checkout i objectes dels talls històrics), 402 hashes de l'auditoria original, revisió semàntica de 142 UC, PHP/MySQL/HTTP/E2E/hosting. No s'aplica DDL, s'activen flags, s'envien correus o s'executen pagaments.

DOCUMENTAT: dossier, vigència i manifest. IMPLEMENTAT: unió documental i generador preservat a candidata. PROVAT: sintaxi/parseig/comptatges, no circuits de negoci. VERIFICAT: hashes i ascendència Git. DESPLEGAT: no. Candidata DRAFT per revisió semàntica, sense nova decisió funcional/fiscal.

Les fonts es poden tancar administrativament només després de verificar els 13 blobs a la candidata i els heads/branches originals. Es conserven branques, commits i tots els requisits; cap tancament significa que les UC o troballes estiguin resoltes.
