<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc023BillingEntityReadModel.php';

/** SELECT-only intra_dev entity/contact proposal; never alters fiscal records. */
final class ManualInvoiceEntityReadModel
{
    public function search(ConnexioIntranet $db, mixed $term): array
    {
        return (new Uc023BillingEntityReadModel())->search($db, $term);
    }

    public function detail(ConnexioIntranet $db, mixed $id): array
    {
        $proposal = (new Uc023BillingEntityReadModel())->lookup($db, $id);
        $identity = (int) $proposal['entity_id'];
        $stmt = $db->prepare(
            'SELECT r.NOM, r.COGNOMS, r.CORREU '
            . 'FROM entitats e LEFT JOIN entitats_resp r '
            . 'ON r.ID_RESP = e.ID_RESP '
            . 'AND r.DATAI <= CURRENT_TIMESTAMP '
            . 'AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP) '
            . 'WHERE e.ID = ? LIMIT 2'
        );
        if (!$stmt || !$stmt->bind_param('i', $identity)
            || !$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('No es pot recuperar el contacte de l’entitat', 503);
        }
        if ($stmt->num_rows !== 1 || !$stmt->bind_result($first, $last, $email)
            || !$stmt->fetch()) {
            throw new RuntimeException('Responsable inexistent o ambigu', 409);
        }
        $db->closeStmt();

        $contact = null;
        if ($first !== null && $last !== null && $email !== null) {
            $first = self::clean($first, 150);
            $last = self::clean($last, 150);
            $email = strtolower(self::clean($email, 150));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Correu del responsable invàlid', 409);
            }
            $contact = ['name' => $first, 'surname' => $last, 'email' => $email];
        }
        $proposal['contact'] = $contact;
        // Contact email is NOT automatically the fiscal NIF/name.
        $proposal['contact_is_fiscal_recipient'] = false;
        $proposal['can_issue_invoice'] = false;
        return $proposal;
    }

    private static function clean(mixed $value, int $max): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > $max
            || preg_match('/[\x00-\x1f\x7f<>]/', $value) === 1
            || preg_match('//u', $value) !== 1) {
            throw new RuntimeException('Contacte de l’entitat invàlid', 409);
        }
        return trim($value);
    }
}
