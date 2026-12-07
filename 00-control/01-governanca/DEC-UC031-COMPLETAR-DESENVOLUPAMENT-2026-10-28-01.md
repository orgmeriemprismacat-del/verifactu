# DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01

**SUPERADA PARCIALMENT PER [DEC-UC031-INTEGRACIO-2026-10-28-01](DEC-UC031-INTEGRACIO-2026-10-28-01.md):** la responsable autoritza ara integrar #1392 si el desenvolupament és complet. Només se supera la restricció de merge; es conserva l'històric següent i tots els límits d'entorn, desplegament, FTP, migracions i flags.

## Autorització, abast i estat

Data: 28/10/2026. Responsable: la responsable del projecte. Confirmació expressa en aquesta tasca, posterior a l'auditoria #1392 i als defectes #1389: **«completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET»**.

**ACORDADA l'execució del desenvolupament i la consolidació necessaris per resoldre F-01/F-02/F-03/O-01.** Les concrecions tècniques següents implementen aquest encàrrec sobre els serveis canònics, amb proves locals i continuació als fronts propietaris. No s'atribueix a la responsable una nova qualificació jurídica de causes de negoci. **PENDENT VALIDACIÓ FISCAL dels casos operatius**, configuració efectiva i verificació d'entorn.

L'encàrrec no autoritza merge, FTP, desplegament, migracions de BD ni activació de flags. Es conserva l'ajornament d'entorn #1309/#712. Desenvolupament complet, integració a main, validació d'entorn i desplegament són estats independents.

## Problema i fonts

Main auditat: ebc252d5fbe687741405b14262c1feddb821b272. El circuit UC074/076 existeix, però rebutja el terminal REJECTED/DEAD_LETTER que persisteix UC077; la cua bloqueja una correcció posterior; el selector/modalitats no distingeixen correctament existència remota i rebuig, i permeten una correcció abans del primer enviament.

Fonts oficials consultades el 28/10/2026:

- [AEAT, descripció dels serveis web, v1.0.3, 28/07/2025](https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf), §9.1.2 i §9.1.3.
- [AEAT, validacions i errors, v1.2.2, 08/04/2026](https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf), §6.1, taula d'operatives d'alta.

La implementació diferencia la subsanació ordinària d'un registre existent, la correcció d'una subsanació rebutjada amb registre remot existent i l'alta correctora després de rebuig amb absència remota acreditada. La mateixa distinció s'aplica quan es repeteix el rebuig d'un corrector anterior.

## Contracte de la font i les modalitats

1. La factura immutable continua essent l'única font dels camps correctes. No es canvia número, identitat, imports, línies, matrícula, cobrament, PDF o correu.
2. La font servidor rellegeix la història de la mateixa identitat fiscal i exigeix terminals coherents amb cua, registre, últim intent, XML/request hash, resposta i ancoratges d'evidència. REVIEW, PROCESSING, absència de proves, contradiccions i duplicats no acrediten absència remota.
3. La nova proposta vincula versió de contracte, existència/absència remota i proves a subsanation_state, dins del fingerprint i de la comanda aprovada. Una aprovació antiga pendent no pot generar un XML amb una semàntica diferent; necessita una proposta nova. El replay d'un registre ja persistit es retorna immutable abans de revalidar una operació nova.
4. SUBSANACION genera S/N quan el precedent registrat és acceptat. SUBSANACION_RECHAZADA genera S/S quan hi ha registre remot existent i una subsanació rebutjada. SIN_REGISTRO_PREVIO genera S/X només després d'un rebuig conegut amb absència remota acreditada; RECHAZO_PREVIO conserva compatibilitat només amb el supòsit S/S que li correspon.
5. PENDING/PENDING/0 no habilita una subsanació nova: primer s'ha de resoldre el lliurament de l'original. La cancel·lació UC075 conserva el seu contracte separat.
6. El productor comú i el consumidor UC076 comparteixen la selecció servidor. El navegador no aporta marques AEAT ni prova d'existència remota.

## Continuació de la cua

El resultat fiscal REJECTED i el terminal DEAD_LETTER originals es conserven. Una execució humana aprovada que afegeix el corrector pot aportar, dins de la mateixa transacció, un certificat d'enllaç entre el terminal conegut, la seva evidència, el nou registre/cua i els events d'aprovació/execució.

El lector únic del capçal només deixa de bloquejar un DEAD_LETTER quan comprova íntegrament aquest certificat i la seva coherència amb les dades immutables. Continua seleccionant el primer element pendent real per ID: no salta altres factures per arribar directament al corrector. Un error tècnic, un rebuig sense certificat, un certificat inconsistent, REVIEW, PROCESSING, RETRY no vençut o HOLD persistent continuen bloquejant.

El certificat acredita que s'ha encuat una correcció autoritzada, **no acceptació AEAT ni resolució fiscal**. No tanca automàticament incidències, no reenvia l'original, no allibera el HOLD global i no modifica el payload ni el hash anteriors. Mètriques i preflight comparteixen la mateixa interpretació i conserven el recompte històric de DEAD_LETTER.

## Alternatives descartades

- Marcar el rebutjat com SENT o ACCEPTED, esborrar-lo o canviar-ne el payload.
- Ignorar tots els DEAD_LETTER o reclamar directament el corrector fora d'ordre.
- Inferir absència remota d'un timeout, d'ATTEMPTS=0 o d'una afirmació del client.
- Corregir només el factory sense vincular la nova semàntica a aprovació, persistència i recuperació.
- Restaurar escriptures legacy, copiar configuracions amb secrets o executar una migració d'entorn.

## Procedència, superació parcial i lliurament

**SUPERADA PARCIALMENT, per aquesta reconciliació implementada en branca,** la interpretació de subsanació SIN_REGISTRO_PREVIO=PENDING/0 de la política tècnica 10/10 i la incompatibilitat entre la seva fila REJECTED→SENT i el terminal UC077 integrat. La resta de la política, especialment separació de rectificativa/anul·lació/subsanació/diners, es conserva. La política afectada incorporarà la referència al present document sense esborrar la fotografia històrica.

Fonts de continuació: #1316 (UC074/076), #1296 (cas fiscal comú), #922 (cua/worker), #924 (mètriques/preflight). Composició revisable a la PR existent #1392; no una segona implementació. Els SHA de fonts, deltes, proves i estat final es registren al dossier UC031. La validació de la composició no es presenta com una execució sobre les branques font antigues.

Estat de desenvolupament del lliurament: DOCUMENTAT, IMPLEMENTAT I PROVAT LOCALMENT; DESENVOLUPAMENT COMPLET EN CANDIDATA per al recorregut declarat. [Codi, proves, procedència i límits](../../documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md). Main, validació fiscal operativa i entorn resten separats; cap merge o activació es deriva d'aquesta qualificació.
