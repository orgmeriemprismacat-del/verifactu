# UC-111 · A111-03 · Bloqueig verificat de l'ordre legacy → SMTP → SIF

**Data:** 09/10/2026. **Branca:** `audit/uc-111-secretaria-smtp-gate-2026-10-09`. **Baseline:** `main@2662d0fa9b50bff660ac352534e3f8bf735a3e3a`.

**Veredicte:** **P0 / NO-GO DE CUTOVER**. Aquesta troballa afecta el handler candidat de la [PR #290](https://github.com/orgmeriemprismacat-del/verifactu/pull/290); **NO** desqualifica el helper pur ja integrat per la [PR #300](https://github.com/orgmeriemprismacat-del/verifactu/pull/300).

## Fonts de codi directament examinades

| Font | Posició | Fet contrastat |
| --- | --- | --- |
| `codi-drive/intranet-actual/Intranet.php` (blob `daf685915414f923cec6becf07a20b127d52ee2f`) | `sendMsgValidatCurosProfessorNovell()`, aproximadament línies **16592–17041** | Executa `updValidNovellByInsc` (VALIDAT=1/2), després instancia `MailSMTPComvive` per a secretaria i alumne, i només llavors retorna «OK». |
| `codi-drive/intranet-actual/MailSMTPComvive.php` | constructor | Invoca `$this->mailer->send();` sense comprovar explícitament el valor de retorn. No és prova que el correu s'hagi lliurat; només evidencia que el codi inicia l'intent SMTP. |
| `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php` (blob `98c90c8ff7ec142a0ede3ceb8ec839ced99dc36d`) | `sendMsgValidatCurosProfessorNovell` → `projectDecision` | Projecta al SIF **després** de completar la mutació i l'enviament legacy; en error del SIF respon pendent/reconciliació però la notificació ja pot haver sortit. |
| `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` (blob `4d560e663c148f399dd9996b14bd85f5e059b7f0`) | `projectDecision()` | Exigeix `recent_titulat.VALIDAT` explícit i concordança d'identitat, de manera que invertir ingènuament l'ordre sense contracte nou tampoc és segur. |

No inferir d'aquestes còpies que la mateixa versió estigui desplegada en producció. **ACTUAL PRODUCCIÓ: NO VERIFICAT**.

## UML: seqüència DESENVOLUPAT i ruptura

```plantuml
@startuml
title UC-111 / A111-03 · ordre legacy observat (NO acreditat PROD)
actor Secretaria
participant "AJAX validació" as H
participant "Intranet::sendMsgValidatCurosProfessorNovell" as L
database "recent_titulat" as DB
participant "MailSMTPComvive" as SMTP
participant "SIF manage.php / Projector" as SIF
Secretaria -> H : POST + CSRF + requestId
H -> H : sessió, rol, actor i replay
H -> L : decisió idInsc/verificat
L -> DB : UPDATE VALIDAT 1/2
L -> SMTP : constructor (secretaria)
L -> SMTP : constructor (alumne)
L --> H : OK
H -> SIF : projectDecision(HMAC)
alt projecció incorrecta, indisponible o pendent
 SIF --> H : error / conflicte
 H --> Secretaria : 409 / pendent reconciliació
 note over SMTP,SIF : El correu ja pot haver sortit abans del SIF
else concordança
 SIF --> H : VALIDATED / REJECTED
 H --> Secretaria : èxit
end
@enduml
```

## Contracte FINAL necessari (NO IMPLEMENTAT)

1. POST autenticat, same-origin, CSRF, rol, actor i idempotència **durable** vinculada a idInsc+decisió (la memòria PHP de la #300 és només una capa local).
2. Mutació de `recent_titulat` controlada per estat esperat/serialització, amb registre durable de decisió `PENDING_PROJECTION`; no enviar cap correu directament des del mètode de mutació.
3. Projecció HMAC al SIF. Fallada després de persistir legacy → `PENDING_RECONCILIATION`, sense notificació d'èxit i amb reintent idempotent; no fingir atomicitat de dues BD.
4. Només amb projecció conciliada, crear un **outbox durable** de notificació amb clau única per decisió/destinatari; worker de lliurament amb intents, estat i auditoria. Atendre fallades incertes del transport SMTP, sense garantir exactament-un-cop si el proveïdor no té idempotència.
5. Tests MySQL 8 amb dues sessions i injecció de fallades entre UPDATE, projecció i SMTP; retorn 409 i prova que cap missatge es genera prematurament. Prova real en preproducció abans de cutover.

## Verificador executable de només lectura

Fitxer: `intranet/tests/uc111-secretaria-side-effects-audit.php`.

```bash
php -l intranet/tests/uc111-secretaria-side-effects-audit.php
php intranet/tests/uc111-secretaria-side-effects-audit.php
php intranet/tests/uc111-secretaria-side-effects-audit.php --require-safe
```

- Sense opció: JSON de fonts/hash/ordre, sortida 0 per inventari. **Un exit 0 aquí NO autoritza integrar.**
- Amb `--require-safe`: sortida **1** i `NO_GO_CONFIRMED` mentre l'escenari unsafe romangui; sortida **2** si no pot inspeccionar fitxers/mètode.
- Si canvia l'estructura i ja no troba el patró: `NO_GO_REAUDIT_REQUIRED`, **mai PASS automàtic**.
- Script pur i read-only: ni SQL, ni SIF, ni SMTP. La verificació local del 09/10 ha comprovat el lint i un fixture sintètic amb `NO_GO_CONFIRMED` i exit 1; **no s'ha executat el script complet sobre la còpia gegant de `Intranet.php` en un checkout local**. Els tres senyals corresponents s'han contrastat directament amb el contingut de `main` llegit a GitHub.

**Decisió sobre PR #290:** mantenir en DRAFT/no fusionar el handler; cal una peça separada per desacoblar decisions i notificacions, amb proves HTTP/SQL/SMTP. El helper i les 9 proves pures de la #300 ja són a `main`, no tornar a importar-los.
