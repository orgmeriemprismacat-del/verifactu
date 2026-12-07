# UC-074: cas fiscal recuperable i confirmació des de la Intranet

La pantalla de revisió podia consultar la factura però no presentar ni executar una proposta vigent. Aquest canvi connecta cas → proposta congelada → confirmació amb permisos → executor canònic → resultat recuperable, dins la mateixa API UC-074. Una resposta perduda es reconcilia amb la mateixa referència abans d’iniciar cap efecte nou.

Reutilitza classificador, builders i executors existents d’UC-005/075/076; consumeix selectivament el guard de política de #1296 i el productor NO_FISCAL_EFFECT de #1313. Afegeix verificació concreta només per a revisions documentals pròpies. La pantalla mostra receptor, concepte, imports i efecte fiscal abans de confirmar; proxy amb sessió/permís de pàgina/CSRF/origen i HMAC limitat. Els writers antics continuen retirats.

Les vies sense font suficient retornen REVIEW_REQUIRED. La nova ordinària requereix productor comercial complet d’UC-001; una revisió de factura no el fabrica. UC-004 pendent i UC-008/081 en desenvolupament romanen dependències externes; subsanació integrada només amb dades immutables existents. Baixa/canvi queden als seus UC. No es reauditen íntegrament UC-005/075/076 ni s’introdueixen criteris jurídics automàtics nous.

Validació local: runners de contracte/política/estat/fons, executors reals amb SQL FakePDO, regressions de consulta, navegador Chromium i HTTP/HMAC amb fixtures sintètiques; resultats exactes al log/manifest del lliurament. MySQL/locks reals i proves del hosting NO EXECUTATS/AJORNATS fins que la responsable pengi el codi. Cap migració, flag, merge, deploy o FTP.

Decisió: DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02. Documentació: uc074-implementacio-circuit-comu-20261026.md; matriu-metodes.md; uc074-circuit-fonts-20261026.json.

- [x] Decisions consultades i autorització expressa versionada.
- [x] Dependències #1296/#1313/#880 i límits de propietat documentats.
- [x] Flags OFF i rols buits per defecte; cap writer fiscal antic restaurat.
- [x] Estat de proves locals separat de verificació d’entorn i desplegament.
- [ ] Validació d’entorn i tractaments materials pendents d’assessorament, quan pertoqui.

Publicació: branca remota disponible, commit de codi `534d61271c0cab6cfb70948c55cb67ed169fab20`. Intent de PR **draft** bloquejat per `api.github.com/graphql: Forbidden`; PR no creada. Estat i enllaç de comparació a publicacio.md.
