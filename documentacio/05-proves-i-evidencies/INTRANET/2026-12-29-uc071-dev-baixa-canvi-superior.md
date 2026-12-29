# UC071 — Revalidació DEV de compra vinculada i canvi a import superior · 29/12/2026

**Abast** AL-010/AL-011, [DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md). Complement de l'[evidència V9.26](2026-12-29-uc071-tarifa-buida-reconsulta.md) i el [smoke V9.25](2026-12-29-uc071-smoke-dev-925.md). Cap nova regla ni modificació de codi.

## Observat en sessió autenticada DEV

S'ha recuperat l'accés a DEV. Consulta alumne carrega encara `alumnes-canvi-curs.js?ver=9.25-uc071`, mentre main conté 9.26. Per tant, no s'acredita 9.26 ni el backend complet a partir d'aquesta visita.

- **Baixa WEB amb compra vinculada:** 100 h, 177 € de preu original i zero pagat; el modal identifica explícitament «Compra vinculada. Cal revisar el conjunt.» i «Inscripció donada de baixa. Cal revisar l’estat del canvi o la compra vinculada abans de continuar.» La selecció individual i Continuar no apareixen. No s'ha reproduït el missatge antic d'expedient individual absent; aquest és un cas exclòs de la comparació individual segons el contracte aprovat, no una baixa individual elegible. No es reactiva ni inventa reserva. Moodle indica inscripció tancada WEB, grup A WEB i accés pendent de comprovació. No s'infereix baixa a Moodle.
- **Canvi de matrícula individual impagada a curs d'import superior:** origen 56,00 €, pagat 0,00 €; destí real TEA abril 2027, tipus 0 (No compta), descompte validat 160,00 € sobre tarifa ordinària 200,00 €. A pagar, total i pendent 160,00 €, variació +104,00 €; noves despeses 0. Continuar habilitat; previsualització server conserva 160,00 €, descompte validat i efecte PAY pendent 160,00 €. Iframe de correu generat. No s'ha desat, cobrat, enviat, creat matrícula ni fet cap operació.
- A la revisió definitiva «Falta configurar el perfil d’escriptura de Canvi de curs a WEB», confirmació desactivada. Moodle pendent de verificar; historial de pagaments buit en aquest cas. Cap efecte fiscal, acadèmic o de correu acreditat.

## Main i verificació

V9.26 integrada (#2737); verificada la presència dels blobs JS i PHP i línia d'asset en main `9e7f293b634424e801dececafcdbcb81cff18ae4`. Rerun Node check dels dos JS i suites `course-change-v9-read-review.cjs` i `course-change-v9-partition.cjs` PASS sobre la revisió de main `49f0b147ca6494a08f1b6bc0f5f9cabc233a1a76` amb els fitxers compartits vigents (lector de pagaments, transport, consulta i pàgina). PHP CLI no disponible; no s'han executat proves PHP o MySQL.

La recent [decisió FAC044 d'acreditació DEV](../../../00-control/01-governanca/DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01.md) manté la necessitat de proves dels escriptors reals, custòdia pels propietaris i permisos segurs. No s'aplica cap excepció ni prova simulada a UC071.

## Pendent (NO GO operatiu)

La consulta SQL aportada per Meriem mostra cinc imports de tarifa buits, no zero acreditat. Recuperar els imports oficials de les durades 15/30/40/60/100 de la font original abans de corregir files de DEV; no inventar imports. Qualificar el perfil WEB, FAC044 i Moodle, desplegar amb autorització la V9.26 i validar l'execució/represa i els efectes reals. No es modifica runtime, flags, permisos ni dades. Aquesta PR només documenta la nova verificació i actualitza AL-010/AL-011.
