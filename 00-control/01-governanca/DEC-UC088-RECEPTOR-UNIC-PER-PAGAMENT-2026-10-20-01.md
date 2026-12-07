# DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01 — Un receptor fiscal per pagament en un IDPAG amb diverses compres

**Data d'aprovació:** 20/10/2026.  
**Aprova:** responsable del projecte PrisMa, aclariment explícit en la conversa de la UC-088.  
**Estat de decisió:** **ACORDADA FUNCIONALMENT**.  
**Estat d'integració:** **DECISIÓ INTEGRADA A MAIN** per commit `829ac867d93b27bafeba83ed4f626545774589dc` (20/10/2026). Implementació transversal de fraccionament per receptor, proves i entorn **PENDENTS**; no s'han activat flags ni fet desplegament.  
**Base revisada:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`.  
**Abast:** UC-088, UC-015 PACK, UC-016 GRUP, WEB/PAY i SIF, `IDPAG`, `DS_ORDER`, `UUID_PAYMENT`, factures i assignacions.

> **Traça històrica conservada:** al tall `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, aquest text encara constava com a «documentada en branca / pendent de merge»; **SUPERADA PER** la integració `829ac867d93b27bafeba83ed4f626545774589dc`. [#1194](https://github.com/orgmeriemprismacat-del/verifactu/pull/1194) només ha integrat la pantalla/nonce PACK amb gate OFF, **no** ha implementat el fraccionament bancari; #856 i la resta de #1006 continuen pendents de reconciliació contra aquesta regla. Cap canvi de decisió funcional.

## Aclariment exprés de la responsable

«si te el mateix idpag per tant respon a mes d'una compra, en el moment de fer el pagament sera per aquell receptor fiscal sino hauran de pagar fraccionat».

Aquesta instrucció **SUPERa, en el punt concret dels receptors diferents,** la interpretació de `DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01` que permetia **1 CHARGE / N factures a receptors fiscals diferents**. La decisió del 16/10 es conserva com a històric, no s'esborra: la regla actual **NO autoritza** un únic pagament de 200 € imputat simultàniament a factures de receptor A i receptor B.

## Regla funcional vigent

1. Un `IDPAG` pot agrupar dues o més compres/inscripcions; **no determina per si sol** ni el nombre de pagaments ni la identitat del destinatari legal de cada factura.
2. **CADA pagament concret té UN ÚNIC receptor fiscal** informat a la pantalla de dades de facturació del checkout i confirmat en aquell pagament. La confirmació és de qui utilitza el checkout autoritzat, **no** una revisió manual addicional de personal PrisMa. Dades i import s'han de validar i congelar server-side abans de l'intent Redsys.
3. Si diverses compres del mateix `IDPAG` es facturen legítimament al **mateix receptor fiscal**, el pagament pot abastar-les juntes; la quantitat de factures depèn de la cobertura anterior, fraccionaments i obligacions fiscals. **Una única factura amb N línies no és obligatòria per a tots els supòsits**, i el mateix receptor pot tenir diverses factures preexistents.
4. Si les compres requereixen **receptors fiscals diferents**, **s'han de fer pagaments separats / fraccionats per receptor fiscal**. Cadascun té el seu propi `DS_ORDER`, evidència bancària i `UUID_PAYMENT`, sense duplicar un CHARGE ni imputar-li factures d'un receptor diferent. Les fraccions mantenen el vincle comercial amb el `IDPAG`; el simple fraccionament no obliga funcionalment a inventar un nou IDPAG, però cal respectar les restriccions efectives del model i la reserva persistent d'identificadors.
5. La suma exacta de les fraccions, els imports de les inscripcions i la cobertura fiscal s'han de conciliar en cèntims. Una factura antiga del receptor A no pot consumir la part de pagament del receptor B; cap canvi silenciós de receptor després de la confirmació.
6. Davant manca de receptor acreditat, assignacions que barregin destinataris, intents contradictoris o pagament parcial no conciliat: **fail-closed/REVIEW, sense emissió alternativa ni segon cobrament automàtic**.

## Exemples i contraexemples

- **Mateix receptor:** `IDPAG=71` amb cursos de 100 € + 100 €, receptor X a la pantalla; un pagament de 200 € pot cobrir les dues compres de X si el tractament fiscal ho permet.
- **Diferents receptors:** mateix `IDPAG=71` amb curs A per receptor X i curs B per receptor Y; **no** un CHARGE de 200 € amb dues factures de diferents receptors. Dos pagaments separats, per exemple 100 € atribuïts a X i 100 € a Y, cada pagament amb la seva pròpia identitat i traçabilitat.
- **Pagaments fraccionats en el temps:** es mantenen les regles `DEC-FRAC-2026-10-11-01..06`; no emetre noves factures per quantitats ja cobertes per factures vàlides ni deduir automàticament el receptor de qui paga amb targeta.
- **USOC i pagaments de tercers:** no assumir equivalència entre pagador, alumne i destinatari fiscal; validar la qualificació legal abans de donar GO.

## Substitucions i alternatives

**SUPERADA PARCIALMENT:** `DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01` únicament quan defensava un sol `CHARGE` per a diferents receptors. **Continuen vigents** el vincle de diverses compres a un mateix `IDPAG`, la possibilitat de diverses línies/factures amb el mateix receptor, els imports en cèntims, la traçabilitat, la facturació anticipada i els reintents idempotents.

**Alternativa funcional ara rebutjada:** habilitar un executor N F1 per a receptors diferents sota **un únic CHARGE**. Els planners/guards purs i dossiers de PR #1099/#856 que descriuen aquesta alternativa **no constitueixen autorització del runtime**. No esborra ni fusiona automàticament les PR; cal conciliar el codi a la branca integradora abans de qualsevol merge.

**Sense canvi:** variant d'amics #948 **APARCADA** i venda de llibres UC-098 històrica d'una altra societat.

## Disseny, proves i integració necessària

- WEB/PAY: una única identitat fiscal confirmada **per pas de pagament** a la pantalla acordada, vinculada a l'import/fracció elegida; evitar barrejar les dades d'altres receptors del mateix `IDPAG`.
- SIF: revalidar amb dades immutables sota locks que **totes les factures i assignacions d'aquell `UUID_PAYMENT` corresponen al mateix receptor fiscal**, que l'import total quadra i que no es repeteix l'evidència `DS_ORDER`. Un `IDPAG` pot tenir múltiples pagaments amb receptors diferents, però no s'hi pot assignar una factura aliena al pagament concret.
- Replays, postcommit, documents, AEAT i notificacions s'han de reconciliar **per pagament i receptor**, sense segona ordre de cobrament; conservar seqüència i evidència de totes les fraccions.
- Proves de referència: (a) 2 compres/1 `IDPAG`/1 receptor/1 pagament; (b) 2 compres/1 `IDPAG`/2 receptors/**2 pagaments**; (c) rebut parcial i saldo pendent; (d) intento forçar factures de dos receptors en 1 `UUID_PAYMENT` → rebuig; (e) replay i concurrència; (f) preinvoice amb receptor diferent → rebuig.
- Encara **PENDENT VALIDACIÓ FISCAL**: qui és legalment el destinatari en cada categoria de servei i en pagaments de tercers; la decisió funcional no determina per si sola l'obligació tributària.

## Traçabilitat i estat

Fonts: aquest aclariment exprés de la responsable (20/10/2026), `DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01`, `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01`, PR [#961](https://github.com/orgmeriemprismacat-del/verifactu/pull/961) (documentació), [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) (integració, DRAFT), [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) (preflight, DRAFT), [#932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932) (proves/UML, DRAFT).

**DOCUMENTAT:** aquesta PR #961. **IMPLEMENTAT:** NO acreditat el circuit complet de fraccions segregades per receptor. **PROVAT/VERIFICAT/DESPLEGAT:** NO en els entorns. Ni aquesta decisió ni la seva documentació autoritzen merge, TPV real, migracions, FTP, AEAT, flags o desplegaments.
