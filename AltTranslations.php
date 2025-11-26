<?php
declare(strict_types=1);

/**
 * Хранилище переводов alt для GPT-экспорта.
 *
 * Формат данных:
 * [
 *   'fr' => [
 *     '/assets/html-images/hero.webp' => 'Французский alt',
 *     'Top DEX exchanges'             => 'Французский alt по тексту',
 *   ],
 *   'es' => [
 *     ...
 *   ]
 * ]
 */
class AltTranslations
{
    // Можешь поменять путь, если у тебя уже есть своя папка storage
    private const STORAGE_DIR = __DIR__ . '/../../storage/alt_translations';

    private static function ensureStorageDir(): void
    {
        if (!is_dir(self::STORAGE_DIR)) {
            @mkdir(self::STORAGE_DIR, 0775, true);
        }
    }

    private static function filePath(string $jobId): string
    {
        $safeJobId = preg_replace('~[^a-zA-Z0-9_\-]~', '_', $jobId);
        return rtrim(self::STORAGE_DIR, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . $safeJobId . '.json';
    }

    /**
     * Сохранить переводы alt для job_id
     *
     * $translations — либо сразу массив ['fr'=>[...], 'es'=>[...]],
     * либо ['alts' => ['fr'=>[...], ...]] — оба варианта поддерживаем.
     */
    public static function saveForJob(string $jobId, array $translations): void
    {
        if ($jobId === '') {
            return;
        }
        self::ensureStorageDir();

        // Если GPT вернул {"alts": {...}}, вытаскиваем внутренний объект
        if (isset($translations['alts']) && is_array($translations['alts'])) {
            $translations = $translations['alts'];
        }

        file_put_contents(
            self::filePath($jobId),
            json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
        );
    }

    /**
     * Загрузить переводы alt для job_id
     */
    public static function loadForJob(?string $jobId): array
    {
        if (!$jobId) {
            return [];
        }

        $path = self::filePath($jobId);
        if (!is_file($path)) {
            return [];
        }

        $json = file_get_contents($path);
        if ($json === false || $json === '') {
            return [];
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }

        if (isset($data['alts']) && is_array($data['alts'])) {
            $data = $data['alts'];
        }

        return $data;
    }
}
