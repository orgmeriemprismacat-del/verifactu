# UC-016 · Frontera WEB→PAY i import del snapshot llegat (16/10/2026)

**Tall base:** main ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1.
**Abast:** UC-016, intenció Redsys GRUP ordinari i import del rebut al snapshot SIF. No és el tancament de tota la compra, l'assumpció escolar o UC-016a/b.
**Estat:** tres correccions en branca (C01–C03); tests purs PHP 8.4.24 contrastats per hash Git; cap merge, deploy, migració, flag, correu ni cobrament real.

## Regles canòniques

- [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md): separar codi, proves i desplegament.
- [DEC-SIF-2026-10-12](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md): cap arrodoniment silenciós; quantitats monetàries string/enter exactes, ni float ni tercera decimal.
- [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) i [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): un CHARGE per rebut i repartiment per cobertura legítima. La factura única general de #240 està **SUPERADA PER** la decisió de cobertura; aquí no es restaura.
- No hi ha nova política comercial ni fiscal; es conserven HMAC, receptor confirmat, DS_ORDER, idempotència, tipus d'operació i cèntims.

## Correcció UC016-C01 · client HTTP

**Recorregut:** web/pagina_efectuar_pagament_grup_automatic.php → web/inc/SifRedsysGroupIntentClient.php → POST /api/redsys/group-intent.php → servei SIF de creació d'intenció.

En main el resultat de curl_setopt_array no es comprovava. Amb un retorn false, el client continuava fins a curl_exec; el test reproduïa la petició indeguda amb el cURL sintètic. No és evidència de cobrament bancari real erroni.

**Solució:** exigir true, tancar el handle i fallar abans del transport quan les opcions cURL no es poden aplicar. Es preserven URL, verificació TLS, headers signats, cos JSON, resposta i errors posttransport. El caller WEB haurà de mostrar l'error i no generar un DS_ORDER alternatiu.

## Correcció UC016-C02 · lector fiscal de rebut

**Recorregut:** RedsysGroupPaymentIntentService::create o camí de notificació validada → sif/src/Repository/LegacyGroupSnapshotRepository.php → inscripcions/respGrups/curs → payment.amount al snapshot.

En main el lector arrodonia amb number_format((float)), ocultant entrades com 10.005, 10.000, 1e2 i floats. **Solució:** verificar tipus string/int, parsejar amb DecimalAmount::cents i exigir import positiu, retornant DecimalAmount::format. El check es fa abans de preparar cap SQL de la BD llegat.

Aquesta frontera és diferent de la #872: la seva correcció cobreix els imports de línia/capçalera de la factura a LegacyGroupInvoicePayloadBuilder; aquesta tracta l'import del cobrament actual passat al lector. No s'edita el constructor de #872.

## Correcció UC016-C03 · coherència de la resposta monetària PAY

**Consum real:** el client SIF retorna els camps amount, expected_amount, total_amount, paid_before i pending_before. web/pagina_efectuar_pagament_grup_automatic.php els utilitza per mostrar el total i el pagat, calcular si el cobrament és fraccionat i preparar els paràmetres Redsys.

La versió anterior del client només comprovava que quatre camps no fossin buits. Amb resposta sintètica HTTP 200 / ok=true acceptava total 20.00, paid_before 1.00 i pending_before 20.00; també total 20.000, 1e1, floats i amount diferent de l'import sol·licitat. Aquesta és una **prova de contracte de resposta del client**, no prova d'un SIF real emetent dades incorrectes.

**Solució:** reutilitzar web/inc/RedsysExactMoney.php de main (sense modificar-lo) i validar com a strings de cèntims canònics els cinc camps. Es rebutja abans de retornar cap intenció si l'import signat/esperat no coincideix amb el sol·licitat, el pendent no cobreix el rebut, o total_amount no equival exactament a paid_before + pending_before. Es conserva una resposta parcial legítima de 20.00 amb 5.00 ja cobrats, 15.00 pendents i un nou rebut de 10.00. No es canvia el servidor, la signatura HMAC, la URL, el callback ni l'ordre Redsys. El parser manté límits d'overflow i l'aritmètica exacta existent.

**Criteri de recuperació:** una resposta contradictòria no habilita el formulari Redsys; s'ha de consultar/reintentar el mateix intent després de revisar l'estat SIF, no generar un DS_ORDER substitut ni fer cap CHARGE de compensació des de WEB.

## Fitxers, SHAs i procedència

| Ruta | Blob a main | Nou estat |
| --- | --- | --- |
| web/inc/SifRedsysGroupIntentClient.php | ba70fa25507b522af8ca23d3588cc0d54af91c30 | Adaptat, C01+C03: e1fefc6e9a5f555becf5e34561e5c971dca05823 (anterior C01: 3fa3dff40f8c122e8c8b5f49b65ab2fa1ce2480a) |
| sif/src/Repository/LegacyGroupSnapshotRepository.php | d864120d3389c01780b12a59e333dade6f890158 | Adaptat: adb053358143e20f9bb91ce5e346dc7cf60c3210 |
| web/inc/RedsysExactMoney.php | 122141cb55d700f955ba3be31872642487671165 | Ja consolidat; reutilitzat sense modificar |
| sif/src/Domain/DecimalAmount.php | 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9 | Ja consolidat; reutilitzat |
| sif/src/Exception/SifException.php | 666b776e462322f5112b52908a178e9a026cc979 | Ja consolidat; conserva el 422 |
| LegacyGroupInvoicePayloadBuilder.php | 16c453f0616c9617a439f1cf487f6a1b0259f8f2 | Reservat #872; no tocat |
| RedsysGroupInvoiceService / RedsysGroupPaymentIntentService i outbox | — | Reservats a #862/#882/#852; no tocats |
| Writer durable WEB.fact_rels | — | #838 fusionada; operació pendent de provar |
| Fitxa UC-016 del 09/10 | — | #858; no s'edita |

No hi ha un equivalent fiscal de LegacyGroupSnapshotRepository que s'hagi de restaurar de codi-drive/original: és un adaptador nou SIF que llegeix taules llegades. No s'han modificat ni reauditat en aquest lot totes les pantalles/JS de codi-drive o original. No interpretar diferències amb l'origen com a defectes per si soles.

## Proves executades

**Executor:** PHP 8.4.24 CLI sobre fitxers locals amb Git blob idèntic al codi de la branca i als originals de main.

- **Comanda WEB:** php -n web/tests/uc016_group_intent_curl_no_network.php. C01 inicial, sobre el seu blob: 4 PASS / 1 FAIL al main, 5 PASS / 0 FAIL a la primera correcció (històric preservat). Amb C03, **6 PASS / 14 FAIL esperats** a la versió C01 i **20 PASS / 0 FAIL** al candidat publicat: HMAC/TLS, cURL pretransport, resposta exacta i saldo coherent. La regressió sintètica de 14 errors no acredita una resposta fiscal real equivocada.
- **Comanda SIF:** php sif/tests/run-uc016-group-snapshot-money-no-db.php. Baseline: 7 PASS / 13 FAIL, exit 1 esperat. Candidat: **20 PASS / 0 FAIL**, exit 0. Cèntims, 422 i zero SQL amb input invàlid.
- **Sintaxi:** php -l sobre els dos executables, els dos runners i RedsysExactMoney.php: **5/5 PASS**.
- [Resultats JSON amb SHA-256 de sortides](../../05-proves-i-evidencies/uc016-pay-snapshot-2026-10-16/resultats.json).

La branca incorpora el workflow focalitzat .github/workflows/uc016-group-intent-snapshot-no-db.yml, amb lint i tots dos runners purs, sense connexions a BD o HTTP. **GitHub Actions ha retornat FAIL al run #38838710883** sobre head f286441ca9939aeeeda077fe725b61d92c0d24bc (16/10 02:06 UTC): job 116773561298 completat amb failure, però l'API retorna **steps=[]** i el log **404 BlobNotFound**. La causa és **PENDENT DE DETERMINAR**; no es pot afirmar que els tests PHP s'hagin executat remotament ni classificar-ho com FAIL de codi. L'evidència del run i els PASS locals es mantenen separats.

Els tests fan servir cURL i PDO sintètics. **NO EXECUTAT:** suite completa, MySQL 8, dues connexions, Redsys HTTP, E2E, SMTP, PDF/QR, AEAT, hosting o FTP. Les proves d'entorn ajornades continuen ajornades.

## Troballa complementària: brut i descompte per participant

**Estàtica, no executada amb dades reals.** A main, LegacyGroupSnapshotRepository::findGroupInscriptionsByIdpag (blob original d864120d3389c01780b12a59e333dade6f890158) llegeix A_PAGAR però no carrega camps d'import base o descompte per inscripció. El builder de #872/main cerca IMPORT_BASE, PREU_BASE, DESC_IMPORT i altres àlies; sense aquests valors torna base=total=A_PAGAR i descompte=0.00. Per tant la ruta ordinària no acredita un descompte explícit separat, encara que el preu net sigui vàlid.

Contrast parcial WEB/codi-drive: web/DescompteGrup.php (bef6e2b9686cc988bfce4feaeaa6b54ab8e60a6c) i codi-drive/web-actual/DescompteGrup.php (75967f7ee77ad68654619cc74071dfa7bb2a4d8b) utilitzen preuSenseDescompte i taula descomptes_grup; això no prova persistència immutable de brut i descompte al moment de la inscripció. La comprovació ha quedat documentada a #872, **sense tocar-ne el constructor ni alterar la política fiscal**. Prova pendent sobre dades autoritatives: tarifa 100.00, preu de grup 80.00 i descompte 20.00 amb procedència congelada; si no hi ha evidència, no reconstruir imports a partir de tarifes actuals ni donar la línia com a descompte provat. PENDENT VALIDACIÓ FUNCIONAL/FISCAL de la presentació i font.

## Dependències i recuperació

- Productor outbox de rebut GRUP: #862 i #882 se solapen. Coordinar una única implementació, no fusionar les dues sense reconciliació.
- Identitat del pagador pre-Redsys: #899. Consumer SMTP GRUP no acreditat: #902 només cobreix PACK/REGAL. Frontera multireceptor: #856 (no executor N-F1). Enllaços gp2: #954.
- GRUP ordinari amb un receptor és diferent del canvi de deutor escolar #852/UC-006 i dels moviments de participants postemissió UC-016a/b.
- Fallada després de CHARGE: no crear una nova factura ni repetir càrrec en recuperar la projecció WEB. Cal prova posterior de replay, rollback, 80+120, mixt 30+20, notificacions i concurrència.

**GO/NO-GO:** aquesta PR és només una consolidació acotada de tres controls en dues fronteres. UC-016 NO TANCADA; PRE/PROD NO-GO. Cap autorització de merge, desplegament o activació.
