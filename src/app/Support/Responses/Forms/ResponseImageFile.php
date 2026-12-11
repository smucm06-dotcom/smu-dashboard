<?php

namespace App\Support\Responses\Forms;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

// Keeps a photo attached to a submitted reply on the local disk. A large photo is made smaller first (its
// longer side at most MAX_SIDE, saved as JPEG), so phone photos don't fill the server; it is turned upright
// first, as phones often save a photo sideways with a note saying which way is up. A photo that is already
// small, or that can't be made smaller, is kept as it was sent.
class ResponseImageFile
{
    private const MAX_SIDE = 1600;

    // Below this a photo is kept as it is, if it is also no wider or taller than MAX_SIDE.
    private const KEEP_BYTES = 1_000_000;

    private const QUALITY = 82;

    // Returns the stored path.
    public static function store(UploadedFile $upload, string $folder): string
    {
        $extension = strtolower($upload->getClientOriginalExtension()) === 'png' ? 'png' : 'jpg';
        $source = (string) file_get_contents($upload->getRealPath());
        $smaller = self::smaller($source);
        $path = $folder.'/'.Str::uuid().'.'.($smaller === null ? $extension : 'jpg');

        if (! Storage::disk('local')->put($path, $smaller ?? $source)) {
            throw new RuntimeException('The photo could not be saved.');
        }

        return $path;
    }

    // The photo as a smaller upright JPEG, or null to keep it as it is.
    private static function smaller(string $source): ?string
    {
        $size = @getimagesizefromstring($source);

        if ($size === false) {
            throw new RuntimeException('This file is not a photo.');
        }

        [$width, $height] = $size;
        $orientation = self::orientation($source);

        if (strlen($source) <= self::KEEP_BYTES && max($width, $height) <= self::MAX_SIDE && $orientation <= 1) {
            return null;
        }

        try {
            $image = @imagecreatefromstring($source);

            if (! $image instanceof GdImage) {
                return null;
            }

            $image = self::upright($image, $orientation);
            $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));
            $newWidth = max(1, (int) round(imagesx($image) * $scale));
            $newHeight = max(1, (int) round(imagesy($image) * $scale));

            // On white, so a PNG's see-through parts don't turn black in the JPEG.
            $copy = imagecreatetruecolor($newWidth, $newHeight);
            imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
            imagecopyresampled($copy, $image, 0, 0, 0, 0, $newWidth, $newHeight, imagesx($image), imagesy($image));

            ob_start();
            imagejpeg($copy, null, self::QUALITY);

            return (string) ob_get_clean();
        } catch (Throwable) {
            // Too large to open, for instance: kept as sent.
            return null;
        }
    }

    // Turns the photo the way its EXIF note says is up (1 upright, 3 upside down, 6 and 8 sideways).
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    // The Orientation tag (0x0112) of a JPEG's EXIF data, or 0 when there is none. Read directly, as the
    // server has no EXIF extension.
    private static function orientation(string $jpeg): int
    {
        if (! str_starts_with($jpeg, "\xFF\xD8")) {
            return 0;
        }

        $offset = 2;
        $length = strlen($jpeg);

        while ($offset + 4 <= $length && $jpeg[$offset] === "\xFF") {
            $marker = ord($jpeg[$offset + 1]);
            $segment = unpack('n', substr($jpeg, $offset + 2, 2))[1];

            if ($marker === 0xE1 && substr($jpeg, $offset + 4, 6) === "Exif\0\0") {
                $tiff = substr($jpeg, $offset + 10, $segment - 8);
                $little = str_starts_with($tiff, 'II');
                $short = fn (int $at) => unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1] ?? 0;
                $long = fn (int $at) => unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1] ?? 0;

                if (strlen($tiff) < 8) {
                    return 0;
                }

                $ifd = $long(4);
                $entries = $short($ifd);

                for ($i = 0; $i < $entries; $i++) {
                    $entry = $ifd + 2 + $i * 12;

                    if ($entry + 12 > strlen($tiff)) {
                        return 0;
                    }

                    if ($short($entry) === 0x0112) {
                        return $short($entry + 8);
                    }
                }

                return 0;
            }

            // The photo itself starts here; EXIF comes before it.
            if ($marker === 0xDA) {
                return 0;
            }

            $offset += 2 + $segment;
        }

        return 0;
    }
}
