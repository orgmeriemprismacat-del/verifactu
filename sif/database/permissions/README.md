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
