<?php

namespace App\Services\Ai;

/**
 * Keeps AI calls small: how hard an OpenAI model thinks (thinking is billed as output), and the size of photos
 * (a phone photo is many times larger than a model needs to read a bill or a card).
 */
class Saver
{
    /** Longest side of a photo sent to the AI, in pixels: small print on a bill is still clear. */
    private const PHOTO_SIDE = 1600;

    /** For Chat Completions: low thinking, on the models that think (gpt-4o and gpt-4.1 refuse the setting). */
    public static function openAi(string $model): array
    {
        return self::thinks($model) ? ['reasoning_effort' => 'low'] : [];
    }

    public static function thinks(string $model): bool
    {
        return (bool) preg_match('/^(gpt-[5-9]|o\d)/', $model);
    }

    /**
     * A photo made smaller when it is large; anything else (PDF, small photo, unreadable file) comes back as it was.
     *
     * @return array{0: string, 1: string} bytes, mime
     */
    public static function photo(string $bytes, string $mime): array
    {
        $size = str_starts_with($mime, 'image/') && function_exists('imagecreatefromstring') ? @getimagesizefromstring($bytes) : false;

        // a photo too big for the memory PHP has left is sent as it is
        if (!$size || max($size[0], $size[1]) <= self::PHOTO_SIDE || !self::fits($size[0] * $size[1]) || !($img = @imagecreatefromstring($bytes))) {
            return [$bytes, $mime];
        }

        $scale = self::PHOTO_SIDE / max($size[0], $size[1]);
        $w = max(1, (int) round($size[0] * $scale));
        $h = max(1, (int) round($size[1] * $scale));
        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $img, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);

        // a phone stores "turned" as a note in the photo, which is lost here: turn the picture itself
        $turn = $mime === 'image/jpeg' && function_exists('exif_read_data')
            ? (@exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes))['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$turn] ?? 0;

        if ($angle) {
            $small = imagerotate($small, $angle, 0);
        }

        ob_start();
        imagejpeg($small, null, 85);
        $out = (string) ob_get_clean();

        return $out !== '' ? [$out, 'image/jpeg'] : [$bytes, $mime];
    }

    /** Room to open a picture of this many pixels (about 5 bytes each, plus 30 MB for the rest of the work). */
    private static function fits(int $pixels): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        // the usual 128 MB is tight for a phone photo: more for this request, where the server allows it
        if ($limit > 0 && $limit < 512 * 1024 * 1024 && @ini_set('memory_limit', '512M') !== false) {
            $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        }

        return $limit <= 0 || $pixels * 5 + 30 * 1024 * 1024 < $limit - memory_get_usage(true);
    }
}
