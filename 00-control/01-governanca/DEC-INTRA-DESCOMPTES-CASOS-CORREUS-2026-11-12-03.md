# DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03

## Aprovació i motiu

**ACORDADA expressament per Meriem, 12/11/2026:** «donc implementa i arregla», després de l’auditoria de tots els casos i dels correus de Validar descomptes (#1720). La instrucció continua la restauració de la pantalla original i el trasllat de l’històric, i autoritza implementar les correccions identificades. No equival a haver executat FTP, migracions, grants, activació de flags o enviaments reals.

Decisions que es mantenen: [pantalla original i històric](DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md), [permisos d’apartats](DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01.md), [sense nova acceptació](DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md) i [motiu documental al correu](DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01.md).

## Abast implementat

1. **Correspondència original completa.** Els tres circuits utilitzen el mateix context verificat de matrícula i curs, les instruccions originals de pagament i una plantilla comuna. S’inclouen dades personals, curs, dates, hores, import aplicat, fraccionament quan correspon, avís de baixa per resposta i resguard de Secretaria. Assumpte: `Inscripció al curs {títol}`. El motiu sensible només apareix al cos autoritzat; no s’adjunten justificants.
2. **Dues entregues durables.** ALUMNE i SECRETARIA tenen identitats i estat separats. La clau històrica de l’alumne es conserva: completar la còpia que falta no torna a enviar una entrega SENT. El Reply-To de l’alumne és Secretaria; el del resguard és l’alumne. En DEV, To i Reply-To es redirigeixen exclusivament a la bústia QA configurada.
3. **USOC ordinari i finançat.** El llegat es reconeix pel model explícit o per la ruta original inequívoca. Una matrícula pendent i no pagada pot preparar una oferta actual, amb tarifa canònica única i snapshot d’inserció exclusiva. No es reconstrueix fictíciament un preu històric ni es dedueix el finançament de `TIPUS_DESC=4`. S’admeten aprovació i denegació, amb oferta ordinària o d’Alumne PrisMa segons el contracte verificat.
4. **Documentals 5–8.** Es prepara i vincula el cas canònic, amb comprovació d’accés independent. Aprovació i denegació segueixen revisió, projecció, conciliació i registre d’avisos. Un justificant absent, no disponible o antic sense custòdia permet una **denegació administrativa expressa**, amb motiu enumerat i digest de l’estat reread sota bloqueig. Mai permet aprovar sense prova, inventar un fitxer, denegar durant una càrrega en curs o allargar una retenció existent.
5. **Docent novell de qualsevol curs.** Fora de JASOM la validació és administrativa; no concedeix saldo ni drets econòmics. JASOM conserva les condicions comercials i el requisit de pagament complet conciliat. El resguard es consulta per un endpoint privat amb grant de lectura vigent, MIME i hash verificats.
6. **Validacions combinades.** La decisió documental/USOC i la de docent novell són independents i es poden completar en qualsevol ordre. Una altra validació pendent impedeix oferir pagament. El consumidor de saldo JASOM comprova el contracte final autoritzat, el snapshot de l’intent i les factures/cobraments vinculats, sense modificar el snapshot històric ni concedir saldo només perquè hagi canviat `A_PAGAR`.
7. **Pantalla i recuperació.** Es mantenen les dues taules i les columnes originals, les inscripcions pendents, els reintents amb la mateixa identitat i l’històric exclusivament a `/dades/historic/validacio-descomptes/`. La pantalla distingeix validació aplicada, avís registrat, SMTP confirmat i enviament pendent de revisió. Obtenir un enllaç de pagament és una acció separada i no cobra ni reenvia correus.

## Autorització i límits

El personal continua autoritzat amb `apartats`, revalidat independentment al SIF; els justificants i les projeccions conserven grants per expedient. La preparació del cas no concedeix permisos. El botó **Habilita l’accés a aquest expedient** només s’ofereix al propietari configurat i requereix un POST exprés, la seva clau HMAC administrativa i l’accés actual d’edició. Prepara 24 hores d’accés al mateix actor/cas amb els codis ja configurats; no converteix editors en administradors ni reactiva concessions revocades o caducades.

**SUPERADA PARCIALMENT PER aquesta implementació** la limitació tècnica documentada a l’auditoria #1720: correus incomplets, manca de resguard USOC/documental i branques administratives bloquejades. L’auditoria es conserva com a fotografia del codi anterior. No se substitueixen les decisions comercials, fiscals, de custòdia o d’eligibilitat. Tampoc es restaura l’antiga denegació implícita d’un docent novell pendent ni les promeses de codi promocional anteriors al SIF.

Un timeout SMTP després de reservar l’enviament continua sent ambigu: es conserva SENDING per conciliació i no es torna a enviar automàticament. Un Message-ID estable ajuda a conciliar però no acredita entrega ni garanteix deduplicació del servidor de correu.

## Alternatives descartades i traçabilitat

Es descarten copiar el monòlit original, ometre grants per fer desaparèixer un 403, marcar cues com a SENT sense SMTP, recalcular snapshots antics o tornar a validar per reparar un correu. La promoció de plantilles és selectiva i manté l’original immutable.

- Referència original verificada: `original/intranet/Intranet.php`, blob `b4b3ee742c705d823f79533bdf295a61484daf4b`, commit `1dd2f8c9773cd227a108371496d49ef1f02b03c3`.
- Base de comparació de la implementació: `267703cb45a1ee61c020a8620dc0bb989cbc71ba`; conciliació amb el `main` posterior documentada al lliurament.
- [Procediment, dependències i validació pendent](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-COMPLECIO-2026-11-12.md).
- [Evidència local detallada](../../documentacio/05-proves-i-evidencies/INTRA-DEV/descomptes-implementacio-2026-11-12.json).

Estats separats: **DOCUMENTAT i IMPLEMENTAT** en aquest canvi; **PROVAT LOCALMENT** segons l’evidència versionada. La PR/commit acrediten la integració efectiva. **DESPLEGAT, verificació MySQL/Comvive i SMTP real: no acreditats per aquestes proves.**
