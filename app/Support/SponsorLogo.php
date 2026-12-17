<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sponsor logos are re-encoded (metadata dropped, at most 600px) before they are stored on the public disk. */
class SponsorLogo
{
    public static function rules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096', 'dimensions:max_width=4000,max_height=4000'];
    }

    public function store(UploadedFile $file): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw ValidationException::withMessages(['logo' => __('Logoja nuk mund të lexohet.')]);
        }
        $png = $file->getMimeType() === 'image/png';
        $scale = min(1, 600 / max(imagesx($image), imagesy($image)));
        $resized = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
        imagedestroy($image);
        if ($png) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }
        ob_start();
        $png ? imagepng($resized) : imagejpeg($resized, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($resized);
        $path = 'sponsor-logos/'.Str::uuid().($png ? '.png' : '.jpg');
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /** Cover photos are kept larger (at most 1600px) and always saved as JPEG. */
    public function storeCover(UploadedFile $file): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw ValidationException::withMessages(['image' => __('Fotografia nuk mund të lexohet.')]);
        }
        $scale = min(1, 1600 / max(imagesx($image), imagesy($image)));
        $resized = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
        imagedestroy($image);
        ob_start();
        imagejpeg($resized, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($resized);
        $path = 'sponsor-images/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path && preg_match('/^sponsor-(logos|images)\/[a-f0-9-]{36}\.(jpg|png)$/D', $path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
