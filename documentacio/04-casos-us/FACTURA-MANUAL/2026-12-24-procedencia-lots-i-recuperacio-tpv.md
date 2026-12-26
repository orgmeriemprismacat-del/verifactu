# Factura manual transitòria: procedència fiscal i recuperació TPV (#2227)

## Contracte de persistència

Un CHARGE original no es reescriu ni se'n crea un altre quan es factura
un pagament històric. Les assignacions i els vincles fiscals annexats
han de conservar exactament el rebut, la matrícula i la línia fiscal.
Si cal repartir un moviment econòmic físic entre dues línies, cada tram
té un UUID lògic estable que deriva de l'UUID físic i l'ID de línia.
La procedència persistent referencia la clau física i el tram, i la vista
lògica exposa el tram sense crear un altre moviment monetari.

La migració 999003 requereix 999001 i 999002, permisos de DDL / vistes /
triggers i escriptors aturats. No s'ha aplicat en cap entorn. Les lectures
de procedència bloquegen les files físiques; un origen repartit no es pot
consumir sense identificar el tram. No es pot revertir directament el lot
físic darrere del vincle fiscal; s'ha d'utilitzar el circuit fiscal i
econòmic corresponent. No es modifica el hash d'un journal ordinari
anterior pel fet d'afegir metadades de projecció.

## TPV

La UI consulta l'ordre DS_ORDER original i verifica notificació signada,
intent congelat, import, matrícula/família, moneda i propietat. Conserva
l'estat de la cua original i diferencia:

* Notificació signada sense job, sense CHARGE: es pot preparar l'alta del
  job canònic sota el bloqueig del DS_ORDER.
* INCIDENT sense CHARGE, sense resultat, sense lease ni projecció
  pendent: es pot fer un únic reintent auditat del mateix job, conservant
  l'UUID, número d'intents i evidència de l'error. No s'inventa un ACK.
* QUEUED/PROCESSING/RETRY: manté el propietari original. No es reencola.
* CHARGE ja existent: es mostra cobertura fiscal absent, parcial o
  completa. No s'ordena un nou cobrament. Un PROCESSED incoherent es deriva
  a revisió.
* CHARGE ja materialitzat però sense cobertura fiscal i amb job
  INCIDÈNCIA: no s'emet F1 per una via alternativa; cal la conciliació/
  lliurament del propietari Redsys amb evidència comercial congelada.
  El reintent canònic del curs exigeix assignacions existents i el de
  PACK/GRUP no pot modificar el payload hash del CHARGE original.

Tots els terminals de factura manual/TPV continuen desactivats, sense
activar Passar pagaments, AEAT o cap desplegament.

## Matriu de validació de lliurament (DEV, no executada en aquesta branca)

| Prova | Resultat exigit |
|---|---|
| 999001, 999002, 999003 amb MySQL 8 i rol real de desplegament | Vistes, claus, triggers i manifest complets; cap alta monetària |
| Lot 95,00, repartit 30,00/65,00; sortida 30,00 | Lot 65,00 intacte; mateixa suma física; aresta exacta |
| Sortida 30,01 sobre tram 30,00; dues escriptures concurrents | Rebuig/rollback sense sobreconsum; cap canvi a l'altre tram |
| Devolució i traspàs sobre trams; reserva abans de vincular | Consum només del tram acreditat; rebut original reservat es rebutja |
| Reintent de la mateixa comanda i fallada després de la reserva | Mateixa operació/UUID; cap F1 ni CHARGE duplicats |
| PACK/GRUP: primera, posterior, mixta i pagament històric | Import comercial, fiscal i WEB conciliats per matrícula; una sola càrrega |
| Rectificativa i consulta econòmica posterior | Traçabilitat original i import residual coherents |
| TPV signat sense job; incident sense efectes; doble confirmació | Un job canònic; un únic reintent auditat; cap càrrega manual |
| TPV amb CHARGE i sense assignació, parcial o completa | Estat diferenciat, sense reencolar ni cobrar de nou |
| PDF, resguard, destinatari gestió/responsable i còpia fixa | Tallar només el correu pendent si falla SMTP, sense reemissió |
| Estat després d'emetre, recuperació i consulta factura | Número, PDF, cobrament i correu de la comanda original |

La validació purament PHP/JS no substitueix aquesta acceptació amb MySQL,
HTTP, SMTP i Redsys. No es pot declarar l'apartat desplegable fins que
aquestes verificacions i el lliurament de casos TPV materialitzats
sense resultat fiscal s'hagin resolt.
