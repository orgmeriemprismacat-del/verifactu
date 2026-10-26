# UC-020b · Contracte de notificació neutra després de la conciliació

**Data:** 17/10/2026. **Estat:** peça pura en PR #973, NO enviada ni integrada ni desplegada.
**Main reconsultat:** `252cb7514c709f800c64b14638e5df1cfabff8e3`. **Dependència:** #972/UC116 i projecció SIF/WEB encara no integrades a main; #996 és propietària del gate de pagament.

## Funció implementada

El nou `SensitiveDiscountNeutralNotificationPlan` construeix un missatge compatible amb `NotificationOutboxRepository::enqueue`, però **NO l'escriu ni el transmet**. Un backend autoritzat ha d'haver llegit la matrícula, verificat el rebut WEB, l'actor, els permisos, i rellegit els dos treballs SIF amb estat `REVIEW/DONE` i `PRICE_PROJECTION/DONE`. El planificador comprova la vinculació de cas, operació, inscripció, evidència i hash dels treballs i exigeix el mateix estat que el rebut WEB, en aprovació i denegació.

La plantilla genèrica `COURSE_PRICE_UPDATED_ALUMNE` i la seva versió s'han de configurar explícitament al futur consumidor (sense valor de versió per defecte). **No existeix aquí aprovació de la plantilla, del seu text o del destinatari definitiu**; fins que no es decideixin, aquest codi no autoritza enviar cap correu. El planificador només permet aquest codi neutre i rebutja plantilles que identifiquin una categoria sensible.

El resultat és un envelope amb `idempotency_key` estable per ID d'inscripció, `recipient_type=ALUMNE`, `recipient_hash=SHA-256(correu WEB fiable)` i payload amb `COURSE_PRICE_UPDATED`, `inscription_id`, `price_reconfirmed=true`, `payment_link_status=NOT_PROVIDED` i `contains_personal_cause=false`. **No hi ha destinatari en clar, categoria documental 5–8, tipus de justificació, diagnòstic, actor/revisor, document, import desglossat o URL de cobrament al payload.**

En denegació i canvi a Alumne PrisMa/ordinària, es conserva el mateix idempotency key per inscripció i la mateixa plantilla genèrica. El catàleg i text final, política de contactes i missatgeria/postcommit segueixen pendents. Els usuaris no reben res en aquesta PR.

## Proves executades

- `sif/src/Service/SensitiveDiscountNeutralNotificationPlan.php`: blob Git `8f9821858df18960085871528b67441e84448247`.
- `sif/tests/run-uc020b-neutral-notification-plan-pure.php`: blob Git `927839a19ab5a7a8c3fdc0de24ea6b765a79ae20`.
- **34/34 PASS · PHP 8.4.24 · 2/2 php -l PASS**, amb SifException real del repositori. Casos positius APPROVED, REJECTED→AP, REJECTED→ordinari i 22 denegacions d'estat, hash, identitat, EMAIL, CRLF, tipus sensible, plantilla i política absent.
- El runner `sif/tests/run-uc020b-offline-suite.php` incorpora aquest test (ara **16** scripts en el manifest); passada local parcial dels **3** runners materialitzats: **3/3 PASS**. La suite completa del repositori no s'ha executat en aquesta sessió.

## No es pot confondre amb notificació enviada

Falta un productor SIF autenticat que, després del finalitzador, torni a validar permisos/recepció WEB i encoli el missatge amb `NotificationOutboxRepository::enqueue` en una transacció SIF segura; també els templates veritablement aprovats, la resolució del destinatari en moment de lliurament, el worker SMTP amb mock i deduplicació postcrash. Aquest codi no habilita pagaments, factures, flags ni SMTP. El P05 canònic continua sense reobrir.

**NO EXECUTAT:** MySQL, HMAC/CSRF, correu ni SMTP de prova, WEB/INTRANET UI, Redsys, PDF/AEAT, desplegament o DDL. **UC-020b segueix PARCIAL / NO-GO**.
