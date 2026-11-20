# INTRA DEV · Recuperació progressiva de pantalles i avisos (20/11/2026)

## Abast de la primera candidata

Es recupera **només la previsualització de la situació econòmica per matrícula** des de la ruta original de Secretaria `/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php`. Aquesta pantalla respecta el shell DEV i la fila exacta del menú `apartats.URL`. No envia correus ni registra cap cobrament.

### Dependències

- PHP 8.4, DocumentRoot `intranet/public/`, sessió actual, `intra_dev.apartats` amb una única ruta i rol `ROLS_VISUALITZAR` adequat.
- `SIF_ENV=development`, `INTRA_PENDING_NOTICE_PREVIEW_ENABLED=1`, `SIF_STUDENT_ECONOMIC_READ_ENABLED=1`.
- `SIF_STUDENT_ECONOMIC_API_URL`, `SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH`, HMAC SIF i `SIF_LEGACY_INTRANET_DB_*` / `SIF_LEGACY_DB_*` correctament configurats.
- El rol configurat a SIF ha de poder consultar `FULL` per a aquesta matrícula; una projecció `MINIMAL` no acredita el pendent.
- La pàgina d'enllaç de pagament UC-106 conserva **la seva pròpia autorització**, amb configuració privada de WEB; la ruta d'avisos no la salta.
- NO es creen noves files `apartats` ni es concedeixen rols. Si no existeix la ruta original a `intra_dev`, comprovar-ne la correspondència real abans d'alterar la BD.

### Comprovacions sense risc

1. `php -l` de tots els PHP nous i dels quatre adaptadors actualitzats.
2. `php intranet/tests/intra-pending-notice-economic-policy-no-db.php`: comprova lectura exacta, fraccions sobre factures exclusives i els camins de revisió.
3. Verificar que la ruta no apareix activa amb `INTRA_PENDING_NOTICE_PREVIEW_ENABLED=0` i que el backend retorna 503 sense `SIF_STUDENT_ECONOMIC_READ_ENABLED=1`.
4. HTTP autenticat amb rol autoritzat/no autoritzat; GET/POST/JSON, CSRF bo/dolent, origen creuat, expiració de sessió, matrícula aliena.
5. Consultar una matrícula amb factura exclusiva pendent, totalment coberta, sense factura, factura compartida, rectificada, refund, transferència i conciliació pendent.
6. Confirmar que no es fa cap `INSERT/UPDATE`, cap `CHARGE`, cap `registerPayment()`, cap factura nova, cap enllaç nou i **cap SMTP**. Només el SIF pot generar l'auditoria de lectura existent.
7. Validar l'escriptura exacta del HTML, menú i assets al servidor Comvive i els rols efectius abans d'activar qualsevol flag.

### Propera fase funcional

| Grup original | Situació d'aquest lliurament | Abans de reactivar |
|---|---|---|
| Previ inici: avisos pendents individuals | Pantalla de revisió econòmica, NO enviament | Restaurar llista, cerca i enviament auditat per POST; text de pagament i pagador |
| Previ inici: avisos pendents tots + tutors | No migrat | Cua, idempotència i referència del tutor revalidada |
| Comunicats: a punt, obertura, IA, aules, servei, tancament | No migrats | Migrar AJAX i templates sense GET mutadors; cap dependència SIF si no és necessària |
| Inici de cursos: correus, fotografies, duplicats | No migrats | Paritat WEB/Moodle i rols, sense consulta de cobrament falsa |
| Pujar alumnes / final de curs / certificats | No migrats | Separar matrícula acadèmica, criteris d'accés i certificat econòmic |
| Tutoritzacions | No migrades | Dependències Moodle, assignacions i comunicacions |
| WEB / màrqueting | No migrats | Independents de SIF; revisió d'editor i permisos |
| Recordatoris, morosos i reclamacions | No migrats | SIF deute per pagador, destinataris, enviament auditat i casos especials |
| Passar pagaments / Factures / Consulta info / Canvi de curs | Fora d'abast | Fluxos propis ja planificats |

**Estat:** primera candidata parcial, NO-GO de desplegament/activació; mai presentar el marcador `PENDING` com a autorització automàtica d'enviar un cobrament. No s'han executat scripts contra cap BD ni crons del servidor.
