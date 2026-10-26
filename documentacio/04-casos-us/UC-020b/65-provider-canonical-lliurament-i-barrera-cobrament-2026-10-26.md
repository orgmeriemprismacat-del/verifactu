# UC020b · Provider canònic, lliurament i barrera de cobrament

**Resultat:** les dues connexions de codi pendents del dossier 64 estan implementades: provider real dels sis hooks i lliurament UC020b pel worker de correu existent. El desenvolupament del recorregut consolidat UC020/020a–d queda complet en aquesta branca per a les regles aprovades. **No equival a integració a main, verificació d’entorn o desplegament.** PR [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317).

**SHA fixats:** candidat anterior `e83617f55d7c16843ea2789dd9538d6fe27e23e5`; implementació `3b107a630` (SHA complet a l’evidència); main entrant `33f16191f1d8006c94a742e011ddd04162a02a90`; reconciliació a la branca `388a85cce`; **codi final provat `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`**. Main ha avançat des de `c9cea286…`; s’han conservat tots els seus canvis d’UC009/UC054/UC077. Els dos conflictes de registre i manifest es resolen per unió de les entrades, sense restaurar versions antigues.

Les PR d’origen continuen obertes i amb els mateixos heads verificats: #1306 `386f5b357eb4e3cdd6ad6e9f4f0a1d1cc18e052f`; #973 `964826292b27f7c3e989a5d1dbd533c729ae760c`; #963 `cbabaa3d10c30be4e70b32dcc460872098e84fce`; #1156 `8cb306089d8b4476172d1a5b325287c3265eff58`; #1162 `bb73e3e330c904f2614a8deb45179236418a817c`; auditoria #1292 `5d960c4dfee07c889afe6f91632eac177f4a9323`. No es confonen amb main ni amb una release desplegada.

## Codi completat

- `SensitiveDiscountProjectionBackend`: sis hooks concrets amb matrícula, rebut d’alta, operació i subjecte canònics; tarifes úniques vigents de WEB, imports decimals exactes i historial AP servidor. Quote estable i revalidació abans d’escriure i de finalitzar; manca/ambigüitat/canvi de tarifa bloquegen, una fallada de l’historial no degrada a tarifa ordinària. La plantilla privada és ara un adaptador al provider versionat, amb el PDO WEB de la fàbrica; instal·lar-la en el path privat és configuració de release, no programació pendent. No concedeix cap rol/grant ni activa cap flag.
- Binder, journal, writer WEB i finalitzador prenen el mutex d’inscripció abans de l’operació SIF. Es completen les columnes SQL que necessita el provider real (`PRODUCT_CODE/EDITION`, snapshot/version de regla). Una fila fake que retornava més columnes que el SELECT no substitueix aquesta correcció.
- `SensitiveDiscountPaymentFence`: comprovació dels journals REVIEW/PRICE_PROJECTION, decisió manual, hashes i custòdia o eliminació verificada. Bloqueja les entrades de banc, facturació, CHARGE/COMPENSATION i assignació/traspàs de fons fins a DONE. Els punts centrals de repositori també l’apliquen, inclosos els callers que no passen per la façana del pagament. Les comprovacions prèvies sense lock rebutgen un pendent abans d’esperar pel mutex; després hi ha sempre comprovació sota lock. Concurrència real pendent de qualificació.
- `SensitiveDiscountNoticeDeliverySource`: reconstrueix el pla des de SIF/WEB i verifica el rebut immutable, versió administrativa V2, destinatari, email actual, idempotència i payload exacte. El dispatcher i `process-discount-evidence-notices.php` consumeixen també `COURSE_PRICE_UPDATED_ALUMNE/v2`, amb claims i transport ja existents. Revalidació immediata abans del lliurament; una acceptació SMTP incerta queda SENDING per reconciliar, sense reenviament cec.
- `DiscountEvidenceNoticeContent`: informa del resultat real de la revisió; si es denega, explica que no s’ha pogut validar amb la documentació aportada i que la inscripció es manté amb la tarifa corresponent. Es pot respondre el correu per dubtes/baixa; cap acceptació nova ni baixa/cobrament automàtics. Reutilitza el sentit del correu original de validació (`original/intranet/Intranet.php`, entorn de línia 15994), sense copiar documents ni revelar-ne categoria, nom o causa privada. El missatge UC116 v1 conserva el contingut existent.
- Checkout UC020b aprovat reutilitza `SensitiveDiscountPublicLineFactory` i el splitter de factura existent: «Descompte aplicat», base i reducció exactes, sense dades documentals. Es congela en el snapshot i no se sobreposa silenciosament a una altra promoció. Es proven el total 100−20=80 i l’absència de dades de cas en les línies públiques. No canvia fiscalitat ni repricing d’una factura emesa.
- `SensitiveDiscountLegacyStateInspector` i CLI DEV: inventari de només lectura per detectar IDPAG=0 i projections V1 obertes, limitat i sense exposar identificadors en clar. No reserva pagadors antics, converteix journals ni inventa consentiments. **No executat contra dades reals**; zero resultats tampoc autoritza activar flags.
- Correcció compatible amb [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md): NULL, buit i zero són absència legítima de factura també en aquests serveis documentals. Referència positiva bloqueja per reconciliació (409); dada no entera/malformada/desbordada és 503. S’aplica al provider, a l’alta/projecció UC116 i a la compatibilitat històrica de denegació, sense reintroduir-la en les altes noves.

## Proves executades

PHP **8.4.27**, contenidor `--network none`, `SIF_ENV=test`, sense credencials de negoci; Node **24.19.0**. GitHub Actions no s’ha utilitzat.

| Bateria | Resultat natiu | Abast real |
|---|---|---|
| `php sif/tests/run-uc020b-offline-suite.php` | **46/46 runners PASS** | Provider real/fàbrica/CAS/finalitzador/lliurament/barrera **117**, més FakePDO, faults i inspector pur **10** |
| `php sif/tests/run-uc020-integration-offline-suite.php` | **16/16 PASS** | Preview **66**, saldo compost UC130 **67**, propietats de conservació **4000**, CJ/AP/promocions |
| 12 runners UC116 | **12/12; 359 comprovacions PASS** | Projecció, checkout, grants, outbox/source, retenció/lifecycle i manifest |
| 7 regressions addicionals | **7/7 PASS** | Alta UC116 **26**, denegació històrica **30**, custòdia bancària UC112 **262**, DS_ORDER exacte UC003 **11**, UC130 rutes **25** / projecció fiscal **18** / launch **20** |
| Node | **27/27 runners PASS** | UI i contractes comercials/documentals/ACUM0/1; contractes estàtics identificats com a tals |
| PHP lint del delta amb main entrant | **110/110 PASS** | Fonts/tests PHP d’aquesta continuació i els PHP nous/modificats rebuts de main |
| Manifest PAY físic | **1121/1121 paths presents** | Preserva les **1077** entrades SIF de main i totes les WEB; sense duplicats. Guard UC116 ampliat a **52** dependències |

El runner UC112 preexistent no es podia ni parsejar a la baseline `e83617…`: interpolava expressions PHP dins de patrons SQL amb cometes dobles. S’ha corregit el test, no relaxat el control bancari. Els seus doubles també s’han ajustat a la fila real (UUID_OPERATION, context de l’ordre i errors SQL normalitzats 503). Ara executa les **262** comprovacions. El log de parseig antic es conserva com a fallada esperada de baseline. Els altres ajustos de doubles incorporen el mutex i SQLSTATE; no es presenten com a defectes funcionals resolts en producció.

[Evidència, ordres, logs i límits](../../05-proves-i-evidencies/UC-020b/2026-10-26-canonical-backend-and-delivery/README.md) · [49 fitxers amb blob, prova i estat](../../05-proves-i-evidencies/UC-020b/2026-10-26-canonical-backend-and-delivery/files.md) · [Procedència completa i preservació de main](../../05-proves-i-evidencies/UC-020b/2026-10-26-canonical-backend-and-delivery/provenance-and-results.json).

Les dades i els bytes eliminats pels tests són sintètics i temporals. Les proves positives/negatives del repositori acrediten codi executat; no acrediten cobertura física de canals ni concurrència entre bases de dades.

## Què impedeix el tancament global

**No queda cap decisió de negoci oberta dels punts aclarits per la responsable:** ni acceptació/emissor, ni qui concedeix permisos, ni IDPAG a l’alta, ni llista nova de justificants, ni final de mes. S’aplica [decisió -03](../../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md), ja versionada. Aquest lot no inventa elegibilitat, permisos, retenció ni fiscalitat.

**Desenvolupament:** complet en el SHA candidat dins l’abast documentat; provider i worker ja no són tasques de programació pendents. UC020a, UC020c/d ACUM0/1, UC107 i l’ownership UC130 es preserven i passen la regressió. El JSON distingeix els paths protegits idèntics dels serveis UC116 adaptats expressament; no es repeteix la xifra antiga de 49/49 idèntics.

**Integració:** revisió i incorporació de #1317 a main encara pendents; no s’ha fet merge a main. Una revisió de codi no exigeix simular que les validacions d’entorn ja s’han fet.

**Entorn i dades, encara no executats:**

1. Qualificar configuració privada, permisos/grants efectius i storage; MySQL8/InnoDB/triggers, seqüència IDPAG amb dues connexions, mutex/locks/CAS/COMMIT incert i recuperació concurrent. Les migracions necessàries estan versionades; no s’ha executat DDL.
2. Executar l’inspector read-only en l’entorn autoritzat i determinar si realment hi ha dades antigues incompatibles. Només si n’hi ha: reconciliar els casos concrets després de comprovar pagadors, rebuts i qualsevol efecte econòmic. No és una nova decisió funcional ni es pressuposa una migració massiva.
3. HTTP/HMAC/nonce/CSRF/TLS i navegador WEB→PAY→SIF→Secretaria; matriu física de bloqueig a tots els canals; SMTP sink i reconciliació de lliurament, Redsys sandbox i fraccions/factura/PDF/QR/AEAT.
4. Permisos del storage, supressió al termini i restauració/reconciliació amb fitxers d’entorn. Cap purga real s’ha executat.

**Estats:** DOCUMENTAT, IMPLEMENTAT EN BRANCA i PROVAT EN DESENVOLUPAMENT: sí. INTEGRAT A MAIN, VERIFICAT EN HOSTING i DESPLEGAT: no. Sense flags operatives, grants reals, DDL, FTP ni desplegament. Els antics 503/flags OFF continuen fins a configuració i GO específics.

**SUPERATS PARCIALMENT PER aquest dossier** els punts de «provider i lliurament encara sense codi» del dossier 64, els índexs anteriors i #1304; es conserva el seu històric. La comprovació de dades i les proves d’entorn continuen pendents amb el significat precís indicat aquí.
