# DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01 — Recuperar el contingut dels correus de matrícula amb descompte

> **Àmbit PRE (17/11/2026): SUPERADA PARCIALMENT PER** [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md) només l’exclusió de PRE i la seva redirecció QA. PRE conserva identitat i BDs pròpies, amb destinataris originals. Es mantenen els permisos, la idempotència, els requisits particulars i els pendents de validació funcional/fiscal o de contingut sensible. No acredita desplegament.

**Data:** 15/11/2026. **Estat funcional:** ACORDADA expressament per la responsable: «sobre els correus que s'envieen d'inscripcions amb descompte s'han modificat respecte els que teniem orginalment. està bé afegir la referència interna perquè la necessitem però tot lo altre s'hauria de recuperar».

**Lliurament (15/11/2026):** DOCUMENTAT i IMPLEMENTAT a `main` mitjançant la PR #1805, fusionada en el commit `cbe9e97ac24a701966b277302874d83d4465c784`. Revisió estructural de 22 placeholders i 29 comprovacions estàtiques conformes. **NO VERIFICAT** amb proves PHP/Node natives, MySQL8, HTTP ni SMTP a WEB-DEV; **NO DESPLEGAT** ni autoritzat a PRE/PROD o SMTP real.

## Abast i regla aprovada

1. **Paritat amb el WEB original:** conservar el text, la salutació, el requadre, el tancament i la signatura de `original/web/templates/inscripcions/enviamentInscripcioAmbDescompte.php`. Per als nous registres amb dades completes, generar el requadre amb la plantilla original `getTemplate_Dades_RequadreDadesPersonalsCurs(1)`, amb nom, cognoms, document, correu, telèfon, curs, dates i preu normal / import sol·licitat amb descompte. L'import surt de la cotització vinculada i validada pel servidor (`GROSS_AMOUNT/NET_AMOUNT`), no d'un valor lliure del navegador. **El descompte encara no està aprovat.**
2. **Còpia de Secretaria:** mateix missatge complet de l'alumne i una única referència interna de matrícula per conciliació. **Còpia d'Inscripcions:** recuperar `getTemplate_Inscripcions_EnviamentInscripcioShort` i les dades originals del formulari disponibles, amb la referència interna. Per als expedients històrics incomplets, no inventar camps; mostrar un resum verídic.
3. **Dates:** recuperar l'expressió llarga en català del WEB original amb `Date.php`; no substituir-la per rangs numèrics `DD/MM/YYYY – DD/MM/YYYY` si les dates d'inici i final són vàlides.
4. **Persistència i lectura:** el formulari pendent ha de guardar els camps originals que actualment ometia, de manera atòmica i recuperable sense duplicar matrícula; el lector SMTP ha de consultar efectivament el `DNI` i la `POBLACIO`, imprescindibles perquè no es dispari incorrectament el fallback reduït. Tests de contracte i de paritat per tres destinataris i quatre tipus documentals.
5. **Única excepció obligatòria per estat pendent:** no recuperar encara l'URL de pagament ni l'IDPAG del correu curt. Un justificant acceptat (`READY`) i el seu hash **no** equivalen a descompte aprovat, plaça reservada, factura o pagament. Conservar `VALID_DESC=0`, outbox durable, idempotència, recuperació manual d'SMTP incert i aïllament de destinatari a DEV.
6. **Privadesa:** el cos destinat a l'alumne, el resguard de Secretaria i Inscripcions pot reproduir dades personals i la causa de la sol·licitud com en el correu original, en els circuits amb destinataris autoritzats. Es manté la precaució de no exposar la categoria 5–8 ni el document a l'assumpte, ni publicar justificants en adjunts/URLs. **PENDENT VALIDACIÓ DE PRIVADESA I D'ACCÉS A LES BÚSTIES ABANS D'ACTIVAR SMTP REAL**, especialment tipus 5 i 8.

## Decisions afectades

- **SUPERADA PARCIALMENT** la simplificació del correu intern i dels camps del requadre descrita a `DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01` i la restricció de dades personals al cos de `DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01`. La restauració del motiu documental de l'11/11 segueix vigent.
- **Es mantenen** el bloqueig comercial/UC116, el control d'entorns, els comptes `WEB.params`, les tres notificacions i la necessitat de validació del contingut sensible abans de l'enviament real.
- **Font històrica:** `original/web/ajax/enviarInscripcio.php`, `original/web/templates/dades/requadreDadesPersonalsCurs.php` i `original/web/templates/inscripcions/enviamentInscripcioCurt.php`; no modificar `original/`.
- **Traçabilitat:** PR #1805; `web/app/inc/UC020bPendingEnrollmentWriter.php`, `web/app/inc/Uc020bDocumentReadyNotifier.php`, `web/app/Template.php`, proves `web/tests/uc020b_original_confirmation_mail_*` i dossier UC020b.

## Revalidació i correccions addicionals del 15/11/2026

La PR #1670 havia quedat 692 commits enrere de `main`; no se'n fusiona la branca antiga. El codi i les proves han estat promoguts selectivament a una branca nova basada en `main`, amb manifest de release incorporat sense perdre entrades recents. La lectura de notificació recupera explícitament `i.DNI` i `i.POBLACIO`, sense els quals les plantilles completes no es generarien. Les dates de curs usen l'expressió catalana del `Date.php` original; l'assumpte de Secretaria pren la data registrada de matrícula, no la data del worker; la còpia interna de JASOM mostra `Novell: no` quan la sol·licitud pendent exclou l'opció de docent novell. Totes les altres categories, imports i placeholders originals s'han contrastat contra `original/web`.

**Estats separats:** codi proposat, comparació de fonts i guards estàtics verificats; execució nativa PHP/Node, MySQL8, HTTP i SMTP reals pendents. Ni l'adhesió a main ni els tests estàtics autoritzen el desplegament ni l'enviament real de dades sensibles.
