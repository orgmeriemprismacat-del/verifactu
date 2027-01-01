# DEC-INTRA-STUDENT-ADMIN-PRE-PROD-2027-01-01-01

**ACORDADA expressament per Meriem el 01/01/2027.** A la pregunta sobre estendre a PRE/PROD l'excepció DEV per reutilitzar el compte WEB existent i el compte INTRA d'auditoria, amb sessions separades i SQL estrictament limitat, mantenint l'accés web tancat fins a l'homologació i sense activar flags, respon: «Sí, aplica la mateixa excepció a PRE i PROD, amb aquests límits».

## Abast i motiu

- Estendre únicament l'excepció física de [DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01](DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md) i [DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01](DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01.md) a PRE i PROD. Es mantenen els límits funcionals i fiscalment sensibles. Es descarta exigir un nou compte MySQL i es descarta ampliar globalment el connector d'escriptura.
- Un únic perfil WEB preparat per entorn (`SIF_LEGACY_DB`), i l'INTRA existent (`SIF_LEGACY_INTRANET_DB`), independents entre si i de les credencials fiscals/històriques. El perfil WEB legacy explícit, quan existeix, ha de coincidir exactament; cap fallback de compte, fitxer o entorn. Sessió de lectura READ ONLY; escriptor nou amb mateix servidor i esquema verificats, autocommit, READ WRITE, mode estricte, CAS per matrícula/identitat i llista tancada. Journal INTRA separat InnoDB, bloqueig, intent durador UNKNOWN abans del DML i resultat; mai repetir UNKNOWN automàticament.
- PRE: `web_pre` / `intra_pre`. PROD: WEB comercial confirmada pel perfil d'identitat (`web` o `gestio` segons configuració autoritzada) / `intranet_prisma`. No es canvien els pins d'identitat ni els connectors genèrics.
- Controls tècnics addicionals **OFF per defecte**: `INTRA_CONSULTA_INFO_EDIT_PRE_ENABLED` i `INTRA_CONSULTA_INFO_EDIT_PROD_ENABLED`, exclusivament a l'entorn privat del procés (no s'amplia la llista INI pinada). Han de coincidir l'entorn, el canal d'identitat preparat i la tanca de projecció qualificada de la mateixa etapa, AEAT=0 i QR=0. No s'activen amb aquesta decisió ni amb la integració a main. Les autoritzacions de pagament, factures, canvi/baixa, certificació acreditada, DNI/correu i altres propietaris no s'estenen.
- L'accés HTTP de Consulta alumne, ACL/CSRF i transport PAY de consulta alumne continuen DEV exclusiu. L'estat és **NO-GO** per a obrir PRE/PROD fins a la seva homologació específica, proves integrades i autorització de desplegament separat. No s'executen migracions ni DML sobre dades reals.

## Traçabilitat

AL-002, AL-003, AL-006, AL-009; issues #2006, #2023, #2024, #2029. Implementació i proves: [preparació i validació](../../documentacio/05-proves-i-evidencies/INTRANET/2027-01-01-consulta-info-preparacio-pre-prod.md).
