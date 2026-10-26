# UC088 consumida per UC015 — circuit PACK amb un receptor per pagament

**PR:** [#1346](https://github.com/orgmeriemprismacat-del/verifactu/pull/1346).
**Base:** main `1597450897953a9b8f4252aebec943292a21376b`.
**Estat:** codi complet del perímetre PACK en branca i proves locals executades;
no integrat a main ni desplegat per aquest dossier.

La instrucció de continuació de la responsable és «CONTINUA FINS A ACABAR LA
IMPLEMENTACIO». S'aplica [DEC-UC088-RECEPTOR-CHECKOUT-2026-10-26-02](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-CHECKOUT-2026-10-26-02.md):
les dades inicials són les de l'alumne i el checkout autoritzat pot canviar-les
per una altra persona/entitat, amb avís i confirmació. No hi ha un pas manual
addicional de Secretaria. UC023/047/058/087 es consumeixen com a implementades.

## Comportament implementat

1. PAY reconstrueix tot el PACK des de les inscripcions. La pantalla permet
   seleccionar les d'aquest pagament i pagar-ne el pendent complet calculat
   server-side, o una quantitat parcial. Només s'ofereixen membres amb pendent.
   L'import s'atribueix en ordre ascendent d'inscripció i ha d'arribar a totes
   les seleccionades; les que es pagaran després s'han de desmarcar.
2. La pantalla de facturació proposa l'alumne, permet editar dades UC087,
   mostra l'avís i separa pagador declarat de destinatari fiscal. Sessió, CSRF
   i nonce vinculen receptor, import i selecció al hash de **tot** el PACK.
3. L'endpoint HMAC/rol existent consumeix `recipient_payment_scope` per una
   ruta específica. SIF bloqueja l'operació completa, llegeix historial fiscal,
   cobertures, moviments, propietat dels fons i intents. Contrasta el saldo WEB
   amb SIF abans del banc. Només vincula al receptor les línies seleccionades.
4. Es congela un intent amb `uc088_scope` i es reserva com a màxim una ordre
   bancària pendent per IDPAG. Mateix checkout pendent retorna la mateixa ordre;
   canvis de selecció, receptor, pagador, import o snapshot exigeixen conciliació.
5. El worker consumeix la confirmació congelada i el rebut validat. Reutilitza
   el motor atòmic per assignar factures prèvies i emetre només la part no
   facturada: F1, CHARGE, assignacions, lots/propietat, outbox i cua fiscal es
   confirmen junts. Un DS_ORDER/UUID_PAYMENT només cobreix **un receptor**.
6. Replays i workers concurrents retornen el mateix cobrament. La projecció
   WEB és absoluta i recuperable després del commit. L'outbox i el retorn
   descriuen aquell rebut, no un PACK íntegrament liquidat per inferència.
7. Una ordre caducada no es renova automàticament. La retirada UC112 amb prova
   externa conserva historial i funciona també després de pagaments d'altres
   receptors. Una evidència bancària tardana bloqueja qualsevol successor.

Exemple provat: PACK de 120 € i 90 € (30 € de descompte comercial), mateix
IDPAG. Receptor A paga 80 € del primer; B paga 50 € i després 40 € del segon;
A completa 40 €. Resultat: quatre DS_ORDER/CHARGE, cada pagament amb el seu
receptor, 210 € de factures i fons, sense duplicar els 30 € de descompte.
També es prova una factura prèvia més emissió nova sota un mateix rebut, i una
factura prèvia multilínia que es paga amb dues fraccions sense tornar a emetre.

## Inventari i dependències revisades

| Origen | Destí/canvi | Dependències | Estat i evidència |
| --- | --- | --- | --- |
| Desenvolupament d'aquesta PR | `PackRecipientCheckoutBinding` | Consentiment UC087 i lector/referències UC088 | Normalització, selecció i binding sota lock |
| Desenvolupament d'aquesta PR | `PackRecipientPaymentIntentService` | Stager PACK, intents i custòdia UC112 | Reserva, replay, saldo i retirada verificada |
| Desenvolupament d'aquesta PR | `PackRecipientSettlementScope` | Cobertura fiscal/fons i builder monetari de main | Vista seleccionada sobre família completa |
| Main, modificació selectiva | `InvoiceService`, bridge i worker PACK | Motor atòmic UC023/UC003 existent | Paràmetre d'abast opcional; camí anterior preservat |
| Main, modificació selectiva | Cobertura comercial, outbox, retorn i retirada | Repositoris fiscals i bancaris existents | Receptor únic per rebut i idempotència |
| WEB canònic, modificació selectiva | Gate, scope, confirmació i pàgina PACK | Token, HMAC, CSRF i nonce existents | Selecció i receptor editable sense JS |
| Manifest i plantilles canòniques | PAY inclou les tres classes; nou flag a `0` | Dos inspectors PHP i builder estricte | Paquet revisable, sense dependències amagades |

No es copien `original/` ni `codi-drive/`; no es fusionen #856/#1099 en bloc.
La ruta antiga continua rebutjant marcadors UC088 perquè no pugui ignorar-los.
La nova vista fiscal valida tota la família abans de filtrar per receptor:
rectificacions, factures orfes, propietat incompleta, ajustaments o pagaments
que barregen receptors no es tracten com a saldo lliure.

## Proves reproduïbles

PHP 8.4.27 i MySQL 8.4.13, contenidors locals amb xarxa interna i dades
sintètiques. L'esquema complet s'aplica amb `TestDatabase::fresh()`; no és el
fixture reduït de l'increment 18 i no acredita el hosting.

- `php sif/tests/run-uc088-recipient-checkout-mysql.php`: **15 escenaris PASS**.
  Receptors alternats i mateix receptor, imports parcials, descompte acumulat,
  canvi/selecció aliena/sobrecobrament, ordre pendent/caducitat, callback abans
  del worker, signatura invàlida i snapshot alterat, saldo WEB desactualitzat,
  factures prèvies/emissió nova, multilínia, rollback per fallada d'outbox,
  retry postcommit, dos workers concurrents, retirada/evidència tardana,
  retorn per rebut i endpoint HTTP real local amb HMAC/rol/replay.
- `php web/tests/uc088_pack_recipient_checkout_test.php`: **23 controls PASS**,
  inclosa paritat exacta PAY→SIF, total seleccionat calculat al servidor i
  impossibilitat de reutilitzar el nonce per una altra selecció.
- Productor inicial sobre fixture propi: **27 controls MySQL PASS**.
- **12 scripts UC088 de polítiques PASS**.
- `node sif/tests/run-uc015-checkout-gates.cjs`: **57/57 PASS**, builder
  `--require-complete` i dos inspectors PHP PASS, **2.857 fitxers**, zero
  dependències runtime absents; checkout net `eefd3cc30cc849d111189c6a5f456fdbe374ce87`.
- Sintaxi **26/26 PHP PASS**, YAML i `git diff --check` PASS.

[Evidència final, hashes i logs](../../05-proves-i-evidencies/UC-088/2026-10-26-recipient-checkout-native.json).

La bateria general comparativa executada durant la implementació acaba amb
**3.311 PASS / 414 FAIL** a la candidata i **3.297 PASS / 414 FAIL** a main
`159745089`. Els **414 noms de cas i missatges normalitzats coincideixen**;
cap cas fallit addicional en aquella comparació. El delta de 14 PASS correspon
als escenaris nous carregats aleshores. El gate focal final del commit indicat
executa separadament **15/15**, inclòs HTTP/HMAC. No es presenta la bateria
sencera com a verda ni com a certificació d'un SHA immutable durant la seva
execució; el seu valor és el contrast reproduïble amb main.

CI remota del commit de codi: els jobs inspeccionats UC088 `40422665547`,
UC015 `40422665577` i MySQL `40422665430` retornen **failure sense passos**.
No hi ha execució remota acreditada ni un PASS de CI que pugui atribuir-se al
YAML. Es conserva l'evidència local i no es dedueix la causa dels jobs buits.

El workflow inclou les proves noves amb MySQL descartable i no pressuposa
execució remota PASS per la simple existència del YAML.

## Estat de lliurament

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT:** el circuit PACK
anterior. La fotografia del dossier 18 «sense caller, intent ni settlement»
queda **SUPERADA PER** aquest dossier 19; no queda una connexió de codi pendent
dins d'aquest perímetre. La decisió funcional nova continua en PR fins al merge.

**Integració / entorn:** revisió/fusió i acceptació WEB-DEV→PAY-DEV amb
configuració real, Redsys TEST i lliurament documental/notificació d'entorn es
mantenen separats. No s'han fet FTP, DDL de hosting, SMTP, AEAT o pagaments reals.
Els flags es mantenen OFF fora dels processos sintètics. La comprovació fiscal
externa no es presenta com a feta ni afegeix l'autorització manual descartada.

Perímetre: PACK i receptors NIF admesos per UC087; es conserva el límit defensiu
UC088 de 500 membres i es rebutja completament un lot superior. IDOtro manté
els gates existents. Aquest lliurament no declara implementat un nou canal GRUP
ni l'alternativa retirada d'un CHARGE amb receptors diferents.
