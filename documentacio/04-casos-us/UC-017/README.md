# UC-017 · REGALA — compra de regal (R01)

**Revisió documental:** 07/12/2026 · tall de main [596adf51808a](https://github.com/orgmeriemprismacat-del/verifactu/commit/596adf51808ac3d6af894368988190d54653233a). Estat: **consolidació parcial actualitzada; NO-GO operatiu**. S'han consultat els estats de les PR i la governança; no s'ha reauditat tot el codi ni executat les suites. Les PR fusionades a main acrediten integració de codi, no l'activació al hosting. La represa s'empara en [DEC-UC017-UC018-REPRESA-2026-11-23-01](../../../00-control/01-governanca/DEC-UC017-UC018-REPRESA-2026-11-23-01.md); les autoritzacions posteriors són selectives. Cap nova regla fiscal ni autorització de desplegament.

## Contracte i recorregut vigent documentat

Reserva comercial WEB → PAY (sessió o accés recuperat segons el contracte del canal; OTP per a recuperació) → confirmació i revisió fiscal → intenció Redsys SIF → callback signat i worker → una factura, un CHARGE/assignació i un dret GIFT per compra pagada → custòdia de la targeta comercial i notificacions. El retorn del navegador no acredita el cobrament. Identitats de comprador, PAYER declarat, receptor fiscal i bescanviador separades; imports exactes i snapshot immutable. La targeta regal és un document comercial diferent de la factura fiscal; no confondre el codi de bescanvi amb el QR fiscal. El període transitori sense QR fiscal ni enviament AEAT es valida segons la configuració i contracte transversal vigents: no exigir QR ni enviament quan estan intencionadament desactivats, ni relaxar la integritat, la custòdia o la traçabilitat. Aquest dossier no acredita la implementació completa del transitori.

## Adaptacions de novembre integrades (segons metadades GitHub)

| Àmbit | PR / abast |
|---|---|
| Import exacte, PAYER, caducitat, idempotència de compra | [#1962](https://github.com/orgmeriemprismacat-del/verifactu/pull/1962), [#2021](https://github.com/orgmeriemprismacat-del/verifactu/pull/2021), [#2046](https://github.com/orgmeriemprismacat-del/verifactu/pull/2046); data de cobrament bancària acreditada, sense inventar vigència |
| Confirmació visual i fiscal PAY | [#2016](https://github.com/orgmeriemprismacat-del/verifactu/pull/2016), [#2020](https://github.com/orgmeriemprismacat-del/verifactu/pull/2020) |
| Recuperació de pagament, OTP i comprovació prèvia de compra coberta o incerta | [#2019](https://github.com/orgmeriemprismacat-del/verifactu/pull/2019) |
| Retorns Redsys OK/KO amb consulta SIF, selector opac i polling | [#2018](https://github.com/orgmeriemprismacat-del/verifactu/pull/2018), [#2041](https://github.com/orgmeriemprismacat-del/verifactu/pull/2041); [nota de retorn KO](2026-11-28-retorn-ko-compartit.md) |
| PDF comercial: extracció, fons local, style, fonts, UTF-8, mida i QA | [#2026](https://github.com/orgmeriemprismacat-del/verifactu/pull/2026), [#2056](https://github.com/orgmeriemprismacat-del/verifactu/pull/2056), [#2057](https://github.com/orgmeriemprismacat-del/verifactu/pull/2057), [#2058](https://github.com/orgmeriemprismacat-del/verifactu/pull/2058), [#2069](https://github.com/orgmeriemprismacat-del/verifactu/pull/2069), [#2093](https://github.com/orgmeriemprismacat-del/verifactu/pull/2093); consolidació selectiva #2054/#2059/#2060/#2055. [Mètriques Gobold](2026-11-28-paritat-metriques-gobold.md) |
| Targeta només després de cobrament/dret, custòdia i compositor; consulta si PDF no verificable | [#2032](https://github.com/orgmeriemprismacat-del/verifactu/pull/2032), [#2078](https://github.com/orgmeriemprismacat-del/verifactu/pull/2078); [DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01](../../../00-control/01-governanca/DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01.md) |
| Correu original de comanda amb targeta; avisos Gestió i Webmaster, sense Botiga | [#2051](https://github.com/orgmeriemprismacat-del/verifactu/pull/2051), [#2091](https://github.com/orgmeriemprismacat-del/verifactu/pull/2091), [#2095](https://github.com/orgmeriemprismacat-del/verifactu/pull/2095) |
| Resguard intern separat sense credencials, manifest i validacions | [#2087](https://github.com/orgmeriemprismacat-del/verifactu/pull/2087), [#2103](https://github.com/orgmeriemprismacat-del/verifactu/pull/2103) |
| Diagnòstic read-only de personalització/vigència històrica | [#2079](https://github.com/orgmeriemprismacat-del/verifactu/pull/2079); no és migració executada |

| Àmbit comú | Traçabilitat integrada a main |
|---|---|
| Identificació UC-087, tipus i país emissor; paritat amb CURS | [#2077](https://github.com/orgmeriemprismacat-del/verifactu/pull/2077); #2067 és antecedent, no fusionar en bloc |
| Domicili i CP textual, població i país separats; catàleg ES | [#2074](https://github.com/orgmeriemprismacat-del/verifactu/pull/2074), [#2092](https://github.com/orgmeriemprismacat-del/verifactu/pull/2092); aplicació física de DDL i QA no acreditades |
| Accessibilitat, camps obligatoris i renderitzador dinàmic compartit | [#2065](https://github.com/orgmeriemprismacat-del/verifactu/pull/2065), [#2094](https://github.com/orgmeriemprismacat-del/verifactu/pull/2094) |
| Catàleg i terminis; DATE_ADD i exclusió d'edicions tancades | [#2014](https://github.com/orgmeriemprismacat-del/verifactu/pull/2014), [#2044](https://github.com/orgmeriemprismacat-del/verifactu/pull/2044), [#2047](https://github.com/orgmeriemprismacat-del/verifactu/pull/2047) |
| Correus originals, claims per destinatari, històric immutable | [#2037](https://github.com/orgmeriemprismacat-del/verifactu/pull/2037); respectar DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01 |

[Nota postal](2026-11-28-validacio-postal-candidata.md) conserva el seu estat històric; #2074 consta fusionada a main, no DDL aplicat.

## Pendents i exclusions explícites (07/12)

| Estat | Abast |
|---|---|
| Oberta / draft | [#2101](https://github.com/orgmeriemprismacat-del/verifactu/pull/2101): transferència com a alternativa comercial aprovada; gestió provisional amb factura manual i moviment bancari acreditat fins a Passar pagaments. NO afirmar circuit complet ni eliminar la transferència. |
| Oberta / no draft | [#2131](https://github.com/orgmeriemprismacat-del/verifactu/pull/2131): decisió 07/12 de restaurar l'assumpte original amb codi de regal; encara no integrat. No modificar cossos, destinataris ni claims. |
| Obertes / draft | [#2107](https://github.com/orgmeriemprismacat-del/verifactu/pull/2107), [#2114](https://github.com/orgmeriemprismacat-del/verifactu/pull/2114), [#2100](https://github.com/orgmeriemprismacat-del/verifactu/pull/2100): layout responsive i alineacions, desbordament de la targeta, compatibilitat històrica dels documents; no atribuir aquests deltes a main. |
| Ajornades / NO-GO | [#2061](https://github.com/orgmeriemprismacat-del/verifactu/pull/2061), [#2082](https://github.com/orgmeriemprismacat-del/verifactu/pull/2082): lliurament fiscal automàtic a receptor diferent del comprador i gestió REGAL Intranet. No integrar ni activar sense nova priorització. |
| Proves / dades | QA visual, PDF Dompdf real, HTTP, MySQL, Redsys TEST, SMTP, concurrència/replay, conciliació i migració de regals històrics; DDL postal i paritat WEB/PAY al hosting. |
| Validació fiscal | Restitució/rectificació, valor residual i altres variants no aprovades: no derivar cap política nova d'aquest índex. |

**Acceptació mínima:** una compra confirmada → una factura i un cobrament/assignació → un dret; reintents convergents; cap credencial en resguards interns tret dels assumptes expressament autoritzats quan la correcció corresponent s'integri; targeta privada recuperable sense reemetre factura o cobrament. [UC-018](../UC-018/README.md) verifica el consum posterior.

## Antecedent íntegre del 14/10/2026 (històric)

La fotografia següent es conserva per procedència, fonts i CI. Els estats de desenvolupament/pausa, referències P1 i pendents d'octubre queden **SUPERATS PARCIALMENT PER la revisió anterior** només en els deltes identificats; no interpretar-los com l'estat actual.

# UC-017 · Comprar regal · Dossier inicial P1

**Data:** 14/10/2026. **Variant:** R01 de la [matriu canònica WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).  
**Estat documental:** DOCUMENTACIÓ EXISTENT · CONSOLIDACIÓ PARCIAL.  
**Tall de lectura de les fonts:** `ca9ad9f5c944f206932d912e8ff2b87767b3b01e`. **Base de publicació:** `ecd3690a8d24122ab54eed01e4272c8c55175453`.

Aquest és un punt d'entrada revisat a la documentació existent, no una fitxa inventada ni una còpia de tot l'històric. Al tall inicial UC-017 tenia fitxa, UML i auditories al directori històric però no dossier propi en aquest directori: **era dispersió documental, no absència de documentació**. Aquest increment inicia la consolidació i no completa l'auditoria funcional de la UC.

## 1. Abast i separació de responsabilitats

UC-017 cobreix la **compra** del regal. [UC-018](../UC-018/README.md) cobreix el **bescanvi** del dret resultant. Totes dues intervenen en P1; no es promocionen automàticament les 142 UC del catàleg ni totes les variants especials de REGAL.

La matriu P1 és la referència de vigència del recorregut R01. Les especificacions, proves i decisions no contradites de l'històric es conserven. Aquest dossier no aprova una classificació fiscal GIFT, una exclusió comercial, un cutover ni l'activació de cap flag.

## 2. Fonts existents i procedència

Totes les rutes següents s'han localitzat al tall indicat. «Localitzat» no vol dir «diagrama reconciliat amb tot el codi vigent». Els originals no es mouen ni s'eliminen.

| Peça | Font conservada | Revisió d'aquest increment |
|---|---|---|
| Fitxa funcional | [uc-017.md](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-017.md) | Lectura per trams de la fitxa i addendes |
| Cas d'ús integrat | [Comprar regal](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-comprar-regal.md) | Localitzat |
| Classes | [Classes ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-classes-actual-final.md) | Localitzat; reconciliació pendent |
| Seqüències | [Seqüències ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-sequencies-actual-final.md) | Localitzat; reconciliació pendent |
| Activitats i pàgines | [Activitats ACTUAL/FINAL](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-activitats-pagines-actual-final.md) | Localitzat; reconciliació pendent |
| Inventari PHP/JS | [Inventari del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-inventari-codi-php-js-actual-final-2026-10-03.md) | Localitzat; no equival a manifest de release |
| Auditoria | [Traçabilitat del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-auditoria-tracabilitat-2026-10-03.md) | Antecedent localitzat |
| Enduriment | [Implementació del 03/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-implementacio-hardening-2026-10-03.md) | Antecedent localitzat |
| Revalidació | [Revalidació del 04/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-revalidacio-exhaustiva-2026-10-04.md) | Antecedent localitzat |
| Staging comercial F-119 | [Document del 08/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-f119-gift-commercial-staging-2026-10-08.md) | Document llegit; estats de branca datats |
| Evidència operativa | [Plantilla de preproducció](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-plantilla-evidencia-preproduccio.md) | Plantilla localitzada; no és una execució |

Empremtes de control al tall: fitxa `dc8fad92002f17067feecb9fceb319abe417f40f`; F-119 `6cd91d5e6985099ce3e8e8fcd4a445ec1474fdaa`; matriu P1 `f03bd0383ec4d7184691a19703d30b0e3b0f23be`. Són SHA de blob Git, no hashes d'una release desplegada.

## 3. Lectura reconciliada del recorregut P1

**Recorregut inventariat per R01:** `PagamentRegalAutomatic.php` → `/confirmarFacturacioRegal/` → intenció SIF `/api/redsys/gift-intent.php` → callback i worker → liquidació i dret GIFT. La matriu recull la confirmació consolidada amb #777 a main i #761/#767 tancades sense fusió. Aquesta represa llegeix aquesta evidència documental; no ha reexecutat el circuit ni reauditat cadascuna de les PR.

**Persistència esperada segons les fonts:** operació comercial `GIFT_PURCHASE`, intenció i dades fiscals congelades; un CHARGE; factura quan correspongui segons la classificació aprovada; dret GIFT originat per la mateixa compra i notificacions idempotents. F-119 explica el staging abans de crear la intenció i els vincles d'operació/línia, factura i payment. El dret no s'ha de concedir per un simple retorn HTML del navegador.

**Vigència:** les etiquetes «implementat en branca», les dependències de PR i «CI pendent» del 03–08/10 són fotografies datades. No es copien com a estat actual. Per a l'estat de confirmació REGAL que descriu R01, la lectura antiga queda **SUPERADA PER la matriu P1 del 14/10/2026 i la consolidació #777 que aquesta recull**, només en aquest abast. Això no declara F-119 íntegrament revalidat ni totes les seves dependències tancades.

## 4. Pendents separats

| Tipus | Pendent conservat | Evidència per tancar-lo |
|---|---|---|
| Documentació | Reconciliar fitxa, pàgines, PHP/JS, persistència i UML amb un SHA de codi explícit | Mapa font → recorregut → prova; discrepàncies resoltes o identificades |
| D · decisió | Tractament fiscal GIFT, incloent tax/regime/exemption quan correspongui | Decisió aplicable versionada i validació fiscal explícita; no deduir-la del dossier |
| P · prova posterior | Compra completa, callback signat, replay, concurrència i recuperació després del commit | Resultats vinculats al commit i entorn de prova; cap factura, pagament o dret duplicat |
| P · entorn | Cutover/drenatge legacy, configuració, documents i correus | Preflight i evidència controlada de l'entorn; no activar flags des d'aquesta tasca |
| M · dades | Correlació real entre compra, intenció, factura, payment i dret | Evidència de conciliació; no es modifica ni s'importa cap dada aquí |

Un cobrament antic signat requereix conservació i conciliació segons el circuit de callbacks aplicable; no s'ha de convertir en una compra nova ni descartar-lo només perquè no encaixa en la intenció nova. Aquest punt s'ha d'acceptar amb UC-003/051/067/068, no donar-lo per resolt des d'un índex documental.

**Acceptació conjunta R01 → R02:** compra confirmada → dret GIFT → bescanvi autoritzat; reintents convergents i cap duplicació del cobrament o de la factura de compra. El bescanvi s'accepta al dossier UC-018.

## 5. Estat de les evidències i següent consolidació

DOCUMENTAT: fonts històriques existents i entrada canònica inicial. IMPLEMENTACIÓ: recorregut referenciat per la matriu; no hi ha canvis executables en aquest increment. PROVAT: no s'han executat proves PHP/MySQL, HTTP, Redsys, SMTP ni AEAT en aquesta represa. ACTUAL PRODUCCIÓ: no inspeccionada. DESPLEGAT: cap desplegament fet per aquesta tasca.

Cal conservar les perspectives ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT i FINAL sense atribuir al hosting el que només consta al repositori. El següent treball documental és resoldre la traçabilitat específica de R01 amb les peces d'aquesta taula, no reescriure les 142 UC.

La consolidació documental pot avançar amb proves pendents explícites. **Tancament documental i GO operatiu són decisions separades.** Aquest README parcial no acredita cap dels dos tancaments.

Referències: [índex documental](../../README.md), [protocol de decisions DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i [registre canònic](../../../00-control/01-governanca/registre-decisions.md).
