# DEC-UC118-GROUP-PARTICIPANT-VIEW-2026-12-30-01

**Acordada:** Meriem 30/12/2026 demana resoldre els tres problemes detectats, revisar 5/10 participants a DEV i integrar main sense activar flags. Complementa DEC-UC118-GROUP-DRAFT-CONTINUITY-2026-12-30-01, no la substitueix.

**Evidència DEV anterior:** tres membres, 171 EUR (210 sense descompte); l'edició es conserva en tornar del resum però el canal no; l'etiqueta del passaport diu DNI amb lletra. Relectura posterior a l'alta del quart participant encara bloquejada, també amb Actualitza el grup. Causa exacta de hosting no acreditada. No s'ha confirmat cap alta.

**Implementació:** l'ACK opcional participants_v1 retorna la llista HTML escapada i el recompte del mateix draft, després de persistir; expected_count evita afegir sobre un recompte canviat. No es repeteix la consulta completa d'edicions i contacte després de cada incorporació. Es conserva el protocol OK anterior per FTP escalonat i es conserva la recuperació sense reintents d'escriptura. Resum rebutja discrepància exacta entre recompte revisat i draft server-side. El catàleg restaura l'ID del canal i el text d'Altres; mostra el tipus i país real del responsable al resum. No es canvien regles de tarifa, gates, DDL, secrets ni flags.

**Provat localment:** Node fixtures ACK 4→5 i 9→10, desajustos i legacy; comprovació del cablejat WEB/PAY. PHP càlcul amb tarifes del catàleg DEV observades: 5 × 56 = 280 (base 350), 10 × 53 = 530 (base 700). No equival a verificació HTTP de la nova candidata. Cal FTP selectiu de DescompteGrup.php, els endpoints add/summary, JS i pàgina; confirmar les dues tarifes amb el resum real després de desplegar. No activar cap flag ni enviar matrícules en aquestes proves.

**Alternativa descartada:** relaxar el recompte o confiar en el recompte local; es manté l'autoritat del servidor i les proteccions de confirmació.
