# DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01 · Baixa individual V4

**ACORDADA per Meriem, 30/12/2026.** En revisar la discrepància del V4 amb l'emissió fiscal prèvia, la responsable demana completar la implementació i integrar-la amb main. A la pregunta explícita sobre una factura exclusiva de 180 €, retorn de 60 € i conservació de 120 €, respon: «Rectificativa de −60 € i 120 € continuen protegits per la factura original».

**SUPERADA PARCIALMENT PER aquesta decisió** [DEC-FAC044-ACCIO-INTRANET-2026-12-28-03](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md), exclusivament la prohibició d'emissió des de la confirmació econòmica individual en els supòsits ordinaris acreditats aquí. Es manté [DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05](DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md) per a CUR010, el saldo lliure acreditat i altres recorreguts. No transformar la conservació parcial d'AL012 en romanent lliure mitjançant una rectificativa íntegra no demanada.

## Contracte i abast

- A Baixa de curs V4, l'operador selecciona el tractament; desar i comprovar només prepara. En la confirmació explícita de la decisió fiscal/econòmica individual, el propietari UC074/UC005 proposa, valida i emet la R1 per diferències quan la factura F1 exclusiva és d'una única línia exempta, no migrada, amb cobrament directe inequívoc i íntegre, preu WEB = total original = import pagat; cap reserva ni projecció pendent. L'import de la rectificativa és el retorn acordat: total de 180 € → −180 €; devolució parcial de 60 € → −60 €, cobertura restant 120 €. No s'executa el retorn bancari: UC006/FAC044 reserva el retorn efectiu després de rellegir el document emès. WEB/Moodle i comunicacions continuen amb el propietari acadèmic existent.
- Requisits: permís real AL012, permisos fiscals UC074/UC005, gates configurats actuals, autoritat FAC044, intent complet signat amb la referència de baixa i els digests d'input i font; mateixa clau UC074 per baixa, no per reintents o imports diferents. El cas fiscal iniciat impedeix reformular l'intent aplicat: status read-only, diari WEB i pla natiu contrasten aquesta vinculació, inclús en recuperar una resposta perduda. Si ja hi ha document previ no emetre un segon; verificar el document i decisió reals. Per a noves devolucions parcials individuals, la cobertura neta ha de ser exactament l'import conservat. No altera decisions econòmiques aplicades històricament ni l'anul·lació massiva.
- Conservació sense devolució i revisió econòmica: mantenir classificació efectiva i contractes previs, sense inferir una rectificativa o un saldo lliure. Sense pagament/factura conserva el READY existent; factures prèvies sense cobrament i casos especialistes mantenen revisió fiscal existent. Si els totals de factura, pagament i preu no coincideixen (fraccionament o deute pendent), no inferir si s'ha de cancel·lar el deute; falta determinar el tractament del pendent abans d'automatitzar.
- No ampliar els permisos, no introduir emissors, DDL, cron, flags, ni dependre de dades simulades. Mantenir shell, controls V4 i propietaris WEB/PAY/SIF/Moodle. Criteri PENDENT VALIDACIÓ FISCAL i validació física DEV; no GO, desplegament ni emissió efectiva.

## Alternativa descartada

Rectificar −180 € en una devolució parcial de 60 € i convertir automàticament els 120 € conservats en saldo lliure. També es descarta generar un segon document per recuperar la resposta d'UC074 o donar per cobrat/retornat un import amb una rectificativa fiscal.

## Traçabilitat

AL012/UC006 → FAC044 → UC074/UC005. `Fac044IndividualCancellationRectification` i el pla `EnrollmentCancellationApprovalProducer`, transport `manage.php`, `IntranetCancellationCommand`, `baixa-curs.js`. [Proves i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-fac044-revisio-procediment-natiu.md). Codi candidat, proves locals de contracte i DOM, DEV/PRE/PROD no verificat.
