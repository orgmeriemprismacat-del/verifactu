# WEB PROD — segona fase independent (preparació)

La petició de Meriem de 01/01/2027 és preparar els camps nous i les projeccions
històriques mentre corre el pla SIF. No executar ni modificar aquell motor,
els seus permisos, fotografies, plans, crons ni flags. No s'autoritzen escriptures,
correus, pagaments, factures o rebuts. No hi ha impacte funcional INTRANET.

## PAY DEV únicament

1. FTP binari: pujar `web-prod-phase2-prepare-cron.php` i
   `web-prod-phase2.local.example.php` d'aquesta carpeta a
   `htdocs/private/migration/tools/` de PAY DEV. Permisos privats.
2. Copiar la plantilla com a `web-prod-phase2.local.php` (0600) al mateix lloc.
   Manté el run `web-prod-phase2-20270101-01`, fotografia renovada
   `bb23f4c638d0c3724d3c054730fb7d57cb8973e06902c355de10b9e3e7950baf`
   i 118986 matrícules. El pin WEB és l'observat a l'informe d'execució del
   primer pla (schema, server UUID, compte). La comparació amb aquesta empremta
   es fa amb la mateixa codificació de l'informe. El pin opcional del perfil
   `production-check.local.php` es comprova també, però correspon a una altra
   identitat (hostname, port, db, compte) i no s'ha de comparar amb el primer.
   Si el compte ha canviat, comprovar la identitat independentment (no
   substituir automàticament el pin per qualsevol valor).
3. Reutilitza `lots/analysis.local.php` (GESTIO original),
   `lots/production-check.local.php` (només el perfil WEB PROD) i el runtime
   PAY DEV WEB reader. No utilitza `lots/local.php` ni obre la BD SIF.
   Reutilitza la foto de
   `htdocs/private/migration-data/web-manifest-refresh/web-inscripcions-refresh-20261231-01/`
   intacta. Cap credencial a la plantilla o al resultat.
4. Cron PHP CLI cada minut, sense arguments:
   `htdocs/private/migration/tools/web-prod-phase2-prepare-cron.php`.
   Cada tick continua des del cursor privat propi, amb lock i pressupost temporal.
   Si Comvive invoca el fitxer mitjançant un wrapper CLI privat, el cron també
   arrenca, sempre després de validar PAY DEV. No és un endpoint HTTP.
   Si falta alguna dependència/configuració, el diagnòstic d'arrencada és a
   `htdocs/private/migration-data/web-prod-phase2/boot-report.json`.
   Conté només status, etapa i codi d'error; no credencials ni dades personals.
   Si no existeix ni aquest fitxer, revisar la sortida del cron/PHP error log
   (`MIGRATION_WEB_PHASE2 stage=... code=...`): l'entorn no s'ha pogut verificar,
   el directori privat no es pot crear o el cron no ha arrencat. No relaxar permisos.
   El report del run es crea també si el seu identificador és vàlid però hi ha
   un bloqueig posterior. Si ja existia un estat segellat amb una versió antiga,
   el binding obliga a preservar-lo i preparar un run nou abans de reprendre.
5. Resultat:
   `htdocs/private/migration-data/web-prod-phase2/web-prod-phase2-20270101-01/report.json`.
   Quan `status=FINISHED`, parar només aquest cron nou. Enviar primer el
   `report.json` i `plan.json` per revisar classificacions i empremta.
   Si ERROR, conservar estat i report; per source drift usar nova foto i run
   després de reconciliar. No esborrar estat ni repetir a cegues.

## Què es prepara

- 238 pàgines de matrícules originals (500 per pàgina; última parcial), verificades
  amb digest de la foto, coincidència de fila original a WEB PROD i propietat.
- Camps DNI/NIE i emissor ES: només checksum original vàlid, DEV amb la
  mateixa identitat IDPAG i família, sense contradiccions a DEV ni PROD.
  Cada candidat conté ID, hash original, valor anterior i posterior; mai DNI,
  nom, correu ni adreça. Si DEV encara és buit, la regla original aprovada
  permet derivar DNI/NIE i ES, però es distingeix aquest origen. No tocar
  camps originals (inclòs antibug). No inferir domicili ni model USOC.
- Els camps domicili i model USOC amb valors no buits queden en revisió, no
  s'autoritzen per mera presència a DEV.
- Cens de les polítiques històriques i nous journals. Per preu ordinari,
  USOC, canvi de curs, expedient documental i pressupost de grup: candidats
  per clau natural, coincidències/absències/conflictes, i contrast de
  matrícula(es) GESTIO/PROD i propietat. No certifica les condicions comercials
  o econòmiques originals ni que una fila DEV sigui produïble. Omet còpia de
  UUID, notificacions, accions, rebuts, outbox, moviments i vincles fiscals:
  els darrers depenen dels UUID reals de PROD i del pla SIF actiu.
  Projeccions temporals, cupons acumulats i contractes USOC: cens separat,
  revisió documental explícita.
- `plan.json` segella empremtes de tots els fitxers `doc-*.json` i
  `projection-*.json`. Aquests contenen referències internes i són privats.
  No traspassar-los encara a PROD. `NO_GO` i `executable=false` són
  deliberats: aquesta PR prepara la fotografia per lots, no l'executor
  d'aplicació. Cal revisar evidència de cada grup, segellar l'aplicació amb
  preview/revalidació en el tall i una autorització independent abans de
  cap mutació. Un cens multipas no és una congelació global.

No s'ha verificat el MySQL real ni executat el lector a hosting. Només s'ha
provat el contracte local; depèn dels fitxers ja penjats i de permisos de lectura.
