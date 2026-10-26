# UC-090 — Descompte validat després de la compra

**DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01 ACORDADA:** el descompte sol·licitat durant la compra ha d'estar resolt abans de facilitar l'enllaç de pagament. Si se n'aprova excepcionalment un després de cobrar, cal conciliar les quantitats i oferir **al pagador legítim** la possibilitat d'escollir entre devolució i saldo a favor, mai per defecte. [Decisió versionada](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md).

**Estat de desenvolupament:** PENDENT de la integració funcional. Aquesta PR conté **diversos components SIF en branca**: càlcul per línia, política d'elecció, conciliació i lectors WEB/SIF/pagador, control de cobraments compartits, expedient d'aprovació comercial postcobrament i journals preparatoris. Cap d'ells autoritza una resolució econòmica per si sol. **No s'han connectat a cap HTTP, WEB/Intranet, serveis fiscals o operacions de diners.**

- [Expedient d'aprovació comercial postcobrament, 26/10](09-expedient-aprovacio-tardana-2026-10-26.md): nou journal, lector i pont de cobrament compartit WEB/IDPAG–SIF de l'aprovació tardana vinculats a CHARGE confirmat, regla, prova privada i verificació SHA-256, sempre PENDING_FISCAL_REVIEW; **no** és el projector prepagament UC-116 ni un dret a reemborsament. [134 PASS PDO simulat/purs i 6 lints PASS](../../05-proves-i-evidencies/UC-090/2026-10-26-aprovacio-postcobrament-offline.md), SQL només preparat.
- [Procedència del pagador comercial, 26/10](08-procedencia-pagador-comercial-2026-10-26.md): registre PAYER, enllaç, operació i CHARGE confirmat; vinculat a la consulta GRUP/PACK, sense inferir titular bancari ni autoritzar diners. [Proves exactes PHP: 51 PASS / 4 lint PASS](../../05-proves-i-evidencies/UC-090/2026-10-26-pagador-comercial-offline.md).
- [Abast global del cobrament compartit, 25/10](07-assignacio-global-pagament-2026-10-25.md): comprovació SIF de totes les atribucions de cada `UUID_PAYMENT` i contrast amb la família `IDPAG` de WEB. [67 PASS PHP locals / 6 lint PASS](../../05-proves-i-evidencies/UC-090/2026-10-25-payment-global-scope-offline.md). **No acredita pagador ni superàvit disponible.**
- [Linatge econòmic de fons per inscripció](06-linatge-fons-i-pont-sif-2026-10-24.md): validació de càrrecs confirmats, reversions, crèdits i sortides registrades al SIF sense inferir un dret a devolució. [17 comprovacions estàtiques PASS; nous runners PHP NO EXECUTATS](../../05-proves-i-evidencies/UC-090/2026-10-24-linatge-fons-static.md).
- [Lector comercial WEB i pont WEB/SIF](05-lector-web-pont-sif-2026-10-24.md): contrast d'inscripcions i projecció documental UC-116 amb evidència de factura SIF, **sense** establir saldo o pagador. [Revisió estàtica 16/16 PASS; tests PHP nous NO EXECUTATS](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md).
- [Lector SIF per inscripció](04-lector-ledger-sif-2026-10-24.md): consultes SQL preparades amb `FOR UPDATE` a `factura_linia`, `fact_rels`, moviments per inscripció i assignacions de pagament; **25 PASS** de contracte amb PDO simulat, cap pagador/saldo inferit. [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-24-ledger-sif-reader-offline.md).
- [Auditoria inicial i addenda 24/10](01-auditoria-consolidacio-2026-10-24.md): SHA, procedència, recorregut actual i recuperació, sense donar per executables els dissenys antics.
- [Continuació de codi i límits](02-continuacio-conciliacio-eleccio-2026-10-24.md): funcionalitat nova, camps/estats del journal, locks i dependències, proves i pendents reals.
- [Consentiment, prepagament, prova i bloquejos](03-consent-prepagament-i-estat-2026-10-24.md): SHA dels components nous, proves realment executades, dependències #1296 i manques de contracte.
- [Prova inicial del càlcul de diferències](../../05-proves-i-evidencies/UC-090/2026-10-24-preview-pure.md): 21 PASS del primer lot.
- [Barrera de confirmació del pagador](../../05-proves-i-evidencies/UC-090/2026-10-24-choice-policy-pure.md): 18 PASS del segon lot.
- [Conciliació + journal](../../05-proves-i-evidencies/UC-090/2026-10-24-settlement-journal-offline.md): 26 PASS aritmètics + 25 PASS sobre PDO simulat, amb SHA exactes.

**DDL només preparat** en `sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql` i `sif/database/migrations/2026_10_26_000090_uc090_postpay_commercial_approval.sql`, no aplicat en cap base de dades. Sense merge, FTP, flags, SMTP o trasllats de diners. No acreditar MySQL real o idempotència concurrent amb una prova PDO simulada.

**Dependència propietària:** UC-074 té la PR #1296, que no s'ha duplicat aquí. UC-019/020/116, UC-014/112, UC-015/016 i UC-028/029/105 mantenen els seus propis serveis/controls.

La UC-090 segueix **NO-GO** fins que s'hagin implementat el lector autoritatiu de WEB/SIF amb pagador i assignacions reals, autorització real de la resposta del client, classificació fiscal, execució de devolució/saldo i recuperació/notificacions. Proves d'entorn expressament posteriors.

**Històric conservat, no promogut com a vigent:** documentacio-pendent-validacio/06-fitxes-funcionals/uc-090.md i documentacio-pendent-validacio/07-uml-integrat/uc-090-descompte-validat-despres-compra.md.

**Verificació posterior del pont WEB–SIF:** 23/23 PASS PHP amb blobs exactes i 2 lints PHP PASS; el test amb PDO simulat del lector WEB encara NO EXECUTAT. [Evidència actualitzada](../../05-proves-i-evidencies/UC-090/2026-10-24-web-sif-binding-static.md).
