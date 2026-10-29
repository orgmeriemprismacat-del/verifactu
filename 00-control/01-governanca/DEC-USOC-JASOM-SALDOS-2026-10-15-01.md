# DEC-USOC-JASOM-SALDOS-2026-10-15-01

**Data:** 2026-10-15  
**Estat:** ACORDADA per la responsable funcional.  
**Abast:** WEB, PAY/SIF, intranet de secretaria, futura intranet-alumne, UC-019/020/023/111 i baixes/crèdit.  
**Validació fiscal:** la regla comercial està aprovada; la forma documental/fiscal concreta s'ha de validar contra el conveni i la normativa abans de PROD quan sigui necessari. No reobrir la distribució econòmica ja aprovada.

## 1. USOC: dues variants diferents

### Afiliació USOC ordinària
- L'alta entra pel circuit normal.
- `TIPUS_DESC=4` identifica la família de descompte.
- Es persisteix `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`.
- L'alumne assumeix el preu net resultant del descompte.
- No es crea cap obligació econòmica d'USOC pel sol fet de ser afiliat.

### Curs personalitzat finançat per USOC
- L'alta entra per `web/ajax/enviarInscripcioAfiliat.php`.
- Es persisteix `TIPUS_DESC=4`, `ENTITAT='USOC'` i `USOC_PAYMENT_MODEL=ENTITY_FINANCING`.
- L'alumne assumeix la seva aportació configurada (actualment 10,00 € en el conveni indicat).
- USOC assumeix la resta del preu contractual del curs.
- La part d'USOC no és un descompte fictici de l'alumne.
- El SIF ha de preservar el preu total, l'aportació de l'alumne, l'aportació d'USOC i les dues identitats responsables.
- El circuit funcional aprovat és factura de la part de l'alumne i factura de la part d'USOC, vinculades al mateix cas de finançament, sense doble cobertura. Si el conveni o assessorament fiscal exigeix una forma documental diferent, cal registrar una decisió fiscal nova; no alterar silenciosament els imports ni els responsables.

## 2. Docent novell JASOM: saldo promocional nominatiu

- Secretaria continua aprovant o denegant des de la pantalla existent.
- Aprovar docent novell NO crea encara saldo utilitzable.
- La decisió queda registrada/projectada al SIF i el benefici queda pendent de cobrament.
- El saldo es concedeix només quan JASOM està íntegrament facturat/cobrat i conciliat.
- Import concedit: import elegible efectivament pagat i conciliat segons el servei canònic.
- Una única concessió per titular/origen; reintents i callbacks duplicats reutilitzen la concessió.
- El saldo pot consumir-se parcialment en compres futures fins exhaurir-lo o caducar.
- El romanent conserva la caducitat original.
- No és obligatori exposar ni exigir un codi promocional: el titular autenticat pot seleccionar el seu saldo disponible.
- El consum és un descompte promocional de la compra de destinació, no un `CHARGE` bancari ni un saldo monetari retornable.

## 3. Presentació a l'alumne

La vista futura mostra:
- saldo total disponible per a cursos;
- desglossament per naturalesa: saldo monetari i saldo promocional;
- origen de cada saldo;
- import concedit/original;
- import disponible;
- imports reservats;
- aplicacions/consums;
- caducitat quan existeixi.

Exemple promocional:
- +80,00 € concedits per JASOM, vàlids fins a la data de caducitat;
- -60,00 € aplicats al curs XXX;
- 20,00 € promocionals disponibles.

No s'ha de confondre el saldo total visible amb la naturalesa jurídica/econòmica dels components.

## 4. Baixes, saldo monetari i devolucions

- Una baixa no converteix automàticament l'import facturat en diners disponibles.
- Primer es calcula i registra la liquidació econòmica/fiscal de la baixa.
- Els diners reals que quedin a favor de l'alumne poden crear `credit_balance`, amb traça a `enrollment_fund_movement`.
- Aquest saldo monetari és diferent del saldo promocional JASOM.
- Si més endavant l'alumne demana devolució de diners, s'executa el REFUND corresponent contra els fons disponibles i es consumeix/reserva el saldo perquè no pugui gastar-se alhora.
- No es duplica una rectificativa ja emesa per la baixa només perquè posteriorment es faci el retorn bancari.
- Si la baixa afecta una compra pagada parcialment amb saldo promocional, la part promocional no es converteix automàticament en diners retornables: segueix el seu propi lineage/recovery.

## 5. Invariants tècnics

- Imports monetaris en DECIMAL/cèntims exactes; no `float`.
- Oferta: selecció del client → càlcul servidor → validació → snapshot congelat → cobrament.
- La validació ja feta per secretaria es revalida per estat/vigència, no es torna a decidir manualment.
- Reserva/consum de saldos sota lock i idempotència.
- `payment_transaction` representa moviments/compensacions econòmiques; el benefici JASOM no s'hi registra com un ingrés bancari.
- `enrollment_fund_movement` conserva la procedència/destinació dels diners reals.
- `credit_balance` conserva saldo monetari.
- `commercial_entitlement` + `novice_promotion_grant/application` conserven saldo promocional.

## 6. Estat de lliurament

- DOCUMENTAT: sí, en aquesta decisió.
- IMPLEMENTAT: parcial; classificació WEB USOC i serveis SIF previs existeixen.
- PROVAT: només quan s'executin els tests de la branca.
- VERIFICAT HOSTING / E2E: pendent.
- DESPLEGAT: no.
