<?php

namespace App\Support;

final class ProductDescription
{
    /** @return list<array{type: string, text?: string, items?: list<string>}> */
    public static function blocks(?string $description): array
    {
        $headings = ['keunggulan produk', 'spesifikasi', 'spesifikasi produk', 'detail produk', 'catatan', 'sebelum membeli', 'pilihan warna', 'panduan ukuran', 'pengiriman & komplain', 'pengiriman dan retur'];
        $blocks = [];
        foreach (preg_split('/\r\n|\r|\n/', trim((string) $description)) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (in_array(strtolower(rtrim($line, ':')), $headings, true)) {
                $blocks[] = ['type' => 'heading', 'text' => rtrim($line, ':')];
            } elseif (preg_match('/^(?:[-*•]\s+|\d+[.)]\s+)(.+)$/u', $line, $match)) {
                $last = count($blocks) - 1;
                if ($last >= 0 && $blocks[$last]['type'] === 'list') {
                    $blocks[$last]['items'][] = $match[1];
                } else {
                    $blocks[] = ['type' => 'list', 'items' => [$match[1]]];
                }
            } else {
                $blocks[] = ['type' => 'paragraph', 'text' => $line];
            }
        }

        return $blocks ?: [['type' => 'paragraph', 'text' => 'Informasi produk tersedia melalui layanan pelanggan Planet Shoes.']];
    }
}
