# UC071 · DEV V9.26: canvi del mateix import i perfil WEB pendent

**Data:** 29/12/2026. **Abast:** AL-010/AL-011; evidència real de lectura i previsualització, no execució. Contrast de main `d420f70543b9d84f6b23ab866fac38d4ea295bd7`; els canvis FAC044 posteriors a #2753 no substitueixen el perfil propi d'UC071. Es mantenen DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01 i DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01.

## Prova nova observada a DEV autenticada

Sessió caducada inicialment (401); restaurada. Recàrrega de Consulta alumne, asset `alumnes-canvi-curs.js?ver=9.26-uc071`. S'ha triat una matrícula individual pendent d'alta, 30 h, TUT gener 2027, i l'edició GEST abril 2027 (30 h). No s'han desat dades ni fet servir confirmació.

| Comprovació | Resultat de lectura |
|---|---|
| Origen | 60,00 €, totalment pagat; tarifa Alumne PrisMa validada; TPV acreditat |
| Destí | Tarifa alumne 60,00 €, tarifa ordinària 70,00 € |
| Tipus de canvi | No compta; despeses 0,00 € |
| Total / previsió traspàs / pendent | 60,00 € / 60,00 € / 0,00 € |
| PAY | Sense import pendent; no es genera cap cobrament a la previsualització |
| Facturació | Factura SIF identificada; la UI exigeix verificar si es manté en canviar concepte/edició. No s'ha acreditat conservació ni rectificació final. |
| Moodle | Accessos pendents de verificar |
| Correu | Revisió amb destinatari d'alumne QA, no enviat |
| Continuar | Revisió server amb origen/destí i imports coherents |
| Confirmar | Desactivat: «Falta configurar el perfil d’escriptura de Canvi de curs a WEB.» |

Complementa, no reemplaça, la prova anterior de despeses i pagament acreditat, registrada a l'inventari AL-010/011. No s'han copiat identificadors personals, factures o secrets.

## Diagnòstic i següent pas sense Bash

El missatge correspon a `WRITER_PROFILE_MISSING` a `intranet/app/IntranetCourseChangeCommand.php::connect()`. No és la tarifa de gestió: continuar emplenant `intra_dev.params` no resol aquest perfil. La condició només identifica que el runtime no veu un usuari no buit i/o una contrasenya no buida. **No acredita** quina de les dues manca, si les variables són al fitxer o si l'entorn del procés les sobreescriu.

L'administrador del hosting, des del gestor privat de configuració (o gestor de fitxers privat, sense Bash), ha de revisar que les dues claus existents estiguin presents i no buides a la configuració efectiva d'INTRANET DEV:

- `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER`
- `SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD`

Fitxer per defecte relatiu a l'arrel d'INTRANET: `private/config/runtime-secrets.ini`, fora de `public/`; si `INTRA_RUNTIME_SECRETS_FILE` està configurat, preval la ruta privada efectiva. Les variables de procés existents tenen prioritat, fins i tot si són buides. No incloure valors en Git, captures o xat; no reutilitzar usuari de lectura ni l'escriptor d'un altre propietari. Consultar [contracte dels escriptors](../../../sif/database/permissions/dedicated-web-writers.md) i el perfil COURSE_CHANGE_INTRA. Si no existeix un compte dedicat qualificable, cal que el responsable de BD prepari i validi el compte conforme al contracte, no concedir privilegis amplis ni modificar flags. Repetir previsualització i observar el següent diagnòstic; que desaparegui aquest missatge no demostra execució.

## Límits i estat

- No es canvien fitxers de runtime, privilegis, flags, migracions, propietaris, disseny ni altres apartats. No es declara una nova regla tècnica/fiscal.
- No s'ha accedit a la custòdia privada del hosting, executat PHP CLI ni comprovat `SHOW GRANTS`. Cap escriptura de negoci ni enviament.
- Pendent: qualificació efectiva de l'escriptor, acreditació real FAC044/PAY/SIF, Moodle, prova definitiva de conservació fiscal i execució/reintents, i casos elegibles de despeses 15/60/100 h. NO GO operatiu.
