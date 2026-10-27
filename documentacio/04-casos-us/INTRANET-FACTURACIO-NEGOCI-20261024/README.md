> **27/10/2026 · UC005 reconciliada amb main159, en candidates:** [canvis, fonts i límits](uc005-main159-20261027.md). 43 runners locals PASS en composició selectiva; font revisada vinculada sota lock, un únic formulari i aportacions UC075/076 preservades. SUPERADA PER aquest tall l'acreditació de main46 per al main nou. No integrat aquest lot ni desplegat; entorn i CI separats.

> **Increment UC005, destinatari (26/10):** [circuit implementat, proves i límits](uc005-destinatari-20261026.md). Proposta/aprovació al front #1296, execució canònica UC005; només aquest cas, en candidata. SUPERADA PARCIALMENT la manca de consumidor dels lots previs; resta del circuit general pendent.

> **Entrada UC076 (continuació 26/10):** [traspàs autoritzat al consumidor específic](uc076-entrada-context-20261026.md), amb selecció rellegida a SIF, context de sessió i navegació POST. Suport al front #1316, hooks en aquesta mateixa #1333 i consolidació a #1332. SUPERADA PARCIALMENT la manca d'entrada UC076 per a la variant de registre incorrecte/factura immutable correcta; no tanca la classificació general UC074 ni activa configuració.

# Auditoria i reconstrucció del negoci Intranet — Facturació

**Circuit comú UC-074 ratificat:** [criteri de tancament, sortides i reutilització des de la Intranet](uc074-criteri-tancament-i-processos-20261026.md), amb diagrama i correspondència correcta dels UC. [Decisió aprovada](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).

**Revisió acotada d’UC-074 acabada (26/10/2026):** [resultat, troballes i estat propi](uc074-revisio-acotada-20261026.md). 79 PASS en runners existents; diagnòstic addicional amb 1 control PASS i **2 FAIL de contracte** reproduïts. La implementació general continua parcial. UC-001 implementada, UC-004 pendent i UC-008/081 en curs, segons informa la responsable; revisió interna d’UC-005/075/076 posterior. Hosting ajornat, sense frenar la programació.

[Lliurament documental, PDF/diagrama i estat del correu preparat](uc074-lliurament-documental-20261026.md): correu no enviat per manca de transport disponible; artefactes locals fora de Git.

**Abast vigent, 26/10/2026:** [DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md). Aquest front continua només amb la revisió del tractament de factures. Baixes UC-027/072 i canvis UC-026/071 (economia UC-006) queden als seus casos d’ús i no són requisits de tancament d’aquest front; l’auditoria dels dos mètodes es conserva per al traspàs. Les proves locals formen part del desenvolupament; la verificació d’entorn queda per quan la responsable pengi el codi.

**Estat propi:** consulta dels lots 1–6 implementada i provada localment. Resta connectar fets → proposta canònica → confirmació autoritzada → execució/resultat del servei propietari, amb les proves locals corresponents. La manca d’un contracte consumible UC-074 és dependència d’implementació/integració; no és pendent del hosting. Els controls fiscals continuen deshabilitats fins a aquesta integració, sense inventar un classificador o una API nous.

**Tall:** `main` `175bb506144a2b13223f310a83e5a79e8eb4536f`, 24/10/2026. **Front propi:** `audit/intranet-business-methods-facturacio-20261024`. No és una implementació d'UC-074. **DOCUMENTAT / eina offline IMPLEMENTADA; flux operatiu NO integrat ni desplegat.**

**Continuació autoritzada:** [lot 1 de pantalla consumidora implementat en branca](implementacio-lot1.md). Consulta immutable, esborrany transitori i historial fiscal; proposta/aprovació UC-074 encara pendents del contracte propietari, sense activació ni deploy. La resta d'aquest README descriu l'abast i les evidències de l'auditoria inicial.

**Lot 2:** [accés des de Consulta de factures i cerca exacta per número visible](implementacio-lot2.md), amb unicitat i rerelectura autoritzada abans de mostrar el detall. Sense classificació ni permisos fiscals nous.

**Lot 3 (25/10/2026):** [context canònic d’orígens i moviments assignats](implementacio-lot3.md), sense sumar assignacions ni inferir saldo retornable; visibilitat MINIMAL preservada.

**Lot 4:** [família fiscal i navegació original/rectificativa](implementacio-lot4.md), amb nova consulta i autorització independent per a cada destí; sense aprovacions fiscals noves.

**Lot 5:** [documents vinculats, descàrrega PDF pel canal existent i protecció de sortida](implementacio-lot5.md), amb identitat del document validada i nova autorització a cada descàrrega; sense generació ni canvis fiscals.

**Lot 6:** [estats de cobrament/AEAT separats, divergència canònica i propietari del detall](implementacio-lot6.md), preservant MINIMAL i l’execució desconeguda; sense inferir tractament o saldo.

## Lliurables i límit de la reconstrucció

- [Reconstrucció dels cinc mètodes i dependències](metodes-i-regles.md): entrades, ordre real, SQL, escriptures, economia, acadèmia, missatges, errors i diferències entre còpies.
- [Matriu origen/destí/SHA i integració](matriu-metodes.md), amb SHA-1 Git del fitxer i SHA-256 exacte de cada mètode; [inventari reproduïble](inventari-fonts.json) amb intervals complets, crides, SQL de diccionari i SQL inline.
- [Pantalles i reconstrucció d'«Anul·lar factura»](pantalles-i-contracte.md): consulta → fets/causa → proposta del servei propietari → confirmació humana → execució separada. No conté un classificador alternatiu ni habilita cap acció.
- [Dependències de PR i pla de transferència](dependencies.md).
- [Proves executades i ajornades](proves.md).
- [Publicació de branca i bloqueig de PR](publicacio.md), amb [descripció draft preparada](PR-DRAFT.md).

**Estat històric de l’auditoria inicial:** incloïa exclusivament l’eina CLI d’inspecció de fonts. **Ampliat pels lots 1–6 autoritzats:** pàgina de revisió, adaptador/AJAX de lectura, JS propi i proves en branca. No s’han activat ni desplegat. No es modifiquen monòlits, serveis SIF, permisos, flags operatius, migracions ni dades de PrisMa. Els mutadors antics continuen retirats; proposta/aprovació UC-074 i altres operacions compartides mantenen les dependències dels fronts propietaris.

## Decisions aplicables i aprovació

S'han consultat `AGENTS.md`, els README arrel/documentació/Intranet/SIF, el [protocol canònic](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), el [registre de decisions](../../../00-control/01-governanca/registre-decisions.md) (02/06 i 18/06/2026), i la [política de rectificació/subsanació/anul·lació](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). També els dossiers UC-001/005/007/027, UC-072 en #908 i UC-074 en #1296/#1313.

**Font d'aprovació d'aquest encàrrec:** instrucció expressa de la responsable en la conversa «Auditoria i reconstrucció de mètodes de negoci de la Intranet — Facturació», 24/10/2026. Ratifica, sense substituir les decisions canòniques, aquests límits:

1. El decisor fiscal segons causa real substitueix l'anul·lació genèrica des del 18/06/2026.
2. Si una operació afecta una factura emesa, cal proposta de tractament i confirmació d'una persona autoritzada abans de la mutació fiscal.
3. Secretaria, Gestió i Facturació són àmbits funcionals autoritzats per a aprovació fiscal ordinària; els **rols i permisos efectius** es comproven al backend. No són literals de rol nous ni autorització universal de qualsevol usuari d'aquests departaments.
4. Rectificativa i retorn bancari són decisions independents. Factures emeses i registres fiscals immutables.
5. No duplicar UC-074 ni #1296/#1313/#880, ni modificar fronts aliens. Cap merge, deploy, FTP, migració o flag.

La fitxa aprovada de rols `DEC-UC074-APROVACIO-ROLS-2026-10-24-01` existeix a [#1296](https://github.com/orgmeriemprismacat-del/verifactu/pull/1296), commit verificat `77adaea33b8486e056159073189d4f3dee6d2c5c`, **no integrada al `main` inspeccionat**. Aquest dossier registra la ratificació i la dependència, sense crear un segon ID o alterar aquell contracte en una PR competidora. El criteri fiscal material de cada cas continua **PENDENT VALIDACIÓ FISCAL** quan requereixi assessorament.

## Com reproduir l'auditoria sense executar el monòlit

Des de l'arrel, PHP 8.4 CLI:

```sh
php intranet/tests/test-business-method-source-inventory.php
php intranet/tools/business-method-audit/inventory.php > /tmp/inventari-intranet.json
bash intranet/tests/run-uc001-retired-methods.sh
```

La primera ordre valida l'extractor amb comentaris, funcions niades, claus entre cometes/interpolacions, mètodes finals, fonts truncades i SQL; després comprova les tres fonts completes. La segona només llegeix text: **no inclou ni instancia** el monòlit, no consulta BD i no fa HTTP. Un mètode/helper/SQL requerit absent provoca error, no una afirmació d'absència basada en sortida truncada. Les crides i l'SQL inventariats són evidència estàtica; no prova que totes les branques siguin assolibles. Els cossos rere els `throw 410` consten com a font, mai com a writers actius.

No executar els cinc mètodes originals per «provar-los»: tenen efectes reals sense transacció global. La suite de retirada usa classes completes sense constructor operatiu ni BD. Les proves d'entorn de Moodle/SMTP/SIF es mantenen ajornades.
