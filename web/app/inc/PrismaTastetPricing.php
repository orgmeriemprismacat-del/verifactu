<?php
declare(strict_types=1);

/**
 * Read-only prices for the public preview. Not a checkout quote.
 * No pricing is displayed if migrated price records cannot be confirmed.
 */
final class PrismaTastetPricing
{
    public static function course(int $priceId, string $code, int $hours): string
    {
        if ($priceId <= 0) return '';
        return self::withDb(static function (ConnexioBBDDSTMT $db) use ($priceId, $code, $hours): string {
            $base = self::currentPrice($db, $priceId);
            if ($base === null) return '';
            $discount = self::courseDiscount($db, $priceId, $code, $hours);
            if ($discount !== null && $discount >= 0 && $discount < $base) {
                return self::format($discount) . '–' . self::format($base) . ' €';
            }
            return self::format($base) . ' €';
        });
    }

    /** Total separate course prices vs. pack offer, without reusing stale cursors. */
    public static function pack(int $priceId, array $editionPriceIds): string
    {
        if ($priceId <= 0) return '';
        return self::withDb(static function (ConnexioBBDDSTMT $db) use ($priceId, $editionPriceIds): string {
            $pack = self::currentPrice($db, $priceId);
            if ($pack === null) return '';
            $sum = 0.0;
            $complete = count($editionPriceIds) > 0;
            foreach ($editionPriceIds as $editionPriceId) {
                if (!is_int($editionPriceId) || $editionPriceId <= 0) {
                    $complete = false; break;
                }
                $price = self::currentPrice($db, $editionPriceId);
                if ($price === null) {
                    $complete = false; break;
                }
                $sum += $price;
            }
            if ($complete && $sum > $pack) {
                return self::format($sum) . ' € / ' . self::format($pack) . ' €';
            }
            return self::format($pack) . ' €';
        });
    }

    private static function withDb(callable $query): string
    {
        $db = null;
        try {
            require_once dirname(__DIR__) . '/ConnexioBBDD_PreparedStatment.php';
            $db = new ConnexioBBDDSTMT();
            $db->connectarBD();
            return (string) $query($db);
        } catch (Throwable $error) {
            error_log('WEB_TASTET_PRICE_UNAVAILABLE: ' . get_class($error));
            return '';
        } finally {
            if ($db instanceof ConnexioBBDDSTMT) {
                try { $db->desconectarBD(); } catch (Throwable $ignored) {}
            }
        }
    }

    private static function currentPrice(ConnexioBBDDSTMT $db, int $priceId): ?float
    {
        $stmt = $db->prepare(
            'SELECT IMPORT FROM preu WHERE ID = ? AND DATAI <= CURRENT_DATE ' .
            'AND (DATAF IS NULL OR CURRENT_DATE <= DATAF) ' .
            'ORDER BY DATAI DESC LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('WEB_TASTET_PRICE_QUERY_FAILED');
        try {
            $stmt->bind_param('i', $priceId);
            $stmt->execute();
            $stmt->bind_result($amount);
            if (!$stmt->fetch() || !is_numeric($amount)) return null;
            $price = (float) $amount;
            return is_finite($price) && $price >= 0 ? $price : null;
        } finally {
            $stmt->close();
        }
    }

    private static function courseDiscount(
        ConnexioBBDDSTMT $db, int $priceId, string $code, int $hours
    ): ?float {
        $stmt = $db->prepare(
            'SELECT PREU FROM descomptes WHERE ' .
            'DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP <= DATAF) ' .
            'AND ID_PREU = ? AND TIPUS = 1 ' .
            'AND (CURS = ? OR CURS = ? OR CURS = \'TOTS\') ORDER BY ORDRE LIMIT 1'
        );
        if (!$stmt) return null; // Optional marketing price: do not block preview.
        try {
            $hoursValue = (string) $hours;
            $stmt->bind_param('iss', $priceId, $code, $hoursValue);
            $stmt->execute();
            $stmt->bind_result($amount);
            if (!$stmt->fetch() || !is_numeric($amount)) return null;
            $price = (float) $amount;
            return is_finite($price) && $price >= 0 ? $price : null;
        } catch (Throwable $error) {
            return null;
        } finally {
            $stmt->close();
        }
    }

    private static function format(float $amount): string
    {
        $text = number_format($amount, 2, ',', '.');
        return preg_replace('/,00$/', '', $text) ?? $text;
    }
}
