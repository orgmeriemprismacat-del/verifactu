# Consulta informació alumne · revalidació autenticada DEV · 30/12/2026

Continuació de [reprova CSRF](2026-12-30-consulta-informacio-bloqueig-csrf-dev.md) / #2876 (merge 8dd738448c3d53d6a6b4c7bb3be438ac77641571). Sessió restablerta després de la incidència, GET portada autenticada. El desplegament del candidat de login encara no està acreditat; no donar per provat el 403 nou.

## Reprova física, només lectura

- Cerca avançada amb curs PROVA i any 2026: 5 resultats. Obert un registre de proves autoritzat, amb 27 matrícules: dades personals, registre més recent i grups de matrícula pendents/actives/altres; les accions contextuals es resolen després de la càrrega asíncrona.
- Editor de dades personals GENERAL: carrega els camps i botons Desa/Cancel·la. Cancel·lat sense desar; la comprovació de journal/secret del gate existent supera la càrrega. Això acredita la disponibilitat de lectura/preparació INTRA, **no** el DML o l'ACK.
- ART, matrícula de proves 125438: quatre pestanyes Curs / Dades personals / Inscripció / Pagament navegables; Curs mostra edició exacta, estat Pendent de començar, accessos Moodle desactivats perquè no localitza el curs al Moodle actual. Dades personals llegeix la matrícula seleccionada (no el perfil més recent), Inscripció mostra bloc Descompte i seguiment; Pagament mostra imports WEB contextuals. Sense canvi visual ni flags.
- Errors: «Edita les dades personals» i «Edita les dades d'inscripció» del modal ART: POST personal_fields HTTP 409, `Legacy economic or unqualified SQL blocked; use the authorized SIF operation`. És el tripwire del writer legacy, no un conflicte acreditat de matrícula. Configuració/sessió exacta a confirmar amb el log `INTRA_CONSULTA_INFO_EDIT_CONNECT`; no relaxar la tanca.
- «Edita observacions i reclamacions»: POST personal_fields HTTP 503 `AUDIT_SECRET`, ref `953c9a572fad6a0f`. El codi comprova `INTRA_PAYMENT_AUDIT_SECRET` (mínim 32 bytes). No és un nou compte MySQL, i no es coneix el valor ni si és absent/curt. No canviar el secret ni inferir-lo de credencials DB.
- Historial de gestions SIF d'ART: resposta accessible, sense transaccions/factures/moviments vinculats a la resposta (cas negatiu, no acredita absència de tots els pagaments). Cas positiu LOGO 125439: consulta factura vinculada SIF A2026/2947 i consulta històrica negativa sense error; PDF no disponible perquè «La versió desplegada de la sessió no coincideix amb l’aprovada per UC080.» No requalificar el pin sense prova del blob i aprovació del canal. No s'ha reproduït el cas de factura històrica positiva ni Moodle positiu.
- Cap desament, alteració/baixa, emès/rectificat, moviment econòmic, correu, flag, DDL, canvi de credencial o grant.

## Correctives segures

- Classificar exactament el 409 fix del guard a l'edició com a indisponibilitat (503, WRITER_SCOPE) en comptes de conflicte d'una fila; cap modificació al guard, propietari ni ACL. Conflictes de concurrència reals segueixen sent 409. Missatge tècnic restringit al perfil DEV existent.
- Unificar la comprovació de la clau criptogràfica PAYMENT entre editor/save/preflight: PAYMENT_AUDIT_SECRET, només nom de la variable en el diagnòstic de l'operadora tècnica; cap valor, fallback, nova clau o canvi de format. SIF / credencials INTRA no canvien.
- En GENERAL i PAYMENT, preparar i bind de la sentència exacta abans d'inserir UNKNOWN; una intenció durable és obligatòria abans de l'execució. El callback intern PAYMENT no rep la connexió ni la consulta; si un rebuig de configuració es produeix abans de l'intent, no genera UNKNOWN/CONFLICT fictici; un resultat indeterminat després de la intenció continua bloquejant. Cap transacció fictícia MyISAM, canvi de CAS, escriptura de prova o bypass. La qualificació física segueix pendent.
- 77 comprovacions Node (76 prèvies, 1 regressió nova), suite PHP pura edició/diagnòstic, 14 journal config PASS; sis fitxers runtime/CLI i prova PHP lint PHP WASM. MySQL/FPM i persistència NV.

## Decisió i acceptació pendents

La reutilització explícita que va autoritzar Meriem per INTRA journal ([DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01.md)) no autoritza automàticament un propietari WEB nou ni alterar claus d'evidència. S'ha sol·licitat la decisió de reutilització del compte WEB DEV amb SQL estrictament del propietari administratiu, i de possible derivació versionada de claus amb preservació dels digests anteriors. Mentrestant, mantenir el bloqueig i la comprovació de la clau específica; no modificar els altres perfils. No GO de desament. Revalidar PDF UC080 amb el procediment de release (no pin a cegues), TPV positiu/parcial, Moodle i històric positiu. 

**VERIFICAT** físicament els casos de lectura/obertura i els bloquejos anteriors al candidat; **IMPLEMENTAT/PROVAT** localment diagnòstic i ordre de preparació; desplegament i acceptació NV.
