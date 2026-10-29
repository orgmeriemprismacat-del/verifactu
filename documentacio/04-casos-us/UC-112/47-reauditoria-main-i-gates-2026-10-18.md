# UC-112/47 · Reauditoria independent de main i consolidació pre-TPV (18/10/2026)

**Estat: PARCIAL; NO-GO d'entorn.** Tall immutable revisat: **main@69f3696fcd0de263e0c15e0880e0a80e51eb2ca5**, revalidat després del tall inicial main@f6bb6fc926494f4ce4bb77bff9c37a749f186116. Entre tots dos hi ha sis commits, l'últim integrant selectivament UC-063 des dels fronts #852/#996/#1093/#955; #852 continua oberta. Cap merge, FTP, DDL, flags o desplegament efectuat en aquest lot.

## Fonts i governança

S'han consultat AGENTS.md, documentacio/README.md, sif/README.md i el protocol obligatori de decisions. Al tall inicial: AGENTS@8ece6077a291e927a528219a3fc70a4564fadaef; protocol@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da. El registre de decisions ha avançat a blob **d410ade945ff17e9104e49f3a726efee37c55298** a main@69f3696f; [DEC-UC112-RENEWAL-2026-10-16-01](../../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) és ACORDADA: la caducitat, la manca de callback o un KO de navegador no són prova d'impagament. Renovació només després de verificar bancàriament el tancament definitiu de l'ordre sense càrrec, amb evidència privada, actor i UTC. Conservació de snapshot, registre històric i inscripció; checkout nou sempre revalida l'oferta.

DEC-UC106-2026-10-16-01 conserva la matrícula sense pagament i manté **UC-115 PAUSADA**: CAPACITY_SNAPSHOT_JSON nul no és una reserva acreditada. F-01 fiscal plural i F-03 escola mantenen els límits i propietaris aprovats; la integració selectiva de peces d'una branca no equival al merge de tota la PR ni al GO fiscal.

## Estat de PR exactament contrastat

| Front | Estat GitHub | SHA head o merge |
| --- | --- | --- |
| #981 GRUP/PACK UTC | MERGED | 070d8827d0d6353c3694fcaa6d0a2895b8756e6b |
| #984 CURS/USOC UTC/DS_ORDER | MERGED | 2a9852a77d4fc60875759f567464c053610cf4eb |
| #1001 recuperació bancàriament verificada | MERGED | dcb786762d343c4f3617fecf9211b0a38e1789f2 |
| #1077 guardes genèriques/GRUP/PACK i retirada | MERGED | 66495067d3dc8b65868de3b5e1a017ceb46eca06 |
| #993/#1019 estat UC-063 | MERGED | 60626b1c318ceaa9d8d11f9910acad5e32bff8a8 / 8d903b28153c158827b72cdb220baea7fa833452 |
| #1096 CURS saldo/congelació/replay fiscal | OPEN/DRAFT, no merged | f387f6e6c762837f5e7128b6513e3ca8e9b333d4 |
| #1010 documentació i contractes UC-112 | OPEN/DRAFT, no merged | f119916fe83db1b91661d4914a551541d7a07f6e |
| #976 GRUP | OPEN/DRAFT, no merged | 38e48a361abfd6bcb6b14ed5e82d83d6de8bba34 |
| #856 PACK/F-01 | OPEN/DRAFT, no merged | 622a653e53f15e000f0f438577165c8aa4d9c9ab |
| #852 F-03/genèric (parcialment origen d'UC-063 ja integrat selectivament) | OPEN/DRAFT, no merged | 4b14f7a7c016f7e52ac2d64016604b11a07f6e65 |

El diff de #1096 té 21 paths. Els 288 commits i 300 paths posteriors a la seva base antiga, al tall f6bb6fc, no intersequen directament els 21 paths, **però això no prova paritat semàntica**. La nova integració 69f3696f també modifica services relacionats i obliga a revalidar un hipotètic checkout final.

## Recorregut comprovat per lectura de codi (no E2E)

1. WEB: web/ajax/enviarInscripcio.php escriu la inscripció/IDPAG amb decisions autoritatives UC-107/UC-020; web/pagina_efectuar_pagament_automatic.php aplica guards de canal, tall SIF/legacy, destinació Redsys i validacions UC-111. La matrícula no implica plaça reservada.
2. PAY → SIF: web/SifRedsysCourseIntentClient.php usa HTTPS/HMAC i rol PAYMENT_CHANNEL cap a /api/redsys/course-intent.php. RedsysCoursePaymentIntentService rellegeix identificadors, ofereix locks i comprova la procedència documental UC-116 tant abans com dins la transacció. CoursePaymentCommercialStager stageja commercial_operation, commercial_operation_party i commercial_operation_line.
3. Intent: CourseIntentSnapshotValidator comprova dades congelades; RedsysPaymentIntentService crea/reutilitza redsys_payment_intent amb SNAPSHOT_JSON, DS_ORDER, EUR, terminal i EXPIRES_AT. Termes divergents o venciment invàlid → 409/conflicte, no reús. També es comproven notificació, journal signat, payment, claim externa i cua; un 1062 només permet rerelectura sota lock i custòdia completa.
4. Callback: sif/public/api/redsys/callback.php valida signatura i desa evidència. RedsysCallbackService classifica autorització tardana o contradicció com REVIEW i no dispara un CHARGE/worker com si fos validat. redsys_notifications i redsys_callback_queue alimenten el processador corresponent, que només pot produir payment_transaction, payment_allocation, factura, factura_linia, registres fiscals, documents i outbox conforme al seu circuit, no pel fet de crear intent.
5. Consulta i recuperació: /api/redsys/course-status.php és de lectura amb autorització interna. RedsysCoursePaymentStatusService denega un CONFIRMED fals davant journal conflictual. CLI privada DEV/TEST i VerifiedIntentRetirementService/serveis CURS/GRUP/PACK requereixen prova bancària final sense càrrec, locks i redsys_verified_intent_retirement; conserven l'intent vell i tornen al checkout normal per a un altre DS_ORDER.

### Errors i límits

Input d'identitat, import, preu o parts incompatible: rebuig abans de reutilitzar/escriure; termini passat/absent explícit, no equival a NULL històric; notificació tardana o custòdia conflictiva: REVIEW; error després del commit: investigar journal i worker idempotent, no duplicar factura/correu. Cap servei aïllat demostra per si mateix lliurament SMTP, QR, AEAT o plaça. No s'han fet consultes bancàries, proves MySQL multi-sessió, HTTP HMAC ni hosting.

## Comparació canònic / codi-drive / original per fitxer rellevant

| Fitxer canònic | SHA main | Classificació i procedència | Acció |
| --- | --- | --- | --- |
| web/ajax/enviarInscripcio.php | 1268f890a1018eb9e694fc6420eb4a186c57c9d9 | adaptat; drive/web-actual@8bbb14c764ca4e576ef5da61812e7a3775a5c970 (anterior a guards UC-107) | preservar main |
| web/pagina_efectuar_pagament_automatic.php | 361cfe89ca969c24c8742a84da45db31609c5d6e | adaptat; drive@9b291ea049abafcb4764ed295bb214669ff202b4, original@8f3487a2ecd45ba5852d6b84c693a486262fbbd0 | preservar main |
| web/SifRedsysCourseIntentClient.php | 5d448ab6b97cc2a29b5bbb4fba683176072099b6 | adaptat; drive/pay@81b6a19ce97c2f03a161fc4fe894abb2c1cc044b | preservar HMAC/host |
| sif/src/Service/CourseIntentSnapshotValidator.php | da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1 | pendent promoció #1096@b4a64958d7106a5db00baf982f6c37377f9eb90f (aliases/saldo) | propietari #1096 |
| sif/src/Service/CoursePaymentCommercialStager.php | a0ab69ce8be17fd3a87f80b97d6f305ed43366c8 | pendent promoció #1096@38222f95354951cc766f6aae8e7e0d6de003ab4a (saldo/transaction/replay) | propietari #1096 |
| sif/src/Service/RedsysCoursePaymentIntentService.php | f648618e9255a8a7a27aba44d4fe32b8328ff205 | adaptat a main després d'UC-063; antiga base #1096@debecacd26c09614a96fe161a466c3406722da5b **sense dues verificacions UC-116**; aquest fitxer NO és en diff #1096 | no substituir main |
| sif/src/Service/RedsysPaymentIntentService.php | 516fd963e7b4d9b43b50977a4219a53ed23cd01c | ja consolidat selectivament #1077 + post-merge UC-063; no equival a tota #852 | preservar main |
| sif/src/Service/RedsysCoursePaymentStatusService.php | 9382c59182d32a516ba325e37f96e893ac961d36 | ja consolidat #1019 | preservar main |
| sif/src/Service/VerifiedIntentRetirementService.php | 698585c38ab158ac98e9f1f7cb609c59b2ae238a | ja consolidat #1077 | preservar main |
| SIF anterior a les carpetes actuals | no hi ha fitxer equivalent sota original/ | substituït / comparació no aplicable | no restaurar carpetes |

No confondre un SHA diferent de codi-drive amb codi incorrecte. **Desplegament real al hosting: pendent de determinar**; main no és producció. L'origen original/web és històric immutable.

## Revisió executada i prova nova

**11 predicats estructurals realment aplicats als fitxers complets llegits per GitHub sobre main@69f3696f:** 7 **PASS**: UC112-BANK-BEFORE-REUSE, STRICT-EXPIRY, LOCKED-RETIREMENT, SIGNED-STATUS, LATE-AUTH-REVIEW, LINK-CAS i UC116-DUAL-PROVENANCE. 4 **GAP** de codi a main: UC112-COURSE-BALANCE-VALIDATOR, STAGER-BALANCE, STAGER-TRANSACTION i FISCAL-REPLAY. El HEAD de #1096 inclou els 4 predicats (4 PASS **estàtics en branca**, no executat com a runtime complet).

S'afegeix, **sense CI ni canvis de producció**, sif/tests/run-uc112-pre-tpv-acceptance-source.cjs. Es pot executar en un checkout complet amb Node: node sif/tests/run-uc112-pre-tpv-acceptance-source.cjs --json. Només llegeix fitxers; estat GAP surt amb exit 1 i fitxer absent NOT_EXECUTED amb exit 2; el test no tracta un gap d'owner com a FAIL de PHP. La sintaxi de la prova Node s'ha comprovat localment amb Node 22.16.0 (**PASS**); el cas controlat sense checkout ha retornat 11 NOT_EXECUTED i exit 2. **Runner sobre checkout complet: NO EXECUTAT**. Els 11 controls sobre main van ser comprovats directament per lectura estructural GitHub, independentment del runner nou.

**NO EXECUTAT en aquesta auditoria:** tests PHP de classes completes de #1096, MySQL8 real o dues sessions, Redsys signat/banc/HMAC HTTP, worker i CHARGE/Factura, AEAT/PDF/QR, SMTP/outbox, DEV/PRE/PROD, verificació de dades, DDL, desplegament i capacitat UC-115 (PAUSADA). Els PASS històrics reportats per #989/#1077/#1096 corresponen als seus propis talls, no a una nova execució aquí. GitHub Actions sense passos executats no és un gate exigible.

**SUPERADA PER aquesta reauditoria només** la lectura extensiva de UC-112/42 que faria pensar que els guards de saldo/replay fiscal de #1096 ja estan a main. La integració de #1077 és real i es conserva, així com les decisions del registre i tots els dossiers històrics 11–46. No s'edita UC-112/README.md perquè #1096 i #1010 ja en són propietaris.

## Lliurament / pendents

- **Codi funcional nou a main:** cap, per no competir amb la PR #1096. **Codi nou a aquesta branca:** control executable de font, alliberat del CI i sense efectes laterals. Cap fitxer original, codi-drive, SIF productiu o dossier propietari modificat.
- **Promoció pendent:** #1096 (imports/aliases/replay/transacció CURS) amb verificació explícita dels dos guards UC-116 de main; altres dependències #976/#856/#852 revisades al moment de consolidació, sense assumir tot el codi integrat.
- **Dades i entorn més endavant:** validar esquema/índexs i migració additiva sense executar-la aquí; proves MySQL concurrents, prova bancària traçable, recorregut HMAC/Redsys/worker, factures/AEAT/PDF/SMTP, paritat de release, WEB/PAY DEV i PRE, autoritzacions fiscals, flags i desplegament separats.
- **Estat UC-112:** PARCIAL fins a promoció efectiva de propietaris, integració comprovada i proves ajornades. No es declara acabada per haver documentat un control.


## Addenda d'execució del gate exacte · 18/10/2026

**SUPERADA PER aquesta addenda** només la menció anterior «sintaxi d'un runner equivalent»: s'ha materialitzat localment el mateix fitxer publicat i comprovat el seu **blob Git SHA-1 1ade6738cfde3dc6ae5d5fdc9e17011c358d0818**, idèntic al de la branca. En Node 22.16.0, node --check: **PASS**. Tres execucions reals **del runner exacte però amb fonts sintètiques**: imitació main (7 PASS/4 GAP, exit 1), imitació owner candidat (11 PASS/0 GAP, exit 0), fitxers absents (11 NOT_EXECUTED, exit 2). Aquestes fixtures **no són el repositori sencer**. Les 7 PASS/4 GAP de main@69f3696f són de la revisió separada dels blobs complets de GitHub. No es promouen els resultats a prova PHP o banc; MySQL/HTTP/worker/entorns continuen NO EXECUTATS.
