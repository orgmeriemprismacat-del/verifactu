# AL-021 / UC-1764 — reauditoria Gestió del pagador (02/01/2027)

**NO GO operatiu.** Codi present a main, proves locals parcials PASS; DEV autenticat amb HTTP 503 en les dues lectures. No es declara paritat ni completitud operativa.

## Evidència nova, només lectura en DEV

- Sessió inicial caducada (401). Reautenticació autoritzada completada; Inici, Cerca alumne i Consulta informació obren, i la matrícula individual Inscrit [1], IDPAG únic segons el context WEB de la pantalla, presenta «Gestionar pagador». La vista Pagament arriba a mostrar els imports WEB i pendent de conciliació; això no acredita titularitat SIF.
- Ruta UC-1764 (pàgina 200) mostra «Tornar a la fitxa de l'alumne» (text de la correcció #3016), un avenç respecte de la captura 31/12. «Consultar historial» retorna HTTP 503 a la mateixa ruta; referència 4cf98a71ab50bb97.
- La lectura inicial V2 POST a `/ajax/alumnes/consulta.php?action=payer_v2` retorna HTTP 503, referència 52babecc76f1f0e4; reintent explícit amb el botó retorna 503, referència 36da74ddda27606c. El formulari no s'obre. No és atribuïble únicament a la sessió caducada.
- No hi ha accés acreditat als logs PHP/FTPS ni a la BD del hosting. No es pot inferir si #3024 i les dependències estan desplegades coherentment o en quina etapa falla el servei. Cap canvi, enviament, OTP, pagament, SQL d'escriptura ni activació.

## Codi i regressions

Main revisat: comparació amb 3d0e7ba4b91ab47652be161429b32e5d5cbc9dd8 (53 commits posteriors en el moment de la consulta); recuperació directa dels fitxers específics. `contact.php` blob 469e1eda08e97275f6a87a8646b092fdc9d5ab9e, loader 20db15374633e98ac4b020a5fed648501ff54195; l'ordre de càrrega de #3024 és vigent. CSS V2 da30c034894b75a21085a00abc4050e403929ba5; JS V2 be51c3dfa6e6d4d23cd1b8999a20cf5e271b056b.

Executat localment amb còpia dels fitxers de main:
- `node intranet/tests/payer-v2-corrective.test.cjs` — 18 blocs PASS.
- `node intranet/tests/payer-contact-history.test.cjs` — PASS.
- `python3 intranet/tests/payer-v2-entry-scope-sqlite.py` — 11 comprovacions PASS. SQLite local, no MySQL real.

No hi ha PHP CLI disponible en aquesta sessió. Les proves PHP i DOM del 31/12 són evidència històrica, no reexecutada avui. Referència: [auditoria 31/12](2026-12-31-pagador-auditoria-funcional-qa.md) i [arrencada SIF](2026-12-31-pagador-bootstrap-sif-503.md). La paritat HTML, CSS i comportament real del formulari encara no és verificable a DEV.

## Pendent de codi i operació

1. **Worker**: `sif/bin/course-payer-v2.php` blob b8bef1b997d657f981d4c449912f9cf9430bcbd1 comprova `SIF_ENV` i `SIF_PAYER_V2_WORKER_DEV` abans de requerir `config/sif.php`, que carrega l'INI privat canònic. Amb valors només a l'INI privat, la invocació CLI pot sortir abans de carregar-lo. Corregir l'ordre sense relaxar CLI/DEV ni gates, afegir regressió en procés aïllat (INI-only, desactivació, PROD/PRE, arguments invàlids; sense connexions reals). No s'ha reproduït executant PHP en aquesta sessió. El worker no figura a `sif/config/pay-domain-deployment.json`, que no inclou cap `bin/`: verificar el mecanisme d'instal·lació/scheduling separat, no inferir que no estigui instal·lat. No és una explicació acreditada del 503 de lectura.
2. **READ 503**: operador de hosting ha de correlacionar les referències anteriors als logs `INTRA_PAYER_CONTACT_FAIL`, `INTRA_PAYER_V2_FAIL`, `SIF_PAYER_CONTACT_FAIL`; verificar versió efectiva i etapa (runtime, transport HMAC, gate, config, SIF DB, WEB DB, historial, evidència o esquema). Comprovar permisos i migracions físicament, sense credencials noves ni desactivar tanques. Repetir les dues lectures amb sessió vàlida abans de qualsevol escriptura.
3. **E2E**: amb matrícula de prova autoritzada, validar ASSIGN, REPLACE i RELEASE sobre el pendent; diners anteriors, titularitat i IDPAG invariants; pagament complet i retirada OTP independent. Contacte, responsable existent/nou, alta/directori, dades fiscals, sincronització real, consulta/rectificatives del propietari fiscal, previsualització Template.php i PAY, rotació/revocació/enllaç, SMTP QA i estats d'entrega. No generar factures/rectificatives en el gestor. Provar denegació ACL, dues sessions, resguard immutable, rollback, resposta incerta i reintent segur, sense duplicació.
4. **Disseny**: contrastar el formulari obert amb Consulta-alumne-Pagador-v2.html en navegador real escriptori/mòbil, en shell canònic, color #486aa9, botons secundaris #f0f8ff, avisos i errors.
5. **Composició i abast**: comprovar que el proveïdor privat no converteix el mandat opcional en obligatori. V2/worker mantenen gates DEV; cap autorització de promoció de writes PRE/PROD en aquesta auditoria ni activació de flags. CURS individual, sense saldos, import i titularitat acreditats; PACK/GRUP/TALLER fora del circuit acordat.

Aquesta és una actualització d'evidència, no un canvi funcional. Manté el mode transitori i els acords AL-021. No s'ha modificat el codi, motor compartit, PAY, Consulta alumne general, flags, registre de decisions ni configuració efectiva.
