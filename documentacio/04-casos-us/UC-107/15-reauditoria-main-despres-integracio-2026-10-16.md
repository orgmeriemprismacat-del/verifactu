# UC-107 · Reauditoria estàtica del main després de dues integracions

**Tall fixat: 16/10/2026 · main `d86dbe48e24dc3156296b071f99cc0354ad4f418`.**
**Resultat: IMPLEMENTACIÓ CANÒNICA INTEGRADA dels cinc escriptors vigents i dels
dos lectors de confirmació V2; NO VERIFICADA EN ENTORN / NO DESPLEGADA.**
No és una declaració que les 17 proves finals ja s'han executat.

## Integració verificada i procedència

| PR integradora | Merge SHA a main | Procedència |
| --- | --- | --- |
| [#1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008) | `1253b53091fbee6b62f107f80cffe83199d0d39b` | 34/34 de #990; 16/16 de #954; 9/9 de #957; les dependències UC107 del manifest #967, i 3 documents #983 adaptats. |
| [#1011](https://github.com/orgmeriemprismacat-del/verifactu/pull/1011) | `d86dbe48e24dc3156296b071f99cc0354ad4f418` | 4 fitxers #1007 adaptats, correcció d'integritat AEAD V2, tres clients amb fragment PAY, scope COURSE/TALLER, manifest, tests i traça de seguretat. |

Les PR originals #990, #954, #957, #983 i #1007 han estat **tancades
administrativament com a SUPERADES PER #1008/#1011**, amb comentari de
procedència: `merged=false` als seus HEAD originals no nega la promoció
selectiva del codi. No s'han eliminat branques ni història. **#967 resta
oberta per UC020d** (el codi de claim comercial NO s'ha promogut), i #976
continua propietària d'UC016. Les PR #1000 i #963 requereixen reconciliar
deltas nous amb el main que ara conté UC107, sense restaurar versions antigues.

## Matriu de fitxers reconsultats a main

| Recurs canònic | Blob SHA observat | Estat estàtic |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php` | `1ed5040aa695d1c281ead8975a10d17ba2aa89f5` | CURS: mutex, receipt, POST, IDPAG, transacció i error/review. |
| `web/ajax/enviarInscripcioAfiliat.php` | `29e34c923eeec9c5f327b017baaa703c1acf083d` | USOC: mateix límit acadèmic, model ENTITY_FINANCING existent preservat. |
| `web/ajax/enviarInscripcioTaller.php` | `95620e85a2af904001b63588c5a25ce3b0070eed` | TALLER: mutex, receipt, revalidació d'edició; no es certifica tarifa. |
| `web/ajax/enviarInscripcioPack.php` | `2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5` | PACK: mutex de components i IDPAG comuna per operació. |
| `web/DescompteGrup.php` | `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` | GRUP: locks ordenats de participants, rebut i journal de grup. |
| `web/ajax/inscripcioDuplicada.php` | `80b150b268cef3d26e1016974269a54f7d82be3c` | Consulta anònima retirada, HTTP 410. |
| `web/inc/Uc107EnrollmentReceipt.php` | `1ffeb11115573956500de39404a73e8adad446cb` | Rebut V2 de capacitat amb transacció, hash de nonce i replay. |
| `web/inc/Uc107ConfirmationTokenV2.php` | `0d5a10e46a992c3f704a15b125be42806b70ce77` | AES-256-GCM + tag, HKDF, scope COURSE/TALLER; no CBC V1 en nous rebuts. |
| `web/ajax/mostrar_confirmacio_inscripcio_automatic.php` | `0a75d588f2210a0ccc218775f455d0524020993a` | Lector privat COURSE: integer bind, `num_rows` propietat, V1 refusat. |
| `web/ajax/mostrar_confirmacio_taller_automatic.php` | `93946690ef937d9d275d71002baab6cb7624bede` | Lector privat TALLER: mateix contracte i scope TALLER. |
| `sif/config/pay-domain-deployment.json` | `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082` | Dependències UC107 + UC016 prèvies preservades. |

**Revisió estàtica de fonts:** els cinc escriptors canònics contenen
lock/receipt/IDPAG/INSERT/COMMIT/Throwable i cap crida
`mysqli_stmt->num_rows()`. Els tres clients CURS/USOC/TALLER carreguen
`uc107-request.js`, fan POST, exigeixen resposta `uc107v2.` i lliuren el
bearer a PAY per fragment (no path). Els dos lectors no usen
`LegacyPaymentToken::decode`. Aquesta constatació de fonts no equival
a prova de concurrència, navegació ni persistència amb MySQL real.

## Recorregut i errors

Client amb WebCrypto + sessionStorage → POST d'alta same-origin → mutex
acadèmic amb schema/connexió WEB → predicat original DNI/CURS/ANY/MES
estat 0/1 → guard de preu i permisos → journal `STARTED` → reserva IDPAG
i checkpoint `ID_RESERVED` → SMTP segons variant/política → INSERT de
matrícula/snapshots + rebut `COMMITTED` en la mateixa transacció →
validació postcommit + `release` → token V2 al navegador →
fragment PAY privat → cookie per vista → lector AEAD amb scope exacte →
consulta IDPAG original i visualització de confirmació.

Una petició duplicada o un intent acadèmic incert **no** passa a un segon
IDPAG/SMTP pel simple fet de repetir POST. La capacitat original permet
recuperació del mateix comprovant; una altra capacitat no és identitat
civil. Fallada de COMMIT/SMTP/unlock exigeix revisió, no reenviament
automàtic. V1 no verificable en els dos lectors retorna error neutre;
no se'n dedueix titularitat per DNI ni s'emeten factures noves.

## Estat i pendents sense barrejar categories

**Implementació i documentació a main:** els cinc escriptors WEB
identificats, els wrappers de formulari, el client V2, la privadesa del
precheck, la traça i recuperació CLI, els dos lectors i les dependències
del paquet.

**Dades i configuració (NO EXECUTAT):** migracions additives
`2026_10_16_course_enrollment_attempt_journal.sql` i
`2026_10_16_uc107_enrollment_receipt.sql`; verificar InnoDB i índexs
físics al destí WEB, permisos i separació WEB/PAY per entorn, SMTP
redirect/sink/mock, custòdia de clau i dels rebuts. No s'han fet DDL,
FTP, activació de flags ni desplegament.

**Decisió / dependències:** recuperació segura d'enllaços V1 històrics
**PENDENT VALIDACIÓ OPERATIVA** abans de desplegar el lector V2-only.
El pagament posterior ha de recuperar l'IDPAG de la matrícula existent
per vies legitimades, sense un nou dret comercial ni cobrament
duplicat. El front #1000 encara conté un guard específic de tarifa
CJ amb pricing OFF, no atribuïble a UC107; UC019 conserva les dades
autoritzades de conveni; el preu de TALLER no queda certificat per
aquesta deduplicació. REGAL/BES CANVIA i AMICS continuen els seus
fronts aparcats; UC115 pausada.

**PASS / FAIL / NO EXECUTAT:**
- **PASS:** comparació de SHA i lectura estàtica de fitxers, contracte
  arquitectònic de dependencies del manifest en el main reconsultat.
- **FAIL:** cap fallada de prova funcional acreditada per aquesta
  reauditoria; el defecte criptogràfic V1 existeix als tokens històrics
  i els lectors V2 el rebutgen per disseny.
- **NO EXECUTAT EXPRESSAMENT:** els 17 casos
  `UC107-FIN-01..17` del [paquet final](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md);
  proves nadiues PHP/Node, MySQL 8 i dues sessions, HTTP/cookies/fragment,
  SMTP, Redsys, AEAT, E2E, CI fiable, hosting i dades reals.
  No convertir en PASS les proves sintètiques històriques de branques.

**Veredicte acotat:** UC107 té implementació canònica de codi pels cinc
writers vigents, i confirmació AEAD nova, **ja fusionada a main**.
No és una UC desplegada ni una acceptació funcional en entorn; les
proves finals i recuperació V1 segura són gates independents.
