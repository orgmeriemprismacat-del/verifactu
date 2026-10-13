# DEC-UC006-ESCOLA-ADMIN-2026-10-12 — Administració del responsable escolar

**ACORDADA.** Aprovació: Meriem, encàrrec adjunt «VERIFACTU — Continuar i tancar el cicle econòmic real», 12/10/2026. Autoritza implementació, commits/PR i integració ordinària verificada; no autoritza activació financera o desplegament PRE/PROD.

## Regla i alternativa

S'utilitzen els permisos financers d'edició de facturació i els rols de revocació ja existents a Intranet i SIF. No es crea una aprovació addicional ni es pren un rol del navegador. Es registra l'actor de sessió/HMAC, la referència de l'escola, la referència i versió de la decisió, el text de l'evidència administrativa i la seva empremta calculada al servidor.

L'escola assumeix només el pendent conciliat del grup. Els CHARGE, pagadors històrics, titulars dels diners i F1 originals són immutables. Exemple: A=100, cobrat=40; B=100, cobrat=0; assumpció=160, històric=40. Revocació i assumpció es confirmen juntes o es desfan juntes. SIF rellegeix la família amb locks i rebutja un hash anterior si canvia escola, decisió, actor, fons, cobertura o intents. No reactivar URLs antigues.

Alternatives descartades: repetir 200 EUR de deute, reassignar els 40 EUR històrics, canviar el receptor de la F1 sense rectificació o acceptar imports/actors/booleans de conciliació del navegador.

**Pagador ≠ responsable del deute ≠ destinatari fiscal ≠ titular dels fons ≠ beneficiari.** La primera etapa només admet `PRESERVE_ORIGINAL`; el canvi de destinatari fiscal roman **PENDENT VALIDACIÓ FISCAL**. El nou PAY escolar requereix autorització nova i confirmació fiscal vinculada a la versió vigent; no s'ha implementat en aquest lot.

## Vigència i traça

Supera únicament el pendent d'autoritat administrativa de `DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT.md`: l'encàrrec estableix reutilitzar l'autoritat financera existent. Els pendents fiscals, conciliació lifecycle i verificació d'entorn del document anterior es conserven.

UC-006/015/016/021/023; #679/#702/#741; #747/#743 preservades; #775 fusionada `12222b64633c4168590d0fa8c259ebfc664e2d30`; implementació administrativa a #790. Veure [dossier actual](../../documentacio/04-casos-us/UC-006/13-connector-administratiu-escola-work-2026-10-12.md).

DOCUMENTAT: sí. IMPLEMENTAT: connector i guards a la branca #790; lector #775 a main. PROVAT: PHP pur/lint i compatibilitat DDL parcial, segons dossier. VERIFICAT E2E: no. DESPLEGAT: no. Identitat escolar/catàleg, concurrència, callback real, nou PAY i lifecycle complex continuen bloquejant activació.
