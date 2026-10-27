# DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03 — autorització expressa per fusionar el codi i ajornar les proves

- **Data:** 27/10/2026.
- **Estat:** ACORDADA per a l'**acció d'integració del codi desenvolupat**.
- **Confirmació expressa de la responsable:** «JA HEM DIT QUE LES PROVES I VALIDACIONS ES FARAN DESPRÉS DE PENJAR EL CODI. CREA UNA ISSUE PER A AIXÒ I SI ESTÀ TOT IMPLEMENTAT FUSIONA AMB EL MAIN».
- **Abast:** UC-080, [PR #1373](https://github.com/orgmeriemprismacat-del/verifactu/pull/1373). Es comprova la integració de la capa externa i s'autoritza el merge ordinari **si el codi funcional és complet**, sense fer de la validació posterior un blocker de fusió.
- **Validacions expressament ajornades i seguides:** [issue #1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376), que ha de romandre oberta després del merge. Les suites PHP, MySQL8, HMAC entre hosts, Moodle amb permisos reals, PDF/QR i proves de revocació són **PENDENTS**, no PASS.
- **Diferenciació d'estats:** `DOCUMENTAT`, `IMPLEMENTAT EN CODI`, `INTEGRAT A MAIN`, `VALIDAT EN ENTORN`, `DESPLEGAT` es declaren separadament; la fusió no acredita QA ni el servidor.
- **Política externa i gates:** no s'alteren les regles de permisos implementades (vinculació fiscal verificada per Secretaria, representació revocable, PDF-only/UUID, grant individual). `DEC-UC080-GRANTS-EXTERNS-2026-10-27-02` resta pendent **pel procediment d'activació real** i la seva operació amb persones/credencials, però ja no bloqueja per si mateixa la integració d'un codi que continua OFF.
- **Proteccions:** mantindre `SIF_UC080_EXTERNAL_ENABLED` i `SIF_UC080_GRANT_ADMIN_ENABLED` **OFF** per defecte, no posar credencials o tokens al repositori, no modificar `original/` ni `codi-drive/`, ni duplicar el circuit intern de #1362/#1369.
- **No autoritzat:** desplegament/FTP, executar migració/DDL en cap hosting, habilitar flags, enviaments SMTP/AEAT, dades reals, aprovació fiscal/operativa de cap nova representació.
- **Alternativa descartada:** retenir indefinidament la fusió únicament per tests d'entorn que la responsable ha decidit executar després de penjar codi. Tampoc no es presentaran aquests tests com executats.
- **Traçabilitat:** `documentacio/04-casos-us/UC-080/15-integracio-completa-circuit-extern-i-gates-de-fusio-2026-10-27.md`, PR #1373, issue #1376, AGENTS.md i registre de decisions.

**Criteri de fusió:** abans de fusionar, consultar `main`, HEAD de #1373, fitxers owner/dependències, errors de codi evidents i disponibilitat de merge GitHub; usar `expected_head_sha` per evitar fusionar un HEAD mòbil. Després, consultar l'estat efectiu de la PR i el nou `main`. Registrar el SHA real de merge si es completa; no anticipar-lo en aquesta decisió.
