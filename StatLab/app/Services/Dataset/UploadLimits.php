<?php

namespace App\Services\Dataset;

/**
 * Batas unggah yang benar-benar berlaku di server.
 *
 * Aplikasi membolehkan file sampai 20 MB, tetapi PHP punya batas sendiri (upload_max_filesize dan
 * post_max_size, bawaannya hanya 2 MB dan 8 MB). Batas yang lebih kecil yang menang, jadi file 17 MB
 * bisa ditolak walaupun aturan aplikasi mengizinkannya. Kelas ini membaca batas itu supaya halaman
 * unggah bisa memberi tahu angka yang sebenarnya.
 */
final class UploadLimits
{
    /** Batas aplikasi, dalam MB. Samakan dengan aturan 'max' di StoreDatasetRequest. */
    public const APP_MAX_MB = 20;

    /**
     * @return array{app_mb: int, effective_mb: float, effective_bytes: int, php_upload_mb: float, php_post_mb: float, limited_by_php: bool}
     */
    public static function current(): array
    {
        $appBytes = self::APP_MAX_MB * 1024 * 1024;
        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));

        // 0 pada post_max_size berarti tanpa batas; isian formulir juga ikut memakan sedikit ruang.
        $postUsable = $post > 0 ? max(0, $post - 512 * 1024) : PHP_INT_MAX;
        $uploadUsable = $upload > 0 ? $upload : PHP_INT_MAX;

        $effective = min($appBytes, $uploadUsable, $postUsable);

        return [
            'app_mb' => self::APP_MAX_MB,
            'effective_mb' => round($effective / 1024 / 1024, 1),
            'effective_bytes' => $effective,
            'php_upload_mb' => round($upload / 1024 / 1024, 1),
            'php_post_mb' => round($post / 1024 / 1024, 1),
            'limited_by_php' => $effective < $appBytes,
        ];
    }

    /** Menaikkan memori dan waktu proses untuk membaca file besar (hanya bila batas saat ini lebih kecil). */
    public static function prepareForHeavyWork(): void
    {
        $memory = self::bytes((string) ini_get('memory_limit'));

        if ($memory > 0 && $memory < 768 * 1024 * 1024) {
            @ini_set('memory_limit', '768M');
        }

        $time = (int) ini_get('max_execution_time');

        if ($time !== 0 && $time < 300) {
            @set_time_limit(300);
        }
    }

    /** Mengubah nilai ala php.ini ("20M", "512K", "1G", "-1") menjadi byte. -1 dan 0 dikembalikan apa adanya. */
    public static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return $value === '-1' ? -1 : 0;
        }

        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
