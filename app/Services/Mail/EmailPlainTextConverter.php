<?php

namespace App\Services\Mail;

/**
 * Konversi HTML email menjadi teks biasa yang tetap ramah pembaca.
 *
 * Semua template email Planet Shoes memiliki pasangan versi HTML dan teks.
 * Untuk menghindari duplikasi template, versi teks diturunkan dari HTML yang
 * sudah dirender: heading, paragraf, tombol CTA dan tautan diringkas menjadi
 * teks yang tetap memuat URL penting (mis. tombol "Atur Kata Sandi Baru").
 */
class EmailPlainTextConverter
{
    /** Link yang teksnya sudah sama dengan URL tidak perlu diduplikasi. */
    public function fromHtml(string $html): string
    {
        $text = $html;

        // Buang bagian <head>, <style>, <script> dan komentar HTML.
        $text = preg_replace('#<head\b[^>]*>.*?</head>#is', '', $text) ?? $text;
        $text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', '', $text) ?? $text;
        $text = preg_replace('/<!--.*?-->/s', '', $text) ?? $text;

        // <img alt="…"> -> representasi teks bila alt bermakna.
        $text = preg_replace_callback(
            '#<img\b[^>]*alt=["\']([^"\']*)["\'][^>]*>#i',
            fn (array $m): string => trim($m[1]) !== '' ? '['.trim($m[1]).']' : '',
            $text,
        ) ?? $text;

        // Tabel data (label/nilai) -> satu baris per sel.
        $text = preg_replace('#</t[dh]>#i', ' ', $text) ?? $text;
        $text = preg_replace('#</tr>#i', "\n", $text) ?? $text;

        // Blok:
        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</(p|div|table|section|header|footer|ul|ol|h[1-6])>#i', "\n\n", $text) ?? $text;
        $text = preg_replace('#</li>#i', "\n", $text) ?? $text;

        // Anchor: tampilkan sebagai "Teks: URL" bila berbeda.
        $text = preg_replace_callback(
            '#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
            function (array $m): string {
                $href = trim($m[1]);
                $label = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($label === '' || $href === '' || $label === $href) {
                    return $href !== '' ? $href : $label;
                }

                return $label.' ('.$href.')';
            },
            $text,
        ) ?? $text;

        // Sisa tag dihapus, entitas didekode.
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        // Rapikan spasi & baris kosong berlebih.
        $lines = array_map(fn (string $line) => rtrim(preg_replace('/[ \t]+/', ' ', $line) ?? $line), explode("\n", $text));
        $text = implode("\n", $lines);
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
