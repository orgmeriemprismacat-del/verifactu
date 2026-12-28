<?php

/**
 * Escaped UC-004 read-only search results. The original Intranet HTML builder
 * concatenates database values without escaping; never reuse it in P06.
 */
final class SifUc004InscriptionSearchHtml
{
    public static function render(array $rows): string
    {
        if ($rows === []) {
            return '<p class="text-muted">No s’han trobat inscripcions disponibles.</p>';
        }

        $output = '<div class="uc004-results-inner">'
            . '<table class="uc004-inscription-table">'
            . '<thead><tr>'
            . '<th>ANY</th><th>MES</th><th>CURS</th><th>INSCRIT</th>'
            . '<th>NOM</th><th>COGNOMS</th><th>DNI</th><th class="uc004-money">A PAGAR</th>'
            . '<th>IDPAG</th><th>TIPUS</th><th>ACCIONS</th>'
            . '</tr></thead><tbody>';

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Invalid inscription search row');
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Invalid inscription ID in search results');
            }

            $output .= '<tr>';
            foreach (['any', 'mes', 'curs'] as $field) {
                $output .= self::cell($row, $field, $id);
            }
            foreach (['titol', 'hores'] as $field) {
                $output .= self::cell($row, $field, $id, true);
            }

            $output .= '<td><span class="'
                . (!empty($row['inscrit']) ? 'text-success' : 'text-alert')
                . '">'
                . (!empty($row['inscrit']) ? 'SÍ' : 'NO')
                . '</span></td>';

            foreach (['nom', 'cognoms'] as $field) {
                $output .= self::cell($row, $field, $id);
            }

            $output .= '<td>' . self::escape($row['dni'] ?? '') . '</td>'
                . self::cell($row, 'apagar', $id)
                . '<td>' . self::escape($row['idpag'] ?? '') . '</td>'
                . self::cell($row, 'kind', $id)
                . '<td><i id="add-insc-' . $id . '" '
                . 'class="material-icons add-inscripcio" '
                . 'role="button" tabindex="0" aria-label="Afegeix la inscripció">add_circle</i></td></tr>';
        }

        return $output . '</tbody></table></div>';
    }

    private static function cell(array $row, string $field, int $id, bool $hidden = false): string
    {
        return '<td id="' . $field . '-' . $id . '"'
            . ($hidden ? ' class="hide"' : ($field === 'apagar' ? ' class="uc004-money"' : ''))
            . '>' . self::escape($row[$field] ?? '') . '</td>';
    }

    private static function escape(mixed $value): string
    {
        if (!is_scalar($value) && $value !== null) {
            throw new InvalidArgumentException('Non-scalar inscription data cannot be rendered');
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

