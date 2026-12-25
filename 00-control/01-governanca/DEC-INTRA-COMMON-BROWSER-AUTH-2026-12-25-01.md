# DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01 — Autenticació única d'Intranet DEV

**ACORDADA expressament per Meriem el 25/12/2026:** revisar tots els apartats perquè utilitzin l'autenticació d'Inici, corregir divergències, integrar main, mode transitori, cap flag activat. No canviar regles fiscals, rols, permisos, CSRF, HMAC, gates ni entorns. **IMPLEMENTADA** en aquesta PR; **PROVADA** només en fixtures i lint; hosting i desplegament NV.

## Motiu i abast

Inici funciona amb la cookie DEV, però els punts d'entrada privats poden executar-se amb cwd diferent i el bootstrap llegat no feia la mateixa verificació del compte V2, UUID i caducitat que Inici. El bootstrap també assignava `$root` al directori app/ del caller: reproduït en el context de lectura amb inclusió errònia app/app/Intranet.php. La sessió d'Inici no requereix cap objecte `intranet` desat per una pàgina anterior.

- Revisió estàtica de 545 PHP: 274 gateways públics (257 amb chdir, 13 amb frontera sense chdir, 3 login/setup/avatar, 1 preflight), 271 pàgines/AJAX privats (171 referències al bootstrap, 63 delegats, 4 via accés DEV, 3 reobertures de sessió després de tancar-la, 30 redirects/dispatchers/gates/tombstones i altres). 357 PHP de suport revisats per patrons de sessió. No certifica que cadascun dels 545 sigui funcional: les rutes retirades, gates i circuits específics es mantenen.
- `app/inc/comprovarSessio.php` usa l'autoritat DEV d'Inici, HTTPS i scope V2, UUID/base intra_dev, compte exacte, cookie host-only, màxim 30 minuts d'inactivitat i credencial/rols actuals. El canal no-DEV conserva el seu contracte i gates. Ruta relativa de session.save_path (només files handler) resolta contra public/ com Inici, sense crear directoris ni exposar fitxers. No modificar cwd de cada gateway ni fer fallback a una altra sessió.
- `LegacyInvoiceReadContext` reconstrueix el context DEV només després de l'ACL i conserva el contracte no-DEV. 28 AJAX de comunicats reconstrueixen el context de l'usuari autoritzat, amb rutes/permís de lectura o escriptura originals. Es conserven les operacions i els camps originals. UC130 carrega bootstrap i CSRF canònics sota app/.
- No sobreescriure `$root` del caller; no cal un nou login, canviar rols ni activar flags. Alternativa descartada: copiar l'autenticació a centenars de gateways o acceptar sessions/identitats antigues sense revalidació.

## Evidència i límits

PHP WASM: fixture comú 24 comprovacions PASS (home, gateway privat, lectura directa amb ACL, FAC044, caducitat, rol revocat, credencial canviada, compte incorrecte, HTTPS). UC007 19/19 PASS, FAC044 diagnòstic 16/16, ACL i intake PASS. Lint dels 32 fitxers PHP d'implementació i test executat. Sense MySQL real, HTTP hosting, ni QA visual. No activar ni modificar runtime-secrets, no DDL ni FTP. IDs d'inventari amb referències de codi: ACC-001, ACC-002, ACC-003, ACC-004, ACC-006, ACC-007, ACC-008, ACC-009, AL-001, AL-002, AL-008, AL-009, AL-010, AL-011, AL-012, AL-013, AL-014, AL-015, AL-016, AL-017, AL-018, AL-019, AL-020, AL-021, AL-022, AL-024, FAC-001, FAC-002, FAC-003, FAC-004, FAC-005, FAC-007, FAC-008, FAC-009, FAC-013, FAC-014, FAC-015, FAC-016, FAC-017, FAC-018, FAC-019, FAC-020, FAC-021, FAC-022, FAC-028, FAC-044, CUR-002, CUR-003, CUR-004, CUR-009, CUR-010, CUR-011, CUR-013, CUR-015, CUR-016, CUR-017, CUR-018, CUR-019, CUR-020, CUR-021, CUR-022, CUR-023, CUR-024, CUR-025, CUR-026, CUR-027, COM-001, COM-002, COM-003, COM-004, COM-005, COM-006, COM-007, TUT-003, TUT-004, DAT-002, SIF-001, SIF-002, SIF-003, SIF-004, SIF-005, SIF-007, SIF-008, SIF-009, DES-001, DES-002, DES-003, DES-004, DES-005, DES-006, DES-007, DES-008, DES-009, DES-010, DES-011, DES-012, DES-013, DES-014, DES-015, DES-016, DES-017, DES-018, DES-019, DES-020, REG-001, REG-004, REG-005.

## Pins de release (no són flags)

UC001 manté el pin de bootstrap, inclòs DEV, i la frontera d'identitat PRE/PROD manté els seus pins. En requalificar el release, no retirar les comprovacions ni copiar aprovacions d'altres entorns. Candidats per a aquesta versió (blob Git, no SHA-256):

- `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB=8884aea3a6e5bca89d0937c843998c2656030cc8`
- `SIF_UC001_APPROVED_READ_CONTEXT_BLOB=3797ed8cd43d91ad68b57af9e05f75b01e6a7b5a`
- `SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256=7af71f851bcb9f190ac5861bea7cf34e511ff7636504c32413397491e0b3dd80` (candidat sobre la base revisada; recalcular si altres components canvien; PRE/PROD requereixen aprovació explícita).

Validar amb FTPS dels fitxers exactes, iniciar sessió, obrir directament apartats i AJAX; verificar 401 sense sessió o caducada, 403 sense permís, 503 en dependència no disponible. Els pins no activen cap circuit; l'operadora ha de requalificar els existents abans d'usar un canal que els exigeix.
