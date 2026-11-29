<?php
/** Bootstrap for the public pages (index.php, versions.php). */
declare(strict_types=1);

require_once __DIR__ . '/content.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
}

if (!function_exists('donation_visible')) {
    /** The support section is shown when enabled and at least one way to pay is filled in. */
    function donation_visible(): bool
    {
        return (bool)c('donation.enabled') && (c('donation.upi_id') !== '' || c('donation.upi_qr') !== '' || donation_methods() !== []);
    }
}

if (!function_exists('donation_methods')) {
    function donation_methods(): array
    {
        return array_values(array_filter(c('donation.methods', []), fn($m) => !empty($m['url']) && !empty($m['name'])));
    }
}

if (!function_exists('upi_link')) {
    /** upi://pay deep link – opens the visitor's UPI app on phones. */
    function upi_link(): string
    {
        $id = (string)c('donation.upi_id');
        if ($id === '') return '';
        return 'upi://pay?' . http_build_query(['pa' => $id, 'pn' => (string)c('donation.upi_name', 'Zenvix'), 'cu' => 'INR', 'tn' => 'Support Zenvix'], '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('method_icon')) {
    /** Lucide icon for well-known payment names. */
    function method_icon(string $name): string
    {
        $n = strtolower($name);
        return match (true) {
            str_contains($n, 'github') => 'git-branch',
            str_contains($n, 'paypal') => 'wallet',
            str_contains($n, 'coffee') || str_contains($n, 'ko-fi') || str_contains($n, 'kofi') => 'coffee',
            str_contains($n, 'razorpay') || str_contains($n, 'stripe') || str_contains($n, 'card') => 'credit-card',
            default => 'heart-handshake',
        };
    }
}

if (!function_exists('legal_doc')) {
    /**
     * Retrieves legal content (privacy, terms, agreement).
     * Reads saved setting or falls back to legal/*.html file.
     */
    function legal_doc(string $type): string
    {
        $saved = (string)setting('legal.' . $type, '');
        if ($saved !== '') return $saved;
        $file = ZX_ROOT . '/legal/' . $type . '.html';
        return is_file($file) ? (string)file_get_contents($file) : '';
    }
}
