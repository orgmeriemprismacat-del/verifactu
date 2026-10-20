# UC-087/22 — Promoció selectiva de la confirmació fiscal PACK (20/10/2026)

**Estat del tall:** proposta d'integració de la funció fiscal PACK procedent de #1006, amb els flags de pagament i IDOtro desactivats. No és un desplegament ni una autorització d'ús real. Main de base: 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54 (UC087 central #1179 ja integrada).

## Procedència i delimitació de propietat

La PR propietària #1006 segueix desenvolupant UC015 (fraccions, retorn, conciliació i estat). Aquesta promoció **no reimplementa** aquests mòduls ni integra els 92 fitxers del circuit comercial; copia exactament de #1006 només el contracte de confirmació fiscal que correspon a UC087:

- WEB pagina_confirmar_facturacio_pack.php — blob 7509c012d0391acb295c96a947b8bbd811f8158d: camps tipats id_type/id_country, resum/selector fiscal escapats, error de camp recuperable 422 per sessió autenticada, recipient màxim 120 Unicode, pagador independent.
- WEB inc/PackBillingConfirmation.php — blob 7ae552373cf04f981f6d4a3782d21846d178e9d5: verificació de scope, sessió i CSRF abans de normalització, revocació de nonce antic per IDPAG fins i tot si la correcció fiscal falla, sense afectar altres IDPAG.
- SIF src/Service/PackBillingConfirmationPolicy.php — blob 6855ab924046afc4534f1f8bbf8898989e210b9a: normalitza signatura PAY→SIF amb política canònica i rebutja NomRazon fiscal >120 abans de la creació d'intenció.
- WEB tests/uc015_pack_billing_confirmation_test.php — blob 905c4954eccba45fcc733ea8a0901c0535639b7e: CSRF, nonce, límit 120/121, NIF espanyol amb domicili FR, IDOtro OFF.
- WEB tests/uc015_pack_parallel_checkouts_test.php — blob d333ab9dde9b584a1cbde88ac129bfed3ea54ee9: dues sessions IDPAG, reintents i nonce, sense base de dades.
- WEB tests/uc087_pack_fiscal_screen_wiring_no_db.cjs — blob 9b5a63267b2cb0aa29a39f64c1bae58b0ba36451: contractes de pantalla i fonts.
- WEB tests/uc087_pack_payer_xml_pure.php — blob 733f6c2b080ce36de100536d0a8b50aea349d72f: sanitització pagador.
- SIF tests/run-uc087-pack-signed-boundary-no-db.php — blob 52cd0284e1c5a2f8f7d9f059decb87d8604f69f2: revalidació signada 120/121 i IDOtro OFF.

Tots els blobs provenen de la branca propietària #1006. No s'han modificat els mòduls de retorn, worker Redsys, fraccions, reserves comercials ni les dades. Les dependències fiscals comunes i manifests de quatre helpers WEB ja es troben a main després de #1160/#1166 i #1179. La pàgina i el confirmador només són accessibles sota el gate existent SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED, que continua OFF; la política IDOtro segueix OFF.

## Verificació i NO-GO

La comparació de fonts i paritat amb #1006 és **revisió estàtica, no execució**. Els tests de PHP/Node anteriors estan preparats però no executats en aquest tall; les execucions de GitHub Actions reportaven failure sense passos, causa no confirmada. **Cap prova MySQL, HTTP, AEAT, Redsys, host, E2E ni doble IDPAG real està acreditada.**

No activar flags PAY, ni fer FTP/DDL/desplegament fins a verificació real. Les decisions fiscals internacionals (IDOtro, 07, CP no-ES) i multi-receptor #856 no són aprovades. La PR #1006 continua propietària de les dependències UC015 i cal reconciliar-la amb main després de qualsevol promoció.
