<?php
declare(strict_types=1);

/**
 * The real WEB enrollment message is multipart/alternative via PHPMailer.
 * Convert the payment CTA into a readable full HTTPS link only in AltBody;
 * never shorten, regenerate or log the bearer-token URL.
 */
final class PaymentMailAltBody
{
    public static function withCardLink(string $generatedPlain, string $html): string
    {
        if (preg_match('~<a\b[^>]*\bhref=(["\'])(https://[^"\'>\s]+)\1[^>]*>\s*Pagar amb targeta\s*</a>~iu',
            $html, $matches) !== 1) {
            return $generatedPlain;
        }

        $url = html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (filter_var($url, FILTER_VALIDATE_URL) === false || !str_starts_with($url, 'https://')) {
            return $generatedPlain;
        }

        $paymentText = "Pagar amb targeta\nEnllaç de pagament: " . $url;
        if (str_contains($generatedPlain, 'Pagar amb targeta')) {
            return preg_replace('/Pagar amb targeta/u', $paymentText, $generatedPlain, 1)
                ?? $generatedPlain;
        }

        return rtrim($generatedPlain) . "\n\n" . $paymentText;
    }
}
