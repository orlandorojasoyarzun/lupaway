<?php

namespace App\Photos;

use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

/**
 * The photos of the places. What comes in is never kept as it came: it is decoded, turned the way the camera said,
 * made smaller if it is big and written again as WebP with a name of our own. So nothing that the phone wrote into
 * the file stays (the comment, the Exif, where it was taken), and what is kept is a picture and nothing else.
 */
class PlacePhotos
{
    /**
     * Keeps the photo and says where. A file that looks like a picture but can not be read as one is a refusal of the
     * field, not a failure.
     */
    public function store(UploadedFile $file): string
    {
        $this->roomFor($file);

        $image = @imagecreatefromstring($file->get());

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photo' => __('places.create.photo_unreadable')]);
        }

        $image = $this->fitted($this->upright($image, $file));
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, config('places.photos.quality'));
        $webp = ob_get_clean();

        $path = config('places.photos.directory').'/'.Str::lower((string) Str::ulid()).'.webp';

        // Private, so a photo of a place that nobody approved can not be reached by its address in a bucket. If the disk or the
        // bucket does not answer, it is a refusal of the field and nothing is kept: no place points to a photo that is not there.
        try {
            $kept = $this->disk()->put($path, $webp, 'private');
        } catch (FilesystemException $exception) {
            report($exception);
            $kept = false;
        }

        if (! $kept) {
            throw ValidationException::withMessages(['photo' => __('places.create.photo_not_saved')]);
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            $this->disk()->delete($path);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('places.photos.disk'));
    }

    /**
     * The camera of a phone saves the picture as the sensor saw it and says in the Exif how to turn it. The Exif is
     * about to be lost, so it is read first and the turn is done.
     */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg') {
            return $image;
        }

        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);

        $turned = match ($orientation) {
            2 => $this->flipped($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0),
            4 => $this->flipped($image, IMG_FLIP_VERTICAL),
            5 => $this->flipped(imagerotate($image, 270, 0), IMG_FLIP_VERTICAL),
            6 => imagerotate($image, 270, 0),
            7 => $this->flipped(imagerotate($image, 90, 0), IMG_FLIP_VERTICAL),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $turned instanceof GdImage ? $turned : $image;
    }

    private function flipped(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    /**
     * The longest side is not over the limit, with the same proportions, and a small picture is not made bigger.
     */
    private function fitted(GdImage $image): GdImage
    {
        $max = config('places.photos.max_side');
        $width = imagesx($image);
        $height = imagesy($image);

        if (max($width, $height) <= $max) {
            return $this->trueColour($image);
        }

        [$newWidth, $newHeight] = $width >= $height
            ? [$max, (int) round($height * $max / $width)]
            : [(int) round($width * $max / $height), $max];

        return $this->trueColour(imagescale($this->trueColour($image), $newWidth, $newHeight, IMG_BICUBIC));
    }

    /**
     * WebP can not be written from a picture with a palette, as many PNG are.
     */
    private function trueColour(GdImage $image): GdImage
    {
        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * Decoding a big picture takes about four bytes for each pixel, and a few copies of it exist at once. The limits of
     * the size are already checked, so the memory that the biggest allowed picture needs is asked for instead of
     * failing in the middle of the request.
     */
    private function roomFor(UploadedFile $file): void
    {
        [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

        $needed = memory_get_usage() + (int) ($width * $height * 4 * 3) + 32 * 1024 * 1024;
        $limit = $this->bytes((string) ini_get('memory_limit'));

        if ($limit !== -1 && $limit < $needed) {
            ini_set('memory_limit', (string) $needed);
        }
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtolower(substr(trim($value), -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
