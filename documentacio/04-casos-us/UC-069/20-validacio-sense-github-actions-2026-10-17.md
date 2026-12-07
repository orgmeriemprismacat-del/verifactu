# UC-069 — Validació independent de GitHub Actions (17/10/2026)

## Decisió operativa de verificació

GitHub Actions **no funciona actualment** per al repositori en aquest flux. Les execucions de la #1073 no proporcionen passos PHP/Node ni resultats de tests. **SUPERADA PER aquesta alternativa, només pel mecanisme d'execució:** l'exigència d'obtenir un PASS a GitHub Actions abans de continuar la verificació de codi. Es continua exigint **prova real reproduïble**, però pot fer-se localment amb els mateixos runners i evidència del HEAD exacte. No s'aprova cap nova fiscalitat, migració, deploy, ni l'activació de UC-004/069.

**Estat separat:** implementació consolidada en #1073, fitxers de proves versionats, suite completa encara no executada sobre un checkout en aquesta intervenció, entorn i producció NO-GO.

## Executor nou sense dependència de CI

`sif/scripts/run-uc069-offline.sh`, preparat per executar des de qualsevol directori d'un checkout complet de la branca #1073. Requereix PHP CLI 8.2+ i Node, però no un servidor web, connexió MySQL, secrets, xarxa, Redsys o AEAT.

```bash
# Des d'una còpia local revisada de la PR #1073.
git rev-parse HEAD
bash sif/scripts/run-uc069-offline.sh --quick
bash sif/scripts/run-uc069-offline.sh --all
```

- `--quick`: 10 proves/controls, inclou lectura de les fonts, barreres 503, sintaxi i jQuery/preview en Node, SIF gate GET/POST i revisió de l'asset V2.
- `--all`: 27 proves/controls; afegeix HMAC, normalitzadors INTRANET/SIF, client V1 retirat, consentiment SAPI, traça Unicode sense mbstring, mapper AEAT, guard d'emissió i verificacions de domini i persistència amb PDO simulat.
- El script continua després d'una fallada, mostra les primeres línies de l'error de cada prova i acaba amb estat diferent de zero si algun control falla. `PASS` de l'executor significa únicament que **les comprovacions locals seleccionades** han passat, no que existeixi una factura emesa i acceptada per AEAT.

**Important:** `php -n` queda reservat a tests que no requereixen PDO; els cinc runners amb dobles `PDO` fan servir `php` normal. Això evita l'error anterior de carregar la classe PDO amb les extensions desactivades.

## Proves independents de base de dades

Per comprovar l'esquema físic d'un entorn SIF, només quan hi hagi accés autoritzat i sense executar cap escriptura:

`sif/database/diagnostics/uc069_fiscal_confirmation_schema_readonly.sql`

Les vuit comprovacions només consulten `information_schema` i permeten diferenciar migració **declarada a GitHub** de migració **aplicada** a una BD. Aquesta diagnosi tampoc demostra transaccions, locks o replay real.

El futur test MySQL sintètic ha de demostrar en entorn autoritzat: commit de factura + perfil + auditoria; rollback integral si falla el writer; reintent amb evidència idèntica sense duplicació; reintent amb hash diferent o auditoria absent/duplicada retorna conflicte; concurrència i bloqueig de cobertura. Les peticions HMAC/CSRF i els PDF/QR s'han de verificar separadament.

## Evidència i criteri d'integració

Per considerar **PROVAT LOCALMENT** un tall de codi: registre del SHA exacte, PHP/Node versions, comanda usada, sortida real (PASS/FAIL), data i errors corregits. No reciclar PASS de branques propietàries anteriors. Registrar els resultats al dossier/evidència UC-069 i reconsultar `main` abans de qualsevol merge.

Un merge a `main` del codi amb els set **503 incondicionals** preservats pot considerar-se només després de revisió del diff i evidència local suficient del codi inactiu. **L'activació** requerirà verificació MySQL/HTTP/PDF/AEAT segons el perímetre real, decisions fiscals aplicables i autorització de release. La funció multireceptor #856 i la fiscalitat internacional pendent de #942/#945 no s'infereixen d'aquestes proves.

## Allò fet en aquesta intervenció

- Publicat l'executor de 27 comprovacions a la branca #1073, independent d'Actions.
- La seva existència i els bytes s'han comprovat amb lectura posterior de GitHub.
- En el contenidor local hi ha PHP 8.4.24 i Node 22, i el comandament de l'host de GitHub no permet baixar el repositori privat perquè no té connexió de xarxa. Per això **no s'ha executat la suite de la branca en un checkout complet**; no es declara cap PASS fictici.
- Cap merge, DDL, desplegament ni activació de flags.
