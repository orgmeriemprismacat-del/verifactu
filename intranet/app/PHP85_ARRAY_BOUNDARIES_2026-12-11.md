# INTRANET · PHP 8.5 lot 6 — arrays, tipus i dates

Candidata #2168, continuació de DEC-INTRA-PHP85-2026-12-11-01. Revisió dirigida; no auditoria exhaustiva ni activació.

- RefundRegistrationClient: validar que la resposta del transport sigui array amb índexs 0 i 1 abans de desestructurar-la. Els controls existents d'estat HTTP, bytes, JSON i signatura no canvien. Resultat mal format: mateix error controlat 502, sense warning PHP 8.5. El transport injectable és una costura interna de proves; no és input del navegador.
- Date::getDataFomatYYYYMMDD_HHMMSS: error preexistent en el format documentat DD/MM/YYYY HH:MM; només llegir segons si existeixen, completar amb 00. Preservar sortida de data sola i HH:MM:SS. No canviar fus, dates fiscals, calendari ni validació de formats malmesos. Aquesta és una correcció de format documentat, no una decisió fiscal; comprovar consumidors legacy abans d'activar-los.
- Desestructuracions revisades: SifInternalApiClient, CreditCreationClient, InvoiceFiscalCaseClient i SifInternalAeatClient amb retorn array tipat; SifInternalDocumentClient amb separador comprovat; SifPaymentLinkAdminService amb SifAuthenticatedActor::fromUser() tipat; Uc023BillingEntityReadModel amb one(): ?array i guarda null; IntranetIdentityEnvironment amb separador comprovat. No modificar.
- Usuari::tePermisVisualitzacio pot comptar rols null en un usuari no inicialitzat; també cal revisar rols de pàgina null. Incidència preexistent, pendent prova i revisió específica d'ACL fail-closed; no tocar autorització ni RBAC en aquest lot.
- Date/Text getXXX/setXXX: accessos a propietats no declarades de mètodes plantilla; no eliminar ni canviar serialització sense inventari de consumidors.
- Cerca dirigida a classes principals, utilitats, clients SIF i validació de pagaments: sense troballes literals addicionals confirmades de claus null, casts no canònics o case amb punt i coma en els fitxers revisats. No equival a escaneig complet. Increments de strings, conversions fora de rang, desestructuració dinàmica, sessions i la resta de funcionalitats pendents.

Prova afegida: php intranet/tests/test-php85-array-boundaries.php amb E_ALL i warnings convertits en excepcions; fixtures sintètiques, cap DB ni HTTP. 4 dates, 14 respostes invàlides, 2 vàlides. Execució en checkout complet PHP 8.4/8.5 pendent; no afirmar PASS abans d'executar. Fonts: https://www.php.net/manual/en/migration85.incompatible.php i https://www.php.net/manual/en/migration85.deprecated.php.

Sense modificacions WEB/PAY/Moodle, ACL, flags, DDL, secrets reals o desplegament. NO-GO fins validar.
