# Permisos de persistència funcional i auditoria

UC-088 afegeix drets definits per `commercial_operation_line_recipient` i `shared_recipient_payment_request`. El binding i la identitat de petició només admeten INSERT/SELECT; UPDATE es limita a les quatre columnes de resultat de liquidació, sense DELETE. És una plantilla administrativa, sense aplicació implícita al hosting. Els grants heretats més amplis s'han de revisar per separat.

`functional-audit-roles.sql` és una plantilla administrativa per a MySQL 8. No
s'executa des de `run-migrations.php`: l'ha d'aplicar una persona administradora
després de seleccionar la base SIF i abans d'assignar els rols als comptes reals.

Regles:

- els comptes i secrets no es guarden al repositori;
- les taules append-only no concedeixen `UPDATE` ni `DELETE` als rols d'aplicació;
- `sif_auditor_readonly` només rep `SELECT`;
- la base ha de revocar qualsevol privilegi heretat més ampli abans d'assignar els
  rols;
- la prova de permisos ha d'intentar `INSERT`, `UPDATE` i `DELETE` amb cada rol i
  conservar el resultat com a evidència de go/no-go.


## Estat definit vs aplicat

Cal distingir tres estats:

- **definit al repositori**: existeix la plantilla SQL;
- **verificat en un entorn**: s'han executat proves de privilegis i se n'ha conservat evidència;
- **aplicat a producció**: els grants reals corresponen a la versió aprovada.

No s'ha de deduir cap dels dos últims estats només perquè el fitxer existeixi a Git.

## PRE/PROD transitori (25/12/2026)

Vegeu `transitional-pre-prod.sql.example`: referència íntegrament comentada, no migració. `php sif/scripts/audit-transitional-db-grants.php web reader` (o perfil de projecció) compara els grants directes de **l'usuari que obre la sessió** amb el perfil: cal passar el DSN, usuari i secret per un entorn privat `AUDIT_DB_*`, mai per arguments ni al repositori. No executa DML/DDL. Els rols no expandits, privilegis globals, grants amplis i esquemes comodí no es consideren prova. `legacy_guarded` és una comprovació restrictiva de seguretat, no una certificació de tots els fluxos acadèmics. No aplicar permisos sense inventari i finestra de desplegament autoritzada; evitar bloquejar inscripcions vàlides.

L'inspector de font `php sif/scripts/inventory-transitional-legacy-writers.php` enumera candidats DML i crides SQL dinàmiques amb ruta i línia, sense incloure text SQL o secrets. Cal executar-lo sobre checkout complet: un resultat sense coincidències no prova absència de bypass, triggers o procediments.

Perfils d'alta, canvi acadèmic i descompte: [contracte de comptes dedicats](dedicated-web-writers.md) i `transitional-dedicated-web-writers.sql.example`. L'auditor admet els noms de perfil de la taula; no concedeix permisos.
