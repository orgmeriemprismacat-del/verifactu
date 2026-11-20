> **Annex de paritat original, 20/11/2026:** els avisos de cursos pendents es basen en `curs.ESTAT=P` i `inscripcions.INSC CURS=0`, diferenciant `correu_pendent_inici` (individual) de `correu_pendent_inici_gen` (general). La fase nova conserva les llistes d'edicions i els esborranys individuals al servidor; el correu a l'alumne, el resguard de Secretaria i el canvi del flag **només després de lliurament confirmat** continuen pendents d'un outbox/worker validat. Els imports WEB només intervenen per decidir el bloc opcional de pagament. No es declaren enviaments ni activacions.

> **AMPLIADA PER [DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03](DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03.md):** la preferència de lectura `A_PAGAR`/`PAGAMENT` del WEB no es limita als avisos: s'aplica a totes les consultes de pagament de la intranet on les dades siguin suficients. El SIF es consulta quan és necessari; no canvien les operacions econòmiques/fiscals canòniques.

# DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02

**Data:** 20/11/2026. **Estat:** ACORDADA per aclariment explícit de la responsable a ChatGPT el 20/11/2026 («exacte» en resposta a la proposta d'utilitzar A_PAGAR i PAGAMENT). **Substitueix parcialment** DEC-INTRA-AVISOS-LECTURA-SIF-2026-11-20-01: la consulta SIF ja no és obligatòria per a comunicacions rutinàries.

## Decisió funcional

Per als **avisos i comunicacions habituals de Secretaria**, consultar els camps `web.inscripcions.A_PAGAR` i `PAGAMENT` de la matrícula, com feia el programa original, i determinar el text complementari:

- `A_PAGAR = 0` i `PAGAMENT = 0`: sense import a pagar, correu habitual.
- `PAGAMENT >= A_PAGAR` i imports coherents: el WEB registra pagament complet, correu habitual.
- `PAGAMENT = 0` amb `A_PAGAR > 0`: no consta pagament al WEB, afegir instruccions de pagament al correu habitual.
- `0 < PAGAMENT < A_PAGAR`: pagament parcial, afegir instruccions amb l'import comercial pendent.
- Valors inexistents, incoherents o negatius, IDPAG compartit, matrícula especial, baixa/canvi o discrepància coneguda: revisió separada; **no afirmar un deute exigible**.

No exigir una factura SIF per enviar avisos rutinaris: hi ha inscripcions correctes que encara no tenen factura. Les dades WEB són una **projecció/estat comercial** que pot quedar temporalment desfasat després d'un cobrament si falla la sincronització. SIF continua sent l'autoritat dels cobraments confirmats, devolucions, rectificatives i deutes fiscals. Les reclamacions formals i casos especials requereixen lectura i conciliació SIF abans d'afirmar exigibilitat.

## Condicions de recuperació

- Conservar les plantilles originals i el contingut principal dels missatges; afegir només el bloc opcional de «com pagar» quan correspongui.
- L'enllaç destinat a l'alumne ha de provenir del circuit autoritzat existent (UC-106). Mai inventar, reusar un enllaç revocat o deduir un URL a partir d'un IDPAG.
- Els correus només es reactivaran amb POST, sessió/rol, CSRF, destinataris actualitzats, outbox i control d'idempotència, no amb els GET històrics.
- Queden fora de l'abast: Passar pagaments, Factures, Consulta info i Canvi de curs.
- No es modifica la fiscalitat, els cobraments, l'AEAT, ni cap registre WEB/SIF des d'aquesta pantalla.

## Implementació en PR #1957

- `IntranetNoticeEconomicPolicy.php` ara interpreta **els imports WEB** en cèntims sense floats.
- `IntranetPendingNoticeWebReader.php` consulta exactament una matrícula a `web_dev.inscripcions` amb el lector existent SELECT-only i detecta IDPAG compartits.
- El controller d'avisos ja no exigeix `SIF_STUDENT_ECONOMIC_READ_ENABLED`, una factura o el model `FULL` de l'UC-042.
- La pantalla de previsualització mostra pagament complet, parcial, sense pagament o revisió i inclou llistat per curs/edició amb selecció de matrícules i esborrany del text complementari. El helper `IntranetRoutinePaymentInstructions` incorpora la plantilla original només si ja disposa d'un enllaç de pagament de destinatari vàlid per a l'entorn, sense consultar o inventar-ne un. **Encara no envia correus** ni genera enllaços. El text complet original, la llista de tutors i les operacions d'enviament segueixen pendents.
- La ruta segueix bloquejada per `INTRA_PENDING_NOTICE_PREVIEW_ENABLED` OFF per defecte i els permisos de `apartats`.

**Documentat i implementat en branca.** Proves PHP i HTTP reals, paritat amb Comvive i desplegament no acreditats fins a executar-les. La PR continua DRAFT / NO-GO d'activació.
