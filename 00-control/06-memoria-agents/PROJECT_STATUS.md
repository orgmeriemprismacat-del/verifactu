# Estat de projecte (snapshot, no verificat)

Històric UC i PR (octubre, no estat actual)
- UC-003 Redsys asíncron #340, 7 tests unitaris OK, integració #267 pendent aleshores.
- UC-014 compra curs #105, PDF/QR #188, emissor adreça #523, exempcions/rectificatives #501/#526.
- UC-017 regal implementat main, verificació pendent aleshores; REGAL/TALLER/JORNADA pausats.
- UC-020 alumne #54 integrat; read model econòmic pendent aleshores.
- UC-071 canvi curs #391 UUID_CHANGE/UUID_EVENT.
- UC-006/010 devolucions/TPV cadena procedència i duplicats.
- UC-011 històric E_FACT vs EMESA_ABANS_COBRAMENT; inventari migració.
- Intranet: fitxa econòmica alumne, analitzador TPV, passar pagaments, canvi/baixa, consulta original↔rectificatives.
- UC-002 #1218 cobrament factura existent: assignacions factura/inscripció, idempotència, ACK, recuperació, projecció postcommit. Mantenir 503 fins acceptació conjunta; no esperar UC-023 per subflux independent.
- Consulta alumne #1167/#903: mantenir cerca, impedir GET econòmics antics, modal/workspace sense tocar cobraments ni restaurar intranet antiga. Modal antic consumidor #1214 pendent aleshores.
- SAVE_SEND: alumne i Secretaria via getauthSecretaria(); adreça addicional pendent de decisió aleshores.
- UC-023 F1 manual: emissor dins mateixa transacció CHARGE/assignacions, font bancària/comptable autoritzada; ManualFirstFractionAtomicHandoff coordinador no emissor. Confirmació explícita passar pagaments TPV/banc amb comanda/referència i opció dades facturació.
- UC-047/058 #1220/#969/#1020; altres UC relacionats 004,008,009,015,016,020,036,044,049,053,054,078,081,087,088,101,111,112,116,128.
- Conciliar #944 amb #852/#942/#945/#856 multireceptor; #1096 UC112, #1109 UC111.
- Validació històrica pendent 18 suites reals, MySQL8, HTTP/funcional.
- P1 històrica WEB+SIF: curs/pack/grup Redsys→SIF, factura manual intranet, PRE HMAC/intenció/callback/worker/PROCESSED. Després panell SIF, dashboard, exportacions AEAT, versions/declaració responsable, cua/retries, registre AEAT, mode auditor.


## Prioritats recents
Decisions vigents i prioritats (18/12/2026)
- Mantenir mode transitori i devolucions V5. No duplicar motors, writers, projectors ni registres. No merge ni desplegament en les tasques d'integració en curs.
- Secretaria sempre ha de poder efectuar canvi de curs; no exigir consentiment addicional del pagador ni revalidació del consentiment sota bloqueig. Això no elimina titularitat econòmica ni traçabilitat.
- Si l'alumne ha pagat, els diners són seus; si ha pagat una entitat, són de l'entitat. Diferenciar alumne, pagador, titular dels diners, deutor i destinatari fiscal. Deute de l'alumne o de l'entitat segons responsabilitat acreditada.
- #2112 canvi de curs: completar execució acadèmica, matrícula destí, tancament origen, Moodle, pagaments PAY pendents, comunicacions, interfície, recuperació. Connectar #2179, #2181, #2182. Integrar anul·lacions massives FAC044 / lockedCourseCancellation() / massCancellationPlan() / UC-028.
- #2113 baixa econòmica: integrar motor compartit #2182; revisar incompatibilitats pendents. Baixa sense pagament o conservant diners sense compromisos previs permesa; bloquejar devolució anterior pendent de projecció, reserva aliena activa o expedient anterior incompatible.
- #2179 gestor pagador: acreditar titularitat amb fonts independents, pagaments de tercers, empreses, tutors, múltiples cobraments, devolucions, traspassos i USOC. Assumpció del deute i revocació d'enllaç de pagament; mantenir Template.php original. Publicar contractes per #2112/#2181/#2182. Auditar escriptors directes PAGAMENT.
- #2180: retorns externs, baseline, PREPARE, recover, ACK, conciliació, recuperació de confirmacions interrompudes; propietat de connexions i bloquejos compartits; connectar #2181/#2182; contracte #2180#issuecomment-7788773213.
- #2181: expedients devolucions V5, connexió UC028 i anul·lacions massives amb #2112, reserves pròpies consumides mitjançant #2182; no alliberar reserves anticipadament. Conciliació i resolucions econòmiques.
- #2182: writer compartit de traspàs sobre reserva pròpia, consum atòmic, conservació romanents per lot, traçabilitat CHARGE original, concurrència i exclusió reserves alienes, idempotència, recuperació, contractes d'integració, reutilitzar projector existent. No consentiment del pagador com a precondició del canvi.
- Bloqueig transversal cobraments PAY i recuperació integral UC-028 → FAC044 → WEB.
- Treball paral·lel proposat amb Claude: auditoria PHP 8.5, proves unitàries workers, seguretat WEB/INTRANET, interfícies/modals, Moodle, escriptors PAGAMENT, SQL/índexs, auditoria independent sis PR prioritàries. Separar branques i responsabilitats.

