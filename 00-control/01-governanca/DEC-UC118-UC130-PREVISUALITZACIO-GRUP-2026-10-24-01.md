# DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01 — previsualització automàtica, aplicació només confirmada

**Data:** 24/10/2026. **Aprovació funcional expressa:** responsable de PrisMa, conversa UC-118 del 24/10/2026: «Confirmo l'opció B: mostrar una proposta automàtica de recàlcul quan canvia el grup, però aplicar-la només després de confirmació».  
**Aprovació complementària expressa (24/10/2026):** «opció A» sobre els imports pactats manualment: conservar-los com a imports vigents; mostrar una proposta de recàlcul que pot suggerir substituir-los, però sense cap canvi fins a confirmació explícita de Gestió autoritzada.
**Estat de la decisió:** **ACORDADA** per aquests dos punts concrets; **DOCUMENTADA EN BRANCA, NO INTEGRADA A MAIN** fins a un merge autoritzat.  
**Base revisada:** `main@0393b9b277791c08b3c16e25749151492b6e775a`.  
**Abast:** UC-118 (WEB, preparació de grup), UC-091 (trams), proposta **UC-130** (Intranet, grups i preus), UC-112/016/021/088 i pagaments associats. **UC-130 és una numeració proposada, encara no entrada canònica del catàleg.**  
**Separació d'estats:** DECISIÓ APROVADA ≠ IMPLEMENTADA ≠ PROVADA ≠ VERIFICADA ≠ DESPLEGADA. **PENDENT VALIDACIÓ FISCAL** en qualsevol variant que alteri una obligació amb factura/cobrament previ.

## Problema i motiu

El formulari públic de descompte grupal és d'un curs/edició, però a la gestió real una empresa pot agrupar inscripcions de cursos diferents i pactar preus especials. No convé aplicar automàticament un tram a totes les matrícules d'un grup mixt ni sobreescriure preus ja pactats en afegir una persona. La fitxa antiga de UC-118 confonia en part l'editor de grup, el càlcul de tarifes i la facturació, i deixava «quan es tanca» com si fos un tancament permanent.

## Regles expressament confirmades

1. **Opció B:** quan es modifica la composició del grup administratiu a Intranet, el sistema **genera i mostra automàticament una proposta de recàlcul**, però **NO la persisteix com a nova obligació/preu aplicat fins a confirmació explícita**. Una proposta no és `A_PAGAR` efectiu, no és factura i no activa cap TPV.
2. **Opció A — preus pactats manualment:** els imports pactats prèviament **continuen vigents i no es reemplacen per defecte**. La proposta automàtica pot oferir nous imports també per a aquests participants, amb els valors vigents i proposats diferenciats. Només si Gestió amb autorització expressa **confirma la substitució** es pot aplicar una nova versió comercial, subjecta als bloquejos econòmics/fiscals. Si es descarta, caduca o no es confirma la proposta, el preu pactat antic resta intacte.
3. **WEB grupal:** el formulari públic actual només permet **un curs/edició per grup**; no ampliar-lo a multiservici/varis cursos en UC-118.
4. **Cas real d'empresa:** Intranet ha de poder **visualitzar i gestionar grups comercials/administratius amb persones de cursos/edicions diferents**, amb preus negociats i possibilitat de revisar-los manualment; no reutilitzar cegament la tarifa per trams de la WEB. Aquest abast funcional prové de l'aclariment de la responsable del mateix 24/10.
5. **Frontera dels pagaments ja acordada:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`: **un receptor fiscal per cada pagament**. Diversos receptors ⇒ pagaments diferenciats, encara que hi hagi vincle de grup o `IDPAG` compartit. `IDPAG` no és per si mateix una factura ni un únic cobrament obligatori.

## Interpretació operativa conservadora de l'opció B (proposta de disseny, no nova regla aprovada)

- Una edició de membres, curs, edició o condició comercial prepara una versió candidata amb **abans/després per inscripció**, base, descompte, preu comercial, saldo/estat econòmic i motiu de canvi. Per a cada preu manual pactat, la proposta informa de **preu pactat vigent**, **preu recalculat suggerit** i **diferència**; cap reassignació silenciosa. No canvia el preu consolidat fins a «Confirmar proposta».
- La previsualització diferencia **preu pactat** i **saldo pendent `A_PAGAR`**. No es pot utilitzar el saldo restant o `PAGAMENT` com si fos el preu brut històric. Quan el SIF ja té factura/pagament, recuperar-ne evidència autoritativa i no calcular del WEB una segona emissió.
- Abans d'aplicar, rellegir estat i versió, permisos i cobertura sota les fronteres autoritatives; proposta obsoleta, edició concurrent o grup afectat per cobrament/factura ⇒ refusar o derivar a revisió, sense `UPDATE` fiscal/monetari alternatiu al llegat.
- Un canvi de composició pot quedar **en esborrany** pendent de validació comercial; no habilitar un pagament incoherent amb el nou nombre de membres. El model exacte d'esborrany/confirmació s'ha de dissenyar sense traspassar diners.
- El grup pot continuar **obert administrativament** mentre cada oferta/intent/operació fiscal es tracta com una instantània immutable. Aquesta formulació és una **proposta d'aclariment**, encara pendent de confirmació expressa del moment de tancament/renovació, no autoritza modificar una intenció `DS_ORDER` o una factura emesa.

## Alternatives i antecedents

- **NO seleccionada (opció A):** només recalcular si Gestió prem manualment «Recalcular preus»; no mostrar cap proposta en afegir/altra modificació.
- **DESCARTADA (opció C):** aplicar automàticament els nous imports quan canvia el grup.
- **NO seleccionada per als imports pactats (nova opció B):** excloure els imports pactats manualment de qualsevol proposta de recàlcul i permetre revisar-los només des d'una operació diferent. **Opció A seleccionada:** es poden mostrar propostes també sobre pactes, però el pacte vigent es conserva fins a acceptació autoritzada.
- **SUPERADA PARCIALMENT PER aquesta decisió:** la lectura de les fitxes històriques UC-091/118 com si el canvi de tram obligués a **aplicar automàticament** els imports de tots els membres sense una confirmació administrativa. **No queden superats** els controls de snapshot, els càlculs en cèntims ni la necessitat de revalidar una oferta abans d'un TPV.
- **SUPERADA PER `DEC-INT-PACK-GRUP-2026-10-12-01`:** la factura única de GRUP per defecte de les PR/fitxes antigues. Amb una sola persona receptora poden haver-hi múltiples factures segons cobertura i pagaments.
- Preservar `documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-091-descompte-grup-per-trams.md` com a antecedents revisables; no promocionar-los literalment.

## Límits no aprovats encara (no inventar decisions)

1. **Rol i doble validació:** qui pot confirmar una proposta, qui pot aprovar una excepció de preu, motiu obligatori i si un segon rol ha d'autoritzar imports especials.
2. **Abast del recàlcul:** qui compta per als trams en grup multiservici, si existeix algun tram entre cursos, tractament de convenis i descomptes acumulables, i vigència del preu. **JA RESOLT — preu manual pactat:** es conserva vigent i una proposta alternativa requereix confirmació explícita per substituir-lo. Continua pendent la representació tècnica del pacte, la justificació requerida i el permís concret.
3. **Moment concret de congelació:** inici de PAY, confirmació comercial o generació d'intent; com caducar/revocar `DS_ORDER` antic i oferir nova versió sense doble cobrament.
4. **Criteris postfactura/postpagament:** canvis sobre saldos/deute, fraccions, rectificatives i assumpció del pagament particulars→escola. Governen les UC econòmiques existents i queda **PENDENT VALIDACIÓ FISCAL**.
5. **Identitat del grup multi-curs:** si es reuneixen inscripcions que ja tenen `IDPAG` diferents, no modificar automàticament IDs històrics; definir un identificador de grup comercial i relacions traçables sense crear duplicitats.
6. **Places, membres mínims i límits:** el mínim de tres de la WEB no s'imposa automàticament a grups empresarials de gestió interna; pendent de decisió.
7. **Pantalla concreta i model de dades:** utilitzar repositoris, rols, migracions i operacions existents on sigui correcte després d'auditoria; cap autorització de DDL ni `UPDATE A_PAGAR` directe per aquesta decisió.

## Dependències i execució

- WEB: `web/DescompteGrup.php` i alta UC-118/UC-015, correcció acotada en [PR #1287](https://github.com/orgmeriemprismacat-del/verifactu/pull/1287) encara DRAFT.
- UC-091: taula `descomptes_grup`, identificació de tram i precisió per línia. No reutilitzar un descompte de curs com a política aprovada per a cursos diferents.
- INTRANET: proposta UC-130, rol/autenticació, lector de grups i inscripcions; cal inventoritzar `Intranet.php`, rutes i taules sense restaurar el monòlit.
- SIF/PAY: UC-112, UC-016, UC-021, UC-088, `payment_transaction`, `payment_allocation`, cobertura fiscal i `fact_rels`. PR [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) i [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) conserven fronts propis; no fer implementació competidora.
- Administració pagador escola: conservar `DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT.md`, sense convertir la gestió de grup en acceptació fiscal de l'assumpció del deute.

**Resultat d'aquest canvi:** documentació de les decisions **opció B de previsualització + opció A de preservació dels imports pactats**, definició d'UC-118 i proposta d'UC-130 en branca. Sense cap canvi executable, merge, FTP, DDL, migració, activació de flags, Redsys ni desplegament.

## Ampliació posterior — DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02

Aquesta decisió original **continua vigent** per a previsualització automàtica i preservació de pactes fins a confirmació; **SUPERADA PARCIALMENT** la llista de qüestions que declarava pendents els rols, mínim de grup, tarificació de cursos mixtos, abast de preus excepcionals i bloqueig de pagats. La responsable ha confirmat que Secretaria i Gestió poden fer totes les accions UC-130, mínim un participant, grup ordinari d'empresa/entitat, una matrícula en un únic grup actiu, trams independents per curs, pactes per alumne i distinció de canvis comercials/saldo pendent via UCs econòmiques. Un grup pagat és de consulta sense accions d'edició. La confirmació conjunta dels membres i els preus **encara és recomanada però NO APROVADA**, igual que el tractament exacte de fraccions i el tractament fiscal postcobrament. [Nova decisió](DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02.md).
