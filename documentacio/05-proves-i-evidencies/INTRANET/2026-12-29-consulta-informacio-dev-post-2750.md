# Consulta informació — revalidació del desplegament de #2743 i #2750 (29/12/2026)

Main verificat: `12d3a808a4b6b3cbb85f80dff2f457a1aabeb842` (inclou #2743 i #2750; #2751 del pagador no es modifica). No hi ha canvis funcionals en aquesta PR; només evidència posterior al desplegament. Abast AL-002/003/004/008, estrictament modal Consulta informació.

## HTTP real INTRANET-DEV
Sessió autenticada; consulta de la mateixa mostra de matrícula PACK i baixa GRUP, sense dades personals a l'evidència. Cap desament, canvi de curs, baixa, moviment, operació PAY ni canvi de flags.

- **Curs:** dates en format 01/12/2026 – 23/02/2027 (guió llarg de la nova projecció), títol del curs, vuit camps, capçalera rgb(20,86,128) = #145680, quatre pestanyes i absència de desbordament horitzontal del contenidor a 1363 px. El disseny V3 d'escriptori és visible; no s'acredita responsive ni paritat pixel a pixel.
- **Dades personals:** lectura i accés a Editar visibles. L'editor continua retornant `AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT` (referència fe2a3314fa54c3b0), Desa deshabilitat. La credencial del journal continua bloquejada abans de la connexió; no s'ha provat escriptura.
- **Inscripció:** GENERAT 0 mostra «No generat»; seguiment sense nota a la mostra; descompte desplegable retorna tarifa ordinària, validat al WEB i 200 EUR. Editor també retorna `AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT` (ff7e293be47596bd). No s'han vist casos positius de GENERAT 1/2 ni seguiment amb nota.
- **Pagament PACK:** 200/200/0 EUR, TPV, data 19/11/2026 09:42:00, camps buits amb guió; IDPAG i informació preservats. #2743 verificat visualment, no s'ha reprovat l'escriptura ni l'històric individual/GRUP en aquesta segona sessió (evidència anterior a #2750 al dossier precedent).
- **Baixa GRUP:** estat Baixa, data 29/12/2026, motiu CURS ANUL·LAT, autor present; nota humana visible, marcador CUR010 separat sota «Mostra el marcador tècnic de la baixa». La correcció #2750 és visible al servidor autenticat com a operador; no s'ha validat amb un altre perfil ni amb un cas de canvi de curs.
- **Accessos:** curs Moodle i inscrits disponibles; qualificacions i participacions deshabilitades per manca de relació acreditada. El destí CUR-002 obre la consulta autenticada amb codi correcte però encara mostra «Consulta no disponible» (HTTP 200). Dependència #2022.

## Proves i conclusió
48/48 proves Node PASS contra el main rellegit; comprovació sintàctica JS PASS. PHP CLI no disponible en aquesta sessió, de manera que les proves PHP i preflight físic segueixen NV. Les projeccions de dates, GENERAT i marcador de baixa de les PR #2743/#2750 s'han verificat desplegades via UI; això no equival a certificar tots els binaris ni la configuració efectiva.

NO GO operatiu complet: cal configurar credencial independent de l'auditoria INTRA amb els grants acordats segons DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01 i executar preflight i prova de desament autoritzada; #2024. CUR-002 #2022, casos amb relació personal Moodle, seguiment acadèmic positiu i coherència després d'un canvi de curs encara pendents. Mode transitori, cap flag activat, cap canvi d'altres apartats.
