# DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01

**Estat:** ACORDADA explícitament per la responsable de PrisMa el 24/10/2026 en la conversa d'auditoria UC-090. Documentada en branca/PR #1295, no a main fins al merge. Aplicació completa pendent; validació fiscal pendent quan hi ha factura emesa.

## Context i regla aprovada

La situació habitual ha de ser resoldre el descompte sol·licitat dins del procés de compra abans de facilitar l'enllaç de pagament. Primer es fixa el preu aplicable; després s'emet l'enllaç corresponent. No reescriure cap intenció bancària congelada ni factura emesa.

Excepcionalment, un client pot comunicar **després de pagar** que té dret a un descompte, i PrisMa pot validar i decidir aplicar-lo posteriorment. Presentar un justificant no reconeix automàticament cap dret econòmic.

1. Verificar concessió, compatibilitat i vigència de la norma; conservar oferta comercial congelada, línia/ID_INSC, factura/rectificatives, pagaments confirmats, assignacions i pagador. Calcular amb cèntims exactes. La rebaixa pot reduir deute pendent sense generar cap devolució.
2. Quan existeixi un **import real a favor del pagador** després d'aquesta conciliació, preguntar-li quina modalitat prefereix: **devolució** al pagador original o **saldo a favor** del titular legítim per a una compra posterior.
3. **Sense elecció confirmada del client no executar ni devolució ni abonament automàtic de saldo.** Mantenir l'estat pendent de la seva resposta. Una elecció confirmada tampoc acredita que s'hagi produït una transferència bancària.
4. En PACK/GRUP la reducció s'imputa a l'ID_INSC/línia afectats sense inventar cobraments separats. La decisió econòmica l'ha de prendre el pagador legítim (o representant autoritzat), que pot ser una empresa i no l'alumne beneficiari.
5. Registrar concessió, motiu, dates, snapshots abans/després, import atribuït, receptor/pagador, petició d'elecció, consentiment, actor, REQUEST_ID, idempotència i resultat recuperable, sense adjuntar bytes sensibles al registre fiscal.
6. Si hi ha factura emesa, conservar-la immutable i utilitzar el classificador UC-074 i la correcció fiscal que correspongui. Els serveis de UC-028/029/105 executen, sota autorització i revalidació, la devolució real o el saldo; l'elecció no els substitueix.

## Exemples i contraexemples

- Sol·licitud abans de pagar: validar, aplicar descompte i facilitar enllaç pel preu resultant.
- Factura emesa però no cobrada: valorar correcció fiscal i reduir deute, sense devolució fictícia.
- Curs de 100,00 euros, 100,00 euros pagats i descompte posterior aprovat de 20,00 euros: si el superàvit real és 20,00 euros, oferir al pagador devolució o saldo a favor; fins a l'elecció, no moure diners.
- Curs de 100,00 euros, 50,00 euros pagats, descompte posterior de 20,00 euros: nou preu 80,00 euros; deute pendent 30,00 euros. **No** hi ha 20,00 euros a retornar.
- GRUP pagat per una empresa: preguntar al pagador empresa, no atribuir la devolució/saldo a l'alumne per defecte.

## Alternatives rebutjades i límits

Queden rebutjades la devolució automàtica per defecte, el saldo automàtic, l'elecció unilateral de Secretaria sense resposta del client, la modificació d'una factura o DS_ORDER ja congelats, i un REFUND sense sortida de diners confirmada. Cal validar els permisos per registrar l'elecció, el vincle de la persona que respon amb el pagador i la seva prova durable; aquesta decisió no autoritza un endpoint específic ni defineix l'esquema SQL.

No canvia les regles de preus, elegibilitat, retroactivitat o acumulació de UC-019/020/116. Per casos fiscals particulars, **PENDENT VALIDACIÓ FISCAL**.

## Traçabilitat i estats

- UC-090. Dependències: UC-014/015/016, UC-019/020/116 (descomptes i validacions), UC-074 (correcció fiscal), UC-028/029/105 (devolució/saldo), UC-002/023/088 (pagaments i assignacions).
- Codi en PR #1295: LateDiscountLineDeltaPreview només calcula diferències; LateDiscountCustomerChoicePolicy serà un guard pur sobre un superàvit ja verificat externament. Cap dels dos no pot executar una transacció, generar saldo ni emetre una factura.
- Documentat en branca; implementació econòmica completa PENDENT. Proves de l'entorn, integració, verificació i desplegament no acreditats. Sense merge, flags, FTP, BD ni accions econòmiques.
