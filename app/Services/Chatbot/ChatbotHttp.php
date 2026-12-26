<?php

namespace App\Services\Chatbot;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ChatbotHttp
{
    public function __construct(
        private readonly ChatbotEndpointValidator $validator,
        private readonly ChatbotDns $dns,
    ) {}

    public function baseUrl(string $url): PendingRequest
    {
        return $this->request($url)->baseUrl($url);
    }

    public function request(string $url): PendingRequest
    {
        if ($error = $this->validator->validate($url)) {
            throw new RuntimeException($error);
        }
        if (! extension_loaded('curl')) {
            throw new RuntimeException('Koneksi AI memerlukan ekstensi cURL.');
        }

        $host = trim(parse_url($url, PHP_URL_HOST), '[]');
        $port = parse_url($url, PHP_URL_PORT) ?? 443;
        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $addresses = $literal ? [$host] : $this->dns->addresses($host);
        if ($addresses === []) {
            throw new RuntimeException('Host AI tidak dapat ditemukan.');
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                throw new RuntimeException('Host AI harus menggunakan alamat IP publik.');
            }
        }

        // Keep the original TLS hostname but prevent a second DNS lookup at connect time.
        $curl = [CURLOPT_PROXY => '', CURLOPT_FRESH_CONNECT => true];
        if (! $literal) {
            $ip = $addresses[0];
            $target = str_contains($ip, ':') ? '['.$ip.']' : $ip;
            $curl[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$target}"];
        }

        return Http::withoutRedirecting()->withOptions(['curl' => $curl]);
    }
}
