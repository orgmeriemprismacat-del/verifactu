# UC-028 · Fase transitòria · tall 11/12/2026

Referències: #1396 (QA d'entorn), #2177 (acord funcional), #2178 (reserva i devolucions pendents).

## Abast d'aquesta candidata

- Reutilitza el workflow de registre extern verificat de #1390.
- Nova restricció optativa, **OFF** per defecte: només nous REFUND amb prova liquidada Redsys o transferència i sense consum directe o intermedi de credit_balance ni compensació. No és un interruptor d'activació.
- Revalida la restricció en preview i confirm per a casos nous; no bloqueja la recuperació de moviments prèviament confirmats. Conserva evidència, titularitat, idempotència, journal, locks i origen canònic.
- No emet rectificatives ni executa cap devolució bancària. El codi existent registra fiscal_impact=NONE.
- Els orígens sense CHARGE/factura/lot SIF verificable continuen en revisió; no sintetitzar diners a partir de PAGAMENT.
- No s'ha modificat la política fiscal existent, ni flags efectius, ni s'ha desplegat.

## Pendents abans d'ús DEV

1. #2178: reservar l'import contra traspassos i altres retorns en transacció SIF; vincular la decisió/evidència al pendent i al seu origen. Confirmar REFUND i actualitzar pendent parcial/total dins la mateixa frontera; conservar cas en REVIEW si resultat incert.
2. Projectar PAGAMENT de WEB postcommit amb UUID_PAYMENT i journal idempotent; no restar per segona vegada amb ACK perdut. Conciliar errors i no repetir devolució.
3. Interfície Gestió contextual: mostrar inscripció/cobrament, import reservat, canal, data, referència i justificant privat verificat; no demanar referències tècniques si ja les proporciona el pendent. No substituir l'autoritat independent per dades de formulari.
4. Històrics sense lots canònics, titularitat compartida i traspàs indirecte (dependència #903): revisar/conciliar abans de mutar. No obviar la cobertura fiscal ni crear una segona R.
5. Validació PHP 8.5, MySQL real, dos operadors, reserva concurrent, Redsys manual verificat, transferència, recuperació i notificació postcommit. Proves noves de PDO simulat incorporades però no executades en aquest tall. No executar Actions ni desplegar.

**NO-GO operatiu** fins completar els punts anteriors; no autoritza activació ni tancament de #1396.
