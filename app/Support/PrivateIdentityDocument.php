<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PrivateIdentityDocument
{
    public static function rules(): array
    {
        return ['required', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'];
    }

    /** @param  string  $field  the form field the error messages belong to */
    public function store(UploadedFile $file, string $field = 'identity_document'): array
    {
        $mime = $file->getMimeType();
        $size = @getimagesize($file->getRealPath());
        $bytes = file_get_contents($file->getRealPath());
        if (! $size || $size[0] > 4000 || $size[1] > 4000 || ! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages([$field => __('Ngarko fotografi JPG ose PNG deri në 4000 × 4000px.')]);
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw ValidationException::withMessages([$field => __('Fotografia e dokumentit nuk mund të lexohet.')]);
        }
        ob_start();
        try {
            if ($mime === 'image/png') {
                imagesavealpha($image, true);
                $ok = imagepng($image);
            } else {
                $ok = imagejpeg($image, null, 88);
            }
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (! $ok || strlen($bytes) > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([$field => __('Fotografia duhet të jetë e vlefshme dhe deri në 5MB.')]);
        }

        $extension = $mime === 'image/png' ? 'png' : 'jpg';
        $path = Str::uuid().'.'.$extension;
        try {
            if (! Storage::disk('identity')->put($path, Crypt::encryptString($bytes))) {
                throw ValidationException::withMessages([$field => __('Dokumenti nuk u ruajt. Provo përsëri.')]);
            }
        } catch (\Throwable $exception) {
            Storage::disk('identity')->delete($path);
            throw $exception;
        }

        return [$path, $mime];
    }

    public function delete(?string $path): void
    {
        if ($path && preg_match('/^[a-f0-9-]{36}\.(png|jpg)$/D', $path)) {
            Storage::disk('identity')->delete($path);
        }
    }
}
