# Preparació DEV — connector administratiu escola

**Preparació, no desplegament.** Seguir [dossier i bloquejos](../04-casos-us/UC-006/13-connector-administratiu-escola-work-2026-10-12.md). PAY-DEV `htdocs/public/`; no crear `public/public` ni un segon `sif/`. No pressuposa SSH.

1. Registrar el commit candidat i les SHA del manifest `sif/config/group-school-admin-dev-manifest.json`. Instal·lar la release completa compatible; aquest manifest és un delta, no un paquet autònom de SIF/Intranet.
2. Comprovar sessió real, `Intranet.php`, `Usuari.php`, permisos d'apartat, CSRF, HTTPS i claus HMAC pròpies de DEV. No copiar claus ni dades productives. El bootstrap de sessió de la Intranet completa no està acreditat en aquest lot.
3. En phpMyAdmin, comprovar BD `sif_dev` i ledger de migracions. Aplicar només migracions pendents de la release, en ordre canònic, incloses dependències de #747, 000015 i després 000016. No tornar a executar ALTER 000016 manualment si ja consta aplicat; no canviar-ne hash/numeració després d'aplicar-la.
4. Verificar `information_schema.COLUMNS` per `ADMINISTRATIVE_DECISION_JSON` i la taula `group_school_payer_assumption`; permisos runtime sense DDL. No aplicar a `factures`, `sif_pre`, `gestio` o `intranet_prisma`.
5. Deixar `SIF_GROUP_SCHOOL_ADMIN_ENABLED=0` i `SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0`. Els guards de les assumpcions ja registrades continuen actuant a DEV/TEST encara que s'apagui el flag de commit.
6. Configuració privada preparada: `SIF_GROUP_SCHOOL_ADMIN_API_URL=https://pay-dev.prisma.cat/api/groups/school-payer.php`; ruta signada `/api/groups/school-payer.php`; rols `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES` existents. No definir cap rol nou ni considerar exemples com a secrets/valors operatius.
7. Executar suites del dossier en una còpia completa. MySQL 8: dos processos/connexions; cobrament individual simultani amb assumpció; callback tardà; mateix/diferent DS_ORDER; canvi de snapshot; error entre cancel·lació/link blocks i insert d'assumpció. Exigir tot o res, historial intacte i cap F1/CHARGE nou.
8. Comprovar via navegador que els accessos desactivats retornen 503/405 sense sessió/CSRF. Després de resoldre els bloquejos i autoritzar activació DEV/TEST, provar permisos, expiració CSRF, HMAC/body alterat, doble clic, inputs editats durant preview i historial després d'una resposta perduda.

**No activar l'assumpció sobre operativa real mentre falta la nova via PAY escolar.** No generar/enviar links de pagament des d'aquest lot. PRE/PROD requereixen gates i decisió separats.
