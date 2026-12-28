# DEC-UC004-MULTILINIA-RESERVES-CONJUNTES-2026-12-28-01

**Aprovació:** Meriem, 28/12/2026, petició explícita de completar la fusió de reserves de diferents expedients de matrícula i adaptar els importadors d'evidències externes als selectors signats; integrar a main en mode transitori sense activar flags.

**Abast:** UC004/UC028/FAC044, Gestió de devolucions. Complementa el contracte de la PR #2538: supera la limitació d'un únic expedient de matrícula per rebut. No modifica criteris fiscals, titularitat de fons ni autoritzacions de devolució; no emet rectificatives ni executa devolucions bancàries noves.

## Contracte signat

En `allocations` del sobre UC028-EXTERNAL-REFUND-v1, cada part MEMBER pot incloure `pending_refund_reservations`, llista de parelles `case_id` i `lots`. Cada element de lots conté `uuid_movement` i `amount` en euros amb dos decimals exactes. Exemple sintètic per una part de 8,00 €:

```json
{
  "pending_refund_reservations": [
    {"case_id":"11111111-1111-4111-8111-111111111111","lots":[{"uuid_movement":"33333333-3333-4333-8333-333333333333","amount":"3.00"}]},
    {"case_id":"22222222-2222-4222-8222-222222222222","lots":[{"uuid_movement":"33333333-3333-4333-8333-333333333333","amount":"5.00"}]}
  ]
}
```

El selector pertany al contingut signat; mai és introduït per l'operador ni deduït per importador. Totes les parts MEMBER del rebut l'han d'incloure o totes han de conservar el contracte històric d'expedient únic. La decisió FAC044 ha de ser un dels expedients signats. Les parts de quota USOC i línies lliures mantenen selectors i titularitats independents, inclòs `uuid_application` quan hi ha aplicacions de crèdit específiques. No es duplica una aplicació ni es barregen parts de diferents propietaris sense prova. Transferència i Redsys DEV transitoris amb els gates/ACL ja existents. No es relaxen signatures ni la custòdia privada.

## Persistència i recuperació

Un sol registre UC028, un pagament REFUND i un manifest de projecció WEB compartit. Cada expedient conserva aprovació, lot, versió, reserva, import i propi esdeveniment de liquidació. Els FLOW s'adquireixen per ordre d'identificador; es valida tota la partició i tots els permisos abans d'escriure, la liquidació de cada fill i PREPARE comparteixen transacció SIF. Es verifica que el conjunt complet coincideix amb el journal i que no hi ha associació del mateix pagament a un altre registre. L'ACK habilita els avisos dels expedients segons el circuit existent. Un rebut ambigu, un lot insuficient, una reserva pendent de reconciliar, un conjunt parcial o una versió incompatible no es reconstrueixen ni es reserven de nou: es rebutgen o es revisen.

L'alternativa de crear un REFUND per expedient s'ha descartat perquè duplicaria la identitat monetària externa i fragmentaria la conciliació. També es descarta fusionar físicament expedients o canviar la titularitat.

## Migració, importadors i validació

- `sif/database/migrations/2026_12_28_999010_pending_refund_joint_settlement.sql`: substitueix les unicitat individuals de registre/pagament per claus compostes amb l'expedient. No modifica files ni activa funcionalitats. Cal aplicar-la a l'esquema SIF de l'entorn abans de provar múltiples expedients; el nou flux verifica la presència de les claus abans de registrar diners.
- HTTP privat (sobre en staging per digest) i CLI `import-refund-evidence.php --check` comparteixen validació del format i àmbit transitori. La signatura es comprova sobre el sobre original; la custòdia és immutable. L'origen extern que signa els fitxers ha d'emetre el selector amb els UUID i imports autoritzats; no hi ha emissor extern en aquest abast.
- La previsualització presenta import del propi expedient, altres expedients i altres propietaris. La confirmació d'una previsualització s'ha de fer des del seu expedient iniciador; el circuit de recuperació comprova tots els fills i permisos.
- **IMPLEMENTAT:** codi i migració; **PROVAT parcialment:** proves locals de particions, recuperació i projecció, sense transaccions externes. **PENDENT:** execució SQL i acceptació MySQL/HTTP amb signatura real i concurrència, remeses mixtes en DEV i proves integrals postmigració. No desplegat; cap flag activat.
