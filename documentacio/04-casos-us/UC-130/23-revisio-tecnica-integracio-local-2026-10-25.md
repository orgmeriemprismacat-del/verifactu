# UC130 — Revisió tècnica i preparació de la integració local

> **Continuació26/10:** [checkout selectiu sobre main25](25-checkout-selectiu-main-2026-10-26.md). La dependència de fusionar el companion sobre #1099 queda substituïda per un port acotat sobre main; es conserven aquí l’assaig i els resultats històrics.

25/10/2026. Continuació expressament local: la responsable confirma l’ajornament de la llista d’espera i respon «Continua amb la preparació local; connectarem DEV després». [Decisió -09](../../../00-control/01-governanca/DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09.md). Tot el treball descrit és en branques/fixtures locals, sense merge ni connexió al hosting.

## Reparació de disponibilitat: esperes de metadades

La confirmació ja retenia el mutex global SIF quan WEB o INTRA esperaven una MDL. Aquests dos adapters limitaven només les esperes de fila o heretaven el límit de metadades del servidor, cosa que podia retenir també escriptors aliens del SIF. Reproducció amb límit de l’adapter d’1 segon i límit MDL heretat de3: abans del fix, els dos casos retenien el camí uns3segons i l’escriptor SIF aliè també esperava.

`WebCommercialReadFence` i `CommercialRepository` ara acoten **innodb_lock_wait_timeout i lock_wait_timeout** i restauren les sessions en èxit/error. Un timeout/deadlock INTRA es tradueix a503/REVIEW sense entrar al callback comercial ni publicar membres/preus. No es transforma un COMMIT conegut en rollback per una incidència de cleanup; es conserva el journal/requestId per recuperar resultats incerts. Els temps limiten cada adquisició de lock, no la durada global distribuïda.

**39 comprovacions de regressió/mesura PASS**, més72SIF/admissió,9WEB,36repositori i10casosconcurrents. La regressió MySQL usa blockers MDL reals, processos independents, el fence/triggers reals i esquemes sintètics. Les dues fallades es reprodueixen i després responen prop d’1segon, alliberen transaccions/admissió i permeten reprendre l’escriptor SIF. També es comproven la restauració dels dos límits, error de negoci, configuració invàlida i preservació de resultats coneguts. El candidat del consumidor/guard legacy rep límits equivalents mentre reté l’admissió compartida:8segons per defecte, preservant el pressupost anterior d’admissió, configurables1–30; els adapters comercials principals mantenen5segons. **185 comprovacions PASS** cobreixen MDL/fila als tres PDO, admissió ocupada, setup parcial, SET silenciós, errors de negoci i resultats coneguts preservats.

S’ha mesurat la contenció global amb un, quatre i dotze escriptors, dotze transaccions per procés i una espera artificial de10ms; un cas mixt afegeix dos confirmadors. El JSON conserva els números observats. El mutex serialitza realment escriptors no relacionats, així que el cost segueix exigint acceptació de càrrega al hosting. La finalització d’aquests workers acotats no prova equitat amb arribades sostingudes ni és una previsió de capacitat real.

## Preflight de l’autoritat SIF

El runtime ja exigia el mateix esquema i servidor per al lector/fence i l’owner. El preflight només contrastava el nom d’esquema i podia perdre la referència del lector creat automàticament. Ara conserva el PDO obert i compara PDO separats, server_uuid i comptes efectius diferents, retornant només codis i sense executar PHP privat ni exposar metadades sensibles.

**37 comprovacions pures PASS;84 totals amb MySQL8.4 PASS**, inclòs el camí de connexions creades automàticament i l’esquema incorrecte que no es pot sobreescriure. El diagnòstic offline inicial amb manifest52 dona59PASS/10BLOCKED/0FAIL i cap escriptura. Els BLOCKED de configuració privada/aliases/credencials no es converteixen en PASS. [Guió d’acceptació d’operador DEV](../../07-operacio-i-desplegaments/UC130-DEV-ACCEPTACIO-OPERADOR-2026-10-25.md).

La pantalla integrada amb els canvis runtime actuals torna a passar **43 comprovacions**: navegador real→PHP pàgina/API→MySQL amb fonts i fence27triggers reals en esquemes sintètics. Només el bootstrap de login és sintètic; rols i revocació es rellegeixen a BD. No és hosting ni Redsys extern.

## Assaig d’integració amb els propietaris

Heads reconsultats: main175bb506144a2b13223f310a83e5a79e8eb4536f, #1315 8f7c49766acf0c1ea45522c6a5a39a377bcc7893, #1318 db2767a536730a82b06190e569e83c56f39a90d8, #976 cc78ab8038091a57aabd55bfd0ee62a2570aa3f6 i #1099 701d17a22eb9cf5f3315e412dcbe052151b95132.

| Assaig Git local | Conflictes observats |
|---|---:|
| main + #976 |28|
| main + #1318 |30|
| #1315 + #1318 |31|
| #1099 + #1318 |40|
| #1315 + #1099 |0|

Que #1318 sigui mergeable sobre #976 no acredita compatibilitat amb main/#1099. Reaplicar només el delta UC130 amb base explícita #976 sobre #1099 redueix el treball a onze conflictes de contingut. Es prepara un companion de reconciliació separat, basat en #1099 i substitut de revisió del companion antic, sense fusionar cap PR ni reconstruir SIF en bloc.

Resolucions: conservar conjuntament el contracte UUID del frontend/API/status/producer GRUP de #1099, UC088 i els seus guards fiscals; retenir els guards documentals UC116 del checkout CURS i la detecció/dispatch manual de projecció de #1099; reintroduir la prova UC130, imports estrictes i fraccions de l’owner. Manifests per unió sense cap entrada eliminada. Les fonts de #1099 ja existents però no declarades es registren individualment amb blob/SHA; no són promocions legacy.

El builder conserva l’error per col·lisió de destins diferents i només fa idempotent repetir exactament el mateix parell font/destí quan dues seccions del manifest el declaren. Les tres dependències fixes del helper d’identificació fiscal s’expressen amb requires literals guardats, amb la mateixa semàntica de classe; no s’ignora el control d’includes dinàmics. Les adaptacions dels dobles de test segueixen l’aritat binària real del repositori i les versions de bundles ja revisades, sense regressió del codi a versions antigues.

El candidat reconciliat passa15casos consumidor,5fraccions,41consentiment,24guardlegacy,132comprovacions del runner complet de109SQL sense exclusions i41HTTP/navegador PAY reals sobre HTTPS localhost amb SDK i SIF reals (banc0, hostingfalse). El pont amb la Intranet final passa **58 comprovacions per cadascuna de dues variants**, pendent complet/fraccionat; només el scope d’empresa de la fixture és sintètic.

El builder estricte del candidat passa amb **2.701 còpies/fonts SHA256 coincidents, SIF917 PHP, WEB606 PHP i1.159includes de395fonts, cap absència ni include dinàmic pendent**. L’arxiu de revisió conserva2.706membres regulars verificats, SHA256 `1c8160a90dd8ba537bd2adcb844255cd525d6c8fb80580f5ba022514061c5650`; codeDependenciesComplete=true i readyToActivate=false. La revisió independent comprova els guards documentals i fiscals preservats, els sis fitxers UUID GRUP, les còpies idempotents i els límits/restauració de sessió; no detecta un bloqueig material.

[Resultats de la reconciliació i blobs/SHA](../../05-proves-i-evidencies/UC-130/2026-10-25-owner1099-reconciliation.json), [prova del paquet](../../05-proves-i-evidencies/UC-130/2026-10-25-owner1099-package-proof.json), [resultats del principal i bridge](../../05-proves-i-evidencies/UC-130/2026-10-25-main-technical-review-results.json) i [regressió d’esperes del candidat](../../05-proves-i-evidencies/UC-130/2026-10-25-checkout-wait-limits.json). Els JSON són fotografies anteriors a publicació amb arbre/hashes explícits; els SHA publicats queden a les PR. El nou companion de reconciliació es prepara a la branca `feat/uc130-owner1099-reconciled-20261025`, sobre #1099; substitueix #1318 com a dependència activa de revisió i conserva el seu històric.

## Revisió fiscal i CI

La [revisió fiscal tècnica24](24-revisio-contracte-fiscal-2026-10-25.md) no detecta un defecte monetari material; conserva el pacte75,01 ja aprovat i els owners dels casos especialitzats. Documenta la classificació conservadora d’una factura compartida sense relaxar LOCKED. Postcobrament/rectificació continua pendent de validació fiscal específica.

A GitHub Actions, els29runs consultats dels dos heads inicials consten failure. Quatre jobs mostrejats no tenen steps ni logs; és el patró pre-runner de la [incidència235 oberta](https://github.com/orgmeriemprismacat-del/verifactu/issues/235). L’API connectada no permet llegir les anotacions del job; no s’ha determinat una causa de compte/billing ni s’atribueix la fallada al PHP/MySQL. **Cap PASS de CI remot acreditat**. La reparació del runner i l’execució del HEAD exacte són pendents independents dels PASS locals.

## Límits i actuació posterior

La responsable ha deixat la connexió DEV per després: no s’han configurat ni provat credencials, DNS/TLS, vhosts, dades o permisos del hosting. El runbook deixa els inputs i casos d’acceptació concrets per quan es reprengui. No s’han enviat correus, cobraments bancaris ni AEAT; cap DDL/grant/flag/FTP/desplegament operatiu.

El protocol -05 conserva l’acceptació tècnica de permisos/càrrega real pendent; aquest increment hi afegeix revisió i mesures locals, no una aprovació operativa. Les17proves UC107 continuen ajornades. La llista d’espera no es reprèn.

## Companion publicat per revisió

[PR #1319](https://github.com/orgmeriemprismacat-del/verifactu/pull/1319), commit de codi `6e06af61385bd0c0a3a77cf58a058ccc118ac20d`, sobre la branca de #1099. Substitueix #1318 com a dependència activa del mòdul Intranet; la branca i evidència anteriors es conserven. La publicació d’un companion no fusiona main ni les PR propietàries.
