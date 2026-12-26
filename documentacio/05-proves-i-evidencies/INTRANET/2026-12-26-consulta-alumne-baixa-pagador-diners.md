# Consulta alumne V12 · Baixa, Gestió del pagador i Gestió de diners

Base inicial: `d1c3e70ebf174cdcfe4e7847f437635c9d7d0045` (#2347); conciliat amb `42831588c9d4b2bddfde394d8bdcbebb38eb16c7`. Revisió de les cinc maquetes lliurades (Consulta alumne, Consulta informació, Canvi de curs, Baixa de curs, Pagador). Sense activar flags.

- Baixa (AL-012): verifica la fase, el tiquet, el pagament acreditat i la conservació exacta de l'import entre retorn, romanent i pendent de decidir. La proposta fiscal agrupada congela els controls durant la resposta; no anuncia una proposta amb estat desconegut ni converteix imports absents en zero. Si el resultat és incert, cal recuperar la preparació. No s'altera el circuit fiscal ni acadèmic.
- Pagador (AL-021): recupera un resguard SIF per actor, DNI original, tiquet i ordre exacta de sessió abans de consultar l'elegibilitat mutable a WEB. Si no existeix el resguard, conserva caducitat, àmbit, ACL, verificació de directori, condicions i escriptor real. Alternativa explícita de reconsulta sense reenviar davant retirada OTP incerta. No es canvien els gates.
- Diners (AL-025/FAC-044): recupera els cinc accessos de la maqueta de Gestió de diners i l'històric. Conservar, sol·licitar devolució i decidir són accessos al gestor real d'expedients; traspassos d'origen/destí dirigeixen al formulari acotat existent, si hi ha una reserva compatible. No són cinc escriptors nous ni es dedueix disponibilitat del pagament WEB. No es recarrega l'expedient manualment durant una mutació.

## Evidència
17 suites Node PASS (inclosa seguretat i contracte de Consulta informació), nou contracte de resposta fiscal, recuperació i accessos, sintaxi JS/PHP i validació pura del mètode PHP de tiquet (alternatives d'actor, DNI, tiquet i command invalidats). La fixture visual de Chromium només executa contractes estàtics per manca de binari. No s'han executat escriptors externs, retorns, rectificatives, correus, migracions o HTTP DEV autenticat amb dades reals. No es declara paritat visual completa ni GO de desplegament; gates, ACL, configuració i propietaris existents intactes.

Conciliació amb el nou propietari d'observacions GESTIÓ: el test contextual comprova la delegació a l'escriptor dedicat i que l'endpoint no executa SQL de notes directament. No s'ha revertit cap canvi concurrent.
