# UC-107/26 · Consolidació integrada de cinc enduriments de codi

**Tall verificat:** 17/10/2026, `main@351da1106a574a1b342a66ea3291dc6c49d17500`. **Abast:** exclusivament el recorregut UC-107 i les dependències tècniques de l'alta, el comprovant V2 i la recuperació. No equival a aprovació operativa.

## Estats verificats a GitHub

Les següents cinc PR estan **CLOSED / MERGED**. Els seus commits formen part de la seqüència de `main` i els cinc fitxers executius s'han llegit des del commit final, no només de les branques:

| PR | Merge commit de main | Canvi integrat |
| --- | --- | --- |
| [#1088](https://github.com/orgmeriemprismacat-del/verifactu/pull/1088) | `4935cb05dd166aea32b824eb8ad06f4f227394a6` | Denegació de secret HMAC en blanc a emissor/verificador del broker |
| [#1095](https://github.com/orgmeriemprismacat-del/verifactu/pull/1095) | `ac3558285aa6c37c4125fd9b18f0358f644b980f` | Lock canònic amb valors SQL acadèmics originals, evitant alteració del predicat en collation sensible |
| [#1100](https://github.com/orgmeriemprismacat-del/verifactu/pull/1100) | `3b1f78a1ce1bd832d1c7702a83570335a4ae4eda` | `mysqli_stmt::fetch()` `false` no equival a EOF `null`; InnoDB metadata incerta denegada |
| [#1103](https://github.com/orgmeriemprismacat-del/verifactu/pull/1103) | `2f9595d5f77aeb55468900feb6ac305a15f45fd9` | La clau mestra AES-GCM només de blancs queda denegada per emissor i lector V2 |
| [#1107](https://github.com/orgmeriemprismacat-del/verifactu/pull/1107) | `351da1106a574a1b342a66ea3291dc6c49d17500` | El client privat no envia el POST HMAC si `curl_setopt_array()` falla |

**SUPERADA PER aquestes fusions:** qualsevol afirmació a les fotografies històriques UC107/21–25 o al README que les presenta com a «només en branca», «draft», «sense merge» o «candidat no integrat». Els baselines inicials, el defecte original, els SHA font i els resultats de prova històrics es conserven als dossiers, però **no expressen l'estat vigent d'integració**.

## Frontera de matrícula i comprovant

A `main` ja constaven per #937/#1008/#1011/#1024/#1034/#1047/#1053/#1054/#1055/#1056/#1080 les vies d'alta **CURS / USOC / TALLER / PACK / GRUP**, lock acadèmic, rebuts/reintents, IDPAG compartit legítim, confirmació V2 AEAD, recuperació HMAC per Secretaria i portal i vinculació Moodle `VERIFIED`. La regla **ACORDADA** no canvia: `DNI + CURS + ANY + MES`, `INSC CURS` en `('0','1')`, és duplicat segons les equivalències de la BD WEB; no es compara per email, pagador, IDPAG o username Moodle.

La renovació d'un comprovant V1 no el revalida com a CBC; es genera un **V2 nou del mateix ID de matrícula** després d'autenticació humana o vinculació Moodle `VERIFIED`, amb registre auditat. No es crea una segona matrícula, IDPAG, SMTP, cobrament, factura, ni registre AEAT. L'emissió real continua subjecta a flag, secrets, DDL, permisos, identitats verificades i configuració d'entorns.

## Proves i graus d'evidència — no confondre

| Increment | Execució acreditada prèvia sobre blobs exactes | Limitació |
| --- | --- | --- |
| #1088 | PHP natiu sintètic **15/15 PASS**, 2 lints | No HMAC/HTTPS real |
| #1095 | PHP natiu sintètic **16/16 PASS**, 2 lints; reproducció RED sobre el blob vell | No collation/concorrència MySQL real |
| #1100 | **11/11** en model de la lògica PHP i RED anterior; test complet amb fake mysqli **preparat, NO executat en checkout complet** | No declarar el test natiu complet PASS |
| #1103 | PHP natiu sintètic **29/29 + 32/32 = 61/61 PASS**, 3 lints, inclòs test AEAD V2 preexistent | No secrets reals ni PAY HTTP |
| #1107 | PHP natiu sintètic **33/33 PASS**, 4 lints; RED anterior | cURL fake, no xarxa real |

GitHub Actions dels SHA examinats informa de `failure` i jobs amb `steps=[]`: **no hi ha cap execució de passos acreditada ni CI verda**; tampoc això prova per si sol una fallada funcional dels PHP. Aquests PASS offline **no** converteixen en executades les 17 proves `UC107-FIN-01..17`.

## Persistència, propietaris i operació

- **Implementat a main:** els cinc escriptors WEB canònics i els cinc enduriments esmentats. Codi disponible al repositori, **no pas desplegat**.
- **Preparat, no aplicat:** DDL WEB de `idpag_sequence`, `course_enrollment_attempt_journal`, `uc107_enrollment_receipt`, `uc107_confirmation_reissue_audit` i `uc106_campus_enrollment_binding`. No s'han validat els motors/grants/índexs físics ni els comptes Moodle `VERIFIED` reals.
- **En altres fronts:** canvi de curs per Intranet (UC-006) i bescanvi REGAL (UC-017/018; [#837](https://github.com/orgmeriemprismacat-del/verifactu/pull/837) aparcada) no queden certificats per aquests merges. No s'han tocat ni se n'ha activat cap escriptor.
- **Diferit expressament:** proves `UC107-FIN-01..17`, MySQL/concorrència, HTTP/TLS/Moodle, SMTP, Redsys, AEAT, cookies/fragments, conciliació operativa i E2E. [Matriu de proves ajornades](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md).
- **Cap operació d'entorn d'aquest lot:** no FTP, deploy, DDL, dada personal real, flags, secrets, pagaments, correus ni migracions.

**Conclusió:** **UC-107 · CODI PRINCIPAL I ELS CINC ENDURIMENTS INTEGRATS / VERIFICACIÓ D'ENTORN PENDENT / NO-GO OPERATIU.** La integració de codi no autoritza desplegament ni aixeca l'ajornament de la bateria final.
