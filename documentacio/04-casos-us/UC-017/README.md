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
