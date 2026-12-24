<?php

namespace App\Services\Chatbot;

/**
 * Validates custom AI API endpoints against SSRF and insecure transport.
 */
class ChatbotEndpointValidator
{
    public function validate(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return 'Endpoint AI tidak boleh kosong.';
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return 'Format URL endpoint tidak valid.';
        }

        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return 'Format URL endpoint tidak valid.';
        }

        if (strtolower($parts['scheme']) !== 'https') {
            return 'Endpoint AI wajib menggunakan protokol HTTPS.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Endpoint AI tidak boleh menyertakan kredensial pada URL.';
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'Endpoint AI tidak boleh menyertakan query string atau fragment.';
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ($host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')) {
            return 'Host endpoint lokal atau internal tidak diizinkan.';
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $isPublic = filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) !== false;

            if (! $isPublic) {
                return 'Alamat IP privat, loopback, atau reserved tidak diizinkan.';
            }
        }

        return null;
    }
}
