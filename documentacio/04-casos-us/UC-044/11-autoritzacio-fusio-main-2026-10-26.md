# UC-044 · Autorització de fusió i validació sobre main actual

**EXEC-UC044-2026-10-26-04.** La responsable indica expressament
«fusiona'l amb el main si esta implementada». Autoritza integrar el codi
implementat de l'UC-044; no autoritza desplegament, activació ni DDL del hosting.
La fusió es tramita a la [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329).
Aquest document registra la preparació i les proves prèvies; el SHA i l'estat
efectiu de fusió són els de la PR i del commit que GitHub incorpori a main.

## Reconciliació

- Font UC044: `75b89d23d81886e301f5793a71d0bd14c64bf62f`.
- Main de la comparació global: `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`, que inclou #1336.
- Commit de combinació local: `ddfc9ebdb` (main és el segon pare).
- Únic conflicte: registre de decisions. Tot el text de main es conserva
  com a prefix i s'afegeix l'històric UC044; cap entrada substituïda o perduda.
- Codi d'aplicació UC044 sense conflictes i byte-idèntic a la candidata
  anterior en els seus serveis/store/planner/UI. Main conserva les altres
  integracions; no es torna a importar la branca històrica #930.

**Avenç concurrent de main:** s'ha incorporat també
`688bbd7051c5f448f3a94c363bf317fbb64f0caa` (#1340/UC077), en el commit
`fb2b3ee86`. Es preserven els seus canvis AEAT/configuració/cua i decisions;
cap path runtime UC044 canvia. S'han repetit sobre aquesta combinació les
**138 proves focals i 12 del carregador, totes PASS**, amb 2.912 hashes estables.
La comparació global següent continua identificant el tall cf062bcf0: no es
presenta com una reexecució global posterior a UC077.
[Evidència de l'última reconciliació](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/latest-main-reconciliation.json).

La instrucció de fusió substitueix la limitació operativa anterior de mantenir
la candidata en DRAFT sense merge. Es conserva la separació entre integrar
codi i validar/desplegar al hosting. No canvia el contracte grup↔document ni
cap criteri fiscal. Les correccions de regressions #1337/#1338 es mantenen
en les seves branques; el resultat 3.271/93 d'aquella candidata no s'atribueix
a aquesta PR ni a main.

## Proves repetides sobre la combinació

**138 PASS / 0 FAIL focals**:

| Perímetre | PASS |
| --- | ---: |
| Política, manteniment, ACL, gates, diagnòstic, CLI, writer/planner | 108 |
| JS amb DOM/fetch/storage dobles | 10 |
| MySQL8.4, grants restringits, concurrència i HTTP/HMAC reals locals | 20 |

A més: **12 PASS del carregador**, 26 PHP amb sintaxi correcta, dos JS/CJS
amb `node --check` i workflow YAML parsejat. Els 2.900 fitxers de fonts
SIF/Intranet/esquemes WEB es mantenen durant les proves.

**Comparació global nova**, amb dues instàncies MySQL independents i la mateixa
versió PHP8.4.27/MySQL8.4.13 i col·lació utf8mb4_unicode_ci:

| Arbre | PASS | FAIL |
| --- | ---: | ---: |
| Main cf062bcf0 amb instrumentació de proves | 3.050 | 383 |
| Candidata reconciliada UC044 | 3.053 | 383 |

Conjunt exacte de fallades idèntic, zero fallades noves, cap mètode eliminat.
Les tres proves afegides de #1293 passen. El main antic no carregava tota la
suite en un procés únic: s'hi apliquen només quatre fitxers d'infraestructura
de prova idèntics als de la candidata, sense modificar codi d'aplicació.
La suite global encara retorna exit1; no s'atribueix un PASS global.

[Comparació, hashes, instrumentació i logs íntegres](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/comparison.json).
[PHP offline](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/offline.log),
[JS](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/ui.log),
[MySQL/HTTP](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/native.log),
[ordres](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/commands.txt).

## Controls remots i límits

Al head anterior, els dos jobs UC044 de GitHub Actions retornen failure amb
`steps=[]`; sense cap execució acreditada ni logs de passos. No hi ha reviews
ni fils de revisió oberts. La nova evidència local no es presenta com a verd
de CI. [Fotografia remota abans d'actualitzar la PR](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/github-before.json).
La fusió s'ha de fer pel mecanisme ordinari de GitHub i amb el SHA esperat,
sense desactivar comprovacions ni canviar proteccions.

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT sobre main actual.**
**Integració a main autoritzada expressament**, amb resultat efectiu traçat
a #1329. **HOSTING VERIFICAT / DESPLEGAT: NO.** Flags per defecte desactivats,
cap actuació a DEV/PRE/PRO de PrisMa, FTP, correu, banc o AEAT reals.
